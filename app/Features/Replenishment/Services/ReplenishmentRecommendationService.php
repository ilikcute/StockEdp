<?php

namespace App\Features\Replenishment\Services;

use App\Features\Replenishment\DTOs\ReplenishmentFilterData;
use App\Features\Replenishment\Enums\ReplenishmentPriority;
use App\Features\Replenishment\Enums\ReplenishmentRecommendationType;
use App\Features\Replenishment\Repositories\Contracts\ReplenishmentRepositoryInterface;
use App\Shared\Exceptions\DomainException;
use Illuminate\Auth\Access\AuthorizationException;

class ReplenishmentRecommendationService
{
    public function __construct(
        private readonly ReplenishmentRepositoryInterface $repository
    ) {}

    public function getRecommendations(array $allowedLocationIds, ReplenishmentFilterData $filters): array
    {
        $isGlobal = $filters->isGlobal();
        $targetState = $this->resolveTargetContext($allowedLocationIds, $filters, $isGlobal);
        $candidates = $this->repository->getLowStockCandidates($allowedLocationIds, $filters);

        if ($candidates->isEmpty()) {
            return $this->emptyRecommendationResponse($filters);
        }

        $productIds = $candidates->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        $pendingInbounds = $this->repository->getPendingInboundQuantities($filters->locationId, $productIds, $allowedLocationIds);
        $sourceBalances = $isGlobal
            ? []
            : $this->repository->getCandidateSourceBalances($filters->locationId, $allowedLocationIds, $productIds);

        $allRecommendations = [];
        foreach ($candidates as $item) {
            $productId = (int) $item->product_id;
            $allRecommendations[] = $this->buildRecommendationItem(
                item: $item,
                pendingInboundRaw: $pendingInbounds[$productId] ?? '0',
                productSources: $sourceBalances[$productId] ?? [],
                targetState: $targetState,
                isGlobal: $isGlobal
            );
        }

        $summary = $this->summarizeRecommendations($allRecommendations);

        $filtered = $allRecommendations;
        if (! empty($filters->recommendationType)) {
            $filtered = array_values(array_filter(
                $allRecommendations,
                fn (array $rec): bool => $rec['recommendation_type'] === $filters->recommendationType
            ));
        }

        return $this->sortAndPaginateRecommendations($filtered, $filters, $summary);
    }

