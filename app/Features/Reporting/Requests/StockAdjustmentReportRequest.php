<?php

namespace App\Features\Reporting\Requests;

use App\Features\Auth\Enums\PermissionCode;
use App\Features\Inventory\Enums\AdjustmentReason;
use App\Features\Reporting\Requests\Concerns\ValidatesReportDateRange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockAdjustmentReportRequest extends FormRequest
{
    use ValidatesReportDateRange;

    public function authorize(): bool
    {
        return $this->user() && $this->user()->can(PermissionCode::REPORTS_STOCK_ADJUSTMENTS_VIEW->value);
    }

    public function rules(): array
    {
        return [
            'location_id' => 'nullable|integer|exists:locations,id',
            'product_id' => 'nullable|integer|exists:products,id',
            'category_id' => 'nullable|integer|exists:categories,id',
            'unit_id' => 'nullable|integer|exists:units,id',
            'direction' => 'nullable|in:INCREASE,DECREASE',
            'reason_code' => ['nullable', Rule::enum(AdjustmentReason::class)],
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'search' => 'nullable|string|max:100',
            'sort_by' => 'nullable|string|in:posted_at,adjustment_date,adjustment_number,id',
            'sort_order' => 'nullable|string|in:asc,desc,ASC,DESC',
            'per_page' => 'nullable|integer|min:1|max:100',
            'format' => 'nullable|string|in:csv,xlsx,CSV,XLSX',
        ];
    }
}
