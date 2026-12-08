<?php

namespace App\Features\MonthEnd\Models;

use App\Features\Auth\Models\User;
use App\Features\MonthEnd\Enums\ReconciliationMatchStatus;
use App\Features\Product\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @mixin \Illuminate\Database\Eloquent\Builder
 */
class InventoryPeriodReconciliationItem extends Model
{
    protected $table = 'inventory_period_reconciliation_items';

    protected $fillable = [
        'reconciliation_id',
        'product_id',
        'sku',
        'plu',
        'item_name',
        'product_exists_in_master',
        'match_status',
        'pdf_opening_qty',
        'pdf_in_ho_qty',
        'pdf_in_supplier_qty',
        'pdf_in_mutation_qty',
        'pdf_in_qty',
        'pdf_out_user_qty',
        'pdf_out_mutation_qty',
        'pdf_out_return_qty',
        'pdf_out_qty',
        'pdf_adjustment_qty',
        'pdf_closing_qty',
        'pdf_opening_rp',
        'pdf_in_rp',
        'pdf_out_rp',
        'pdf_adjustment_rp',
        'pdf_closing_rp',
        'pdf_unit_price',
        'sys_opening_qty',
        'sys_in_qty',
        'sys_out_qty',
        'sys_adjustment_qty',
        'sys_closing_qty',
        'sys_unit_price',
        'sys_opening_rp',
        'sys_in_rp',
        'sys_out_rp',
        'sys_adjustment_rp',
        'sys_closing_rp',
        'diff_opening_qty',
        'diff_in_qty',
        'diff_out_qty',
        'diff_adjustment_qty',
        'diff_closing_qty',
        'diff_closing_rp',
        'price_synced_at',
        'price_synced_by',
    ];

    protected $casts = [
        'product_exists_in_master' => 'boolean',
        'match_status' => ReconciliationMatchStatus::class,
        'pdf_opening_qty' => 'decimal:4',
        'pdf_in_ho_qty' => 'decimal:4',
        'pdf_in_supplier_qty' => 'decimal:4',
        'pdf_in_mutation_qty' => 'decimal:4',
        'pdf_in_qty' => 'decimal:4',
        'pdf_out_user_qty' => 'decimal:4',
        'pdf_out_mutation_qty' => 'decimal:4',
        'pdf_out_return_qty' => 'decimal:4',
        'pdf_out_qty' => 'decimal:4',
        'pdf_adjustment_qty' => 'decimal:4',
        'pdf_closing_qty' => 'decimal:4',
        'pdf_opening_rp' => 'decimal:2',
        'pdf_in_rp' => 'decimal:2',
        'pdf_out_rp' => 'decimal:2',
        'pdf_adjustment_rp' => 'decimal:2',
        'pdf_closing_rp' => 'decimal:2',
        'pdf_unit_price' => 'decimal:2',
        'sys_opening_qty' => 'decimal:4',
        'sys_in_qty' => 'decimal:4',
        'sys_out_qty' => 'decimal:4',
        'sys_adjustment_qty' => 'decimal:4',
        'sys_closing_qty' => 'decimal:4',
        'sys_unit_price' => 'decimal:2',
        'sys_opening_rp' => 'decimal:2',
        'sys_in_rp' => 'decimal:2',
        'sys_out_rp' => 'decimal:2',
        'sys_adjustment_rp' => 'decimal:2',
        'sys_closing_rp' => 'decimal:2',
        'diff_opening_qty' => 'decimal:4',
        'diff_in_qty' => 'decimal:4',
        'diff_out_qty' => 'decimal:4',
        'diff_adjustment_qty' => 'decimal:4',
        'diff_closing_qty' => 'decimal:4',
        'diff_closing_rp' => 'decimal:2',
        'price_synced_at' => 'datetime',
    ];

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(InventoryPeriodReconciliation::class, 'reconciliation_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function priceSyncedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'price_synced_by');
    }
}
