<?php

namespace App\Features\MonthEnd\Services;

use App\Features\Audit\Services\ActivityLogger;
use App\Features\Category\Models\Category;
use App\Features\Inventory\Enums\MovementType;
use App\Features\Inventory\Enums\StockCondition;
use App\Features\Inventory\Models\InventoryBalance;
use App\Features\Inventory\Models\StockMovement;
use App\Features\MonthEnd\Enums\PeriodStatus;
use App\Features\MonthEnd\Models\InventoryPeriod;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliation;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliationItem;
use App\Features\MonthEnd\Models\InventoryPeriodSnapshot;
use App\Features\Product\Models\Product;
use App\Shared\Exceptions\DomainException;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DailyReconciliationService
{
    public function __construct(
        private readonly BrCabangPdfParserService $pdfParser,
        private readonly BrCabangReconciliationService $coreService
    ) {}

    /**
     * Hitung LPP Sementara s/d tanggal cut-off (kondisi GOOD, agregasi seluruh lokasi, opsional filter kategori).
     *
     * @return array{
     *   meta: array<string, mixed>,
     *   summary: array<string, mixed>,
     *   rows: array<int, array<string, mixed>>
     * }
     */
    public function buildProvisionalLpp(
        string $startDate,
        string $cutoffDate,
        ?int $categoryId = null,
        ?string $search = null,
        bool $onlyNonZero = true
    ): array {
        $this->assertValidDateRange($startDate, $cutoffDate);

        $computed = $this->computeProvisionalAggregates($startDate, $cutoffDate, $categoryId);
        $aggregates = $computed['items'];
        $searchNeedle = $search !== null ? mb_strtolower(trim($search)) : '';

        $qtyTotals = ['opening' => '0.0000', 'in' => '0.0000', 'out' => '0.0000', 'adj' => '0.0000', 'closing' => '0.0000', 'live_good' => '0.0000'];
        $rpTotals = ['opening' => '0.00', 'in' => '0.00', 'out' => '0.00', 'adj' => '0.00', 'closing' => '0.00'];
        $rows = [];

        foreach ($aggregates as $item) {
            if ($onlyNonZero && $item['is_all_zero'] && bccomp($item['live_good_qty'], '0.0000', 4) === 0) {
                continue;
            }

            if ($searchNeedle !== '') {
                $haystack = mb_strtolower("{$item['sku']} {$item['barcode']} {$item['name']} {$item['category_name']}");
                if (! str_contains($haystack, $searchNeedle)) {
                    continue;
                }
            }

            $rows[] = $item;
            $this->coreService->accumulateTotals($qtyTotals, $rpTotals, $item);
            $qtyTotals['live_good'] = bcadd($qtyTotals['live_good'], $item['live_good_qty'], 4);
        }

        return [
            'meta' => $computed['meta'],
            'summary' => [
                'total_skus' => count($rows),
                'qty' => $qtyTotals,
                'rp' => $rpTotals,
            ],
            'rows' => array_values($rows),
        ];
    }

    /**
     * Parse PDF BR Cabang berjalan dan bandingkan dengan LPP Sementara s/d tanggal cut-off.
     */
    public function reconcileDailyFromPdf(
        string $startDate,
        string $cutoffDate,
        ?int $categoryId,
        string $pdfPath,
        string $originalFilename,
        int $userId,
        bool $forceDateMismatch = false,
        ?string $notes = null
    ): InventoryPeriodReconciliation {
        $this->assertValidDateRange($startDate, $cutoffDate);

        $category = $categoryId ? Category::query()->find($categoryId) : null;
        if ($categoryId !== null && ! $category instanceof Category) {
            throw new DomainException('Kategori produk tidak ditemukan.', 404);
        }

        $parsed = $this->pdfParser->parseFile($pdfPath);
        $pdfPeriodMatches = $this->doesPdfRangeMatch($parsed, $startDate, $cutoffDate);

        if (! $pdfPeriodMatches && ! $forceDateMismatch) {
            $pdfLabel = $parsed['period_label'] ?: (($parsed['period_start'] ?? '?').' s/d '.($parsed['period_end'] ?? '?'));
            throw new DomainException(
                "Rentang tanggal pada PDF ({$pdfLabel}) tidak sesuai dengan periode {$startDate} s/d {$cutoffDate}. Centang konfirmasi jika ingin tetap membandingkan.",
                422,
                [
                    'period_mismatch' => true,
                    'pdf_period_label' => $parsed['period_label'],
                    'pdf_period_start' => $parsed['period_start'],
                    'pdf_period_end' => $parsed['period_end'],
                ]
            );
        }

        $computed = $this->computeProvisionalAggregates($startDate, $cutoffDate, $categoryId);
        $sysAggregates = $computed['items'];
        $productLookups = $this->coreService->buildProductLookups();
        $linkedPeriodId = InventoryPeriod::query()
            ->where('period_key', substr($cutoffDate, 0, 7))
            ->value('id');

        return $this->persistDailyReconciliation(
            linkedPeriodId: $linkedPeriodId ? (int) $linkedPeriodId : null,
            startDate: $startDate,
            cutoffDate: $cutoffDate,
            category: $category,
            lppMeta: $computed['meta'],
            parsed: $parsed,
            sysAggregates: $sysAggregates,
            productLookups: $productLookups,
            originalFilename: $originalFilename,
            pdfPeriodMatches: $pdfPeriodMatches,
            userId: $userId,
            notes: $notes
        );
    }

    /**
     * Hitung seluruh komponen LPP Sementara per product_id untuk kondisi GOOD lintas lokasi.
     *
     * @return array{meta: array<string, mixed>, items: array<int, array<string, mixed>>}
     */
    private function computeProvisionalAggregates(string $startDate, string $cutoffDate, ?int $categoryId): array
    {
        $category = $categoryId ? Category::query()->select(['id', 'name'])->find($categoryId) : null;
        if ($categoryId !== null && ! $category instanceof Category) {
            throw new DomainException('Kategori produk tidak ditemukan.', 404);
        }

        $startCarbon = CarbonImmutable::parse($startDate);
        $monthStart = $startCarbon->startOfMonth()->toDateString();
        $prevMonthKey = $startCarbon->startOfMonth()->subMonth()->format('Y-m');

        /** @var InventoryPeriod|null $prevClosedPeriod */
        $prevClosedPeriod = InventoryPeriod::query()
            ->where('period_key', $prevMonthKey)
            ->where('status', PeriodStatus::CLOSED)
            ->first();

        $products = Product::query()
            ->with(['category:id,name', 'unit:id,name,symbol'])
            ->when($categoryId !== null, fn ($q) => $q->where('category_id', $categoryId))
            ->orderBy('name', 'asc')
            ->get(['id', 'sku', 'barcode', 'name', 'category_id', 'unit_id', 'unit_price', 'is_active']);

        if ($products->isEmpty()) {
            return [
                'meta' => [
                    'start_date' => $startDate,
                    'cutoff_date' => $cutoffDate,
                    'category_id' => $category?->id,
                    'category_name' => $category?->name ?? 'Semua Kategori',
                    'opening_source' => $prevClosedPeriod ? 'CLOSED_PREVIOUS_MONTH' : 'LIVE_ROLLBACK',
                    'opening_period_key' => $prevClosedPeriod?->period_key,
                ],
                'items' => [],
            ];
        }

        $productIds = $products->pluck('id')->map('intval')->all();

        $liveGoodMap = $this->loadLiveGoodBalancesByProduct($productIds);
        $periodMovements = $this->loadGoodMovementBuckets($productIds, "{$startDate} 00:00:00", "{$cutoffDate} 23:59:59");

        $prevClosedBalances = [];
        $preRangeNetDeltas = [];
        $postCutoffNetDeltas = [];

        if ($prevClosedPeriod instanceof InventoryPeriod) {
            $prevClosedBalances = $this->loadClosedOpeningBalances($prevClosedPeriod->id, $productIds);
            if ($startDate > $monthStart) {
                $dayBeforeStart = $startCarbon->subDay()->toDateString();
                $preRangeNetDeltas = $this->loadGoodNetDeltas($productIds, "{$monthStart} 00:00:00", "{$dayBeforeStart} 23:59:59");
            }
        } else {
            $postCutoffStart = CarbonImmutable::parse($cutoffDate)->addDay()->toDateString();
            $postCutoffNetDeltas = $this->loadGoodNetDeltas($productIds, "{$postCutoffStart} 00:00:00", null);
        }

        $items = [];
        foreach ($products as $product) {
            $pid = (int) $product->id;
            $unitPrice = number_format((float) $product->unit_price, 2, '.', '');
            $liveGoodQty = $liveGoodMap[$pid] ?? '0.0000';

            $m = $periodMovements[$pid] ?? null;
            $inQty = $m ? $m['ext_in'] : '0.0000';
            $outQty = $m ? $m['ext_out'] : '0.0000';
            if ($m) {
                $netTransfer = bcsub($m['transfer_in'], $m['transfer_out'], 4);
                if (bccomp($netTransfer, '0.0000', 4) > 0) {
                    $inQty = bcadd($inQty, $netTransfer, 4);
                } elseif (bccomp($netTransfer, '0.0000', 4) < 0) {
                    $outQty = bcadd($outQty, ltrim($netTransfer, '-'), 4);
                }
            }
            $adjQty = $m ? bcsub($m['adj_in'], $m['adj_out'], 4) : '0.0000';

            if ($prevClosedPeriod instanceof InventoryPeriod) {
                $openingQty = bcadd($prevClosedBalances[$pid] ?? '0.0000', $preRangeNetDeltas[$pid] ?? '0.0000', 4);
                $closingQty = bcadd(bcsub(bcadd($openingQty, $inQty, 4), $outQty, 4), $adjQty, 4);
            } else {
                $postDelta = $postCutoffNetDeltas[$pid] ?? '0.0000';
                $rawClosing = bcsub($liveGoodQty, $postDelta, 4);
                $closingQty = bccomp($rawClosing, '0.0000', 4) < 0 ? '0.0000' : $rawClosing;

                $netPeriod = bcadd(bcsub($inQty, $outQty, 4), $adjQty, 4);
                $rawOpening = bcsub($closingQty, $netPeriod, 4);
                $openingQty = bccomp($rawOpening, '0.0000', 4) < 0 ? '0.0000' : $rawOpening;
            }

            $isAllZero = (
                bccomp($openingQty, '0.0000', 4) === 0
                && bccomp($inQty, '0.0000', 4) === 0
                && bccomp($outQty, '0.0000', 4) === 0
                && bccomp($adjQty, '0.0000', 4) === 0
                && bccomp($closingQty, '0.0000', 4) === 0
            );

            $items[$pid] = [
                'product_id' => $pid,
                'sku' => (string) $product->sku,
                'barcode' => $product->barcode,
                'name' => (string) $product->name,
                'category_id' => $product->category_id,
                'category_name' => $product->category?->name ?? 'Tanpa Kategori',
                'unit_label' => ($product->unit?->symbol ?: $product->unit?->name) ?? '',
                'unit_price' => $unitPrice,
                'opening_qty' => $openingQty,
                'in_qty' => $inQty,
                'out_qty' => $outQty,
                'adjustment_qty' => $adjQty,
                'closing_qty' => $closingQty,
                'live_good_qty' => $liveGoodQty,
                'opening_rp' => bcmul($openingQty, $unitPrice, 2),
                'in_rp' => bcmul($inQty, $unitPrice, 2),
                'out_rp' => bcmul($outQty, $unitPrice, 2),
                'adjustment_rp' => bcmul($adjQty, $unitPrice, 2),
                'closing_rp' => bcmul($closingQty, $unitPrice, 2),
                'is_all_zero' => $isAllZero,
            ];
        }

        return [
            'meta' => [
                'start_date' => $startDate,
                'cutoff_date' => $cutoffDate,
                'category_id' => $category?->id,
                'category_name' => $category?->name ?? 'Semua Kategori',
                'opening_source' => $prevClosedPeriod ? 'CLOSED_PREVIOUS_MONTH' : 'LIVE_ROLLBACK',
                'opening_period_key' => $prevClosedPeriod?->period_key,
            ],
            'items' => $items,
        ];
    }

    /**
     * @param  array<int, int>  $productIds
     * @return array<int, string>
     */
    private function loadLiveGoodBalancesByProduct(array $productIds): array
    {
        $rows = InventoryBalance::query()
            ->where('condition', StockCondition::GOOD->value)
            ->whereIn('product_id', $productIds)
            ->select(['product_id', DB::raw('SUM(quantity) as total_qty')])
            ->groupBy('product_id')
            ->toBase()
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->product_id] = number_format((float) $row->total_qty, 4, '.', '');
        }

        return $map;
    }

    /**
     * @param  array<int, int>  $productIds
     * @return array<int, string>
     */
    private function loadClosedOpeningBalances(int $periodId, array $productIds): array
    {
        $rows = InventoryPeriodSnapshot::query()
            ->where('inventory_period_id', $periodId)
            ->where('condition', StockCondition::GOOD->value)
            ->whereIn('product_id', $productIds)
            ->select(['product_id', DB::raw('SUM(closing_balance) as closing_qty')])
            ->groupBy('product_id')
            ->toBase()
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->product_id] = number_format((float) $row->closing_qty, 4, '.', '');
        }

        return $map;
    }

    /**
     * @param  array<int, int>  $productIds
     * @return array<int, array<string, string>>
     */
    private function loadGoodMovementBuckets(array $productIds, string $startDateTime, string $endDateTime): array
    {
        $rows = StockMovement::query()
            ->where('condition', StockCondition::GOOD->value)
            ->whereIn('product_id', $productIds)
            ->whereBetween('occurred_at', [$startDateTime, $endDateTime])
            ->select(['product_id', 'movement_type', DB::raw('SUM(quantity) as total_qty')])
            ->groupBy('product_id', 'movement_type')
            ->toBase()
            ->get();

        $agg = [];
        foreach ($rows as $row) {
            $pid = (int) $row->product_id;
            if (! isset($agg[$pid])) {
                $agg[$pid] = [
                    'ext_in' => '0.0000',
                    'ext_out' => '0.0000',
                    'transfer_in' => '0.0000',
                    'transfer_out' => '0.0000',
                    'adj_in' => '0.0000',
                    'adj_out' => '0.0000',
                ];
            }
            $qty = number_format((float) $row->total_qty, 4, '.', '');
            $bucket = $this->coreService->classifyMovementBucket($row->movement_type);
            if ($bucket !== null) {
                $agg[$pid][$bucket] = bcadd($agg[$pid][$bucket], $qty, 4);
            }
        }

        return $agg;
    }

    /**
     * @param  array<int, int>  $productIds
     * @return array<int, string>
     */
    private function loadGoodNetDeltas(array $productIds, string $startDateTime, ?string $endDateTime): array
    {
        $query = StockMovement::query()
            ->where('condition', StockCondition::GOOD->value)
            ->whereIn('product_id', $productIds);

        if ($endDateTime !== null) {
            $query->whereBetween('occurred_at', [$startDateTime, $endDateTime]);
        } else {
            $query->where('occurred_at', '>=', $startDateTime);
        }

        $rows = $query
            ->select(['product_id', 'movement_type', DB::raw('SUM(quantity) as total_qty')])
            ->groupBy('product_id', 'movement_type')
            ->toBase()
            ->get();

        $deltas = [];
        foreach ($rows as $row) {
            $pid = (int) $row->product_id;
            $type = MovementType::tryFrom((string) $row->movement_type);
            if (! $type instanceof MovementType) {
                continue;
            }
            $qty = number_format((float) $row->total_qty, 4, '.', '');
            $curr = $deltas[$pid] ?? '0.0000';
            $deltas[$pid] = $type->isAddition() ? bcadd($curr, $qty, 4) : bcsub($curr, $qty, 4);
        }

        return $deltas;
    }

    /**
     * @param  array<string, mixed>  $lppMeta
     * @param  array<string, mixed>  $parsed
     * @param  array<int, array<string, mixed>>  $sysAggregates
     * @param  array<string, mixed>  $productLookups
     */
    private function persistDailyReconciliation(
        ?int $linkedPeriodId,
        string $startDate,
        string $cutoffDate,
        ?Category $category,
        array $lppMeta,
        array $parsed,
        array $sysAggregates,
        array $productLookups,
        string $originalFilename,
        bool $pdfPeriodMatches,
        int $userId,
        ?string $notes
    ): InventoryPeriodReconciliation {
        return DB::transaction(function () use (
            $linkedPeriodId,
            $startDate,
            $cutoffDate,
            $category,
            $lppMeta,
            $parsed,
            $sysAggregates,
            $productLookups,
            $originalFilename,
            $pdfPeriodMatches,
            $userId,
            $notes
        ): InventoryPeriodReconciliation {
            $now = Carbon::now();
            $categoryId = $category?->id;
            $matchedProductIds = [];
            $itemRows = [];

            $counts = [
                'match' => 0,
                'price_diff_only' => 0,
                'qty_diff' => 0,
                'only_in_pdf' => 0,
                'only_in_stockedp' => 0,
            ];

            $pdfGrandQty = ['opening' => '0.0000', 'in' => '0.0000', 'out' => '0.0000', 'adj' => '0.0000', 'closing' => '0.0000'];
            $pdfGrandRp = ['opening' => '0.00', 'in' => '0.00', 'out' => '0.00', 'adj' => '0.00', 'closing' => '0.00'];
            $regPdfGrandQty = ['opening' => '0.0000', 'in' => '0.0000', 'out' => '0.0000', 'adj' => '0.0000', 'closing' => '0.0000'];
            $regPdfGrandRp = ['opening' => '0.00', 'in' => '0.00', 'out' => '0.00', 'adj' => '0.00', 'closing' => '0.00'];
            $sysGrandQty = ['opening' => '0.0000', 'in' => '0.0000', 'out' => '0.0000', 'adj' => '0.0000', 'closing' => '0.0000'];
            $sysGrandRp = ['opening' => '0.00', 'in' => '0.00', 'out' => '0.00', 'adj' => '0.00', 'closing' => '0.00'];

            $zeroPdfRowsCount = 0;
            $otherCategorySkippedCount = 0;

            foreach ($parsed['items'] as $pdfRow) {
                $product = $this->coreService->matchProductByPlu($pdfRow['plu'], $productLookups);
                $pid = $product?->id;

                if ($product instanceof Product && $categoryId !== null && (int) $product->category_id !== $categoryId) {
                    $otherCategorySkippedCount++;

                    continue;
                }

                $sysRow = $pid !== null ? ($sysAggregates[$pid] ?? null) : null;
                if ($pid !== null) {
                    $matchedProductIds[$pid] = true;
                }

                if ($pdfRow['is_all_zero'] && ($sysRow === null || $sysRow['is_all_zero'])) {
                    $zeroPdfRowsCount++;

                    continue;
                }

                $this->coreService->accumulateTotals($pdfGrandQty, $pdfGrandRp, $pdfRow);
                if ($product !== null) {
                    $this->coreService->accumulateTotals($regPdfGrandQty, $regPdfGrandRp, $pdfRow);
                }

                if ($sysRow !== null) {
                    $this->coreService->accumulateTotals($sysGrandQty, $sysGrandRp, $sysRow);
                }

                $built = $this->coreService->buildComparisonRow($pdfRow, $sysRow, $product);
                $counts[strtolower($built['match_status'])]++;
                $itemRows[] = $built;
            }

            foreach ($sysAggregates as $pid => $sysRow) {
                if (isset($matchedProductIds[$pid]) || $sysRow['is_all_zero']) {
                    continue;
                }

                $this->coreService->accumulateTotals($sysGrandQty, $sysGrandRp, $sysRow);
                $built = $this->coreService->buildComparisonRow(null, $sysRow, null);
                $counts['only_in_stockedp']++;
                $itemRows[] = $built;
            }

            $hasDiscrepancy = ($counts['qty_diff'] + $counts['price_diff_only'] + $counts['only_in_pdf'] + $counts['only_in_stockedp']) > 0;

            $reconciliation = InventoryPeriodReconciliation::create([
                'inventory_period_id' => $linkedPeriodId,
                'reconciliation_scope' => 'DAILY',
                'start_date' => $startDate,
                'cutoff_date' => $cutoffDate,
                'category_id' => $categoryId,
                'uploaded_by' => $userId,
                'uploaded_at' => $now,
                'source_filename' => mb_substr($originalFilename, 0, 255),
                'pdf_branch_label' => $parsed['branch_label'],
                'pdf_period_label' => $parsed['period_label'],
                'pdf_period_matches' => $pdfPeriodMatches,
                'status' => $hasDiscrepancy ? 'DISCREPANCY' : 'MATCHED',
                'is_stale' => false,
                'summary_json' => [
                    'scope' => 'DAILY',
                    'start_date' => $startDate,
                    'cutoff_date' => $cutoffDate,
                    'category_id' => $categoryId,
                    'category_name' => $category?->name ?? 'Semua Kategori',
                    'opening_source' => $lppMeta['opening_source'],
                    'opening_period_key' => $lppMeta['opening_period_key'],
                    'pdf_total_items' => count($parsed['items']),
                    'pdf_zero_items_skipped' => $zeroPdfRowsCount,
                    'other_category_skipped' => $otherCategorySkippedCount,
                    'compared_active_items' => count($itemRows),
                    'grand_totals_verified' => $parsed['grand_totals_verified'],
                    'counts' => $counts,
                    'pdf_totals' => ['qty' => $pdfGrandQty, 'rp' => $pdfGrandRp],
                    'registered_pdf_totals' => ['qty' => $regPdfGrandQty, 'rp' => $regPdfGrandRp],
                    'stockedp_totals' => ['qty' => $sysGrandQty, 'rp' => $sysGrandRp],
                    'diff_closing_qty' => bcsub($sysGrandQty['closing'], $pdfGrandQty['closing'], 4),
                    'diff_closing_rp' => bcsub($sysGrandRp['closing'], $pdfGrandRp['closing'], 2),
                    'registered_diff_closing_qty' => bcsub($sysGrandQty['closing'], $regPdfGrandQty['closing'], 4),
                    'registered_diff_closing_rp' => bcsub($sysGrandRp['closing'], $regPdfGrandRp['closing'], 2),
                ],
                'parsed_pdf_payload' => InventoryPeriodReconciliation::encodePdfRows($parsed['items']),
                'notes' => $notes,
            ]);

            if (! empty($itemRows)) {
                foreach ($itemRows as &$row) {
                    $row['reconciliation_id'] = $reconciliation->id;
                    $row['created_at'] = $now;
                    $row['updated_at'] = $now;
                }
                unset($row);

                foreach (array_chunk($itemRows, 250) as $chunk) {
                    InventoryPeriodReconciliationItem::insert($chunk);
                }
            }

            app(ActivityLogger::class)->record(
                module: 'daily_reconciliation',
                action: 'reconcile_daily_pdf',
                description: "Rekonsiliasi Harian ({$startDate} s/d {$cutoffDate}, ".($category?->name ?? 'Semua Kategori').", {$originalFilename}): "
                    ."{$counts['qty_diff']} selisih Qty, {$counts['price_diff_only']} beda harga, "
                    ."{$counts['only_in_pdf']} hanya di PDF, {$counts['only_in_stockedp']} hanya di StockEdp",
                subject: $reconciliation,
                properties: [
                    'start_date' => $startDate,
                    'cutoff_date' => $cutoffDate,
                    'category_id' => $categoryId,
                    'filename' => $originalFilename,
                    'counts' => $counts,
                    'status' => $reconciliation->status,
                ],
                userId: $userId
            );

            return $reconciliation->load(['uploadedByUser:id,name,username', 'category:id,name']);
        });
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function doesPdfRangeMatch(array $parsed, string $startDate, string $cutoffDate): bool
    {
        if ($parsed['period_end'] !== null) {
            $endMatches = $parsed['period_end'] === $cutoffDate;
            $startMatches = $parsed['period_start'] === null || $parsed['period_start'] === $startDate;

            return $endMatches && $startMatches;
        }

        if ($parsed['period_key'] !== null) {
            return $parsed['period_key'] === substr($cutoffDate, 0, 7);
        }

        return true;
    }

    private function assertValidDateRange(string $startDate, string $cutoffDate): void
    {
        $start = CarbonImmutable::parse($startDate);
        $cutoff = CarbonImmutable::parse($cutoffDate);
        if ($start->gt($cutoff)) {
            throw new DomainException('Tanggal awal tidak boleh lebih besar dari tanggal cut-off.', 422);
        }
    }
}
