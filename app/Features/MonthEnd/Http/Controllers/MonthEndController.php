<?php

namespace App\Features\MonthEnd\Http\Controllers;

use App\Features\Auth\Enums\PermissionCode;
use App\Features\Inventory\Enums\MovementType;
use App\Features\Inventory\Models\StockMovement;
use App\Features\MonthEnd\Actions\CloseInventoryPeriodAction;
use App\Features\MonthEnd\Actions\ReopenInventoryPeriodAction;
use App\Features\MonthEnd\Enums\PeriodStatus;
use App\Features\MonthEnd\Http\Requests\ClosePeriodRequest;
use App\Features\MonthEnd\Http\Requests\ReopenPeriodRequest;
use App\Features\MonthEnd\Models\InventoryPeriod;
use App\Features\MonthEnd\Models\InventoryPeriodSnapshot;
use App\Features\Reporting\Exports\CsvStreamWriter;
use App\Features\Reporting\Exports\XlsxStreamWriter;
use App\Http\Controllers\Controller;
use App\Shared\Http\Responses\ApiResponse;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonthEndController extends Controller
{
    use AuthorizesRequests;
    /**
     * Tampilkan daftar periode tutup buku.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize(PermissionCode::MONTH_END_VIEW->value);

        $allowedLocationIds = $this->allowedLocationIds($request);
        $snapshotScope = function ($q) use ($allowedLocationIds) {
            if ($allowedLocationIds !== null) {
                $q->whereIn('location_id', $allowedLocationIds);
            }
        };

        $periods = InventoryPeriod::query()
            ->with([
                'closedByUser:id,name,username',
                'reopenedByUser:id,name,username',
                'latestReconciliation' => fn ($q) => $q->select([
                    'inventory_period_reconciliations.id',
                    'inventory_period_reconciliations.inventory_period_id',
                    'inventory_period_reconciliations.status',
                    'inventory_period_reconciliations.is_stale',
                    'inventory_period_reconciliations.uploaded_at',
                    'inventory_period_reconciliations.source_filename',
                    'inventory_period_reconciliations.summary_json',
                ]),
            ])
            ->withCount(['snapshots' => $snapshotScope])
            ->withSum(['snapshots as total_valuation' => $snapshotScope], 'total_value')
            ->withSum(['snapshots as total_closing_qty' => $snapshotScope], 'closing_balance')
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->get()
            ->map(function (InventoryPeriod $period) {
                return [
                    'id' => $period->id,
                    'period_key' => $period->period_key,
                    'year' => $period->year,
                    'month' => $period->month,
                    'month_name' => $period->month_name,
                    'start_date' => $period->start_date?->toDateString(),
                    'end_date' => $period->end_date?->toDateString(),
                    'status' => $period->status instanceof PeriodStatus ? $period->status->value : (string) $period->status,
                    'status_label' => $period->status instanceof PeriodStatus ? $period->status->label() : ($period->status === 'CLOSED' ? 'Ditutup (Closed)' : 'Terbuka (Open)'),
                    'closed_at' => $period->closed_at?->toIso8601String(),
                    'closed_by' => $period->closedByUser ? [
                        'id' => $period->closedByUser->id,
                        'name' => $period->closedByUser->name,
                        'username' => $period->closedByUser->username,
                    ] : null,
                    'reopened_at' => $period->reopened_at?->toIso8601String(),
                    'reopened_by' => $period->reopenedByUser ? [
                        'id' => $period->reopenedByUser->id,
                        'name' => $period->reopenedByUser->name,
                        'username' => $period->reopenedByUser->username,
                    ] : null,
                    'reopen_reason' => $period->reopen_reason,
                    'notes' => $period->notes,
                    'snapshots_count' => (int) $period->snapshots_count,
                    'total_valuation' => (float) ($period->total_valuation ?? 0),
                    'total_closing_qty' => (float) ($period->total_closing_qty ?? 0),
                    'latest_reconciliation' => $period->latestReconciliation ? [
                        'id' => $period->latestReconciliation->id,
                        'status' => $period->latestReconciliation->status,
                        'is_stale' => (bool) $period->latestReconciliation->is_stale,
                        'uploaded_at' => $period->latestReconciliation->uploaded_at?->toIso8601String(),
                        'source_filename' => $period->latestReconciliation->source_filename,
                        'counts' => $period->latestReconciliation->summary_json['counts'] ?? null,
                    ] : null,
                ];
            });

        return ApiResponse::success($periods);
    }

    /**
     * Ringkasan status periode & cek pre-closing warning.
     */
    public function summary(Request $request, CloseInventoryPeriodAction $action): JsonResponse
    {
        $this->authorize(PermissionCode::MONTH_END_VIEW->value);

        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2020', 'max:2099'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        $now = Carbon::now();
        $targetYear = (int) ($validated['year'] ?? $now->year);
        $targetMonth = (int) ($validated['month'] ?? $now->month);

        $startDate = Carbon::createFromDate($targetYear, $targetMonth, 1)->startOfMonth()->toDateString();
        $endDate = Carbon::createFromDate($targetYear, $targetMonth, 1)->endOfMonth()->toDateString();
        $periodKey = sprintf('%04d-%02d', $targetYear, $targetMonth);

        /** @var InventoryPeriod|null $period */
        $period = InventoryPeriod::query()->where('period_key', $periodKey)->first();
        $pendingDocs = $action->checkPendingDocuments($startDate, $endDate, $this->allowedLocationIds($request));

        $isClosed = $period instanceof InventoryPeriod && $period->isClosed();
        $status = $period instanceof InventoryPeriod && $period->status instanceof PeriodStatus
            ? $period->status->value
            : ($period?->status ?? 'OPEN');

        return ApiResponse::success([
            'target_period' => [
                'period_key' => $periodKey,
                'year' => $targetYear,
                'month' => $targetMonth,
                'month_name' => Carbon::createFromDate($targetYear, $targetMonth, 1)->locale('id')->translatedFormat('F Y'),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'is_closed' => $isClosed,
                'status' => $status,
            ],
            'pending_documents' => $pendingDocs,
            'pending_count' => count($pendingDocs),
        ]);
    }

    /**
     * Peringatan H-3 periode aktif yang mendekati batas waktu tutup buku bulanan.
     */
    public function approachingAlert(\App\Features\MonthEnd\Services\PeriodLockService $periodLockService): JsonResponse
    {
        $this->authorize(PermissionCode::MONTH_END_VIEW->value);

        $alert = $periodLockService->getApproachingClosingAlert(3);

        return ApiResponse::success(
            data: $alert,
            message: $alert ? 'Terdapat peringatan batas waktu periode aktif.' : 'Tidak ada periode yang mendekati batas waktu penutupan.'
        );
    }

    /**
     * Dapatkan snapshot saldo per produk & lokasi untuk periode tertentu.
     */
    public function snapshots(Request $request, int $id): JsonResponse
    {
        $this->authorize(PermissionCode::MONTH_END_VIEW->value);

        $period = InventoryPeriod::with(['closedByUser:id,name', 'reopenedByUser:id,name'])->findOrFail($id);

        $allowedLocationIds = $this->allowedLocationIds($request);
        $this->ensureLocationAccess($allowedLocationIds, $request);

        $baseQuery = InventoryPeriodSnapshot::query()
            ->join('products', 'inventory_period_snapshots.product_id', '=', 'products.id');

        $this->applySnapshotFilters($baseQuery, $request, $period->id, $allowedLocationIds, includeCategoryAndSearch: true);

        // Daftar lokasi tersedia pada periode ini (terbatas sesuai hak akses user)
        $locationsQuery = InventoryPeriodSnapshot::query()
            ->where('inventory_period_snapshots.inventory_period_id', $period->id)
            ->join('locations', 'inventory_period_snapshots.location_id', '=', 'locations.id');
        if ($allowedLocationIds !== null) {
            $locationsQuery->whereIn('inventory_period_snapshots.location_id', $allowedLocationIds);
        }
        $locations = $locationsQuery
            ->select('locations.id', 'locations.code', 'locations.name', 'locations.type')
            ->distinct()
            ->orderBy('locations.name', 'asc')
            ->get();

        // Rekapitulasi per kategori produk untuk pill filter (diikuti filter lokasi & kondisi)
        $catQuery = InventoryPeriodSnapshot::query()
            ->join('products', 'inventory_period_snapshots.product_id', '=', 'products.id')
            ->leftJoin('categories', 'products.category_id', '=', 'categories.id');

        $this->applySnapshotFilters($catQuery, $request, $period->id, $allowedLocationIds, includeCategoryAndSearch: false);

        $categoryBreakdown = $catQuery
            ->selectRaw('
                products.category_id,
                COALESCE(categories.name, \'Tanpa Kategori\') as category_name,
                COUNT(DISTINCT inventory_period_snapshots.product_id) as total_products,
                COUNT(inventory_period_snapshots.id) as total_items,
                COALESCE(SUM(inventory_period_snapshots.closing_balance), 0) as total_closing_qty,
                COALESCE(SUM(inventory_period_snapshots.total_value), 0) as total_valuation
            ')
            ->groupBy('products.category_id', 'categories.name')
            ->orderBy('categories.name', 'asc')
            ->get()
            ->map(function ($row) {
                return [
                    'category_id' => $row->category_id !== null ? (int) $row->category_id : null,
                    'category_name' => $row->category_name,
                    'total_products' => (int) $row->total_products,
                    'total_items' => (int) $row->total_items,
                    'total_closing_qty' => (float) $row->total_closing_qty,
                    'total_valuation' => (float) $row->total_valuation,
                ];
            });

        // Total ringkasan sebelum pagination (sesuai seluruh filter aktif)
        $summary = (clone $baseQuery)->selectRaw('
            COUNT(*) as total_items,
            COALESCE(SUM(inventory_period_snapshots.closing_balance), 0) as total_closing_qty,
            COALESCE(SUM(inventory_period_snapshots.total_value), 0) as total_valuation,
            COALESCE(SUM(inventory_period_snapshots.opening_balance), 0) as total_opening_qty,
            COALESCE(SUM(inventory_period_snapshots.total_in), 0) as total_in_qty,
            COALESCE(SUM(inventory_period_snapshots.total_out), 0) as total_out_qty
        ')->first();

        $listQuery = (clone $baseQuery)
            ->select('inventory_period_snapshots.*')
            ->with([
                'product:id,sku,name,barcode,unit_price,unit_id,category_id',
                'product.unit:id,name,symbol',
                'product.category:id,name',
                'location:id,code,name,type',
            ])
            ->orderBy('products.name', 'asc')
            ->orderBy('inventory_period_snapshots.id', 'asc');

        $isForPrint = $request->boolean('for_print');
        if ($isForPrint) {
            // shortcut: full filtered payload in memory for print assumes <= ~5000 lines; use streaming PDF/XLSX if larger
            $allSnapshots = $listQuery->get();
            $items = $allSnapshots->all();
            $pagination = [
                'current_page' => 1,
                'per_page' => count($items),
                'total' => count($items),
                'last_page' => 1,
            ];
        } else {
            $perPage = max(1, min(100, (int) $request->input('per_page', 50)));
            $paginated = $listQuery->paginate($perPage);
            $items = $paginated->items();
            $pagination = [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
            ];
        }

        return ApiResponse::success([
            'period' => [
                'id' => $period->id,
                'period_key' => $period->period_key,
                'year' => $period->year,
                'month' => $period->month,
                'month_name' => $period->month_name,
                'start_date' => $period->start_date?->toDateString(),
                'end_date' => $period->end_date?->toDateString(),
                'status' => $period->status instanceof PeriodStatus ? $period->status->value : (string) $period->status,
                'closed_at' => $period->closed_at?->toIso8601String(),
                'closed_by' => $period->closedByUser?->name,
                'notes' => $period->notes,
            ],
            'summary' => [
                'total_items' => (int) ($summary->total_items ?? 0),
                'total_closing_qty' => (float) ($summary->total_closing_qty ?? 0),
                'total_valuation' => (float) ($summary->total_valuation ?? 0),
                'total_opening_qty' => (float) ($summary->total_opening_qty ?? 0),
                'total_in_qty' => (float) ($summary->total_in_qty ?? 0),
                'total_out_qty' => (float) ($summary->total_out_qty ?? 0),
            ],
            'category_breakdown' => $categoryBreakdown,
            'locations' => $locations,
            'snapshots' => $items,
            'pagination' => $pagination,
        ]);
    }

    /**
     * Ekspor snapshot periode tutup buku ke Excel (.xlsx) atau CSV sesuai filter aktif.
     */
    public function export(Request $request, int $id): StreamedResponse
    {
        $this->authorize(PermissionCode::MONTH_END_VIEW->value);

        $period = InventoryPeriod::query()->findOrFail($id);
        $allowedLocationIds = $this->allowedLocationIds($request);
        $this->ensureLocationAccess($allowedLocationIds, $request);

        $format = strtolower((string) $request->input('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';

        $query = InventoryPeriodSnapshot::query()
            ->join('products', 'inventory_period_snapshots.product_id', '=', 'products.id')
            ->leftJoin('categories', 'products.category_id', '=', 'categories.id')
            ->leftJoin('units', 'products.unit_id', '=', 'units.id')
            ->join('locations', 'inventory_period_snapshots.location_id', '=', 'locations.id');

        $this->applySnapshotFilters($query, $request, $period->id, $allowedLocationIds, includeCategoryAndSearch: true);

        $adjRows = [];
        if ($period->start_date && $period->end_date) {
            $adjQuery = StockMovement::query()
                ->whereBetween('occurred_at', [
                    $period->start_date->toDateString().' 00:00:00',
                    $period->end_date->toDateString().' 23:59:59',
                ])
                ->whereIn('movement_type', [
                    MovementType::ADJUSTMENT_IN->value,
                    MovementType::OPNAME_IN->value,
                    MovementType::ADJUSTMENT_OUT->value,
                    MovementType::OPNAME_OUT->value,
                ]);

            if ($allowedLocationIds !== null) {
                $adjQuery->whereIn('location_id', $allowedLocationIds);
            }
            if ($request->filled('location_id')) {
                $adjQuery->where('location_id', $request->input('location_id'));
            }

            $adjRows = $adjQuery
                ->select([
                    'product_id',
                    'location_id',
                    'condition',
                    DB::raw("SUM(CASE WHEN movement_type IN ('ADJUSTMENT_IN', 'OPNAME_IN') THEN quantity ELSE 0 END) as adj_in"),
                    DB::raw("SUM(CASE WHEN movement_type IN ('ADJUSTMENT_OUT', 'OPNAME_OUT') THEN quantity ELSE 0 END) as adj_out"),
                ])
                ->groupBy('product_id', 'location_id', 'condition')
                ->toBase()
                ->get();
        }

        $adjMap = [];
        foreach ($adjRows as $adjRow) {
            $key = "{$adjRow->product_id}_{$adjRow->location_id}_{$adjRow->condition}";
            $adjMap[$key] = [
                'in' => number_format((float) $adjRow->adj_in, 4, '.', ''),
                'out' => number_format((float) $adjRow->adj_out, 4, '.', ''),
            ];
        }

        $cursor = $query
            ->select([
                'inventory_period_snapshots.product_id',
                'inventory_period_snapshots.location_id',
                'products.sku',
                'products.name as product_name',
                'products.barcode',
                DB::raw("COALESCE(categories.name, 'Tanpa Kategori') as category_name"),
                DB::raw("COALESCE(NULLIF(units.symbol, ''), units.name, '') as unit_label"),
                'locations.code as location_code',
                'locations.name as location_name',
                'inventory_period_snapshots.condition',
                'inventory_period_snapshots.opening_balance',
                'inventory_period_snapshots.total_in',
                'inventory_period_snapshots.total_out',
                'inventory_period_snapshots.total_adjustment',
                'inventory_period_snapshots.closing_balance',
                'inventory_period_snapshots.unit_price',
                'inventory_period_snapshots.total_value',
            ])
            ->orderByRaw("COALESCE(categories.name, 'Tanpa Kategori') asc")
            ->orderBy('products.name', 'asc')
            ->orderBy('locations.name', 'asc')
            ->orderBy('inventory_period_snapshots.id', 'asc')
            ->toBase()
            ->cursor();

        $headers = [
            'Periode',
            'Kategori',
            'SKU',
            'Nama Produk',
            'Barcode',
            'Satuan',
            'Kode Lokasi',
            'Lokasi',
            'Kondisi',
            'Saldo Awal (Qty)',
            'Saldo Awal (Rp)',
            'Masuk (Qty)',
            'Masuk (Rp)',
            'Keluar (Qty)',
            'Keluar (Rp)',
            'Penyesuaian (Qty)',
            'Penyesuaian (Rp)',
            'Saldo Akhir (Qty)',
            'Saldo Akhir (Rp)',
            'Harga Satuan',
        ];

        $periodKey = $period->period_key;
        $rows = (function () use ($cursor, $periodKey, $adjMap): \Generator {
            foreach ($cursor as $row) {
                $key = "{$row->product_id}_{$row->location_id}_{$row->condition}";
                $openingQty = number_format((float) $row->opening_balance, 4, '.', '');
                $grossIn = number_format((float) $row->total_in, 4, '.', '');
                $grossOut = number_format((float) $row->total_out, 4, '.', '');
                $adjQty = number_format((float) $row->total_adjustment, 4, '.', '');
                $closingQty = number_format((float) $row->closing_balance, 4, '.', '');
                $unitPrice = number_format((float) $row->unit_price, 2, '.', '');

                // Pisahkan adjustment dari Masuk/Keluar agar Saldo Awal + Masuk - Keluar + Penyesuaian = Saldo Akhir
                if (isset($adjMap[$key])) {
                    $pureIn = bcsub($grossIn, $adjMap[$key]['in'], 4);
                    $pureOut = bcsub($grossOut, $adjMap[$key]['out'], 4);
                } elseif (bccomp($adjQty, '0.0000', 4) > 0 && bccomp($grossIn, $adjQty, 4) >= 0) {
                    $pureIn = bcsub($grossIn, $adjQty, 4);
                    $pureOut = $grossOut;
                } elseif (bccomp($adjQty, '0.0000', 4) < 0 && bccomp($grossOut, ltrim($adjQty, '-'), 4) >= 0) {
                    $pureIn = $grossIn;
                    $pureOut = bcsub($grossOut, ltrim($adjQty, '-'), 4);
                } else {
                    $pureIn = $grossIn;
                    $pureOut = $grossOut;
                }

                $pureIn = bccomp($pureIn, '0.0000', 4) < 0 ? '0.0000' : $pureIn;
                $pureOut = bccomp($pureOut, '0.0000', 4) < 0 ? '0.0000' : $pureOut;

                yield [
                    $periodKey,
                    $row->category_name,
                    $row->sku ?? '',
                    $row->product_name ?? '',
                    $row->barcode ?? '',
                    $row->unit_label ?? '',
                    $row->location_code ?? '',
                    $row->location_name ?? '',
                    $row->condition === 'DEFECTIVE' ? 'RUSAK (DEFECTIVE)' : 'BAIK (GOOD)',
                    $openingQty,
                    bcmul($openingQty, $unitPrice, 2),
                    $pureIn,
                    bcmul($pureIn, $unitPrice, 2),
                    $pureOut,
                    bcmul($pureOut, $unitPrice, 2),
                    $adjQty,
                    bcmul($adjQty, $unitPrice, 2),
                    $closingQty,
                    number_format((float) $row->total_value, 2, '.', ''),
                    $unitPrice,
                ];
            }
        })();

        $timestamp = CarbonImmutable::now('Asia/Jakarta')->format('Ymd-His');
        $filename = "tutup-buku-{$periodKey}-{$timestamp}.{$format}";

        if ($format === 'xlsx') {
            return response()->streamDownload(function () use ($headers, $rows) {
                XlsxStreamWriter::writeStream('php://output', $headers, $rows);
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            CsvStreamWriter::writeStream($handle, $headers, $rows);
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function allowedLocationIds(Request $request): ?array
    {
        $user = $request->user();

        return ($user && ! $user->hasGlobalLocationAccess())
            ? $user->getAllowedLocationIds()
            : null;
    }

    private function ensureLocationAccess(?array $allowedLocationIds, Request $request): void
    {
        if ($allowedLocationIds !== null && $request->filled('location_id') && ! in_array((int) $request->input('location_id'), $allowedLocationIds, true)) {
            abort(403, 'Anda tidak memiliki akses ke lokasi tersebut.');
        }
    }

    private function applySnapshotFilters(
        Builder $query,
        Request $request,
        int $periodId,
        ?array $allowedLocationIds,
        bool $includeCategoryAndSearch = true
    ): void {
        $query->where('inventory_period_snapshots.inventory_period_id', $periodId);

        if ($allowedLocationIds !== null) {
            $query->whereIn('inventory_period_snapshots.location_id', $allowedLocationIds);
        }

        if ($request->filled('location_id')) {
            $query->where('inventory_period_snapshots.location_id', $request->input('location_id'));
        }

        if ($request->filled('condition')) {
            $query->where('inventory_period_snapshots.condition', $request->input('condition'));
        }

        if (! $includeCategoryAndSearch) {
            return;
        }

        if ($request->filled('category_id')) {
            $categoryId = $request->input('category_id');
            if ($categoryId === 'uncategorized' || $categoryId === '0') {
                $query->whereNull('products.category_id');
            } else {
                $query->where('products.category_id', $categoryId);
            }
        }

        if ($request->filled('search')) {
            $search = addcslashes(trim((string) $request->input('search')), '%_\\');
            $query->where(function ($q) use ($search) {
                $q->where('products.sku', 'like', "%{$search}%")
                    ->orWhere('products.name', 'like', "%{$search}%")
                    ->orWhere('products.barcode', 'like', "%{$search}%");
            });
        }
    }

    /**
     * Eksekusi Tutup Buku.
     */
    public function close(ClosePeriodRequest $request, CloseInventoryPeriodAction $action): JsonResponse
    {
        $period = $action->execute(
            year: (int) $request->input('year'),
            month: (int) $request->input('month'),
            userId: $request->user()->id,
            notes: $request->input('notes'),
            force: $request->boolean('force', false)
        );

        return ApiResponse::success(
            data: $period,
            message: "Periode {$period->period_key} ({$period->month_name}) berhasil ditutup buku dan saldo akhir telah dibekukan."
        );
    }

    /**
     * Eksekusi Buka Kembali (Re-Open) Periode.
     */
    public function reopen(ReopenPeriodRequest $request, int $id, ReopenInventoryPeriodAction $action): JsonResponse
    {
        $period = $action->execute(
            periodId: $id,
            userId: $request->user()->id,
            reopenReason: $request->input('reopen_reason')
        );

        return ApiResponse::success(
            data: $period,
            message: "Periode {$period->period_key} ({$period->month_name}) berhasil dibuka kembali (OPEN)."
        );
    }
}