    /**
     * @param  array<int>  $allowedLocationIds
     * @return array{target_context: array<string, mixed>, is_frozen: bool, actionable: bool, blocked_reason: ?string}
     */
    private function resolveTargetContext(array $allowedLocationIds, ReplenishmentFilterData $filters, bool $isGlobal): array
    {
        if ($isGlobal) {
            $activeCount = count($this->repository->getActiveAllowedLocationIds($allowedLocationIds));

            return [
                'target_context' => [
                    'id' => null,
                    'code' => 'GLOBAL',
                    'name' => 'Semua Lokasi Global (Barang Baik)',
                    'is_global' => true,
                    'location_count' => $activeCount,
                ],
                'is_frozen' => false,
                'actionable' => false,
                'blocked_reason' => null,
            ];
        }

        $targetLocation = $this->repository->getLocation($filters->locationId);
        $isTargetFrozen = $this->repository->isLocationFrozen($filters->locationId);

        return [
            'target_context' => $targetLocation ? [
                'id' => (int) $targetLocation->id,
                'code' => (string) $targetLocation->code,
                'name' => (string) $targetLocation->name,
                'is_global' => false,
            ] : [
                'id' => $filters->locationId,
                'code' => '',
                'name' => '',
                'is_global' => false,
            ],
            'is_frozen' => $isTargetFrozen,
            'actionable' => ! $isTargetFrozen,
            'blocked_reason' => $isTargetFrozen ? 'TARGET_LOCATION_FROZEN' : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyRecommendationResponse(ReplenishmentFilterData $filters): array
    {
        return [
            'data' => [],
            'summary' => [
                'low_stock_product_count' => 0,
                'inbound_covered_count' => 0,
                'internal_transfer_count' => 0,
                'mixed_count' => 0,
                'external_reorder_count' => 0,
                'critical_product_count' => 0,
            ],
            'meta' => [
                'current_page' => $filters->page,
                'from' => null,
                'last_page' => 1,
                'per_page' => $filters->perPage,
                'to' => null,
                'total' => 0,
            ],
            'links' => [
                'first' => null,
                'last' => null,
                'prev' => null,
                'next' => null,
            ],
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<int, object>  $productSources
     * @param  array{target_context: array<string, mixed>, is_frozen: bool, actionable: bool, blocked_reason: ?string}  $targetState
     * @return array<string, mixed>
     */
    private function buildRecommendationItem(
        object $item,
        string $pendingInboundRaw,
        array $productSources,
        array $targetState,
        bool $isGlobal
    ): array {
        $productId = (int) $item->product_id;
        $onHandQuantity = bcadd((string) $item->on_hand_quantity, '0', 4);
        $minimumStock = bcadd((string) $item->minimum_stock, '0', 4);
        $grossShortageQuantity = bcadd((string) $item->gross_shortage_quantity, '0', 4);
        $pendingInboundQuantity = bcadd($pendingInboundRaw, '0', 4);

        $priority = bccomp($onHandQuantity, '0.0000', 4) <= 0
            ? ReplenishmentPriority::CRITICAL->value
            : ReplenishmentPriority::WARNING->value;

        if (bccomp($pendingInboundQuantity, $grossShortageQuantity, 4) >= 0) {
            $netReplenishmentNeed = '0.0000';
            $recommendationType = ReplenishmentRecommendationType::INBOUND_COVERED->value;
            $internalReplenishmentQuantity = '0.0000';
            $externalReorderQuantity = '0.0000';
            $sourceAllocations = [];
        } elseif ($isGlobal) {
            // Dalam mode global, seluruh lokasi aktif sudah diagregasi menjadi 1 kebutuhan order terpusat
            $netReplenishmentNeed = bcsub($grossShortageQuantity, $pendingInboundQuantity, 4);
            $recommendationType = ReplenishmentRecommendationType::EXTERNAL_REORDER->value;
            $internalReplenishmentQuantity = '0.0000';
            $externalReorderQuantity = $netReplenishmentNeed;
            $sourceAllocations = [];
        } else {
            $netReplenishmentNeed = bcsub($grossShortageQuantity, $pendingInboundQuantity, 4);
            [$sourceAllocations, $internalReplenishmentQuantity, $externalReorderQuantity, $recommendationType] =
                $this->allocateFromSources($netReplenishmentNeed, $productSources);
        }

        return [
            'product_id' => $productId,
            'sku' => (string) $item->sku,
            'barcode' => $item->barcode !== null ? (string) $item->barcode : null,
            'product_name' => (string) $item->product_name,
            'category_name' => (string) ($item->category_name ?? '-'),
            'unit_name' => (string) ($item->unit_name ?? '-'),
            'target_location' => $targetState['target_context'],
            'target_is_frozen' => $targetState['is_frozen'],
            'on_hand_quantity' => $onHandQuantity,
            'minimum_stock' => $minimumStock,
            'gross_shortage_quantity' => $grossShortageQuantity,
            'pending_inbound_quantity' => $pendingInboundQuantity,
            'net_replenishment_need' => $netReplenishmentNeed,
            'recommendation_type' => $recommendationType,
            'priority' => $priority,
            'internal_replenishment_quantity' => $internalReplenishmentQuantity,
            'external_reorder_quantity' => $externalReorderQuantity,
            'source_allocations' => $sourceAllocations,
            'actionable' => $targetState['actionable'],
            'blocked_reason' => $targetState['blocked_reason'],
        ];
    }

    /**
     * @param  array<int, object>  $productSources
     * @return array{0: array<int, array<string, mixed>>, 1: string, 2: string, 3: string}
     */
    private function allocateFromSources(string $netReplenishmentNeed, array $productSources): array
    {
        $sourceCandidates = [];
        foreach ($productSources as $src) {
            $srcOnHand = bcadd((string) $src->source_on_hand_quantity, '0', 4);
            $srcMin = bcadd((string) $src->source_minimum_stock, '0', 4);

            if (bccomp($srcOnHand, $srcMin, 4) > 0) {
                $sourceCandidates[] = [
                    'source_location_id' => (int) $src->location_id,
                    'source_location_code' => (string) $src->location_code,
                    'source_location_name' => (string) $src->location_name,
                    'source_on_hand_quantity' => $srcOnHand,
                    'source_minimum_stock' => $srcMin,
                    'available_surplus_quantity' => bcsub($srcOnHand, $srcMin, 4),
                ];
            }
        }

        usort($sourceCandidates, function (array $a, array $b): int {
            $cmp = bccomp($b['available_surplus_quantity'], $a['available_surplus_quantity'], 4);

            return $cmp !== 0 ? $cmp : ($a['source_location_id'] <=> $b['source_location_id']);
        });

        $remainingNeed = $netReplenishmentNeed;
        $sourceAllocations = [];

        foreach ($sourceCandidates as $cand) {
            if (bccomp($remainingNeed, '0.0000', 4) <= 0) {
                break;
            }

            $alloc = bccomp($cand['available_surplus_quantity'], $remainingNeed, 4) >= 0
                ? $remainingNeed
                : $cand['available_surplus_quantity'];

            $cand['suggested_transfer_quantity'] = $alloc;
            $sourceAllocations[] = $cand;
            $remainingNeed = bcsub($remainingNeed, $alloc, 4);
        }

        $internalQty = bcsub($netReplenishmentNeed, $remainingNeed, 4);
        $externalQty = bccomp($remainingNeed, '0.0000', 4) > 0 ? $remainingNeed : '0.0000';

        if (bccomp($externalQty, '0.0000', 4) === 0) {
            $type = ReplenishmentRecommendationType::INTERNAL_TRANSFER->value;
        } elseif (bccomp($internalQty, '0.0000', 4) > 0) {
            $type = ReplenishmentRecommendationType::MIXED->value;
        } else {
            $type = ReplenishmentRecommendationType::EXTERNAL_REORDER->value;
        }

        return [$sourceAllocations, $internalQty, $externalQty, $type];
    }

    /**
     * @param  array<int, array<string, mixed>>  $recommendations
     * @return array<string, int>
     */
    private function summarizeRecommendations(array $recommendations): array
    {
        $summary = [
            'low_stock_product_count' => count($recommendations),
            'inbound_covered_count' => 0,
            'internal_transfer_count' => 0,
            'mixed_count' => 0,
            'external_reorder_count' => 0,
            'critical_product_count' => 0,
        ];

        foreach ($recommendations as $rec) {
            if ($rec['priority'] === ReplenishmentPriority::CRITICAL->value) {
                $summary['critical_product_count']++;
            }
            match ($rec['recommendation_type']) {
                ReplenishmentRecommendationType::INBOUND_COVERED->value => $summary['inbound_covered_count']++,
                ReplenishmentRecommendationType::INTERNAL_TRANSFER->value => $summary['internal_transfer_count']++,
                ReplenishmentRecommendationType::MIXED->value => $summary['mixed_count']++,
                ReplenishmentRecommendationType::EXTERNAL_REORDER->value => $summary['external_reorder_count']++,
                default => null,
            };
        }

        return $summary;
    }

    /**
     * @param  array<int, array<string, mixed>>  $filtered
     * @param  array<string, int>  $summary
     * @return array<string, mixed>
     */
    private function sortAndPaginateRecommendations(
        array $filtered,
        ReplenishmentFilterData $filters,
        array $summary
    ): array {
        $sortBy = $filters->sortBy;
        $sortOrder = strtolower($filters->sortOrder) === 'desc' ? -1 : 1;
        $numericSortFields = [
            'gross_shortage_quantity',
            'net_replenishment_need',
            'internal_replenishment_quantity',
            'on_hand_quantity',
            'minimum_stock',
        ];
        $priorityRank = [
            ReplenishmentPriority::CRITICAL->value => 1,
            ReplenishmentPriority::WARNING->value => 2,
        ];

        usort($filtered, function (array $a, array $b) use ($sortBy, $sortOrder, $numericSortFields, $priorityRank): int {
            if ($sortBy === 'priority') {
                $rankCmp = ($priorityRank[$a['priority']] ?? 99) <=> ($priorityRank[$b['priority']] ?? 99);
                if ($rankCmp !== 0) {
                    return $rankCmp * $sortOrder;
                }
            } elseif (in_array($sortBy, $numericSortFields, true)) {
                $cmp = bccomp((string) $a[$sortBy], (string) $b[$sortBy], 4);
                if ($cmp !== 0) {
                    return $cmp * $sortOrder;
                }
            } elseif (isset($a[$sortBy], $b[$sortBy])) {
                $cmp = strcmp((string) $a[$sortBy], (string) $b[$sortBy]);
                if ($cmp !== 0) {
                    return $cmp * $sortOrder;
                }
            }

            $secCmp = bccomp($b['net_replenishment_need'], $a['net_replenishment_need'], 4);

            return $secCmp !== 0 ? $secCmp : ($a['product_id'] <=> $b['product_id']);
        });

        $total = count($filtered);
        $perPage = max(1, $filters->perPage);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $filters->page), $lastPage);
        $offset = ($page - 1) * $perPage;
        $pagedData = array_slice($filtered, $offset, $perPage);

        return [
            'data' => $pagedData,
            'summary' => $summary,
            'meta' => [
                'current_page' => $page,
                'from' => $total > 0 ? $offset + 1 : null,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'to' => $total > 0 ? min($offset + count($pagedData), $total) : null,
                'total' => $total,
            ],
            'links' => [
                'first' => 1,
                'last' => $lastPage,
                'prev' => $page > 1 ? $page - 1 : null,
                'next' => $page < $lastPage ? $page + 1 : null,
            ],
            'generated_at' => now()->toIso8601String(),
        ];
    }

    public function validateAction(array $allowedLocationIds, int $targetLocationId, array $items): array
    {
        if (! in_array($targetLocationId, $allowedLocationIds, true)) {
            throw new AuthorizationException('Lokasi tujuan di luar hak akses Anda.');
        }

        $targetLocation = $this->repository->getLocation($targetLocationId);
        if (! $targetLocation || ! $targetLocation->is_active) {
            throw new DomainException('Lokasi tujuan tidak ditemukan atau tidak aktif.', 422);
        }

        if ($this->repository->isLocationFrozen($targetLocationId)) {
            throw new DomainException('Lokasi tujuan saat ini sedang dalam proses pembekuan persediaan (Stock Opname).', 409);
        }

        $productIds = array_unique(array_map(fn ($i) => (int) $i['product_id'], $items));
        $products = $this->repository->getProducts($productIds)->keyBy('id');

        $pendingInbounds = $this->repository->getPendingInboundQuantities($targetLocationId, $productIds);

        $validatedItems = [];

        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $sourceLocationId = (int) $item['source_location_id'];
            $requestedQty = bcadd((string) $item['requested_quantity'], '0', 4);

            if (! in_array($sourceLocationId, $allowedLocationIds, true)) {
                throw new AuthorizationException("Lokasi asal (ID: {$sourceLocationId}) di luar hak akses Anda.");
            }

            $sourceLocation = $this->repository->getLocation($sourceLocationId);
            if (! $sourceLocation || ! $sourceLocation->is_active) {
                throw new DomainException("Lokasi asal (ID: {$sourceLocationId}) tidak ditemukan atau tidak aktif.", 422);
            }

            if ($this->repository->isLocationFrozen($sourceLocationId)) {
                throw new DomainException("Lokasi asal '{$sourceLocation->name}' saat ini sedang dalam proses pembekuan persediaan (Stock Opname).", 409);
            }

            $product = $products->get($productId);
            if (! $product || ! $product->is_active) {
                $name = $product ? $product->name : "ID: {$productId}";
                throw new DomainException("Produk '{$name}' tidak ditemukan atau nonaktif.", 422);
            }

            // Target live calculations
            $targetOnHand = $this->repository->getInventoryBalanceQuantity($targetLocationId, $productId);
            $targetMinStock = bcadd((string) $product->minimum_stock, '0', 4);
            $pendingInbound = bcadd($pendingInbounds[$productId] ?? '0', '0', 4);

            $grossShortage = bccomp($targetMinStock, $targetOnHand, 4) > 0
                ? bcsub($targetMinStock, $targetOnHand, 4)
                : '0.0000';

            $liveNetNeed = bccomp($grossShortage, $pendingInbound, 4) > 0
                ? bcsub($grossShortage, $pendingInbound, 4)
                : '0.0000';

            if (bccomp($liveNetNeed, '0.0000', 4) <= 0) {
                throw new DomainException(
                    "Kebutuhan persediaan produk '{$product->name}' di lokasi '{$targetLocation->name}' telah terpenuhi oleh transaksi terbaru (Net Need: 0.0000).",
                    409
                );
            }

            // Source live calculations
            $sourceOnHand = $this->repository->getInventoryBalanceQuantity($sourceLocationId, $productId);
            $sourceMinStock = $targetMinStock; // Product minimum stock is global on product model

            $liveSourceSurplus = bccomp($sourceOnHand, $sourceMinStock, 4) > 0
                ? bcsub($sourceOnHand, $sourceMinStock, 4)
                : '0.0000';

            if (bccomp($liveSourceSurplus, '0.0000', 4) <= 0) {
                throw new DomainException(
                    "Gudang asal '{$sourceLocation->name}' tidak lagi memiliki surplus untuk produk '{$product->name}' (On Hand: {$sourceOnHand}, Min Stock: {$sourceMinStock}).",
                    409
                );
            }

            if (bccomp($requestedQty, $liveSourceSurplus, 4) > 0) {
                throw new DomainException(
                    "Kuantitas yang diminta ({$requestedQty}) melebihi surplus aktual yang tersedia di gudang asal '{$sourceLocation->name}' ({$liveSourceSurplus}).",
                    409
                );
            }

            $validatedItems[] = [
                'product_id' => $productId,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'source_location_id' => $sourceLocationId,
                'source_location_code' => $sourceLocation->code,
                'source_location_name' => $sourceLocation->name,
                'target_location_id' => $targetLocationId,
                'target_location_code' => $targetLocation->code,
                'target_location_name' => $targetLocation->name,
                'requested_quantity' => $requestedQty,
                'target_on_hand_quantity' => $targetOnHand,
                'target_minimum_stock' => $targetMinStock,
                'target_net_need' => $liveNetNeed,
                'source_available_surplus' => $liveSourceSurplus,
            ];
        }

        return [
            'valid' => true,
            'code' => 'VALID',
            'message' => 'Rekomendasi transfer valid dan siap diproses.',
            'target_location' => [
                'id' => $targetLocation->id,
                'code' => $targetLocation->code,
                'name' => $targetLocation->name,
            ],
            'items' => $validatedItems,
            'validated_at' => now()->toIso8601String(),
        ];
    }

    public function getFilterOptions(array $allowedLocationIds): array
    {
        return $this->repository->getFilterOptions($allowedLocationIds);
    }
}
