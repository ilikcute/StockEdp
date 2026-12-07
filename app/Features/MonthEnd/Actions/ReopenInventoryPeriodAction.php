<?php

namespace App\Features\MonthEnd\Actions;

use App\Features\Audit\Services\ActivityLogger;
use App\Features\MonthEnd\Enums\PeriodStatus;
use App\Features\MonthEnd\Models\InventoryPeriod;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliation;
use App\Shared\Exceptions\DomainException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReopenInventoryPeriodAction
{
    /**
     * Membuka kembali periode persediaan yang telah ditutup.
     *
     * @param int $periodId
     * @param int $userId
     * @param string $reopenReason
     * @return InventoryPeriod
     * @throws DomainException
     */
    public function execute(int $periodId, int $userId, string $reopenReason): InventoryPeriod
    {
        $trimmedReason = trim($reopenReason);
        if (strlen($trimmedReason) < 5) {
            throw new DomainException('Alasan pembukaan kembali periode wajib diisi minimal 5 karakter.', 422);
        }

        return DB::transaction(function () use ($periodId, $userId, $trimmedReason) {
            /** @var InventoryPeriod|null $period */
            $period = InventoryPeriod::query()->lockForUpdate()->find($periodId);
            if (! $period instanceof InventoryPeriod) {
                throw new DomainException('Periode persediaan tidak ditemukan.', 404);
            }

            if ($period->isOpen()) {
                throw new DomainException("Periode {$period->period_key} sudah dalam status TERBUKA (OPEN).", 422);
            }

            $newerClosed = InventoryPeriod::query()
                ->where('period_key', '>', $period->period_key)
                ->where('status', PeriodStatus::CLOSED->value)
                ->orderBy('period_key')
                ->first();

            if ($newerClosed instanceof InventoryPeriod) {
                throw new DomainException(
                    "Periode {$period->period_key} tidak dapat dibuka kembali karena periode sesudahnya ({$newerClosed->period_key}) masih berstatus DITUTUP (CLOSED). "
                    .'Buka kembali periode terbaru terlebih dahulu secara berurutan.',
                    422
                );
            }

            $period->status = PeriodStatus::OPEN;
            $period->reopened_at = Carbon::now();
            $period->reopened_by = $userId;
            $period->reopen_reason = $trimmedReason;
            $period->save();

            // Tandai riwayat rekonsiliasi sebelumnya sebagai kedaluwarsa karena periode dibuka kembali
            InventoryPeriodReconciliation::query()
                ->where('inventory_period_id', $period->id)
                ->where('is_stale', false)
                ->update([
                    'is_stale' => true,
                    'status' => 'STALE',
                ]);

            app(ActivityLogger::class)->record(
                module: 'month_end',
                action: 'reopen',
                description: "Membuka kembali periode persediaan {$period->period_key} dengan alasan: {$trimmedReason}",
                subject: $period,
                properties: [
                    'period_key' => $period->period_key,
                    'reason' => $trimmedReason,
                ],
                userId: $userId
            );

            return $period->load(['closedByUser', 'reopenedByUser']);
        });
    }
}
