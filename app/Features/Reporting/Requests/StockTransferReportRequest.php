<?php

namespace App\Features\Reporting\Requests;

use App\Features\Auth\Enums\PermissionCode;
use App\Features\Reporting\Requests\Concerns\ValidatesReportDateRange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StockTransferReportRequest extends FormRequest
{
    use ValidatesReportDateRange;

    public function authorize(): bool
    {
        return $this->user() && $this->user()->can(PermissionCode::REPORTS_STOCK_TRANSFERS_VIEW->value);
    }

    public function rules(): array
    {
        return [
            'date_basis' => 'nullable|in:SENT_AT,RECEIVED_AT',
            'status' => 'nullable|in:IN_TRANSIT,RECEIVED,DISCREPANCY',
            'origin_location_id' => 'nullable|integer|exists:locations,id',
            'destination_location_id' => 'nullable|integer|exists:locations,id',
            'product_id' => 'nullable|integer|exists:products,id',
            'category_id' => 'nullable|integer|exists:categories,id',
            'unit_id' => 'nullable|integer|exists:units,id',
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'search' => 'nullable|string|max:100',
            'sort_by' => 'nullable|string|in:sent_at,received_at,transfer_number,id',
            'sort_order' => 'nullable|string|in:asc,desc,ASC,DESC',
            'per_page' => 'nullable|integer|min:1|max:100',
            'format' => 'nullable|string|in:csv,xlsx,CSV,XLSX',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('status') === 'IN_TRANSIT' && $this->input('date_basis') === 'RECEIVED_AT') {
                $validator->errors()->add('date_basis', 'Status IN_TRANSIT tidak memiliki tanggal received_at. Pilih date_basis=SENT_AT.');
            }

            $this->validateReportDateRange($validator);
        });
    }
}
