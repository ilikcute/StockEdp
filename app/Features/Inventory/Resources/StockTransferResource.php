<?php

namespace App\Features\Inventory\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockTransferResource extends JsonResource
{
    /**
     * Create a new resource instance.
     *
     * @param  mixed  $resource
     */
    public function __construct($resource = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transfer_number' => $this->transfer_number,
            'origin_location_id' => $this->origin_location_id,
            'destination_location_id' => $this->destination_location_id,
            'origin_location_code' => $this->whenLoaded('originLocation', fn () => $this->originLocation?->code),
            'origin_location_name' => $this->whenLoaded('originLocation', fn () => $this->originLocation->name),
            'destination_location_code' => $this->whenLoaded('destinationLocation', fn () => $this->destinationLocation?->code),
            'destination_location_name' => $this->whenLoaded('destinationLocation', fn () => $this->destinationLocation->name),
            'status' => $this->status?->value,
            'transfer_type' => $this->transfer_type?->value ?? 'TRANSFER',
            'transfer_date' => $this->transfer_date?->format('Y-m-d'),
            'notes' => $this->notes,
            'items_count' => $this->relationLoaded('items') ? $this->items->count() : (int) ($this->items_count ?? 0),
            'total_quantity' => $this->relationLoaded('items')
                ? (string) $this->items->reduce(fn ($sum, $i) => bcadd($sum, (string) $i->quantity, 4), '0.0000')
                : (string) ($this->total_quantity ?? '0.0000'),
            'items' => StockTransferItemResource::collection($this->whenLoaded('items')),
            'total_amount' => $this->whenLoaded('items', function () {
                return (float) $this->items->reduce(function ($carry, $item) {
                    $price = (string) ($item->product?->unit_price ?? '0');
                    $itemTotal = bcmul($price, (string) $item->quantity, 2);

                    return bcadd((string) $carry, $itemTotal, 2);
                }, '0');
            }),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator->name),
            'sent_at' => $this->sent_at?->format('Y-m-d H:i:s'),
            'received_at' => $this->received_at?->format('Y-m-d H:i:s'),
            'canceled_at' => $this->canceled_at?->format('Y-m-d H:i:s'),
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}
