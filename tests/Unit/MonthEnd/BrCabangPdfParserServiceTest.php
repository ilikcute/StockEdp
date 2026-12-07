<?php

namespace Tests\Unit\MonthEnd;

use App\Features\MonthEnd\Services\BrCabangPdfParserService;
use App\Shared\Exceptions\DomainException;
use Tests\TestCase;

class BrCabangPdfParserServiceTest extends TestCase
{
    public function test_it_parses_page_breaks_wrapped_names_and_verifies_grand_totals(): void
    {
        $rawText = <<<'TXT'
PT. INDOMARCO PRISMATAMA
EDP Cabang
G020 - IDM YOGYAKARTA
Cabang : G020 - IDM YOGYAKARTA
Periode : 01 Nov 2026 s/d 30 Nov 2026
Hal : 1
LAPORAN POSISI PERSEDIAAN
(BR Cabang / Sparepart EDP)
No Barang Saldo In Out Adjust Saldo
PLU Nama dan Spesifikasi Awal Dari HO Supplier Mutasi Ke User Mutasi Retur Akhir
1 1145 KABEL BELDEN RG 6.0 - 300.00 0.00 0.00 0.00 0.00 0.00 0.00 0.00 300.00
850,000.00 0.00 0.00 0.00 0.00 0.00 0.00 0.00 850,000.00
2 33679 PERALATAN EDP EPSON PAPER
REALESE LX-310
10.00 0.00 10.00 0.00 5.00 0.00 0.00 1.00 16.00
PT. INDOMARCO PRISMATAMA
EDP Cabang
G020 - IDM YOGYAKARTA
: EDP_YOG
: 07 December 2026
: 14:04:00
Dicetak Oleh
Tanggal Cetak
Jam Cetak
Hal : 2
LAPORAN POSISI PERSEDIAAN
(BR Cabang / Sparepart EDP)
Cabang : G020 - IDM YOGYAKARTA
Periode : 01 Nov 2026 s/d 30 Nov 2026
No Barang Saldo In Out Adjust Saldo
PLU Nama dan Spesifikasi Awal Dari HO Supplier Mutasi Ke User Mutasi Retur Akhir
1,000,000.00 0.00 1,000,000.00 0.00 500,000.00 0.00 0.00 100,000.00 1,600,000.00
3 66441 SWITCH HUB 16 PORT 0.00 0.00 0.00 0.00 0.00 0.00 0.00 0.00 0.00
0.00 0.00 0.00 0.00 0.00 0.00 0.00 0.00 0.00
Jumlah 310.00 0.00 10.00 0.00 5.00 0.00 0.00 1.00 316.00
1,850,000.00 0.00 1,000,000.00 0.00 500,000.00 0.00 0.00 100,000.00 2,450,000.00
TXT;

        $service = new BrCabangPdfParserService();
        $parsed = $service->parseRawText($rawText);

        $this->assertSame('G020 - IDM YOGYAKARTA', $parsed['branch_label']);
        $this->assertSame('2026-11', $parsed['period_key']);
        $this->assertTrue($parsed['grand_totals_verified']);
        $this->assertCount(3, $parsed['items']);

        $wrapped = $parsed['items'][1];
        $this->assertSame('33679', $wrapped['plu']);
        $this->assertSame('PERALATAN EDP EPSON PAPER REALESE LX-310', $wrapped['name']);
        $this->assertSame('16.0000', $wrapped['closing_qty']);
        $this->assertSame('1600000.00', $wrapped['closing_rp']);
        $this->assertSame('100000.00', $wrapped['unit_price']);

        $this->assertFalse($wrapped['is_all_zero']);
        $this->assertTrue($parsed['items'][2]['is_all_zero']);
    }

    public function test_it_rejects_inconsistent_row_balance_or_footer_mismatch(): void
    {
        $invalidRowText = <<<'TXT'
Cabang : G020 - IDM YOGYAKARTA
Periode : 01 Nov 2026 s/d 30 Nov 2026
1 1145 KABEL BELDEN RG 6.0 - 10.00 0.00 5.00 0.00 2.00 0.00 0.00 0.00 99.00
100,000.00 0.00 50,000.00 0.00 20,000.00 0.00 0.00 0.00 130,000.00
TXT;

        $this->expectException(DomainException::class);
        (new BrCabangPdfParserService())->parseRawText($invalidRowText);
    }
}
