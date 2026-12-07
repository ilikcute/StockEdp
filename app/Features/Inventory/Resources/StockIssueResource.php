<?php

namespace App\Features\Inventory\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockIssueResource extends JsonResource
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
            'issue_number' => $this->issue_number,
            'purpose' => $this->purpose,
            'department_id' => $this->department_id,
            'department' => $this->department ? [
                'id' => $this->department->id,
                'code' => $this->department->code,
                'name' => $this->department->name,
            ] : null,
            'status' => $this->status->value,
            'date' => $this->date ? $this->date->format('Y-m-d') : null,
            'notes' => $this->notes,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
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
            'items' => StockIssueItemResource::collection($this->whenLoaded('items')),
            'creator' => [
                'id' => $this->creator->id ?? null,
                'name' => $this->creator->name ?? null,
            ],
        ];
    }
}
