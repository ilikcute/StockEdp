<?php

namespace App\Features\MonthEnd\Services;

use App\Shared\Exceptions\DomainException;
use Carbon\CarbonImmutable;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class BrCabangPdfParserService
{
    private const ROW_START_PATTERN = '/^(\d{1,6})\s+(\d{3,12})\s+(.+?)(?:\s+((?:-?[\d,]+\.\d{2}\s+){8}-?[\d,]+\.\d{2}))?$/';

    private const NUM9_PATTERN = '/^(-?[\d,]+\.\d{2})\s+(-?[\d,]+\.\d{2})\s+(-?[\d,]+\.\d{2})\s+(-?[\d,]+\.\d{2})\s+(-?[\d,]+\.\d{2})\s+(-?[\d,]+\.\d{2})\s+(-?[\d,]+\.\d{2})\s+(-?[\d,]+\.\d{2})\s+(-?[\d,]+\.\d{2})$/';

    private const JUMLAH_PATTERN = '/^Jumlah\s+((?:-?[\d,]+\.\d{2}\s+){8}-?[\d,]+\.\d{2})$/i';

    /**
     * Ekstrak dan parsing file PDF LPP BR Cabang memakai binary pdftotext -raw.
     *
     * @return array{
     *   branch_label: ?string,
     *   period_label: ?string,
     *   period_key: ?string,
     *   period_start: ?string,
     *   period_end: ?string,
     *   footer_qty: ?array<int, string>,
     *   footer_rp: ?array<int, string>,
     *   grand_totals_verified: bool,
     *   items: array<int, array<string, mixed>>
     * }
     */
    public function parseFile(string $pdfPath): array
    {
        if (! is_file($pdfPath) || ! is_readable($pdfPath)) {
            throw new DomainException('File PDF yang diunggah tidak dapat dibaca.', 422);
        }

        $rawText = $this->extractRawText($pdfPath);

        return $this->parseRawText($rawText);
    }

    /**
     * Parsing stream teks mentah (hasil pdftotext -raw) menjadi baris terstruktur dan tervalidasi.
     *
     * @return array{
     *   branch_label: ?string,
     *   period_label: ?string,
     *   period_key: ?string,
     *   period_start: ?string,
     *   period_end: ?string,
     *   footer_qty: ?array<int, string>,
     *   footer_rp: ?array<int, string>,
     *   grand_totals_verified: bool,
     *   items: array<int, array<string, mixed>>
     * }
     */
    public function parseRawText(string $rawText): array
    {
        $rawLines = preg_split("/\r\n|\n|\r/", $rawText) ?: [];
        $meta = $this->extractHeaderMetadata($rawLines);
        $footerTotals = $this->extractFooterTotals($rawLines);
        $cleanLines = $this->filterNoiseLines($rawLines, $meta['branch_label']);

        $items = [];
        $qtySums = array_fill(0, 9, '0.0000');
        $rpSums = array_fill(0, 9, '0.00');
        $expectedNo = 1;
        $lineCount = count($cleanLines);
        $i = 0;

        while ($i < $lineCount) {
            $line = $cleanLines[$i];
            if (! preg_match(self::ROW_START_PATTERN, $line, $match)) {
                $i++;

                continue;
            }

            $rowNo = (int) $match[1];
            if ($rowNo !== $expectedNo) {
                $i++;

                continue;
            }

            $plu = trim($match[2]);
            $nameParts = [trim($match[3])];
            $inlineNums = isset($match[4]) ? trim($match[4]) : '';
            $cursor = $i + 1;

            if ($inlineNums !== '') {
                $qtyValues = $this->parseNumericList($inlineNums, 4);
            } else {
                $qtyValues = null;
                $guard = 0;
                while ($cursor < $lineCount && $guard < 6) {
                    $candidate = $cleanLines[$cursor];
                    if (preg_match(self::NUM9_PATTERN, $candidate)) {
                        $qtyValues = $this->parseNumericList($candidate, 4);
                        $cursor++;
                        break;
                    }
                    $nameParts[] = trim($candidate);
                    $cursor++;
                    $guard++;
                }

                if ($qtyValues === null) {
                    throw new DomainException(
                        "Struktur PDF tidak valid pada item #{$rowNo} (PLU {$plu}): baris angka Qty tidak ditemukan.",
                        422
                    );
                }
            }

            if ($cursor >= $lineCount || ! preg_match(self::NUM9_PATTERN, $cleanLines[$cursor])) {
                throw new DomainException(
                    "Struktur PDF tidak valid pada item #{$rowNo} (PLU {$plu}): baris angka Rupiah tidak ditemukan.",
                    422
                );
            }

            $rpValues = $this->parseNumericList($cleanLines[$cursor], 2);
            $cursor++;

            $item = $this->buildItemRecord($rowNo, $plu, implode(' ', $nameParts), $qtyValues, $rpValues);
            $this->assertRowIntegrity($item);

            for ($k = 0; $k < 9; $k++) {
                $qtySums[$k] = bcadd($qtySums[$k], $qtyValues[$k], 4);
                $rpSums[$k] = bcadd($rpSums[$k], $rpValues[$k], 2);
            }

            $items[] = $item;
            $expectedNo++;
            $i = $cursor;
        }

        if (empty($items)) {
            throw new DomainException(
                'Tidak ada item persediaan BR Cabang yang berhasil diekstrak dari file PDF ini.',
                422
            );
        }

        $grandTotalsVerified = false;
        if ($footerTotals !== null) {
            $this->assertGrandTotalsMatch($qtySums, $rpSums, $footerTotals['qty'], $footerTotals['rp']);
            $grandTotalsVerified = true;
        }

        return [
            'branch_label' => $meta['branch_label'],
            'period_label' => $meta['period_label'],
            'period_key' => $meta['period_key'],
            'period_start' => $meta['period_start'],
            'period_end' => $meta['period_end'],
            'footer_qty' => $footerTotals['qty'] ?? $qtySums,
            'footer_rp' => $footerTotals['rp'] ?? $rpSums,
            'grand_totals_verified' => $grandTotalsVerified,
            'items' => $items,
        ];
    }

    protected function extractRawText(string $pdfPath): string
    {
        $binary = $this->resolvePdftotextBinary();
        $timeout = max(10, (int) $this->configValue('month_end.pdf_parser_timeout_seconds', 60));

        $process = new Process([$binary, '-raw', '-enc', 'UTF-8', $pdfPath, '-']);
        $process->setTimeout($timeout);

        try {
            $process->run();
        } catch (\Throwable $e) {
            throw new DomainException(
                'Gagal menjalankan binary pdftotext pada server: '.$e->getMessage(),
                422
            );
        }

        if (! $process->isSuccessful()) {
            $err = trim($process->getErrorOutput() ?: $process->getOutput());
            throw new DomainException(
                'Gagal mengekstrak isi PDF BR Cabang'.($err !== '' ? ": {$err}" : '.'),
                422
            );
        }

        $output = $process->getOutput();
        if (trim($output) === '') {
            throw new DomainException(
                'File PDF tidak mengandung layer teks (kemungkinan hasil scan gambar). Pastikan PDF berasal dari ekspor laporan BR Cabang.',
                422
            );
        }

        return $output;
    }

    protected function resolvePdftotextBinary(): string
    {
        $configured = trim((string) $this->configValue('month_end.pdftotext_binary', 'pdftotext'));
        if ($configured === '') {
            $configured = 'pdftotext';
        }

        if (str_contains($configured, '/') || str_contains($configured, '\\')) {
            if (is_file($configured)) {
                return $configured;
            }
            throw new DomainException("Binary pdftotext tidak ditemukan di path: {$configured}", 422);
        }

        $extraDirs = array_values(array_filter([
            DIRECTORY_SEPARATOR === '\\' ? dirname(PHP_BINARY, 3).'\\git\\mingw64\\bin' : null,
            DIRECTORY_SEPARATOR === '\\' ? 'D:\\laragon\\bin\\git\\mingw64\\bin' : null,
            DIRECTORY_SEPARATOR === '\\' ? 'C:\\Program Files\\Git\\mingw64\\bin' : null,
            DIRECTORY_SEPARATOR !== '\\' ? '/usr/bin' : null,
            DIRECTORY_SEPARATOR !== '\\' ? '/usr/local/bin' : null,
        ], fn ($dir) => is_string($dir) && is_dir($dir)));

        $found = (new ExecutableFinder())->find($configured, null, $extraDirs);
        if ($found === null) {
            throw new DomainException(
                "Binary '{$configured}' tidak ditemukan di server. Pastikan Xpdf/Poppler pdftotext terpasang atau atur PDFTOTEXT_BINARY pada .env.",
                422
            );
        }

        return $found;
    }

    private function configValue(string $key, mixed $default): mixed
    {
        if (function_exists('app') && app()->bound('config')) {
            return config($key, $default);
        }

        return $default;
    }

    /**
     * @param  array<int, string>  $rawLines
     * @return array{branch_label: ?string, period_label: ?string, period_key: ?string, period_start: ?string, period_end: ?string}
     */
    private function extractHeaderMetadata(array $rawLines): array
    {
        $branchLabel = null;
        $periodLabel = null;
        $periodKey = null;
        $periodStart = null;
        $periodEnd = null;

        foreach (array_slice($rawLines, 0, 120) as $rawLine) {
            $trimmed = trim($rawLine);
            if ($branchLabel === null && preg_match('/^Cabang\s*:\s*(.+)$/i', $trimmed, $m)) {
                $branchLabel = trim($m[1]);
            }
            if ($periodLabel === null && preg_match('/^Periode\s*:\s*(.+)$/i', $trimmed, $m)) {
                $periodLabel = trim($m[1]);
                [$periodStart, $periodEnd, $periodKey] = $this->parseIndonesianPeriodRange($periodLabel);
            }
            if ($branchLabel !== null && $periodLabel !== null) {
                break;
            }
        }

        return [
            'branch_label' => $branchLabel,
            'period_label' => $periodLabel,
            'period_key' => $periodKey,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
        ];
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    private function parseIndonesianPeriodRange(string $periodLabel): array
    {
        if (! preg_match('/(\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4})\s*(?:s\/d|-|sd)\s*(\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4})/i', $periodLabel, $m)) {
            return [null, null, null];
        }

        $start = $this->parseDayMonthYear($m[1]);
        $end = $this->parseDayMonthYear($m[2]);

        return [
            $start?->toDateString(),
            $end?->toDateString(),
            $start?->format('Y-m') ?? $end?->format('Y-m'),
        ];
    }

    private function parseDayMonthYear(string $dateStr): ?CarbonImmutable
    {
        $monthMap = [
            'jan' => 1, 'januari' => 1, 'january' => 1,
            'feb' => 2, 'februari' => 2, 'february' => 2, 'peb' => 2,
            'mar' => 3, 'maret' => 3, 'march' => 3,
            'apr' => 4, 'april' => 4,
            'may' => 5, 'mei' => 5,
            'jun' => 6, 'juni' => 6, 'june' => 6,
            'jul' => 7, 'juli' => 7, 'july' => 7,
            'aug' => 8, 'agu' => 8, 'agt' => 8, 'agustus' => 8, 'august' => 8,
            'sep' => 9, 'sept' => 9, 'september' => 9,
            'oct' => 10, 'okt' => 10, 'oktober' => 10, 'october' => 10,
            'nov' => 11, 'nop' => 11, 'november' => 11, 'nopember' => 11,
            'dec' => 12, 'des' => 12, 'desember' => 12, 'december' => 12,
        ];

        if (! preg_match('/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/', trim($dateStr), $m)) {
            return null;
        }

        $month = $monthMap[strtolower($m[2])] ?? null;
        if ($month === null) {
            return null;
        }

        return CarbonImmutable::createFromDate((int) $m[3], $month, (int) $m[1]);
    }

    /**
     * @param  array<int, string>  $rawLines
     * @return array{qty: array<int, string>, rp: array<int, string>}|null
     */
    private function extractFooterTotals(array $rawLines): ?array
    {
        $total = count($rawLines);
        for ($i = $total - 1; $i >= 0; $i--) {
            $trimmed = trim($rawLines[$i]);
            if (preg_match(self::JUMLAH_PATTERN, $trimmed, $m)) {
                $qtyTotals = $this->parseNumericList($m[1], 4);
                for ($j = $i + 1; $j < min($total, $i + 15); $j++) {
                    $nextTrimmed = trim($rawLines[$j]);
                    if (preg_match(self::NUM9_PATTERN, $nextTrimmed)) {
                        return [
                            'qty' => $qtyTotals,
                            'rp' => $this->parseNumericList($nextTrimmed, 2),
                        ];
                    }
                }
            }
        }

        return null;
    }

    /**
     * Buang header/footer berulang tiap halaman agar baris Qty dan Rp selalu berpasangan mulus.
     *
     * @param  array<int, string>  $rawLines
     * @return array<int, string>
     */
    private function filterNoiseLines(array $rawLines, ?string $branchLabel): array
    {
        $clean = [];
        $noisePatterns = [
            '/^PT\.\s+INDOMARCO/i',
            '/^EDP\s+Cabang$/i',
            '/^:\s/',
            '/^Dicetak Oleh$/i',
            '/^Tanggal Cetak$/i',
            '/^Jam Cetak$/i',
            '/^Hal\s*:/i',
            '/^LAPORAN POSISI PERSEDIAAN$/i',
            '/^\(BR Cabang/i',
            '/^Cabang\s*:/i',
            '/^Periode\s*:/i',
            '/^No\s+Barang\s+/i',
            '/^PLU\s+Nama\s+/i',
            '/^Dari HO\s+Supplier\s+Mutasi/i',
            '/^Jumlah\b/i',
        ];

        foreach ($rawLines as $rawLine) {
            $trimmed = trim(preg_replace('/\x{000C}/u', '', $rawLine) ?? $rawLine);
            if ($trimmed === '') {
                continue;
            }

            if ($branchLabel !== null && strcasecmp($trimmed, $branchLabel) === 0) {
                continue;
            }

            $isNoise = false;
            foreach ($noisePatterns as $pattern) {
                if (preg_match($pattern, $trimmed)) {
                    $isNoise = true;
                    break;
                }
            }

            if (! $isNoise && preg_match('/^G\d{3}\s*-\s*IDM\b/i', $trimmed)) {
                $isNoise = true;
            }

            if (! $isNoise) {
                $clean[] = $trimmed;
            }
        }

        return $clean;
    }

    /**
     * @return array<int, string>
     */
    private function parseNumericList(string $line, int $scale): array
    {
        $parts = preg_split('/\s+/', trim($line)) ?: [];
        $values = [];
        foreach (array_slice($parts, 0, 9) as $rawNum) {
            $normalized = str_replace(',', '', trim($rawNum));
            $values[] = number_format((float) $normalized, $scale, '.', '');
        }

        return $values;
    }

    /**
     * @param  array<int, string>  $qty
     * @param  array<int, string>  $rp
     * @return array<string, mixed>
     */
    private function buildItemRecord(int $rowNo, string $plu, string $name, array $qty, array $rp): array
    {
        $cleanName = trim((string) preg_replace('/\s+/', ' ', $name));
        $inQty = bcadd(bcadd($qty[1], $qty[2], 4), $qty[3], 4);
        $outQty = bcadd(bcadd($qty[4], $qty[5], 4), $qty[6], 4);
        $inRp = bcadd(bcadd($rp[1], $rp[2], 2), $rp[3], 2);
        $outRp = bcadd(bcadd($rp[4], $rp[5], 2), $rp[6], 2);

        $unitPrice = $this->deriveUnitPrice($qty, $rp, $inQty, $inRp, $outQty, $outRp);

        return [
            'row_no' => $rowNo,
            'plu' => $plu,
            'name' => $cleanName,
            'opening_qty' => $qty[0],
            'in_ho_qty' => $qty[1],
            'in_supplier_qty' => $qty[2],
            'in_mutation_qty' => $qty[3],
            'in_qty' => $inQty,
            'out_user_qty' => $qty[4],
            'out_mutation_qty' => $qty[5],
            'out_return_qty' => $qty[6],
            'out_qty' => $outQty,
            'adjustment_qty' => $qty[7],
            'closing_qty' => $qty[8],
            'opening_rp' => $rp[0],
            'in_ho_rp' => $rp[1],
            'in_supplier_rp' => $rp[2],
            'in_mutation_rp' => $rp[3],
            'in_rp' => $inRp,
            'out_user_rp' => $rp[4],
            'out_mutation_rp' => $rp[5],
            'out_return_rp' => $rp[6],
            'out_rp' => $outRp,
            'adjustment_rp' => $rp[7],
            'closing_rp' => $rp[8],
            'unit_price' => $unitPrice,
            'is_all_zero' => $this->isAllZeroRow($qty, $rp),
        ];
    }

    /**
     * @param  array<int, string>  $qty
     * @param  array<int, string>  $rp
     */
    private function deriveUnitPrice(
        array $qty,
        array $rp,
        string $inQty,
        string $inRp,
        string $outQty,
        string $outRp
    ): string {
        $candidates = [
            [$qty[8], $rp[8]], // Prioritas utama: Saldo Akhir Rp / Qty
            [$qty[0], $rp[0]],
            [$inQty, $inRp],
            [$outQty, $outRp],
        ];

        foreach ($candidates as [$q, $v]) {
            if (bccomp($q, '0.0000', 4) > 0 && bccomp($v, '0.00', 2) >= 0) {
                return number_format((float) $v / (float) $q, 2, '.', '');
            }
        }

        return '0.00';
    }

    /**
     * @param  array<int, string>  $qty
     * @param  array<int, string>  $rp
     */
    private function isAllZeroRow(array $qty, array $rp): bool
    {
        foreach ($qty as $q) {
            if (bccomp($q, '0.0000', 4) !== 0) {
                return false;
            }
        }
        foreach ($rp as $r) {
            if (bccomp($r, '0.00', 2) !== 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function assertRowIntegrity(array $item): void
    {
        $expectedClosingQty = bcadd(
            bcsub(bcadd($item['opening_qty'], $item['in_qty'], 4), $item['out_qty'], 4),
            $item['adjustment_qty'],
            4
        );
        $qtyDiff = abs((float) bcsub($expectedClosingQty, $item['closing_qty'], 4));
        if ($qtyDiff > 0.01) {
            throw new DomainException(
                "Persamaan Qty PDF tidak konsisten pada item #{$item['row_no']} (PLU {$item['plu']}): "
                ."Awal+Masuk-Keluar+Adjust = {$expectedClosingQty}, tertulis {$item['closing_qty']}.",
                422
            );
        }

        $expectedClosingRp = bcadd(
            bcsub(bcadd($item['opening_rp'], $item['in_rp'], 2), $item['out_rp'], 2),
            $item['adjustment_rp'],
            2
        );
        $rpDiff = abs((float) bcsub($expectedClosingRp, $item['closing_rp'], 2));
        if ($rpDiff > 1.00) {
            throw new DomainException(
                "Persamaan Rupiah PDF tidak konsisten pada item #{$item['row_no']} (PLU {$item['plu']}): "
                ."Awal+Masuk-Keluar+Adjust = {$expectedClosingRp}, tertulis {$item['closing_rp']}.",
                422
            );
        }
    }

    /**
     * @param  array<int, string>  $parsedQty
     * @param  array<int, string>  $parsedRp
     * @param  array<int, string>  $footerQty
     * @param  array<int, string>  $footerRp
     */
    private function assertGrandTotalsMatch(
        array $parsedQty,
        array $parsedRp,
        array $footerQty,
        array $footerRp
    ): void {
        for ($k = 0; $k < 9; $k++) {
            $qDiff = abs((float) bcsub($parsedQty[$k], $footerQty[$k], 4));
            if ($qDiff > 0.10) {
                throw new DomainException(
                    "Total Qty kolom ke-".($k + 1)." hasil ekstraksi ({$parsedQty[$k]}) tidak cocok dengan baris Jumlah PDF ({$footerQty[$k]}).",
                    422
                );
            }

            $rDiff = abs((float) bcsub($parsedRp[$k], $footerRp[$k], 2));
            if ($rDiff > 1.00) {
                throw new DomainException(
                    "Total Rupiah kolom ke-".($k + 1)." hasil ekstraksi ({$parsedRp[$k]}) tidak cocok dengan baris Jumlah PDF ({$footerRp[$k]}).",
                    422
                );
            }
        }
    }
}
