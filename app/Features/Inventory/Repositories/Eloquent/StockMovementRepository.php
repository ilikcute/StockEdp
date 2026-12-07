<?php

namespace App\Features\Inventory\Repositories\Eloquent;

use App\Features\Inventory\Enums\MovementType;
use App\Features\Inventory\Models\StockMovement;
use App\Features\Inventory\Repositories\Contracts\StockMovementRepositoryInterface;
use Carbon\CarbonImmutable;

class StockMovementRepository implements StockMovementRepositoryInterface
{
    public function create(array $data): StockMovement
    {
        return StockMovement::create($data);
    }

    public function getPaginatedMovements(array $filters, string $sortField = 'created_at', string $sortDirection = 'desc', int $perPage = 15)
    {
        $query = StockMovement::with(['product', 'location', 'creator']);

        $allowedLocations = auth()->user() ? auth()->user()->getAllowedLocationIds() : [];
        $query->whereIn('location_id', $allowedLocations);

        if (! empty($filters['product_id'])) {
            $query->where('product_id', $filters['product_id']);
        }

        if (! empty($filters['location_id'])) {
            $query->where('location_id', $filters['location_id']);
        }

        if (! empty($filters['movement_type'])) {
            if ($filters['movement_type'] === MovementType::RECEIPT->value) {
                $query->whereIn('movement_type', [
                    MovementType::RECEIPT->value,
                    MovementType::RECEIPT_GA->value,
                ]);
            } else {
                $query->where('movement_type', $filters['movement_type']);
            }
        }

        if (! empty($filters['start_date'])) {
            $start = CarbonImmutable::parse($filters['start_date'])->startOfDay()->format('Y-m-d H:i:s');
            $query->where('occurred_at', '>=', $start);
        }

        if (! empty($filters['end_date'])) {
            $end = CarbonImmutable::parse($filters['end_date'])->endOfDay()->format('Y-m-d H:i:s');
            $query->where('occurred_at', '<=', $end);
        }

        if (! empty($filters['search'])) {
            $search = addcslashes(trim((string) $filters['search']), '%_\\');
            $query->where(function ($q) use ($search) {
                $q->where('reference_number', 'like', "%{$search}%")
                    ->orWhereHas('product', function ($pq) use ($search) {
                        $pq->where('name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%")
                            ->orWhere('barcode', 'like', "%{$search}%");
                    });
            });
        }

        $allowedSorts = ['id', 'occurred_at', 'created_at', 'quantity'];
        $sortField = in_array($sortField, $allowedSorts, true) ? $sortField : 'created_at';
        $sortDirection = strtolower($sortDirection) === 'asc' ? 'asc' : 'desc';
        $perPage = max(1, min(100, $perPage));

        return $query->orderBy($sortField, $sortDirection)->paginate($perPage);
    }
}
