<?php

namespace App\Features\Inventory\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockReceiptResource extends JsonResource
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
            'receipt_number' => $this->receipt_number,
            'memo_number' => $this->memo_number,
            'source_type' => $this->source_type ?? 'GA_PROCUREMENT',
            'supplier_id' => $this->supplier_id,
            'status' => $this->status,
            'date' => $this->date ? $this->date->format('Y-m-d') : null,
            'notes' => $this->notes,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'supplier' => [
                'id' => $this->supplier->id ?? null,
                'name' => $this->supplier->name ?? null,
                'code' => $this->supplier->code ?? null,
            ],

            'creator' => [
                'id' => $this->creator->id ?? null,
                'name' => $this->creator->name ?? null,
            ],

            'items_count' => $this->relationLoaded('items') ? $this->items->count() : (int) ($this->items_count ?? 0),
            'total_quantity' => $this->relationLoaded('items')
                ? (string) $this->items->reduce(fn ($sum, $i) => bcadd($sum, (string) $i->quantity, 4), '0.0000')
                : (string) ($this->total_quantity ?? '0.0000'),
            'total_amount' => $this->whenLoaded(
                'items',
                fn () => (float) $this->items->reduce(
                    fn ($sum, $i) => bcadd($sum, bcmul((string) $i->quantity, (string) ($i->product?->unit_price ?? '0'), 2), 2),
                    '0.00'
                )
            ),
            'items' => StockReceiptItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
