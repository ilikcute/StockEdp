<?php

namespace App\Features\MonthEnd\Services;

use App\Features\MonthEnd\Enums\ReconciliationMatchStatus;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliation;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliationItem;
use App\Features\Reporting\Exports\XlsxStreamWriter;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

class BrCabangReconciliationExportService
{
    /**
     * Ekspor workbook Excel 3 sheet dari hasil rekonsiliasi BR Cabang.
     */
    public function writeToStream(string $outputPath, InventoryPeriodReconciliation $reconciliation): void
    {
        $reconciliation->loadMissing(['period:id,period_key,month,year', 'uploadedByUser:id,name']);

        $writer = new Writer();
        $writer->openToFile($outputPath);

        $headerStyle = new Style(
            fontBold: true,
            fontSize: 11,
            fontColor: Color::WHITE,
            backgroundColor: '3730A3'
        );
        $metaLabelStyle = new Style(fontBold: true, fontSize: 10);

        $comparisonHeaders = [
            'PLU PDF',
            'SKU StockEdp',
            'Nama Barang',
            'Status Rekonsiliasi',
            'PDF Awal (Qty)',
            'PDF Masuk (Qty)',
            'PDF Keluar (Qty)',
            'PDF Adjust (Qty)',
            'PDF Akhir (Qty)',
            'PDF Akhir (Rp)',
            'PDF Harga Rata2',
            'StockEdp Awal (Qty)',
            'StockEdp Masuk (Qty)',
            'StockEdp Keluar (Qty)',
            'StockEdp Adjust (Qty)',
            'StockEdp Akhir (Qty)',
            'StockEdp Akhir (Rp)',
            'StockEdp Harga Satuan',
            'Selisih Awal (Qty)',
            'Selisih Masuk (Qty)',
            'Selisih Keluar (Qty)',
            'Selisih Adjust (Qty)',
            'Selisih Akhir (Qty)',
            'Selisih Akhir (Rp)',
            'Master Produk',
        ];

        $allItems = $reconciliation->items()
            ->orderByRaw("CASE match_status WHEN 'QTY_DIFF' THEN 1 WHEN 'ONLY_IN_PDF' THEN 2 WHEN 'ONLY_IN_STOCKEDP' THEN 3 WHEN 'PRICE_DIFF_ONLY' THEN 4 ELSE 5 END")
            ->orderBy('plu', 'asc')
            ->orderBy('sku', 'asc')
            ->get();

        // Sheet 1: Ringkasan & Rekonsiliasi
        $sheet1 = $writer->getCurrentSheet();
        $sheet1->setName('Rekonsiliasi Perbandingan');

        $summary = $reconciliation->summary_json ?? [];
        $preamble = [
            ['Periode Tutup Buku', $reconciliation->period?->period_key ?? '-'],
            ['Cabang PDF', $reconciliation->pdf_branch_label ?? '-'],
            ['Periode PDF', $reconciliation->pdf_period_label ?? '-'],
            ['File Sumber PDF', $reconciliation->source_filename],
            ['Diunggah Oleh', $reconciliation->uploadedByUser?->name ?? 'Sistem'],
            ['Total Saldo Akhir PDF (Qty / Rp)', ($summary['pdf_totals']['qty']['closing'] ?? 0).' / '.($summary['pdf_totals']['rp']['closing'] ?? 0)],
            ['Total Saldo Akhir StockEdp GOOD (Qty / Rp)', ($summary['stockedp_totals']['qty']['closing'] ?? 0).' / '.($summary['stockedp_totals']['rp']['closing'] ?? 0)],
            ['Total Selisih Saldo Akhir (Qty / Rp)', ($summary['diff_closing_qty'] ?? 0).' / '.($summary['diff_closing_rp'] ?? 0)],
        ];

        $this->writePreamble($writer, $preamble, $metaLabelStyle);
        $this->writeTable($writer, $headerStyle, $comparisonHeaders, $this->mapComparisonRows($allItems));

        // Sheet 2: Data Lengkap PDF BR Cabang (1.563+ PLU bersih)
        $sheet2 = $writer->addNewSheetAndMakeItCurrent();
        $sheet2->setName('Data PDF BR Cabang');

        $pdfHeaders = [
            'No',
            'PLU',
            'Nama dan Spesifikasi',
            'Saldo Awal (Qty)',
            'In Dari HO (Qty)',
            'In Supplier (Qty)',
            'In Mutasi (Qty)',
            'Total In (Qty)',
            'Out Ke User (Qty)',
            'Out Mutasi (Qty)',
            'Out Retur (Qty)',
            'Total Out (Qty)',
            'Adjust (Qty)',
            'Saldo Akhir (Qty)',
            'Saldo Awal (Rp)',
            'Total In (Rp)',
            'Total Out (Rp)',
            'Adjust (Rp)',
            'Saldo Akhir (Rp)',
            'Harga Rata-Rata (Rp)',
        ];

        $pdfRows = $reconciliation->decodePdfRows();
        $this->writeTable($writer, $headerStyle, $pdfHeaders, $this->mapPdfRows($pdfRows));

        // Sheet 3: Selisih & Belum Terpetakan
        $sheet3 = $writer->addNewSheetAndMakeItCurrent();
        $sheet3->setName('Selisih & Belum Terpetakan');

        $discrepancyItems = $allItems->filter(function (InventoryPeriodReconciliationItem $item): bool {
            $status = $item->match_status instanceof ReconciliationMatchStatus
                ? $item->match_status
                : ReconciliationMatchStatus::tryFrom((string) $item->match_status);

            return $status !== ReconciliationMatchStatus::MATCH;
        });

        $this->writeTable($writer, $headerStyle, $comparisonHeaders, $this->mapComparisonRows($discrepancyItems));

        $writer->close();
    }

