<?php

namespace App\Features\MonthEnd\Enums;

enum ReconciliationMatchStatus: string
{
    case MATCH = 'MATCH';
    case PRICE_DIFF_ONLY = 'PRICE_DIFF_ONLY';
    case QTY_DIFF = 'QTY_DIFF';
    case ONLY_IN_PDF = 'ONLY_IN_PDF';
    case ONLY_IN_STOCKEDP = 'ONLY_IN_STOCKEDP';

    public function label(): string
    {
        return match ($this) {
            self::MATCH => 'Cocok (Match)',
            self::PRICE_DIFF_ONLY => 'Beda Harga (Qty Match)',
            self::QTY_DIFF => 'Selisih Qty',
            self::ONLY_IN_PDF => 'Hanya di PDF',
            self::ONLY_IN_STOCKEDP => 'Hanya di StockEdp',
        };
    }
}
