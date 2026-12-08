<?php

namespace App\Features\MonthEnd\Models;

use App\Features\Auth\Models\User;
use App\Features\Category\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @mixin Builder
 */
class InventoryPeriodReconciliation extends Model
{
    protected $table = 'inventory_period_reconciliations';

    protected $fillable = [
        'inventory_period_id',
        'reconciliation_scope',
        'start_date',
        'cutoff_date',
        'category_id',
        'uploaded_by',
        'uploaded_at',
        'source_filename',
        'pdf_branch_label',
        'pdf_period_label',
        'pdf_period_matches',
        'status',
        'is_stale',
        'summary_json',
        'parsed_pdf_payload',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'cutoff_date' => 'date',
        'uploaded_at' => 'datetime',
        'pdf_period_matches' => 'boolean',
        'is_stale' => 'boolean',
        'summary_json' => 'array',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(InventoryPeriod::class, 'inventory_period_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function uploadedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryPeriodReconciliationItem::class, 'reconciliation_id');
    }

    /**
     * Encode parsed PDF rows compactly so long-term DB storage handles 1,500+ rows cleanly.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function encodePdfRows(array $rows): string
    {
        $json = json_encode($rows, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return '[]';
        }

        if (function_exists('gzcompress')) {
            $compressed = gzcompress($json, 6);
            if ($compressed !== false) {
                return 'gz:'.base64_encode($compressed);
            }
        }

        return $json;
    }

    /**
     * Decode stored full PDF rows regardless of compressed or plain JSON storage.
     *
     * @return array<int, array<string, mixed>>
     */
    public function decodePdfRows(): array
    {
        $payload = (string) ($this->parsed_pdf_payload ?? '');
        if ($payload === '') {
            return [];
        }

        if (str_starts_with($payload, 'gz:') && function_exists('gzuncompress')) {
            $binary = base64_decode(substr($payload, 3), true);
            if ($binary !== false) {
                $inflated = @gzuncompress($binary);
                if (is_string($inflated)) {
                    $decoded = json_decode($inflated, true);

                    return is_array($decoded) ? $decoded : [];
                }
            }
        }

        $decoded = json_decode($payload, true);

        return is_array($decoded) ? $decoded : [];
    }
}
