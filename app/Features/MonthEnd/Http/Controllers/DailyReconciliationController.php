<?php

namespace App\Features\MonthEnd\Http\Controllers;

use App\Features\Auth\Enums\PermissionCode;
use App\Features\Category\Models\Category;
use App\Features\Location\Models\Location;
use App\Features\MonthEnd\Enums\ReconciliationMatchStatus;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliation;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliationItem;
use App\Features\MonthEnd\Services\BrCabangReconciliationExportService;
use App\Features\MonthEnd\Services\BrCabangReconciliationService;
use App\Features\MonthEnd\Services\DailyReconciliationService;
use App\Http\Controllers\Controller;
use App\Shared\Http\Responses\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DailyReconciliationController extends Controller
{
    use AuthorizesRequests;

    /**
     * Hitung & tampilkan LPP Sementara s/d tanggal cut-off (GOOD lintas seluruh lokasi).
     */
    public function provisionalLpp(Request $request, DailyReconciliationService $service): JsonResponse
    {
        $this->authorize(PermissionCode::DAILY_RECONCILIATION_VIEW->value);
        $this->ensureGlobalAccess($request);

        $validated = $this->validateLppFilters($request);
        [$startDate, $cutoffDate] = $this->resolveDateRange($validated);

        $result = $service->buildProvisionalLpp(
            startDate: $startDate,
            cutoffDate: $cutoffDate,
            categoryId: isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            search: $validated['search'] ?? null,
            onlyNonZero: $request->boolean('only_non_zero', true)
        );

        return ApiResponse::success($result);
    }

    /**
     * Ekspor LPP Sementara s/d tanggal cut-off ke Excel (.xlsx).
     */
    public function exportProvisionalLpp(
        Request $request,
        DailyReconciliationService $service,
        BrCabangReconciliationExportService $exportService
    ): StreamedResponse {
        $this->authorize(PermissionCode::DAILY_RECONCILIATION_VIEW->value);
        $this->ensureGlobalAccess($request);

        $validated = $this->validateLppFilters($request);
        [$startDate, $cutoffDate] = $this->resolveDateRange($validated);

        $lppData = $service->buildProvisionalLpp(
            startDate: $startDate,
            cutoffDate: $cutoffDate,
            categoryId: isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            search: $validated['search'] ?? null,
            onlyNonZero: $request->boolean('only_non_zero', true)
        );

        $timestamp = CarbonImmutable::now('Asia/Jakarta')->format('Ymd-His');
        $filename = "lpp-sementara-{$startDate}-sd-{$cutoffDate}-{$timestamp}.xlsx";

        return response()->streamDownload(function () use ($exportService, $lppData) {
            $exportService->writeProvisionalLppToStream('php://output', $lppData);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Daftar riwayat rekonsiliasi harian beserta daftar kategori aktif untuk filter.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize(PermissionCode::DAILY_RECONCILIATION_VIEW->value);
        $this->ensureGlobalAccess($request);

        /** @var EloquentCollection<int, InventoryPeriodReconciliation> $reconciliationModels */
        $reconciliationModels = InventoryPeriodReconciliation::query()
            ->where('reconciliation_scope', 'DAILY')
            ->with(['uploadedByUser:id,name,username', 'category:id,name'])
            ->select([
                'id',
                'inventory_period_id',
                'reconciliation_scope',
                'start_date',
                'cutoff_date',
                'category_id',
                'uploaded_by',
                'uploaded_at',
                'source_filename',
                'pdf_branch_label',
                'pdf_period_label',
                'pdf_period_matches',
                'status',
                'is_stale',
                'summary_json',
                'notes',
                'created_at',
            ])
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return ApiResponse::success([
            'categories' => $categories,
            'reconciliations' => $reconciliationModels->map(
                fn (InventoryPeriodReconciliation $rec) => $this->formatSummary($rec)
            ),
        ]);
    }

    /**
     * Unggah PDF BR Cabang berjalan, bandingkan dengan LPP Sementara s/d tanggal cut-off, dan simpan.
     */
    public function store(Request $request, DailyReconciliationService $service): JsonResponse
    {
        $this->authorize(PermissionCode::DAILY_RECONCILIATION_MANAGE->value);
        $this->ensureGlobalAccess($request);

        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'cutoff_date' => ['required', 'date', 'after_or_equal:start_date'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'pdf_file' => ['required', 'file', 'mimes:pdf', 'max:20480'],
            'force_date_mismatch' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $uploadedFile = $validated['pdf_file'];
        $reconciliation = $service->reconcileDailyFromPdf(
            startDate: (string) $validated['start_date'],
            cutoffDate: (string) $validated['cutoff_date'],
            categoryId: isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            pdfPath: (string) $uploadedFile->getRealPath(),
            originalFilename: $uploadedFile->getClientOriginalName(),
            userId: (int) $request->user()->id,
            forceDateMismatch: $request->boolean('force_date_mismatch', false),
            notes: $validated['notes'] ?? null
        );

        return ApiResponse::success(
            data: $this->formatSummary($reconciliation),
            message: 'Rekonsiliasi harian PDF BR Cabang berhasil diproses dan disimpan.',
            status: 201
        );
    }

    /**
     * Rincian item hasil rekonsiliasi harian dengan filter status, cakupan master, dan pencarian.
     */
    public function show(Request $request, int $reconciliationId): JsonResponse
    {
        $this->authorize(PermissionCode::DAILY_RECONCILIATION_VIEW->value);
        $this->ensureGlobalAccess($request);

        /** @var InventoryPeriodReconciliation $reconciliation */
        $reconciliation = InventoryPeriodReconciliation::query()
            ->where('reconciliation_scope', 'DAILY')
            ->with(['uploadedByUser:id,name,username', 'category:id,name'])
            ->findOrFail($reconciliationId);

        $validated = $request->validate([
            'match_status' => ['nullable', Rule::in(array_map(fn ($c) => $c->value, ReconciliationMatchStatus::cases()))],
            'product_scope' => ['nullable', Rule::in(['all', 'registered'])],
            'search' => ['nullable', 'string', 'max:100'],
            'only_discrepancies' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:200'],
        ]);

        $query = $reconciliation->items()
            ->with(['priceSyncedByUser:id,name'])
            ->orderByRaw("CASE match_status WHEN 'QTY_DIFF' THEN 1 WHEN 'ONLY_IN_PDF' THEN 2 WHEN 'ONLY_IN_STOCKEDP' THEN 3 WHEN 'PRICE_DIFF_ONLY' THEN 4 ELSE 5 END")
            ->orderBy('plu', 'asc')
            ->orderBy('sku', 'asc');

        if (($validated['product_scope'] ?? 'all') === 'registered') {
            $query->where('product_exists_in_master', true);
        }

        if (! empty($validated['match_status'])) {
            $query->where('match_status', $validated['match_status']);
        } elseif ($request->boolean('only_discrepancies', false)) {
            $query->where('match_status', '!=', ReconciliationMatchStatus::MATCH->value);
        }

        if (! empty($validated['search'])) {
            $search = addcslashes(trim((string) $validated['search']), '%_\\');
            $query->where(function ($q) use ($search) {
                $q->where('plu', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('item_name', 'like', "%{$search}%");
            });
        }

        $perPage = (int) ($validated['per_page'] ?? 50);
        $paginated = $query->paginate($perPage);

        return ApiResponse::success([
            'reconciliation' => $this->formatSummary($reconciliation),
            'can_sync_prices' => $request->user()->can(PermissionCode::DAILY_RECONCILIATION_MANAGE->value)
                && $request->user()->can(PermissionCode::PRODUCTS_UPDATE->value),
            'items' => $paginated->items(),
            'pagination' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
            ],
        ]);
    }

    /**
     * Ekspor workbook Excel 3 sheet dari riwayat rekonsiliasi harian.
     */
    public function export(
        Request $request,
        int $reconciliationId,
        BrCabangReconciliationExportService $exportService
    ): StreamedResponse {
        $this->authorize(PermissionCode::DAILY_RECONCILIATION_VIEW->value);
        $this->ensureGlobalAccess($request);

        /** @var InventoryPeriodReconciliation $reconciliation */
        $reconciliation = InventoryPeriodReconciliation::query()
            ->where('reconciliation_scope', 'DAILY')
            ->findOrFail($reconciliationId);

        $cutoffLabel = $reconciliation->cutoff_date?->toDateString() ?? "daily-{$reconciliation->id}";
        $timestamp = CarbonImmutable::now('Asia/Jakarta')->format('Ymd-His');
        $filename = "rekonsiliasi-harian-{$cutoffLabel}-{$timestamp}.xlsx";

        return response()->streamDownload(function () use ($exportService, $reconciliation) {
            $exportService->writeToStream('php://output', $reconciliation);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Sinkronkan unit_price produk dari harga rata-rata PDF hasil rekonsiliasi harian.
     */
    public function syncPrices(
        Request $request,
        int $reconciliationId,
        BrCabangReconciliationService $service
    ): JsonResponse {
        $this->authorize(PermissionCode::DAILY_RECONCILIATION_MANAGE->value);
        $this->authorize(PermissionCode::PRODUCTS_UPDATE->value);
        $this->ensureGlobalAccess($request);

        /** @var InventoryPeriodReconciliation $reconciliation */
        $reconciliation = InventoryPeriodReconciliation::query()
            ->where('reconciliation_scope', 'DAILY')
            ->findOrFail($reconciliationId);

        $validated = $request->validate([
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer'],
        ]);

        $result = $service->syncProductPricesFromReconciliation(
            reconciliation: $reconciliation,
            itemIds: array_map('intval', $validated['item_ids']),
            userId: (int) $request->user()->id
        );

        return ApiResponse::success(
            data: $result,
            message: "{$result['updated_count']} harga satuan produk berhasil disinkronkan dari LPP BR Cabang."
        );
    }

    /**
     * Lacak histori mutasi dan breakdown lokasi/kondisi item hasil rekonsiliasi harian.
     */
    public function traceItem(
        Request $request,
        int $reconciliationId,
        int $itemId,
        BrCabangReconciliationService $service
    ): JsonResponse {
        $this->authorize(PermissionCode::DAILY_RECONCILIATION_VIEW->value);
        $this->ensureGlobalAccess($request);

        /** @var InventoryPeriodReconciliation $reconciliation */
        $reconciliation = InventoryPeriodReconciliation::query()
            ->where('reconciliation_scope', 'DAILY')
            ->findOrFail($reconciliationId);

        /** @var InventoryPeriodReconciliationItem $item */
        $item = InventoryPeriodReconciliationItem::query()
            ->where('reconciliation_id', $reconciliation->id)
            ->findOrFail($itemId);

        return ApiResponse::success($service->traceItemHistory($reconciliation, $item));
    }

    /**
     * Pastikan user memiliki akses seluruh lokasi aktif (karena agregasi GOOD lintas gudang & teknisi).
     */
    private function ensureGlobalAccess(Request $request): void
    {
        $user = $request->user();
        if (! $user) {
            abort(403, 'Tidak terautentikasi.');
        }

        if ($user->hasGlobalLocationAccess()) {
            return;
        }

        $activeLocationIds = Location::query()->where('is_active', true)->pluck('id')->all();
        $allowedLocationIds = $user->getAllowedLocationIds();
        if (! empty(array_diff($activeLocationIds, $allowedLocationIds))) {
            abort(403, 'Rekonsiliasi Harian membutuhkan hak akses ke seluruh lokasi aktif.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateLppFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date'],
            'cutoff_date' => ['nullable', 'date'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'only_non_zero' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: string, 1: string}
     */
    private function resolveDateRange(array $validated): array
    {
        $today = CarbonImmutable::now('Asia/Jakarta');
        $cutoff = ! empty($validated['cutoff_date'])
            ? CarbonImmutable::parse((string) $validated['cutoff_date'])
            : $today;
        $start = ! empty($validated['start_date'])
            ? CarbonImmutable::parse((string) $validated['start_date'])
            : $cutoff->startOfMonth();

        return [$start->toDateString(), $cutoff->toDateString()];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSummary(InventoryPeriodReconciliation $rec): array
    {
        return [
            'id' => $rec->id,
            'reconciliation_scope' => $rec->reconciliation_scope,
            'start_date' => $rec->start_date?->toDateString(),
            'cutoff_date' => $rec->cutoff_date?->toDateString(),
            'category_id' => $rec->category_id,
            'category_name' => $rec->category?->name ?? ($rec->summary_json['category_name'] ?? 'Semua Kategori'),
            'uploaded_at' => $rec->uploaded_at?->toIso8601String(),
            'uploaded_by' => $rec->uploadedByUser ? [
                'id' => $rec->uploadedByUser->id,
                'name' => $rec->uploadedByUser->name,
                'username' => $rec->uploadedByUser->username,
            ] : null,
            'source_filename' => $rec->source_filename,
            'pdf_branch_label' => $rec->pdf_branch_label,
            'pdf_period_label' => $rec->pdf_period_label,
            'pdf_period_matches' => (bool) $rec->pdf_period_matches,
            'status' => $rec->status,
            'is_stale' => (bool) $rec->is_stale,
            'summary' => $rec->summary_json,
            'notes' => $rec->notes,
        ];
    }
}
