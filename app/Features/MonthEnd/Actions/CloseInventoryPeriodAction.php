<?php

namespace App\Features\MonthEnd\Actions;

use App\Features\Audit\Services\ActivityLogger;
use App\Features\Inventory\Enums\AdjustmentStatus;
use App\Features\Inventory\Enums\IssueStatus;
use App\Features\Inventory\Enums\MovementType;
use App\Features\Inventory\Enums\OpnameStatus;
use App\Features\Inventory\Enums\ReceiptStatus;
use App\Features\Inventory\Enums\StockCondition;
use App\Features\Inventory\Enums\TransferStatus;
use App\Features\Inventory\Models\InventoryBalance;
use App\Features\Inventory\Models\StockAdjustment;
use App\Features\Inventory\Models\StockIssue;
use App\Features\Inventory\Models\StockMovement;
use App\Features\Inventory\Models\StockOpname;
use App\Features\Inventory\Models\StockReceipt;
use App\Features\Inventory\Models\StockTransfer;
use App\Features\MonthEnd\Enums\PeriodStatus;
use App\Features\MonthEnd\Models\InventoryPeriod;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliation;
use App\Features\MonthEnd\Models\InventoryPeriodSnapshot;
use App\Features\Product\Models\Product;
use App\Features\Rma\Enums\RmaStatus;
use App\Features\Rma\Models\VendorRma;
use App\Shared\Exceptions\DomainException;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class CloseInventoryPeriodAction
{
    /**
     * Eksekusi Tutup Buku Bulanan.
     *
     * @param int $year
     * @param int $month
     * @param int $userId
     * @param string|null $notes
     * @param bool $force
     * @return InventoryPeriod
     * @throws DomainException
     */
    public function execute(int $year, int $month, int $userId, ?string $notes = null, bool $force = false): InventoryPeriod
    {
        if ($month < 1 || $month > 12) {
            throw new DomainException('Bulan tidak valid (harus 1-12).', 422);
        }

        if ($year < 2020 || $year > 2099) {
            throw new DomainException('Tahun tidak valid.', 422);
        }

        $periodKey = sprintf('%04d-%02d', $year, $month);
        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth()->toDateString();
        $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth()->toDateString();

        try {
            return DB::transaction(function () use ($periodKey, $year, $month, $startDate, $endDate, $userId, $notes, $force) {
                // Validasi status & cegah race condition eksekusi tutup buku bersamaan
                /** @var InventoryPeriod|null $existingPeriod */
                $existingPeriod = InventoryPeriod::query()
                    ->where('period_key', $periodKey)
                    ->lockForUpdate()
                    ->first();

                if ($existingPeriod instanceof InventoryPeriod && $existingPeriod->isClosed()) {
                    throw new DomainException("Periode {$periodKey} sudah dalam status DITUTUP (CLOSED).", 422);
                }

                // Cek transaksi draft yang belum diposting jika tidak di-force
                if (! $force) {
                    $pendingIssues = $this->checkPendingDocuments($startDate, $endDate);
                    if (! empty($pendingIssues)) {
                        $details = implode(', ', $pendingIssues);
                        throw new DomainException(
                            "Terdapat transaksi persediaan yang masih berstatus DRAFT pada periode ini: {$details}. "
                            ."Harap selesaikan/posting transaksi tersebut sebelum melakukan tutup buku, atau centang konfirmasi paksa.",
                            422,
                            ['pending_documents' => $pendingIssues]
                        );
                    }
                }

                // 1. Buat atau update record InventoryPeriod
                $period = $existingPeriod ?? new InventoryPeriod();
                $period->period_key = $periodKey;
                $period->year = $year;
                $period->month = $month;
                $period->start_date = $startDate;
                $period->end_date = $endDate;
                $period->status = PeriodStatus::CLOSED;
                $period->closed_at = Carbon::now();
                $period->closed_by = $userId;
                $period->notes = $notes;
                $period->save();

                // 2. Kumpulkan snapshot per produk, lokasi, dan kondisi
                $this->generateSnapshots($period, $startDate, $endDate);

                InventoryPeriodReconciliation::query()
                    ->where('inventory_period_id', $period->id)
                    ->where('is_stale', false)
                    ->update([
                        'is_stale' => true,
                        'status' => 'STALE',
                    ]);

                app(ActivityLogger::class)->record(
                    module: 'month_end',
                    action: 'close',
                    description: "Menutup buku periode persediaan {$period->period_key}".($notes ? " (Catatan: {$notes})" : ''),
                    subject: $period,
                    properties: [
                        'period_key' => $period->period_key,
                        'year' => $year,
                        'month' => $month,
                        'notes' => $notes,
                    ],
                    userId: $userId
                );

                return $period->load(['snapshots.product', 'snapshots.location', 'closedByUser']);
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException("Periode {$periodKey} sedang atau sudah ditutup oleh proses lain.", 422);
        }
    }

    /**
     * Memeriksa keberadaan dokumen draft dalam rentang tanggal periode.
     */
    public function checkPendingDocuments(string $startDate, string $endDate, ?array $allowedLocationIds = null): array
    {
        $pending = [];

        $draftReceipts = StockReceipt::where('status', ReceiptStatus::DRAFT->value)
            ->whereBetween('date', [$startDate, $endDate])
            ->when($allowedLocationIds !== null, fn ($q) => $q->whereHas('items', fn ($iq) => $iq->whereIn('location_id', $allowedLocationIds)))
            ->count();
        if ($draftReceipts > 0) {
            $pending[] = "{$draftReceipts} Penerimaan Barang (Receipts) Draft";
        }

        $draftIssues = StockIssue::where('status', IssueStatus::DRAFT->value)
            ->whereBetween('date', [$startDate, $endDate])
            ->when($allowedLocationIds !== null, fn ($q) => $q->whereHas('items', fn ($iq) => $iq->whereIn('location_id', $allowedLocationIds)))
            ->count();
        if ($draftIssues > 0) {
            $pending[] = "{$draftIssues} Pengeluaran Barang (Issues) Draft";
        }

        $draftTransfers = StockTransfer::whereIn('status', [TransferStatus::DRAFT->value, TransferStatus::IN_TRANSIT->value])
            ->whereBetween('transfer_date', [$startDate, $endDate])
            ->when($allowedLocationIds !== null, fn ($q) => $q->where(fn ($lq) => $lq
                ->whereIn('origin_location_id', $allowedLocationIds)
                ->orWhereIn('destination_location_id', $allowedLocationIds)))
            ->count();
        if ($draftTransfers > 0) {
            $pending[] = "{$draftTransfers} Transfer Antar Gudang Draft/In-Transit";
        }

        $draftAdjustments = StockAdjustment::where('status', AdjustmentStatus::DRAFT->value)
            ->whereBetween('adjustment_date', [$startDate, $endDate])
            ->when($allowedLocationIds !== null, fn ($q) => $q->whereIn('location_id', $allowedLocationIds))
            ->count();
        if ($draftAdjustments > 0) {
            $pending[] = "{$draftAdjustments} Stock Adjustment Draft";
        }

        $pendingOpnames = StockOpname::whereIn('status', [OpnameStatus::DRAFT->value, OpnameStatus::IN_PROGRESS->value, OpnameStatus::COUNTED->value])
            ->whereBetween('opname_date', [$startDate, $endDate])
            ->when($allowedLocationIds !== null, fn ($q) => $q->whereIn('location_id', $allowedLocationIds))
            ->count();
        if ($pendingOpnames > 0) {
            $pending[] = "{$pendingOpnames} Stock Opname Belum Diposting";
        }

        $draftRmas = VendorRma::where('status', RmaStatus::DRAFT->value)
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('dispatch_date', [$startDate, $endDate])
                    ->orWhere(function ($q2) use ($startDate, $endDate) {
                        $q2->whereNull('dispatch_date')
                            ->whereBetween('created_at', ["{$startDate} 00:00:00", "{$endDate} 23:59:59"]);
                    });
            })
            ->when($allowedLocationIds !== null, fn ($q) => $q->whereIn('origin_location_id', $allowedLocationIds))
            ->count();
        if ($draftRmas > 0) {
            $pending[] = "{$draftRmas} Klaim RMA Vendor Draft";
        }

        return $pending;
    }

    /**
     * Hitung dan simpan snapshot saldo persediaan.
     */
    protected function generateSnapshots(InventoryPeriod $period, string $startDate, string $endDate): void
    {
        // Hapus snapshot lama jika ada (misal re-close)
        InventoryPeriodSnapshot::where('inventory_period_id', $period->id)->delete();

        // Hanya gunakan snapshot bulan tepat sebelumnya jika berstatus CLOSED (cegah melompati bulan OPEN)
        $prevMonthKey = Carbon::createFromDate($period->year, $period->month, 1)->subMonth()->format('Y-m');
        $prevPeriod = InventoryPeriod::query()
            ->where('period_key', $prevMonthKey)
            ->where('status', PeriodStatus::CLOSED)
            ->first();

        $prevBalances = [];
        if ($prevPeriod) {
            foreach (InventoryPeriodSnapshot::query()
                ->where('inventory_period_id', $prevPeriod->id)
                ->select(['product_id', 'location_id', 'condition', 'closing_balance'])
                ->toBase()
                ->cursor() as $row) {
                $key = "{$row->product_id}_{$row->location_id}_{$row->condition}";
                $prevBalances[$key] = number_format((float) $row->closing_balance, 4, '.', '');
            }
        }

        // Ambil data mutasi selama periode ini & mutasi setelah tanggal cut-off untuk rollback saldo
        $periodMovements = StockMovement::query()
            ->whereBetween('occurred_at', ["{$startDate} 00:00:00", "{$endDate} 23:59:59"])
            ->select([
                'product_id',
                'location_id',
                'condition',
                'movement_type',
                DB::raw('SUM(quantity) as total_qty'),
            ])
            ->groupBy('product_id', 'location_id', 'condition', 'movement_type')
            ->get();

        $postCutoffMovements = StockMovement::query()
            ->where('occurred_at', '>', "{$endDate} 23:59:59")
            ->select([
                'product_id',
                'location_id',
                'condition',
                'movement_type',
                DB::raw('SUM(quantity) as total_qty'),
            ])
            ->groupBy('product_id', 'location_id', 'condition', 'movement_type')
            ->get();

        $movementSummary = $this->aggregateMovementsByKey($periodMovements);
        $postCutoffSummary = $this->aggregateMovementsByKey($postCutoffMovements);

        // Stream saldo berjalan minimal tanpa hidrasi model Eloquent penuh
        $targetKeys = [];

        foreach (InventoryBalance::query()
            ->select(['product_id', 'location_id', 'condition', 'quantity'])
            ->toBase()
            ->cursor() as $b) {
            $cond = (string) $b->condition;
            $key = "{$b->product_id}_{$b->location_id}_{$cond}";
            $targetKeys[$key] = [
                'product_id' => (int) $b->product_id,
                'location_id' => (int) $b->location_id,
                'condition' => $cond,
                'current_balance' => number_format((float) $b->quantity, 4, '.', ''),
            ];
        }

        // Gabungkan kombinasi dari mutasi periode, mutasi pasca cut-off, atau saldo periode sebelumnya
        foreach ([$movementSummary, $postCutoffSummary] as $summaryMap) {
            foreach ($summaryMap as $key => $mData) {
                if (! isset($targetKeys[$key])) {
                    $targetKeys[$key] = [
                        'product_id' => $mData['product_id'],
                        'location_id' => $mData['location_id'],
                        'condition' => $mData['condition'],
                        'current_balance' => '0.0000',
                    ];
                }
            }
        }

        foreach (array_keys($prevBalances) as $key) {
            if (! isset($targetKeys[$key])) {
                [$prodId, $locId, $cond] = explode('_', $key, 3);
                $targetKeys[$key] = [
                    'product_id' => (int) $prodId,
                    'location_id' => (int) $locId,
                    'condition' => $cond,
                    'current_balance' => '0.0000',
                ];
            }
        }

        // Ambil harga satuan hanya untuk produk yang muncul di snapshot
        $productPrices = [];
        $productIds = array_values(array_unique(array_map('intval', array_column($targetKeys, 'product_id'))));
        foreach (array_chunk($productIds, 1000) as $idChunk) {
            $chunkPrices = Product::query()->whereIn('id', $idChunk)->pluck('unit_price', 'id')->all();
            foreach ($chunkPrices as $pid => $price) {
                $productPrices[(int) $pid] = $price;
            }
        }

        $snapshotRows = [];
        $now = Carbon::now();

        foreach ($targetKeys as $key => $info) {
            $prodId = $info['product_id'];
            $locId = $info['location_id'];
            $cond = $info['condition'];
            $currentBal = $info['current_balance'];

            $mIn = $movementSummary[$key]['in'] ?? '0.0000';
            $mOut = $movementSummary[$key]['out'] ?? '0.0000';
            $mAdj = $movementSummary[$key]['adj'] ?? '0.0000';

            // Jika ada saldo awal dari periode CLOSED bulan tepat sebelumnya
            if (isset($prevBalances[$key])) {
                $openingBal = $prevBalances[$key];
                $closingBal = bcsub(bcadd($openingBal, $mIn, 4), $mOut, 4);
            } else {
                // Rollback mutasi setelah tanggal cut-off agar saldo akhir tepat di akhir periode
                $postIn = $postCutoffSummary[$key]['in'] ?? '0.0000';
                $postOut = $postCutoffSummary[$key]['out'] ?? '0.0000';
                $computedClosing = bcsub(bcadd($currentBal, $postOut, 4), $postIn, 4);
                $closingBal = bccomp($computedClosing, '0.0000', 4) < 0 ? '0.0000' : $computedClosing;

                $computedOpening = bcadd(bcsub($closingBal, $mIn, 4), $mOut, 4);
                $openingBal = bccomp($computedOpening, '0.0000', 4) < 0 ? '0.0000' : $computedOpening;
            }

            // Jika semua 0, lewati agar snapshot ringkas
            if (
                bccomp($openingBal, '0.0000', 4) === 0
                && bccomp($closingBal, '0.0000', 4) === 0
                && bccomp($mIn, '0.0000', 4) === 0
                && bccomp($mOut, '0.0000', 4) === 0
            ) {
                continue;
            }

            $unitPrice = number_format((float) ($productPrices[$prodId] ?? 0), 2, '.', '');
            $totalValue = bcmul($closingBal, $unitPrice, 2);

            $snapshotRows[] = [
                'inventory_period_id' => $period->id,
                'product_id' => $prodId,
                'location_id' => $locId,
                'condition' => $cond,
                'opening_balance' => $openingBal,
                'total_in' => $mIn,
                'total_out' => $mOut,
                'total_adjustment' => $mAdj,
                'closing_balance' => $closingBal,
                'unit_price' => $unitPrice,
                'total_value' => $totalValue,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($snapshotRows)) {
            // Bulk insert chunk
            foreach (array_chunk($snapshotRows, 250) as $chunk) {
                InventoryPeriodSnapshot::insert($chunk);
            }
        }
    }

    /**
     * Agregasi mutasi stok per kombinasi produk/lokasi/kondisi menggunakan BCMath.
     */
    private function aggregateMovementsByKey(iterable $movements): array
    {
        $summary = [];

        foreach ($movements as $m) {
            $cond = $m->condition instanceof StockCondition ? $m->condition->value : (string) $m->condition;
            $key = "{$m->product_id}_{$m->location_id}_{$cond}";

            if (! isset($summary[$key])) {
                $summary[$key] = [
                    'product_id' => $m->product_id,
                    'location_id' => $m->location_id,
                    'condition' => $cond,
                    'in' => '0.0000',
                    'out' => '0.0000',
                    'adj' => '0.0000',
                ];
            }

            $qty = number_format((float) $m->total_qty, 4, '.', '');
            $movementType = $m->movement_type instanceof MovementType
                ? $m->movement_type
                : MovementType::tryFrom((string) $m->movement_type);

            match ($movementType) {
                MovementType::RECEIPT,
                MovementType::RECEIPT_GA,
                MovementType::TRANSFER_IN,
                MovementType::REPLACEMENT_PULL,
                MovementType::RETURN_TO_WAREHOUSE => $summary[$key]['in'] = bcadd($summary[$key]['in'], $qty, 4),

                MovementType::ISSUE,
                MovementType::TRANSFER_OUT,
                MovementType::STORE_ALLOCATION,
                MovementType::RMA_DISPATCH,
                MovementType::REVERSAL => $summary[$key]['out'] = bcadd($summary[$key]['out'], $qty, 4),

                MovementType::ADJUSTMENT_IN,
                MovementType::OPNAME_IN => (function () use (&$summary, $key, $qty) {
                    $summary[$key]['adj'] = bcadd($summary[$key]['adj'], $qty, 4);
                    $summary[$key]['in'] = bcadd($summary[$key]['in'], $qty, 4);
                })(),

                MovementType::ADJUSTMENT_OUT,
                MovementType::OPNAME_OUT => (function () use (&$summary, $key, $qty) {
                    $summary[$key]['adj'] = bcsub($summary[$key]['adj'], $qty, 4);
                    $summary[$key]['out'] = bcadd($summary[$key]['out'], $qty, 4);
                })(),

                null => null,
            };
        }

        return $summary;
    }
}
