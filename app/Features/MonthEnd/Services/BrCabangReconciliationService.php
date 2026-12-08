<?php

namespace App\Features\MonthEnd\Services;

use App\Features\Audit\Services\ActivityLogger;
use App\Features\Inventory\Enums\MovementType;
use App\Features\Inventory\Enums\StockCondition;
use App\Features\Inventory\Models\InventoryBalance;
use App\Features\Inventory\Models\StockMovement;
use App\Features\MonthEnd\Enums\ReconciliationMatchStatus;
use App\Features\MonthEnd\Models\InventoryPeriod;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliation;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliationItem;
use App\Features\MonthEnd\Models\InventoryPeriodSnapshot;
use App\Features\Product\Models\Product;
use App\Shared\Exceptions\DomainException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

class BrCabangReconciliationService
{
    public function __construct(
        private readonly BrCabangPdfParserService $pdfParser
    ) {}

    /**
     * Parse PDF BR Cabang, bandingkan dengan snapshot CLOSED (kondisi GOOD, semua lokasi),
     * lalu simpan riwayat hasil rekonsiliasi.
     */
    public function reconcileFromPdf(
        int $periodId,
        string $pdfPath,
        string $originalFilename,
        int $userId,
        bool $forcePeriodMismatch = false,
        ?string $notes = null
    ): InventoryPeriodReconciliation {
        /** @var InventoryPeriod|null $period */
        $period = InventoryPeriod::query()->find($periodId);
        if (! $period instanceof InventoryPeriod) {
            throw new DomainException('Periode tutup buku tidak ditemukan.', 404);
        }

        if (! $period->isClosed()) {
            throw new DomainException(
                "Rekonsiliasi BR Cabang hanya dapat dilakukan pada periode berstatus DITUTUP (CLOSED). Periode {$period->period_key} saat ini masih OPEN.",
                422
            );
        }

        $parsed = $this->pdfParser->parseFile($pdfPath);
        $pdfPeriodMatches = $parsed['period_key'] === null || $parsed['period_key'] === $period->period_key;

        if (! $pdfPeriodMatches && ! $forcePeriodMismatch) {
            throw new DomainException(
                "Periode pada PDF ({$parsed['period_label']} / {$parsed['period_key']}) tidak sesuai dengan periode tutup buku {$period->period_key}. Centang konfirmasi jika ingin tetap membandingkan.",
                422,
                [
                    'period_mismatch' => true,
                    'pdf_period_key' => $parsed['period_key'],
                    'pdf_period_label' => $parsed['period_label'],
                ]
            );
        }

        $sysAggregates = $this->aggregateGoodSnapshotsForBranch($period);
        $productLookups = $this->buildProductLookups();

        return $this->persistReconciliation(
            period: $period,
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
     * Sinkronkan harga satuan (unit_price) master produk dari harga rata-rata PDF hasil rekonsiliasi.
     *
     * @param  array<int, int>  $itemIds
     * @return array{updated_count: int, skipped_count: int}
     */
    public function syncProductPricesFromReconciliation(
        InventoryPeriodReconciliation $reconciliation,
        array $itemIds,
        int $userId
    ): array {
        if ($reconciliation->is_stale || $reconciliation->status === 'STALE') {
            throw new DomainException(
                'Rekonsiliasi ini sudah kedaluwarsa (STALE) karena periode sempat dibuka kembali. Silakan upload ulang PDF terbaru.',
                422
            );
        }

        return DB::transaction(function () use ($reconciliation, $itemIds, $userId): array {
            $query = $reconciliation->items()
                ->whereNotNull('product_id')
                ->where('pdf_unit_price', '>', 0);

            if (! empty($itemIds)) {
                $query->whereIn('id', $itemIds);
            }

            $items = $query->get();
            $updated = 0;
            $skipped = 0;
            $now = Carbon::now();

            foreach ($items as $item) {
                $product = Product::query()->lockForUpdate()->find($item->product_id);
                if (! $product instanceof Product) {
                    $skipped++;
                    continue;
                }

                $targetPrice = number_format((float) $item->pdf_unit_price, 2, '.', '');
                $currentPrice = number_format((float) $product->unit_price, 2, '.', '');

                if (bccomp($targetPrice, '0.00', 2) <= 0 || bccomp($targetPrice, $currentPrice, 2) === 0) {
                    $skipped++;
                    continue;
                }

                $oldPrice = $currentPrice;
                $product->unit_price = $targetPrice;
                $product->updated_by = $userId;
                $product->save();

                $item->price_synced_at = $now;
                $item->price_synced_by = $userId;
                $item->save();

                app(ActivityLogger::class)->record(
                    module: 'month_end',
                    action: 'sync_unit_price',
                    description: "Sinkron unit_price produk {$product->sku} dari rekonsiliasi BR Cabang periode {$reconciliation->period?->period_key} ({$oldPrice} -> {$targetPrice})",
                    subject: $product,
                    properties: [
                        'reconciliation_id' => $reconciliation->id,
                        'period_key' => $reconciliation->period?->period_key,
                        'sku' => $product->sku,
                        'old_unit_price' => $oldPrice,
                        'new_unit_price' => $targetPrice,
                    ],
                    userId: $userId
                );

                $updated++;
            }

            return [
                'updated_count' => $updated,
                'skipped_count' => $skipped,
            ];
        });
    }

    /**
     * Lacak jejak historis satu item rekonsiliasi melintasi periode sebelumnya, breakdown lokasi/kondisi,
     * mutasi ledger (occurred_at vs created_at), dan riwayat rekonsiliasi PDF terdahulu.
     *
     * @return array<string, mixed>
     */
    public function traceItemHistory(
        InventoryPeriodReconciliation $reconciliation,
        InventoryPeriodReconciliationItem $item
    ): array {
        $reconciliation->loadMissing('period');
        $targetPeriod = $reconciliation->period;
        $isDaily = $reconciliation->reconciliation_scope === 'DAILY';

        if (! $targetPeriod instanceof InventoryPeriod && ! $isDaily) {
            throw new DomainException('Periode rekonsiliasi tidak ditemukan.', 404);
        }

        $targetPeriodKey = $targetPeriod?->period_key
            ?? ($reconciliation->cutoff_date?->format('Y-m') ?? now()->format('Y-m'));

        if (! $targetPeriod instanceof InventoryPeriod) {
            $targetPeriod = InventoryPeriod::query()->where('period_key', $targetPeriodKey)->first();
        }

        $product = $item->product_id
            ? Product::query()->select(['id', 'sku', 'barcode', 'name', 'unit_price'])->find($item->product_id)
            : $this->matchProductByPlu((string) ($item->plu ?: $item->sku), $this->buildProductLookups());

        $pluOrSkuKeys = array_values(array_unique(array_filter([
            $item->plu ? trim((string) $item->plu) : null,
            $item->sku ? trim((string) $item->sku) : null,
            $product?->sku ? trim((string) $product->sku) : null,
        ])));

        $pdfHistoryByPeriodId = $this->loadPdfItemHistoryAcrossPeriods(
            targetPeriodKey: $targetPeriodKey,
            productId: $product?->id,
            pluOrSkuKeys: $pluOrSkuKeys
        );

        $activeBreakdown = [];
        $liveBalances = [];
        $monthlyTimeline = [];
        $recentMovements = [];
        $diagnostics = [];

        if ($product instanceof Product) {
            if ($targetPeriod instanceof InventoryPeriod) {
                /** @var EloquentCollection<int, InventoryPeriodSnapshot> $snapshotModels */
                $snapshotModels = InventoryPeriodSnapshot::query()
                    ->where('inventory_period_id', $targetPeriod->id)
                    ->where('product_id', $product->id)
                    ->with('location:id,code,name,type')
                    ->orderBy('location_id')
                    ->orderBy('condition')
                    ->get();

                $activeBreakdown = $snapshotModels
                    ->map(fn (InventoryPeriodSnapshot $s): array => [
                        'location_id' => $s->location_id,
                        'location_code' => $s->location?->code ?? '-',
                        'location_name' => $s->location?->name ?? "Lokasi #{$s->location_id}",
                        'location_type' => $s->location?->type ?? '-',
                        'condition' => $s->condition instanceof StockCondition ? $s->condition->value : (string) $s->condition,
                        'opening_qty' => number_format((float) $s->opening_balance, 4, '.', ''),
                        'in_qty' => number_format((float) $s->total_in, 4, '.', ''),
                        'out_qty' => number_format((float) $s->total_out, 4, '.', ''),
                        'adjustment_qty' => number_format((float) $s->total_adjustment, 4, '.', ''),
                        'closing_qty' => number_format((float) $s->closing_balance, 4, '.', ''),
                    ])
                    ->all();
            }

            /** @var EloquentCollection<int, InventoryBalance> $balanceModels */
            $balanceModels = InventoryBalance::query()
                ->where('product_id', $product->id)
                ->with('location:id,code,name,type')
                ->orderBy('location_id')
                ->orderBy('condition')
                ->get();

            $liveBalances = $balanceModels
                ->map(fn (InventoryBalance $b): array => [
                    'location_code' => $b->location?->code ?? '-',
                    'location_name' => $b->location?->name ?? "Lokasi #{$b->location_id}",
                    'condition' => $b->condition instanceof StockCondition ? $b->condition->value : (string) $b->condition,
                    'quantity' => number_format((float) $b->quantity, 4, '.', ''),
                ])
                ->all();

            [$monthlyTimeline, $recentMovements, $diagnostics] = $this->buildProductTimelineAndDiagnostics(
                product: $product,
                targetPeriodKey: $targetPeriodKey,
                targetPeriod: $targetPeriod,
                activeBreakdown: $activeBreakdown,
                pdfHistoryByPeriodId: $pdfHistoryByPeriodId
            );
        } else {
            foreach ($pdfHistoryByPeriodId as $periodId => $pdfEntry) {
                $monthlyTimeline[] = [
                    'period_id' => $periodId,
                    'period_key' => $pdfEntry['period_key'],
                    'period_status' => $pdfEntry['period_status'],
                    'sys_good_opening_qty' => '0.0000',
                    'sys_good_in_qty' => '0.0000',
                    'sys_good_out_qty' => '0.0000',
                    'sys_good_adjustment_qty' => '0.0000',
                    'sys_good_closing_qty' => '0.0000',
                    'sys_defective_closing_qty' => '0.0000',
                    'ledger_ext_in_qty' => '0.0000',
                    'ledger_ext_out_qty' => '0.0000',
                    'ledger_adj_qty' => '0.0000',
                    'backdated_count' => 0,
                    'continuity_gap_qty' => null,
                    'pdf_reconcil' => $pdfEntry,
                ];
            }
            $diagnostics[] = 'Kode PLU tidak ditemukan pada kolom sku maupun barcode master produk StockEdp.';
        }

        return [
            'item' => [
                'id' => $item->id,
                'plu' => $item->plu,
                'sku' => $item->sku,
                'item_name' => $item->item_name,
                'match_status' => $item->match_status instanceof ReconciliationMatchStatus
                    ? $item->match_status->value
                    : (string) $item->match_status,
                'pdf_opening_qty' => (string) $item->pdf_opening_qty,
                'pdf_closing_qty' => (string) $item->pdf_closing_qty,
                'sys_opening_qty' => (string) $item->sys_opening_qty,
                'sys_closing_qty' => (string) $item->sys_closing_qty,
            ],
            'product' => $product ? [
                'id' => $product->id,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'name' => $product->name,
                'unit_price' => number_format((float) $product->unit_price, 2, '.', ''),
            ] : null,
            'target_period_key' => $isDaily && $reconciliation->cutoff_date
                ? $reconciliation->cutoff_date->toDateString()
                : $targetPeriodKey,
            'diagnostics' => $diagnostics,
            'active_period_breakdown' => $activeBreakdown,
            'live_balances' => $liveBalances,
            'monthly_timeline' => $monthlyTimeline,
            'recent_movements' => $recentMovements,
        ];
    }

    /**
     * Agregasi seluruh lokasi dengan kondisi GOOD pada snapshot periode + netralisasi transfer internal.
     *
     * @return array<int, array<string, mixed>>
     */
    private function aggregateGoodSnapshotsForBranch(InventoryPeriod $period): array
    {
        $snapshots = InventoryPeriodSnapshot::query()
            ->where('inventory_period_id', $period->id)
            ->where('condition', StockCondition::GOOD->value)
            ->select([
                'product_id',
                DB::raw('SUM(opening_balance) as opening_qty'),
                DB::raw('SUM(total_in) as gross_in_qty'),
                DB::raw('SUM(total_out) as gross_out_qty'),
                DB::raw('SUM(total_adjustment) as adjustment_qty'),
                DB::raw('SUM(closing_balance) as closing_qty'),
                DB::raw('MAX(unit_price) as unit_price'),
                DB::raw('SUM(total_value) as closing_rp'),
            ])
            ->groupBy('product_id')
            ->get();

        if ($snapshots->isEmpty()) {
            return [];
        }

        $startDate = $period->start_date->toDateString();
        $endDate = $period->end_date->toDateString();

        $movementRows = StockMovement::query()
            ->where('condition', StockCondition::GOOD->value)
            ->whereBetween('occurred_at', ["{$startDate} 00:00:00", "{$endDate} 23:59:59"])
            ->select([
                'product_id',
                'movement_type',
                DB::raw('SUM(quantity) as total_qty'),
            ])
            ->groupBy('product_id', 'movement_type')
            ->toBase()
            ->get();

        $movementAgg = [];
        foreach ($movementRows as $mRow) {
            $pid = (int) $mRow->product_id;
            if (! isset($movementAgg[$pid])) {
                $movementAgg[$pid] = [
                    'ext_in' => '0.0000',
                    'ext_out' => '0.0000',
                    'transfer_in' => '0.0000',
                    'transfer_out' => '0.0000',
                    'adj_in' => '0.0000',
                    'adj_out' => '0.0000',
                ];
            }

            $qty = number_format((float) $mRow->total_qty, 4, '.', '');
            $bucket = $this->classifyMovementBucket($mRow->movement_type);
            if ($bucket !== null) {
                $movementAgg[$pid][$bucket] = bcadd($movementAgg[$pid][$bucket], $qty, 4);
            }
        }

        $productIds = $snapshots->pluck('product_id')->map('intval')->all();
        $products = Product::query()
            ->whereIn('id', $productIds)
            ->select(['id', 'sku', 'barcode', 'name', 'unit_price'])
            ->get()
            ->keyBy('id');

        $result = [];
        foreach ($snapshots as $snap) {
            $pid = (int) $snap->product_id;
            $product = $products->get($pid);
            $openingQty = number_format((float) $snap->opening_qty, 4, '.', '');
            $adjQty = number_format((float) $snap->adjustment_qty, 4, '.', '');
            $closingQty = number_format((float) $snap->closing_qty, 4, '.', '');
            $unitPrice = number_format((float) $snap->unit_price, 2, '.', '');

            if (isset($movementAgg[$pid])) {
                $mData = $movementAgg[$pid];
                $inQty = $mData['ext_in'];
                $outQty = $mData['ext_out'];

                // Netralkan transfer internal antarlokasi GOOD; selisih non-nol dibukukan agar persamaan saldo konsisten
                $netTransfer = bcsub($mData['transfer_in'], $mData['transfer_out'], 4);
                if (bccomp($netTransfer, '0.0000', 4) > 0) {
                    $inQty = bcadd($inQty, $netTransfer, 4);
                } elseif (bccomp($netTransfer, '0.0000', 4) < 0) {
                    $outQty = bcadd($outQty, ltrim($netTransfer, '-'), 4);
                }
            } else {
                $grossIn = number_format((float) $snap->gross_in_qty, 4, '.', '');
                $grossOut = number_format((float) $snap->gross_out_qty, 4, '.', '');
                $inQty = $grossIn;
                $outQty = $grossOut;
                if (bccomp($adjQty, '0.0000', 4) > 0 && bccomp($grossIn, $adjQty, 4) >= 0) {
                    $inQty = bcsub($grossIn, $adjQty, 4);
                } elseif (bccomp($adjQty, '0.0000', 4) < 0 && bccomp($grossOut, ltrim($adjQty, '-'), 4) >= 0) {
                    $outQty = bcsub($grossOut, ltrim($adjQty, '-'), 4);
                }
            }

            $result[$pid] = [
                'product_id' => $pid,
                'sku' => $product?->sku ?? '',
                'barcode' => $product?->barcode,
                'name' => $product?->name ?? "Product #{$pid}",
                'opening_qty' => $openingQty,
                'in_qty' => $inQty,
                'out_qty' => $outQty,
                'adjustment_qty' => $adjQty,
                'closing_qty' => $closingQty,
                'unit_price' => $unitPrice,
                'opening_rp' => bcmul($openingQty, $unitPrice, 2),
                'in_rp' => bcmul($inQty, $unitPrice, 2),
                'out_rp' => bcmul($outQty, $unitPrice, 2),
                'adjustment_rp' => bcmul($adjQty, $unitPrice, 2),
                'closing_rp' => number_format((float) $snap->closing_rp, 2, '.', ''),
                'is_all_zero' => (
                    bccomp($openingQty, '0.0000', 4) === 0
                    && bccomp($inQty, '0.0000', 4) === 0
                    && bccomp($outQty, '0.0000', 4) === 0
                    && bccomp($adjQty, '0.0000', 4) === 0
                    && bccomp($closingQty, '0.0000', 4) === 0
                ),
            ];
        }

        return $result;
    }

    /**
     * Bangun peta lookup SKU & Barcode agar pencocokan PLU aman dan deterministik.
     *
     * @return array{exact_sku: array<string, Product>, stripped_sku: array<string, Product|false>, exact_barcode: array<string, Product|false>}
     */
    public function buildProductLookups(): array
    {
        $exactSku = [];
        $strippedSku = [];
        $exactBarcode = [];

        /** @var LazyCollection<int, Product> $productsCursor */
        $productsCursor = Product::query()
            ->select(['id', 'sku', 'barcode', 'name', 'unit_price', 'category_id'])
            ->orderBy('id', 'asc')
            ->cursor();

        $productsCursor->each(function (Product $product) use (&$exactSku, &$strippedSku, &$exactBarcode): void {
                $skuKey = strtoupper(trim((string) $product->sku));
                if ($skuKey !== '') {
                    $exactSku[$skuKey] = $product;
                    if (ctype_digit($skuKey)) {
                        $trimmedZero = ltrim($skuKey, '0') ?: '0';
                        $strippedSku[$trimmedZero] = array_key_exists($trimmedZero, $strippedSku)
                            ? false
                            : $product;
                    }
                }

                $barcodeKey = strtoupper(trim((string) ($product->barcode ?? '')));
                if ($barcodeKey !== '') {
                    $exactBarcode[$barcodeKey] = array_key_exists($barcodeKey, $exactBarcode)
                        ? false
                        : $product;
                }
            });

        return [
            'exact_sku' => $exactSku,
            'stripped_sku' => $strippedSku,
            'exact_barcode' => $exactBarcode,
        ];
    }

    public function matchProductByPlu(string $plu, array $lookups): ?Product
    {
        $key = strtoupper(trim($plu));
        if ($key === '') {
            return null;
        }

        if (isset($lookups['exact_sku'][$key])) {
            return $lookups['exact_sku'][$key];
        }

        if (ctype_digit($key)) {
            $stripped = ltrim($key, '0') ?: '0';
            $candidate = $lookups['stripped_sku'][$stripped] ?? null;
            if ($candidate instanceof Product) {
                return $candidate;
            }
        }

        $barcodeCandidate = $lookups['exact_barcode'][$key] ?? null;

        return $barcodeCandidate instanceof Product ? $barcodeCandidate : null;
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @param  array<int, array<string, mixed>>  $sysAggregates
     * @param  array<string, mixed>  $productLookups
     */
    private function persistReconciliation(
        InventoryPeriod $period,
        array $parsed,
        array $sysAggregates,
        array $productLookups,
        string $originalFilename,
        bool $pdfPeriodMatches,
        int $userId,
        ?string $notes
    ): InventoryPeriodReconciliation {
        return DB::transaction(function () use (
            $period,
            $parsed,
            $sysAggregates,
            $productLookups,
            $originalFilename,
            $pdfPeriodMatches,
            $userId,
            $notes
        ): InventoryPeriodReconciliation {
            $now = Carbon::now();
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
            $sysGrandQty = ['opening' => '0.0000', 'in' => '0.0000', 'out' => '0.0000', 'adj' => '0.0000', 'closing' => '0.0000'];
            $sysGrandRp = ['opening' => '0.00', 'in' => '0.00', 'out' => '0.00', 'adj' => '0.00', 'closing' => '0.00'];
            $zeroPdfRowsCount = 0;

            foreach ($parsed['items'] as $pdfRow) {
                $this->accumulateTotals($pdfGrandQty, $pdfGrandRp, $pdfRow);
                if ($pdfRow['is_all_zero']) {
                    $zeroPdfRowsCount++;
                }

                $product = $this->matchProductByPlu($pdfRow['plu'], $productLookups);
                $pid = $product?->id;
                $sysRow = $pid !== null ? ($sysAggregates[$pid] ?? null) : null;
                if ($pid !== null) {
                    $matchedProductIds[$pid] = true;
                }

                // Lewati item yang 0.00 di PDF sekaligus tidak punya aktivitas di StockEdp (hindari bloat ~1500 baris 0 vs 0)
                if ($pdfRow['is_all_zero'] && ($sysRow === null || $sysRow['is_all_zero'])) {
                    continue;
                }

                if ($sysRow !== null) {
                    $this->accumulateTotals($sysGrandQty, $sysGrandRp, $sysRow);
                }

                $built = $this->buildComparisonRow($pdfRow, $sysRow, $product);
                $counts[strtolower($built['match_status'])]++;
                $itemRows[] = $built;
            }

            foreach ($sysAggregates as $pid => $sysRow) {
                if (isset($matchedProductIds[$pid])) {
                    continue;
                }
                if ($sysRow['is_all_zero']) {
                    continue;
                }

                $this->accumulateTotals($sysGrandQty, $sysGrandRp, $sysRow);
                $built = $this->buildComparisonRow(null, $sysRow, null);
                $counts['only_in_stockedp']++;
                $itemRows[] = $built;
            }

            $hasDiscrepancy = ($counts['qty_diff'] + $counts['price_diff_only'] + $counts['only_in_pdf'] + $counts['only_in_stockedp']) > 0;

            // Tandai run sebelumnya tetap historis (tidak perlu stale kecuali periode dibuka, namun status konsisten tersimpan)
            $reconciliation = InventoryPeriodReconciliation::create([
                'inventory_period_id' => $period->id,
                'uploaded_by' => $userId,
                'uploaded_at' => $now,
                'source_filename' => mb_substr($originalFilename, 0, 255),
                'pdf_branch_label' => $parsed['branch_label'],
                'pdf_period_label' => $parsed['period_label'],
                'pdf_period_matches' => $pdfPeriodMatches,
                'status' => $hasDiscrepancy ? 'DISCREPANCY' : 'MATCHED',
                'is_stale' => false,
                'summary_json' => [
                    'pdf_total_items' => count($parsed['items']),
                    'pdf_zero_items_skipped' => $zeroPdfRowsCount,
                    'compared_active_items' => count($itemRows),
                    'grand_totals_verified' => $parsed['grand_totals_verified'],
                    'counts' => $counts,
                    'pdf_totals' => [
                        'qty' => $pdfGrandQty,
                        'rp' => $pdfGrandRp,
                    ],
                    'stockedp_totals' => [
                        'qty' => $sysGrandQty,
                        'rp' => $sysGrandRp,
                    ],
                    'diff_closing_qty' => bcsub($sysGrandQty['closing'], $pdfGrandQty['closing'], 4),
                    'diff_closing_rp' => bcsub($sysGrandRp['closing'], $pdfGrandRp['closing'], 2),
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
                module: 'month_end',
                action: 'reconcile_br_pdf',
                description: "Rekonsiliasi PDF BR Cabang ({$originalFilename}) untuk periode {$period->period_key}: "
                    ."{$counts['qty_diff']} selisih Qty, {$counts['price_diff_only']} beda harga, "
                    ."{$counts['only_in_pdf']} hanya di PDF, {$counts['only_in_stockedp']} hanya di StockEdp",
                subject: $reconciliation,
                properties: [
                    'period_key' => $period->period_key,
                    'filename' => $originalFilename,
                    'counts' => $counts,
                    'status' => $reconciliation->status,
                ],
                userId: $userId
            );

            return $reconciliation->load(['uploadedByUser:id,name,username', 'period:id,period_key,year,month,status']);
        });
    }

    /**
     * @param  array<string, string>  $qtyAcc
     * @param  array<string, string>  $rpAcc
     * @param  array<string, mixed>  $row
     */
    public function accumulateTotals(array &$qtyAcc, array &$rpAcc, array $row): void
    {
        $qtyAcc['opening'] = bcadd($qtyAcc['opening'], (string) $row['opening_qty'], 4);
        $qtyAcc['in'] = bcadd($qtyAcc['in'], (string) $row['in_qty'], 4);
        $qtyAcc['out'] = bcadd($qtyAcc['out'], (string) $row['out_qty'], 4);
        $qtyAcc['adj'] = bcadd($qtyAcc['adj'], (string) $row['adjustment_qty'], 4);
        $qtyAcc['closing'] = bcadd($qtyAcc['closing'], (string) $row['closing_qty'], 4);

        $rpAcc['opening'] = bcadd($rpAcc['opening'], (string) $row['opening_rp'], 2);
        $rpAcc['in'] = bcadd($rpAcc['in'], (string) $row['in_rp'], 2);
        $rpAcc['out'] = bcadd($rpAcc['out'], (string) $row['out_rp'], 2);
        $rpAcc['adj'] = bcadd($rpAcc['adj'], (string) $row['adjustment_rp'], 2);
        $rpAcc['closing'] = bcadd($rpAcc['closing'], (string) $row['closing_rp'], 2);
    }

    /**
     * @param  array<string, mixed>|null  $pdfRow
     * @param  array<string, mixed>|null  $sysRow
     * @return array<string, mixed>
     */
    public function buildComparisonRow(?array $pdfRow, ?array $sysRow, ?Product $matchedProduct): array
    {
        $pOpen = $pdfRow['opening_qty'] ?? '0.0000';
        $pIn = $pdfRow['in_qty'] ?? '0.0000';
        $pOut = $pdfRow['out_qty'] ?? '0.0000';
        $pAdj = $pdfRow['adjustment_qty'] ?? '0.0000';
        $pClose = $pdfRow['closing_qty'] ?? '0.0000';
        $pCloseRp = $pdfRow['closing_rp'] ?? '0.00';

        $sOpen = $sysRow['opening_qty'] ?? '0.0000';
        $sIn = $sysRow['in_qty'] ?? '0.0000';
        $sOut = $sysRow['out_qty'] ?? '0.0000';
        $sAdj = $sysRow['adjustment_qty'] ?? '0.0000';
        $sClose = $sysRow['closing_qty'] ?? '0.0000';
        $sCloseRp = $sysRow['closing_rp'] ?? '0.00';

        $diffOpen = bcsub($sOpen, $pOpen, 4);
        $diffIn = bcsub($sIn, $pIn, 4);
        $diffOut = bcsub($sOut, $pOut, 4);
        $diffAdj = bcsub($sAdj, $pAdj, 4);
        $diffClose = bcsub($sClose, $pClose, 4);
        $diffCloseRp = bcsub($sCloseRp, $pCloseRp, 2);

        $matchStatus = $this->classifyRowStatus(
            hasPdf: $pdfRow !== null,
            hasSys: $sysRow !== null,
            qtyDiffs: [$diffOpen, $diffIn, $diffOut, $diffAdj, $diffClose],
            diffCloseRp: $diffCloseRp
        );

        $product = $matchedProduct ?? ($sysRow ? null : null);

        return [
            'product_id' => $sysRow['product_id'] ?? $product?->id,
            'sku' => $sysRow['sku'] ?? $product?->sku,
            'plu' => $pdfRow['plu'] ?? $sysRow['sku'],
            'item_name' => mb_substr((string) ($sysRow['name'] ?? $pdfRow['name'] ?? '-'), 0, 255),
            'product_exists_in_master' => ($sysRow !== null || $product !== null),
            'match_status' => $matchStatus->value,
            'pdf_opening_qty' => $pOpen,
            'pdf_in_ho_qty' => $pdfRow['in_ho_qty'] ?? '0.0000',
            'pdf_in_supplier_qty' => $pdfRow['in_supplier_qty'] ?? '0.0000',
            'pdf_in_mutation_qty' => $pdfRow['in_mutation_qty'] ?? '0.0000',
            'pdf_in_qty' => $pIn,
            'pdf_out_user_qty' => $pdfRow['out_user_qty'] ?? '0.0000',
            'pdf_out_mutation_qty' => $pdfRow['out_mutation_qty'] ?? '0.0000',
            'pdf_out_return_qty' => $pdfRow['out_return_qty'] ?? '0.0000',
            'pdf_out_qty' => $pOut,
            'pdf_adjustment_qty' => $pAdj,
            'pdf_closing_qty' => $pClose,
            'pdf_opening_rp' => $pdfRow['opening_rp'] ?? '0.00',
            'pdf_in_rp' => $pdfRow['in_rp'] ?? '0.00',
            'pdf_out_rp' => $pdfRow['out_rp'] ?? '0.00',
            'pdf_adjustment_rp' => $pdfRow['adjustment_rp'] ?? '0.00',
            'pdf_closing_rp' => $pCloseRp,
            'pdf_unit_price' => $pdfRow['unit_price'] ?? '0.00',
            'sys_opening_qty' => $sOpen,
            'sys_in_qty' => $sIn,
            'sys_out_qty' => $sOut,
            'sys_adjustment_qty' => $sAdj,
            'sys_closing_qty' => $sClose,
            'sys_unit_price' => $sysRow['unit_price'] ?? number_format((float) ($product?->unit_price ?? 0), 2, '.', ''),
            'sys_opening_rp' => $sysRow['opening_rp'] ?? '0.00',
            'sys_in_rp' => $sysRow['in_rp'] ?? '0.00',
            'sys_out_rp' => $sysRow['out_rp'] ?? '0.00',
            'sys_adjustment_rp' => $sysRow['adjustment_rp'] ?? '0.00',
            'sys_closing_rp' => $sCloseRp,
            'diff_opening_qty' => $diffOpen,
            'diff_in_qty' => $diffIn,
            'diff_out_qty' => $diffOut,
            'diff_adjustment_qty' => $diffAdj,
            'diff_closing_qty' => $diffClose,
            'diff_closing_rp' => $diffCloseRp,
        ];
    }

    /**
     * @param  array<int, string>  $qtyDiffs
     */
    private function classifyRowStatus(
        bool $hasPdf,
        bool $hasSys,
        array $qtyDiffs,
        string $diffCloseRp
    ): ReconciliationMatchStatus {
        if ($hasPdf && ! $hasSys) {
            return ReconciliationMatchStatus::ONLY_IN_PDF;
        }
        if (! $hasPdf && $hasSys) {
            return ReconciliationMatchStatus::ONLY_IN_STOCKEDP;
        }

        foreach ($qtyDiffs as $diff) {
            if (abs((float) $diff) > 0.0001) {
                return ReconciliationMatchStatus::QTY_DIFF;
            }
        }

        if (abs((float) $diffCloseRp) > 1.00) {
            return ReconciliationMatchStatus::PRICE_DIFF_ONLY;
        }

        return ReconciliationMatchStatus::MATCH;
    }

    public function classifyMovementBucket(string|MovementType|null $movementType): ?string
    {
        $type = $movementType instanceof MovementType
            ? $movementType
            : MovementType::tryFrom((string) $movementType);

        return match ($type) {
            MovementType::RECEIPT,
            MovementType::RECEIPT_GA,
            MovementType::REPLACEMENT_PULL,
            MovementType::RETURN_TO_WAREHOUSE => 'ext_in',

            MovementType::ISSUE,
            MovementType::STORE_ALLOCATION,
            MovementType::RMA_DISPATCH,
            MovementType::REVERSAL => 'ext_out',

            MovementType::TRANSFER_IN => 'transfer_in',
            MovementType::TRANSFER_OUT => 'transfer_out',

            MovementType::ADJUSTMENT_IN,
            MovementType::OPNAME_IN => 'adj_in',

            MovementType::ADJUSTMENT_OUT,
            MovementType::OPNAME_OUT => 'adj_out',

            null => null,
        };
    }

    /**
     * @param  array<int, string>  $pluOrSkuKeys
     * @return array<int, array<string, mixed>>
     */
    private function loadPdfItemHistoryAcrossPeriods(
        string $targetPeriodKey,
        ?int $productId,
        array $pluOrSkuKeys
    ): array {
        if ($productId === null && empty($pluOrSkuKeys)) {
            return [];
        }

        $latestPerPeriod = InventoryPeriodReconciliation::query()
            ->join('inventory_periods', 'inventory_periods.id', '=', 'inventory_period_reconciliations.inventory_period_id')
            ->where('inventory_periods.period_key', '<=', $targetPeriodKey)
            ->where('inventory_period_reconciliations.is_stale', false)
            ->select([
                'inventory_period_reconciliations.id',
                'inventory_period_reconciliations.inventory_period_id',
                'inventory_periods.period_key',
                'inventory_periods.status as period_status',
            ])
            ->orderByDesc('inventory_period_reconciliations.id')
            ->get()
            ->unique('inventory_period_id');

        if ($latestPerPeriod->isEmpty()) {
            return [];
        }

        $recIds = $latestPerPeriod->pluck('id')->all();
        $recMeta = $latestPerPeriod->keyBy('id');

        $items = InventoryPeriodReconciliationItem::query()
            ->whereIn('reconciliation_id', $recIds)
            ->where(function ($q) use ($productId, $pluOrSkuKeys) {
                if ($productId !== null) {
                    $q->where('product_id', $productId);
                }
                if (! empty($pluOrSkuKeys)) {
                    $q->orWhereIn('plu', $pluOrSkuKeys)->orWhereIn('sku', $pluOrSkuKeys);
                }
            })
            ->get();

        $byPeriod = [];
        foreach ($items as $entry) {
            $meta = $recMeta->get($entry->reconciliation_id);
            if (! $meta) {
                continue;
            }
            $periodId = (int) $meta->inventory_period_id;
            $byPeriod[$periodId] = [
                'period_key' => $meta->period_key,
                'period_status' => $meta->period_status,
                'reconciliation_id' => $entry->reconciliation_id,
                'match_status' => $entry->match_status instanceof ReconciliationMatchStatus
                    ? $entry->match_status->value
                    : (string) $entry->match_status,
                'pdf_opening_qty' => (string) $entry->pdf_opening_qty,
                'pdf_in_qty' => (string) $entry->pdf_in_qty,
                'pdf_out_qty' => (string) $entry->pdf_out_qty,
                'pdf_adjustment_qty' => (string) $entry->pdf_adjustment_qty,
                'pdf_closing_qty' => (string) $entry->pdf_closing_qty,
                'diff_opening_qty' => (string) $entry->diff_opening_qty,
                'diff_closing_qty' => (string) $entry->diff_closing_qty,
            ];
        }

        return $byPeriod;
    }

    /**
     * @param  array<int, array<string, mixed>>  $activeBreakdown
     * @param  array<int, array<string, mixed>>  $pdfHistoryByPeriodId
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: array<int, string>}
     */
    private function buildProductTimelineAndDiagnostics(
        Product $product,
        string $targetPeriodKey,
        ?InventoryPeriod $targetPeriod,
        array $activeBreakdown,
        array $pdfHistoryByPeriodId
    ): array {
        /** @var EloquentCollection<int, InventoryPeriod> $periods */
        $periods = InventoryPeriod::query()
            ->where('period_key', '<=', $targetPeriodKey)
            ->orderBy('period_key', 'asc')
            ->get(['id', 'period_key', 'start_date', 'end_date', 'status', 'closed_at']);

        $snapshotAggByPeriod = InventoryPeriodSnapshot::query()
            ->where('product_id', $product->id)
            ->whereIn('inventory_period_id', $periods->pluck('id')->all())
            ->select([
                'inventory_period_id',
                'condition',
                DB::raw('SUM(opening_balance) as opening_qty'),
                DB::raw('SUM(total_in) as total_in'),
                DB::raw('SUM(total_out) as total_out'),
                DB::raw('SUM(total_adjustment) as adj_qty'),
                DB::raw('SUM(closing_balance) as closing_qty'),
            ])
            ->groupBy('inventory_period_id', 'condition')
            ->get();

        $snapMap = [];
        foreach ($snapshotAggByPeriod as $row) {
            $cond = $row->condition instanceof StockCondition ? $row->condition->value : (string) $row->condition;
            $snapMap[(int) $row->inventory_period_id][$cond] = $row;
        }

        // shortcut: loads product movements for timeline + caps detail table at latest 100 entries; paginate if history grows large
        /** @var EloquentCollection<int, StockMovement> $movements */
        $movements = StockMovement::query()
            ->where('product_id', $product->id)
            ->with('location:id,code,name')
            ->orderBy('occurred_at', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        [$ledgerByMonth, $backdatedCount] = $this->aggregateProductLedgerByMonth($movements);
        [$timeline, $continuityMismatchPeriods] = $this->buildMonthlyTimelineRows(
            periods: $periods,
            snapMap: $snapMap,
            ledgerByMonth: $ledgerByMonth,
            pdfHistoryByPeriodId: $pdfHistoryByPeriodId
        );
        $recentMovements = $this->formatRecentMovementsForTrace(
            movements: $movements,
            targetClosedAt: $targetPeriod ? $this->parseCarbon($targetPeriod->closed_at) : null
        );
        $diagnostics = $this->buildTraceDiagnostics(
            activeBreakdown: $activeBreakdown,
            continuityMismatchPeriods: $continuityMismatchPeriods,
            backdatedCount: $backdatedCount
        );

        return [$timeline, $recentMovements, $diagnostics];
    }

    /**
     * @param  EloquentCollection<int, StockMovement>  $movements
     * @return array{0: array<string, array<string, mixed>>, 1: int}
     */
    private function aggregateProductLedgerByMonth(EloquentCollection $movements): array
    {
        $ledgerByMonth = [];
        $backdatedCount = 0;

        foreach ($movements as $mov) {
            $occCarbon = $this->parseCarbon($mov->occurred_at);
            $creCarbon = $this->parseCarbon($mov->created_at);
            $occMonth = $occCarbon?->format('Y-m') ?? 'unknown';
            $creMonth = $creCarbon?->format('Y-m') ?? $occMonth;
            $cond = $mov->condition instanceof StockCondition ? $mov->condition->value : (string) $mov->condition;
            $bucket = $this->classifyMovementBucket($mov->movement_type);
            $qty = number_format((float) $mov->quantity, 4, '.', '');

            if (! isset($ledgerByMonth[$occMonth])) {
                $ledgerByMonth[$occMonth] = [
                    'ext_in' => '0.0000',
                    'ext_out' => '0.0000',
                    'adj_net' => '0.0000',
                    'backdated_count' => 0,
                ];
            }

            if ($cond === StockCondition::GOOD->value) {
                match ($bucket) {
                    'ext_in' => $ledgerByMonth[$occMonth]['ext_in'] = bcadd($ledgerByMonth[$occMonth]['ext_in'], $qty, 4),
                    'ext_out' => $ledgerByMonth[$occMonth]['ext_out'] = bcadd($ledgerByMonth[$occMonth]['ext_out'], $qty, 4),
                    'adj_in' => $ledgerByMonth[$occMonth]['adj_net'] = bcadd($ledgerByMonth[$occMonth]['adj_net'], $qty, 4),
                    'adj_out' => $ledgerByMonth[$occMonth]['adj_net'] = bcsub($ledgerByMonth[$occMonth]['adj_net'], $qty, 4),
                    default => null,
                };
            }

            if ($occMonth !== $creMonth) {
                $ledgerByMonth[$occMonth]['backdated_count']++;
                $backdatedCount++;
            }
        }

        return [$ledgerByMonth, $backdatedCount];
    }

    /**
     * @param  EloquentCollection<int, InventoryPeriod>  $periods
     * @param  array<int, array<string, object>>  $snapMap
     * @param  array<string, array<string, mixed>>  $ledgerByMonth
     * @param  array<int, array<string, mixed>>  $pdfHistoryByPeriodId
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>}
     */
    private function buildMonthlyTimelineRows(
        EloquentCollection $periods,
        array $snapMap,
        array $ledgerByMonth,
        array $pdfHistoryByPeriodId
    ): array {
        $timeline = [];
        $prevClosing = null;
        $prevPeriodKey = null;
        $continuityMismatchPeriods = [];

        foreach ($periods as $period) {
            $pid = (int) $period->id;
            $good = $snapMap[$pid][StockCondition::GOOD->value] ?? null;
            $def = $snapMap[$pid][StockCondition::DEFECTIVE->value] ?? null;
            $ledger = $ledgerByMonth[$period->period_key] ?? null;

            $sysOpen = $good ? number_format((float) $good->opening_qty, 4, '.', '') : '0.0000';
            $sysClose = $good ? number_format((float) $good->closing_qty, 4, '.', '') : '0.0000';
            $sysAdj = $good ? number_format((float) $good->adj_qty, 4, '.', '') : '0.0000';
            $defClose = $def ? number_format((float) $def->closing_qty, 4, '.', '') : '0.0000';

            $continuityGap = null;
            if ($prevClosing !== null && $prevPeriodKey !== null) {
                $expectedPrevKey = Carbon::createFromFormat('!Y-m', $period->period_key)->subMonthNoOverflow()->format('Y-m');
                if ($prevPeriodKey === $expectedPrevKey) {
                    $continuityGap = bcsub($sysOpen, $prevClosing, 4);
                    if (abs((float) $continuityGap) > 0.0001) {
                        $continuityMismatchPeriods[] = $period->period_key;
                    }
                }
            }

            $statusStr = is_string($period->status) ? $period->status : $period->status->value;
            $timeline[] = [
                'period_id' => $pid,
                'period_key' => $period->period_key,
                'period_status' => $statusStr,
                'sys_good_opening_qty' => $sysOpen,
                'sys_good_closing_qty' => $sysClose,
                'sys_good_adjustment_qty' => $sysAdj,
                'sys_defective_closing_qty' => $defClose,
                'ledger_ext_in_qty' => $ledger['ext_in'] ?? '0.0000',
                'ledger_ext_out_qty' => $ledger['ext_out'] ?? '0.0000',
                'ledger_adj_qty' => $ledger['adj_net'] ?? '0.0000',
                'backdated_count' => $ledger['backdated_count'] ?? 0,
                'continuity_gap_qty' => $continuityGap,
                'pdf_reconcil' => $pdfHistoryByPeriodId[$pid] ?? null,
            ];

            if ($statusStr === 'CLOSED') {
                $prevClosing = $sysClose;
                $prevPeriodKey = $period->period_key;
            } else {
                $prevClosing = null;
                $prevPeriodKey = null;
            }
        }

        return [$timeline, $continuityMismatchPeriods];
    }

    /**
     * @param  EloquentCollection<int, StockMovement>  $movements
     * @return array<int, array<string, mixed>>
     */
    private function formatRecentMovementsForTrace(EloquentCollection $movements, ?Carbon $targetClosedAt): array
    {
        /** @var EloquentCollection<int, StockMovement> $latestMovements */
        $latestMovements = $movements->reverse()->take(100)->values();

        return $latestMovements
            ->map(function (StockMovement $m) use ($targetClosedAt): array {
                $occCarbon = $this->parseCarbon($m->occurred_at);
                $creCarbon = $this->parseCarbon($m->created_at);
                $occMonth = $occCarbon?->format('Y-m') ?? '';
                $creMonth = $creCarbon?->format('Y-m') ?? '';

                return [
                    'id' => $m->id,
                    'occurred_at' => $occCarbon?->toIso8601String(),
                    'created_at' => $creCarbon?->toIso8601String(),
                    'is_backdated' => $occMonth !== '' && $creMonth !== '' && $occMonth !== $creMonth,
                    'is_after_period_close' => $targetClosedAt !== null && $creCarbon !== null && $creCarbon->gt($targetClosedAt),
                    'location_code' => $m->location?->code ?? '-',
                    'location_name' => $m->location?->name ?? '-',
                    'condition' => $m->condition instanceof StockCondition ? $m->condition->value : (string) $m->condition,
                    'movement_type' => $m->movement_type instanceof MovementType ? $m->movement_type->value : (string) $m->movement_type,
                    'quantity' => number_format((float) $m->quantity, 4, '.', ''),
                    'quantity_before' => number_format((float) $m->quantity_before, 4, '.', ''),
                    'quantity_after' => number_format((float) $m->quantity_after, 4, '.', ''),
                    'reference_number' => $m->reference_number,
                ];
            })
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $activeBreakdown
     * @param  array<int, string>  $continuityMismatchPeriods
     * @return array<int, string>
     */
    private function buildTraceDiagnostics(
        array $activeBreakdown,
        array $continuityMismatchPeriods,
        int $backdatedCount
    ): array {
        $diagnostics = [];
        $defectiveRows = array_filter(
            $activeBreakdown,
            fn (array $r): bool => $r['condition'] === StockCondition::DEFECTIVE->value && (float) $r['closing_qty'] != 0.0
        );
        if (! empty($defectiveRows)) {
            $diagnostics[] = 'Terdapat saldo kondisi DEFECTIVE pada snapshot periode ini yang dikecualikan dari total GOOD BR Cabang.';
        }

        $goodLocCount = count(array_filter(
            $activeBreakdown,
            fn (array $r): bool => $r['condition'] === StockCondition::GOOD->value
        ));
        if ($goodLocCount > 1) {
            $diagnostics[] = "Stok GOOD tersebar di {$goodLocCount} lokasi berbeda dan dijumlahkan sebagai total cabang.";
        }
        if (! empty($continuityMismatchPeriods)) {
            $diagnostics[] = 'Saldo awal snapshot tidak sambung dengan saldo akhir bulan sebelumnya pada periode: '.implode(', ', $continuityMismatchPeriods).'.';
        }
        if ($backdatedCount > 0) {
            $diagnostics[] = "Ditemukan {$backdatedCount} transaksi dengan bulan dokumen (occurred_at) berbeda dari bulan input sistem (created_at), yang dapat membedakan angka Kartu Stok vs Tutup Buku.";
        }

        return $diagnostics;
    }

    private function parseCarbon(mixed $value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }
        if (is_string($value) && trim($value) !== '') {
            return Carbon::parse($value);
        }

        return null;
    }
}
