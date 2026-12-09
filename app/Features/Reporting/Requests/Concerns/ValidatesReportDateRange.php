<?php

namespace App\Features\Reporting\Requests\Concerns;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Validation\Validator;

trait ValidatesReportDateRange
{
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateReportDateRange($validator);
        });
    }

    protected function validateReportDateRange(Validator $validator, int $maxDays = 366): void
    {
        if (! $this->filled('start_date') || ! $this->filled('end_date')) {
            return;
        }

        if ($validator->errors()->hasAny(['start_date', 'end_date'])) {
            return;
        }

        try {
            $start = CarbonImmutable::parse((string) $this->input('start_date'), 'Asia/Jakarta');
            $end = CarbonImmutable::parse((string) $this->input('end_date'), 'Asia/Jakarta');
        } catch (InvalidFormatException) {
            return;
        }

        if ($start->diffInDays($end) > $maxDays) {
            $validator->errors()->add('end_date', "Rentang tanggal tidak boleh melebihi {$maxDays} hari.");
        }
    }
}
