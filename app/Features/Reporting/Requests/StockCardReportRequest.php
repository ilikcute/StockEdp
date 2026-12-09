<?php

namespace App\Features\Reporting\Requests;

use App\Features\Auth\Enums\PermissionCode;
use App\Features\Reporting\Requests\Concerns\ValidatesReportDateRange;
use Illuminate\Foundation\Http\FormRequest;

class StockCardReportRequest extends FormRequest
{
    use ValidatesReportDateRange;

    public function authorize(): bool
    {
        return $this->user() && $this->user()->can(PermissionCode::REPORTS_STOCK_CARD_VIEW->value);
    }

    public function rules(): array
    {
        return [
            'product_id' => 'required|integer|exists:products,id',
            'location_id' => 'required|integer|exists:locations,id',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'per_page' => 'nullable|integer|min:1|max:100',
            'format' => 'nullable|string|in:csv,xlsx,CSV,XLSX',
        ];
    }
}
