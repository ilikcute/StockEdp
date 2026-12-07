<?php

namespace App\Features\Inventory\Actions;

use App\Features\Audit\Services\ActivityLogger;
use App\Features\Inventory\Enums\StockCondition;
use App\Features\Inventory\Enums\TransferStatus;
use App\Features\Inventory\Models\StockMovement;
use App\Features\Inventory\Models\StockTransfer;
use App\Features\Inventory\Repositories\Contracts\InventoryBalanceRepositoryInterface;
use App\Features\Inventory\Services\InventoryFreezeService;
use App\Features\MonthEnd\Services\PeriodLockService;
use App\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;

class DeleteStockTransferAction
{
    public function __construct(
        private readonly InventoryBalanceRepositoryInterface $balanceRepository,
        private readonly PeriodLockService $periodLockService,
        private readonly InventoryFreezeService $freezeService
    ) {}

    public function execute(StockTransfer $transfer, ?int $userId = null): void
    {
        DB::transaction(function () use ($transfer, $userId) {
            $preStatus = $transfer->status instanceof TransferStatus
                ? $transfer->status
                : TransferStatus::tryFrom((string) $transfer->status);

            if (in_array($preStatus, [TransferStatus::IN_TRANSIT, TransferStatus::RECEIVED, TransferStatus::DISCREPANCY], true)) {
                $this->freezeService->lockAndValidateLocations([
                    $transfer->origin_location_id,
                    $transfer->destination_location_id,
                ]);
            }

            /** @var StockTransfer|null $lockedTransfer */
            $lockedTransfer = StockTransfer::query()->where('id', $transfer->id)->lockForUpdate()->first();
            if (! $lockedTransfer) {
                return;
            }

            $lockedTransfer->loadMissing('items.product');

            $status = $lockedTransfer->status instanceof TransferStatus
                ? $lockedTransfer->status
                : TransferStatus::tryFrom($lockedTransfer->status);

            // If IN_TRANSIT or RECEIVED / DISCREPANCY, check freeze, period lock, and rollback
            if ($status === TransferStatus::IN_TRANSIT || $status === TransferStatus::RECEIVED || $status === TransferStatus::DISCREPANCY) {
                $this->freezeService->lockAndValidateLocations([
                    $lockedTransfer->origin_location_id,
                    $lockedTransfer->destination_location_id,
                ]);

                $this->periodLockService->ensureDateIsOpen(
                    $lockedTransfer->transfer_date,
                    'menghapus Transfer Antar Gudang (Stock Transfer)'
                );

                // Flatten balance adjustments into a deterministic sorted lock order matching StockMovementService
                $balanceOps = [];
                foreach ($lockedTransfer->items as $item) {
                    $condition = $item->condition instanceof StockCondition
                        ? $item->condition
                        : (StockCondition::tryFrom((string) $item->condition) ?? StockCondition::GOOD);
                    $productName = $item->product?->name ?? "SKU {$item->product_id}";

                    if ($status === TransferStatus::RECEIVED || $status === TransferStatus::DISCREPANCY) {
                        $receivedQty = (string) ($item->received_quantity ?? $item->quantity);
                        if (bccomp($receivedQty, '0', 4) > 0) {
                            $balanceOps[] = [
                                'product_id' => $item->product_id,
                                'location_id' => $lockedTransfer->destination_location_id,
                                'condition' => $condition,
                                'qty' => $receivedQty,
                                'delta_sign' => -1,
                                'product_name' => $productName,
                            ];
                        }
                    }

                    $sentQty = (string) $item->quantity;
                    if (bccomp($sentQty, '0', 4) > 0) {
                        $balanceOps[] = [
                            'product_id' => $item->product_id,
                            'location_id' => $lockedTransfer->origin_location_id,
                            'condition' => $condition,
                            'qty' => $sentQty,
                            'delta_sign' => 1,
                            'product_name' => $productName,
                        ];
                    }
                }

                usort($balanceOps, function (array $a, array $b) {
                    return $a['product_id'] <=> $b['product_id']
                        ?: $a['location_id'] <=> $b['location_id']
                        ?: strcmp($a['condition']->value, $b['condition']->value);
                });

                foreach ($balanceOps as $op) {
                    $balance = $this->balanceRepository->lockBalanceForUpdate(
                        $op['product_id'],
                        $op['location_id'],
                        $op['condition']
                    );

                    if ($op['delta_sign'] < 0) {
                        if (bccomp($balance->quantity, $op['qty'], 4) < 0) {
                            throw new DomainException(
                                "Saldo stok {$op['product_name']} di lokasi tujuan ({$balance->quantity}) tidak mencukupi untuk dibatalkan (memerlukan {$op['qty']}).",
                                422
                            );
                        }
                        $balance->quantity = bcsub($balance->quantity, $op['qty'], 4);
                    } else {
                        $balance->quantity = bcadd($balance->quantity, $op['qty'], 4);
                    }

                    $balance->save();
                }

                // Delete associated stock movements
                StockMovement::where('reference_type', StockTransfer::class)
                    ->where('reference_id', $lockedTransfer->id)
                    ->delete();
            }

            try {
                app(ActivityLogger::class)->record(
                    module: 'stock_transfers',
                    action: 'delete',
                    description: "Menghapus dokumen transfer barang {$lockedTransfer->transfer_number}",
                    subject: $lockedTransfer,
                    properties: [
                        'transfer_number' => $lockedTransfer->transfer_number,
                        'status' => $status?->value ?? (string) $lockedTransfer->status,
                        'origin_location_id' => $lockedTransfer->origin_location_id,
                        'destination_location_id' => $lockedTransfer->destination_location_id,
                        'items_count' => $lockedTransfer->items->count(),
                    ],
                    userId: $userId
                );
            } catch (\Throwable $e) {
                report($e);
            }

            $lockedTransfer->items()->delete();
            $lockedTransfer->delete();
        });
    }
}
