<?php

namespace App\Features\MonthEnd\Http\Controllers;

use App\Features\Auth\Enums\PermissionCode;
use App\Features\MonthEnd\Enums\ReconciliationMatchStatus;
use App\Features\MonthEnd\Models\InventoryPeriod;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliation;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliationItem;
use App\Features\MonthEnd\Models\InventoryPeriodSnapshot;
use App\Features\MonthEnd\Services\BrCabangReconciliationExportService;
use App\Features\MonthEnd\Services\BrCabangReconciliationService;
use App\Http\Controllers\Controller;
use App\Shared\Http\Responses\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonthEndReconciliationController extends Controller
{
    use AuthorizesRequests;

    /**
     * Daftar riwayat rekonsiliasi BR Cabang pada periode tutup buku tertentu.
     */
    public function index(Request $request, int $id): JsonResponse
    {
        $this->authorize(PermissionCode::MONTH_END_VIEW->value);

        /** @var InventoryPeriod $period */
        $period = InventoryPeriod::query()->findOrFail($id);
        $this->ensureBranchAccess($request, $period);

        /** @var EloquentCollection<int, InventoryPeriodReconciliation> $reconciliationModels */
        $reconciliationModels = InventoryPeriodReconciliation::query()
            ->where('inventory_period_id', $period->id)
            ->with('uploadedByUser:id,name,username')
            ->select([
                'id',
                'inventory_period_id',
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
            ->get();

        $reconciliations = $reconciliationModels->map(
            fn (InventoryPeriodReconciliation $rec) => $this->formatSummary($rec)
        );

        return ApiResponse::success([
            'period' => [
                'id' => $period->id,
                'period_key' => $period->period_key,
                'month_name' => $period->month_name,
                'status' => $period->status?->value ?? (string) $period->status,
            ],
            'reconciliations' => $reconciliations,
        ]);
    }

    /**
     * Unggah file PDF BR Cabang, parse, bandingkan dengan snapshot CLOSED (GOOD), dan simpan riwayat.
     */
    public function store(Request $request, int $id, BrCabangReconciliationService $service): JsonResponse
    {
        $this->authorize(PermissionCode::MONTH_END_CLOSE->value);

        /** @var InventoryPeriod $period */
        $period = InventoryPeriod::query()->findOrFail($id);
        $this->ensureBranchAccess($request, $period);

        $validated = $request->validate([
            'pdf_file' => ['required', 'file', 'mimes:pdf', 'max:20480'],
            'force_period_mismatch' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $uploadedFile = $validated['pdf_file'];
        $realPath = $uploadedFile->getRealPath();
        $reconciliation = $service->reconcileFromPdf(
            periodId: $period->id,
            pdfPath: (string) $realPath,
            originalFilename: $uploadedFile->getClientOriginalName(),
            userId: (int) $request->user()->id,
            forcePeriodMismatch: $request->boolean('force_period_mismatch', false),
            notes: $validated['notes'] ?? null
        );

        return ApiResponse::success(
            data: $this->formatSummary($reconciliation),
            message: 'Rekonsiliasi PDF BR Cabang berhasil diproses dan disimpan.',
            status: 201
        );
    }

    /**
     * Tampilkan detail dan rincian baris rekonsiliasi BR Cabang dengan filter.
     */
    public function show(Request $request, int $reconciliationId): JsonResponse
    {
        $this->authorize(PermissionCode::MONTH_END_VIEW->value);

        /** @var InventoryPeriodReconciliation $reconciliation */
        $reconciliation = InventoryPeriodReconciliation::query()
            ->with(['period:id,period_key,year,month,start_date,end_date,status', 'uploadedByUser:id,name,username'])
            ->findOrFail($reconciliationId);

        if ($reconciliation->period) {
            $this->ensureBranchAccess($request, $reconciliation->period);
        }

        $validated = $request->validate([
            'match_status' => ['nullable', Rule::in(array_map(fn ($c) => $c->value, ReconciliationMatchStatus::cases()))],
            'search' => ['nullable', 'string', 'max:100'],
            'only_discrepancies' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:200'],
        ]);

        $query = $reconciliation->items()
            ->with(['priceSyncedByUser:id,name'])
            ->orderByRaw("CASE match_status WHEN 'QTY_DIFF' THEN 1 WHEN 'ONLY_IN_PDF' THEN 2 WHEN 'ONLY_IN_STOCKEDP' THEN 3 WHEN 'PRICE_DIFF_ONLY' THEN 4 ELSE 5 END")
            ->orderBy('plu', 'asc')
            ->orderBy('sku', 'asc');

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
            'can_sync_prices' => $request->user()->can(PermissionCode::MONTH_END_CLOSE->value)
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
     * Ekspor workbook Excel 3 sheet dari riwayat rekonsiliasi BR Cabang.
     */
    public function export(
        Request $request,
        int $reconciliationId,
        BrCabangReconciliationExportService $exportService
    ): StreamedResponse {
        $this->authorize(PermissionCode::MONTH_END_VIEW->value);

        /** @var InventoryPeriodReconciliation $reconciliation */
        $reconciliation = InventoryPeriodReconciliation::query()
            ->with(['period:id,period_key,month,year'])
            ->findOrFail($reconciliationId);

        if ($reconciliation->period) {
            $this->ensureBranchAccess($request, $reconciliation->period);
        }

        $periodKey = $reconciliation->period?->period_key ?? "rec-{$reconciliation->id}";
        $timestamp = CarbonImmutable::now('Asia/Jakarta')->format('Ymd-His');
        $filename = "rekonsiliasi-br-cabang-{$periodKey}-{$timestamp}.xlsx";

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
     * Sinkronkan unit_price produk terpilih dari harga rata-rata PDF BR Cabang.
     */
    public function syncPrices(
        Request $request,
        int $reconciliationId,
        BrCabangReconciliationService $service
    ): JsonResponse {
        $this->authorize(PermissionCode::MONTH_END_CLOSE->value);
        $this->authorize(PermissionCode::PRODUCTS_UPDATE->value);

        /** @var InventoryPeriodReconciliation $reconciliation */
        $reconciliation = InventoryPeriodReconciliation::query()
            ->with('period')
            ->findOrFail($reconciliationId);

        if ($reconciliation->period) {
            $this->ensureBranchAccess($request, $reconciliation->period);
        }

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
     * Lacak jejak historis satu item rekonsiliasi melintasi periode sebelumnya dan ledger mutasi.
     */
    public function traceItem(
        Request $request,
        int $reconciliationId,
        int $itemId,
        BrCabangReconciliationService $service
    ): JsonResponse {
        $this->authorize(PermissionCode::MONTH_END_VIEW->value);

        /** @var InventoryPeriodReconciliation $reconciliation */
        $reconciliation = InventoryPeriodReconciliation::query()
            ->with('period')
            ->findOrFail($reconciliationId);

        if ($reconciliation->period) {
            $this->ensureBranchAccess($request, $reconciliation->period);
        }

        /** @var InventoryPeriodReconciliationItem $item */
        $item = InventoryPeriodReconciliationItem::query()
            ->where('reconciliation_id', $reconciliation->id)
            ->findOrFail($itemId);

        return ApiResponse::success($service->traceItemHistory($reconciliation, $item));
    }

    private function ensureBranchAccess(Request $request, InventoryPeriod $period): void
    {
        $user = $request->user();
        if (! $user || $user->hasGlobalLocationAccess()) {
            return;
        }

        $allowedLocationIds = $user->getAllowedLocationIds();
        $hasUnauthorizedSnapshotLocation = InventoryPeriodSnapshot::query()
            ->where('inventory_period_id', $period->id)
            ->whereNotIn('location_id', $allowedLocationIds)
            ->exists();

        if ($hasUnauthorizedSnapshotLocation) {
            abort(403, 'Rekonsiliasi BR Cabang membutuhkan hak akses ke seluruh lokasi pada cabang ini.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSummary(InventoryPeriodReconciliation $rec): array
    {
        return [
            'id' => $rec->id,
            'inventory_period_id' => $rec->inventory_period_id,
            'period_key' => $rec->period?->period_key,
            'month_name' => $rec->period?->month_name,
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