    /**
     * @param  array<int, array<int, string>>  $preamble
     */
    private function writePreamble(Writer $writer, array $preamble, Style $labelStyle): void
    {
        foreach ($preamble as [$label, $value]) {
            $writer->addRow(Row::fromValuesWithStyle([
                XlsxStreamWriter::sanitizeValue($label),
                XlsxStreamWriter::sanitizeValue($value),
            ], $labelStyle));
        }
        $writer->addRow(Row::fromValues(['']));
    }

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    private function writeTable(Writer $writer, Style $headerStyle, array $headers, iterable $rows): void
    {
        $sanitizedHeaders = array_map([XlsxStreamWriter::class, 'sanitizeHeader'], $headers);
        $writer->addRow(Row::fromValuesWithStyle($sanitizedHeaders, $headerStyle));

        foreach ($rows as $row) {
            $sanitizedRow = array_map([XlsxStreamWriter::class, 'sanitizeValue'], array_values($row));
            $writer->addRow(Row::fromValues($sanitizedRow));
        }
    }

    /**
     * @param  iterable<int, InventoryPeriodReconciliationItem>  $items
     * @return \Generator<int, array<int, mixed>>
     */
    private function mapComparisonRows(iterable $items): \Generator
    {
        foreach ($items as $item) {
            $status = $item->match_status instanceof ReconciliationMatchStatus
                ? $item->match_status
                : ReconciliationMatchStatus::tryFrom((string) $item->match_status);

            yield [
                $item->plu ?? '',
                $item->sku ?? '',
                $item->item_name,
                $status?->label() ?? (string) $item->match_status,
                (string) $item->pdf_opening_qty,
                (string) $item->pdf_in_qty,
                (string) $item->pdf_out_qty,
                (string) $item->pdf_adjustment_qty,
                (string) $item->pdf_closing_qty,
                (string) $item->pdf_closing_rp,
                (string) $item->pdf_unit_price,
                (string) $item->sys_opening_qty,
                (string) $item->sys_in_qty,
                (string) $item->sys_out_qty,
                (string) $item->sys_adjustment_qty,
                (string) $item->sys_closing_qty,
                (string) $item->sys_closing_rp,
                (string) $item->sys_unit_price,
                (string) $item->diff_opening_qty,
                (string) $item->diff_in_qty,
                (string) $item->diff_out_qty,
                (string) $item->diff_adjustment_qty,
                (string) $item->diff_closing_qty,
                (string) $item->diff_closing_rp,
                $item->product_exists_in_master ? 'Terdaftar' : 'Belum di Master',
            ];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $pdfRows
     * @return \Generator<int, array<int, mixed>>
     */
    private function mapPdfRows(array $pdfRows): \Generator
    {
        foreach ($pdfRows as $row) {
            yield [
                $row['row_no'] ?? '',
                $row['plu'] ?? '',
                $row['name'] ?? '',
                $row['opening_qty'] ?? '0.0000',
                $row['in_ho_qty'] ?? '0.0000',
                $row['in_supplier_qty'] ?? '0.0000',
                $row['in_mutation_qty'] ?? '0.0000',
                $row['in_qty'] ?? '0.0000',
                $row['out_user_qty'] ?? '0.0000',
                $row['out_mutation_qty'] ?? '0.0000',
                $row['out_return_qty'] ?? '0.0000',
                $row['out_qty'] ?? '0.0000',
                $row['adjustment_qty'] ?? '0.0000',
                $row['closing_qty'] ?? '0.0000',
                $row['opening_rp'] ?? '0.00',
                $row['in_rp'] ?? '0.00',
                $row['out_rp'] ?? '0.00',
                $row['adjustment_rp'] ?? '0.00',
                $row['closing_rp'] ?? '0.00',
                $row['unit_price'] ?? '0.00',
            ];
        }
    }
}
