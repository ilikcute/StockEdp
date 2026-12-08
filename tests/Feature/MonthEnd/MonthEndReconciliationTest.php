<?php

namespace Tests\Feature\MonthEnd;

use App\Features\Auth\Enums\PermissionCode;
use App\Features\Auth\Enums\RoleCode;
use App\Features\Auth\Models\Permission;
use App\Features\Auth\Models\Role;
use App\Features\Auth\Models\User;
use App\Features\Category\Models\Category;
use App\Features\Inventory\Enums\MovementType;
use App\Features\Inventory\Enums\StockCondition;
use App\Features\Inventory\Models\StockMovement;
use App\Features\Location\Enums\LocationType;
use App\Features\Location\Models\Location;
use App\Features\MonthEnd\Enums\PeriodStatus;
use App\Features\MonthEnd\Enums\ReconciliationMatchStatus;
use App\Features\MonthEnd\Models\InventoryPeriod;
use App\Features\MonthEnd\Models\InventoryPeriodReconciliation;
use App\Features\MonthEnd\Models\InventoryPeriodSnapshot;
use App\Features\MonthEnd\Services\BrCabangPdfParserService;
use App\Features\Product\Models\Product;
use App\Features\Unit\Models\Unit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class MonthEndReconciliationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;
    protected User $operatorWithoutProductPerm;
    protected Location $mainWarehouse;
    protected Location $fieldWarehouse;
    protected Location $damagedStorage;
    protected Product $prodMatch;
    protected Product $prodPriceDiff;
    protected Product $prodQtyDiff;
    protected Product $prodOnlySys;
    protected InventoryPeriod $closedPeriod;
    protected InventoryPeriod $openPeriod;

    protected function setUp(): void
    {
        parent::setUp();

        $uid = substr(uniqid(), -5);

        $this->admin = User::factory()->create([
            'username' => 'admin_rec_'.$uid,
            'is_active' => true,
        ]);
        $adminRole = Role::firstOrCreate(['code' => RoleCode::ADMIN->value], ['name' => 'Administrator']);
        $this->admin->roles()->syncWithoutDetaching([$adminRole->id]);

        $this->operatorWithoutProductPerm = User::factory()->create([
            'username' => 'op_rec_'.$uid,
            'is_active' => true,
        ]);
        $supRole = Role::firstOrCreate(['code' => RoleCode::INVENTORY_SUPERVISOR->value], ['name' => 'Supervisor']);
        $this->operatorWithoutProductPerm->roles()->syncWithoutDetaching([$supRole->id]);
        foreach ([PermissionCode::MONTH_END_VIEW->value, PermissionCode::MONTH_END_CLOSE->value] as $code) {
            $perm = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'group' => 'month_end']);
            $supRole->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $category = Category::firstOrCreate(['code' => 'CAT-REC-'.$uid], ['name' => 'Hardware', 'is_active' => true]);
        $unit = Unit::firstOrCreate(['code' => 'PCS-'.$uid], ['name' => 'Pieces', 'symbol' => 'pcs', 'is_active' => true]);

        $this->mainWarehouse = Location::create([
            'code' => 'WH-REC-'.$uid,
            'name' => 'Gudang Induk',
            'type' => LocationType::MAIN_WAREHOUSE->value,
            'is_active' => true,
        ]);
        $this->fieldWarehouse = Location::create([
            'code' => 'FLD-REC-'.$uid,
            'name' => 'Teknisi Lapangan',
            'type' => LocationType::FIELD_PERSONNEL->value,
            'is_active' => true,
        ]);
        $this->damagedStorage = Location::create([
            'code' => 'DMG-REC-'.$uid,
            'name' => 'Gudang Afkir',
            'type' => LocationType::DAMAGED_STORAGE->value,
            'is_active' => true,
        ]);

        // Pastikan operator punya akses ke semua lokasi tes
        $this->operatorWithoutProductPerm->locations()->syncWithoutDetaching([
            $this->mainWarehouse->id,
            $this->fieldWarehouse->id,
            $this->damagedStorage->id,
        ]);

        $this->prodMatch = Product::create([
            'sku' => '1145'.$uid,
            'name' => 'KABEL BELDEN RG 6',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'unit_price' => 10000,
            'is_active' => true,
        ]);
        $this->prodPriceDiff = Product::create([
            'sku' => '66441'.$uid,
            'name' => 'SWITCH HUB 16 PORT',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'unit_price' => 700000,
            'is_active' => true,
        ]);
        $this->prodQtyDiff = Product::create([
            'sku' => '80584'.$uid,
            'name' => 'CONVERTER DVI TO HDMI',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'unit_price' => 30000,
            'is_active' => true,
        ]);
        $this->prodOnlySys = Product::create([
            'sku' => '95167'.$uid,
            'name' => 'FAN PROSESOR',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'unit_price' => 150000,
            'is_active' => true,
        ]);

        $this->closedPeriod = InventoryPeriod::create([
            'period_key' => '2035-11',
            'year' => 2035,
            'month' => 11,
            'start_date' => '2035-11-01',
            'end_date' => '2035-11-30',
            'status' => PeriodStatus::CLOSED,
            'closed_at' => now(),
            'closed_by' => $this->admin->id,
        ]);

        $this->openPeriod = InventoryPeriod::create([
            'period_key' => '2035-12',
            'year' => 2035,
            'month' => 12,
            'start_date' => '2035-12-01',
            'end_date' => '2035-12-31',
            'status' => PeriodStatus::OPEN,
        ]);

        $this->seedClosedPeriodData();
    }

    private function seedClosedPeriodData(): void
    {
        // 1. prodMatch: Gudang Induk GOOD closing = 5
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $this->closedPeriod->id,
            'product_id' => $this->prodMatch->id,
            'location_id' => $this->mainWarehouse->id,
            'condition' => StockCondition::GOOD->value,
            'opening_balance' => 5,
            'total_in' => 0,
            'total_out' => 0,
            'total_adjustment' => 0,
            'closing_balance' => 5,
            'unit_price' => 10000,
            'total_value' => 50000,
        ]);

        // 2. prodPriceDiff: Gabungan GOOD across Gudang Induk (5) + Field (6) = 11; DEFECTIVE (9) HARUS DIKECUALIKAN;
        //    plus TRANSFER_OUT (3) & TRANSFER_IN (3) antar lokasi GOOD HARUS DINETRALKAN -> hanya RECEIPT (10) & ISSUE (9) di In/Out
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $this->closedPeriod->id,
            'product_id' => $this->prodPriceDiff->id,
            'location_id' => $this->mainWarehouse->id,
            'condition' => StockCondition::GOOD->value,
            'opening_balance' => 10,
            'total_in' => 10,
            'total_out' => 15, // issue 12 + transfer_out 3
            'total_adjustment' => 0,
            'closing_balance' => 5,
            'unit_price' => 700000,
            'total_value' => 3500000,
        ]);
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $this->closedPeriod->id,
            'product_id' => $this->prodPriceDiff->id,
            'location_id' => $this->fieldWarehouse->id,
            'condition' => StockCondition::GOOD->value,
            'opening_balance' => 0,
            'total_in' => 6, // transfer_in 3 + return_to_wh 3? Let movements match ext_in=10 ext_out=9
            'total_out' => 0,
            'total_adjustment' => 0,
            'closing_balance' => 6,
            'unit_price' => 700000,
            'total_value' => 4200000,
        ]);
        // Stok DEFECTIVE yang tidak boleh ikut terhitung di komparasi BR Cabang
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $this->closedPeriod->id,
            'product_id' => $this->prodPriceDiff->id,
            'location_id' => $this->damagedStorage->id,
            'condition' => StockCondition::DEFECTIVE->value,
            'opening_balance' => 9,
            'total_in' => 0,
            'total_out' => 0,
            'total_adjustment' => 0,
            'closing_balance' => 9,
            'unit_price' => 700000,
            'total_value' => 6300000,
        ]);

        // Movements untuk prodPriceDiff (GOOD): 10 opening + 10 ext_in - 9 ext_out = 11 closing, net transfer 3 - 3 = 0
        $occurredAt = '2035-11-15 10:00:00';
        foreach ([
            [$this->mainWarehouse->id, MovementType::RECEIPT->value, 10, 10, 20, 1],
            [$this->mainWarehouse->id, MovementType::TRANSFER_OUT->value, 3, 20, 17, 2],
            [$this->fieldWarehouse->id, MovementType::TRANSFER_IN->value, 3, 0, 3, 2],
            [$this->mainWarehouse->id, MovementType::ISSUE->value, 9, 17, 8, 3],
        ] as [$locId, $type, $qty, $before, $after, $refId]) {
            StockMovement::create([
                'movement_id' => Str::uuid()->toString(),
                'product_id' => $this->prodPriceDiff->id,
                'location_id' => $locId,
                'condition' => StockCondition::GOOD->value,
                'movement_type' => $type,
                'quantity' => $qty,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'reference_type' => InventoryPeriod::class,
                'reference_id' => $refId,
                'reference_number' => "REC-MOV-{$refId}",
                'occurred_at' => $occurredAt,
                'created_by' => $this->admin->id,
            ]);
        }

        // 3. prodQtyDiff
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $this->closedPeriod->id,
            'product_id' => $this->prodQtyDiff->id,
            'location_id' => $this->mainWarehouse->id,
            'condition' => StockCondition::GOOD->value,
            'opening_balance' => 20,
            'total_in' => 0,
            'total_out' => 5,
            'total_adjustment' => 0,
            'closing_balance' => 15,
            'unit_price' => 30000,
            'total_value' => 450000,
        ]);

        // 4. prodOnlySys
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $this->closedPeriod->id,
            'product_id' => $this->prodOnlySys->id,
            'location_id' => $this->mainWarehouse->id,
            'condition' => StockCondition::GOOD->value,
            'opening_balance' => 4,
            'total_in' => 0,
            'total_out' => 0,
            'total_adjustment' => 0,
            'closing_balance' => 4,
            'unit_price' => 150000,
            'total_value' => 600000,
        ]);
    }

    private function mockParsedPdfPayload(string $periodKey = '2035-11'): array
    {
        return [
            'branch_label' => 'G020 - IDM YOGYAKARTA',
            'period_label' => $periodKey === '2035-11' ? '01 Nov 2035 s/d 30 Nov 2035' : '01 Okt 2035 s/d 31 Okt 2035',
            'period_key' => $periodKey,
            'period_start' => $periodKey.'-01',
            'period_end' => $periodKey.'-30',
            'footer_qty' => ['38.0000', '0.0000', '10.0000', '0.0000', '14.0000', '0.0000', '0.0000', '0.0000', '34.0000'],
            'footer_rp' => ['7250000.00', '0.00', '7117117.10', '0.00', '6685501.36', '0.00', '0.00', '0.00', '7681615.74'],
            'grand_totals_verified' => true,
            'items' => [
                // 1. Exact MATCH
                [
                    'row_no' => 1,
                    'plu' => $this->prodMatch->sku,
                    'name' => $this->prodMatch->name,
                    'opening_qty' => '5.0000', 'in_ho_qty' => '0.0000', 'in_supplier_qty' => '0.0000', 'in_mutation_qty' => '0.0000',
                    'in_qty' => '0.0000', 'out_user_qty' => '0.0000', 'out_mutation_qty' => '0.0000', 'out_return_qty' => '0.0000',
                    'out_qty' => '0.0000', 'adjustment_qty' => '0.0000', 'closing_qty' => '5.0000',
                    'opening_rp' => '50000.00', 'in_rp' => '0.00', 'out_rp' => '0.00', 'adjustment_rp' => '0.00',
                    'closing_rp' => '50000.00', 'unit_price' => '10000.00', 'is_all_zero' => false,
                ],
                // 2. PRICE_DIFF_ONLY (Qty 10 + 10 - 9 = 11 cocok persis, harga moving avg beda)
                [
                    'row_no' => 2,
                    'plu' => $this->prodPriceDiff->sku,
                    'name' => $this->prodPriceDiff->name,
                    'opening_qty' => '10.0000', 'in_ho_qty' => '0.0000', 'in_supplier_qty' => '10.0000', 'in_mutation_qty' => '0.0000',
                    'in_qty' => '10.0000', 'out_user_qty' => '9.0000', 'out_mutation_qty' => '0.0000', 'out_return_qty' => '0.0000',
                    'out_qty' => '9.0000', 'adjustment_qty' => '0.0000', 'closing_qty' => '11.0000',
                    'opening_rp' => '6933808.73', 'in_rp' => '7117117.10', 'out_rp' => '6289310.09', 'adjustment_rp' => '0.00',
                    'closing_rp' => '7761615.74', 'unit_price' => '705601.43', 'is_all_zero' => false,
                ],
                // 3. QTY_DIFF (PDF closing = 12, sys closing = 15)
                [
                    'row_no' => 3,
                    'plu' => $this->prodQtyDiff->sku,
                    'name' => $this->prodQtyDiff->name,
                    'opening_qty' => '20.0000', 'in_ho_qty' => '0.0000', 'in_supplier_qty' => '0.0000', 'in_mutation_qty' => '0.0000',
                    'in_qty' => '0.0000', 'out_user_qty' => '8.0000', 'out_mutation_qty' => '0.0000', 'out_return_qty' => '0.0000',
                    'out_qty' => '8.0000', 'adjustment_qty' => '0.0000', 'closing_qty' => '12.0000',
                    'opening_rp' => '600000.00', 'in_rp' => '0.00', 'out_rp' => '240000.00', 'adjustment_rp' => '0.00',
                    'closing_rp' => '360000.00', 'unit_price' => '30000.00', 'is_all_zero' => false,
                ],
                // 4. ONLY_IN_PDF
                [
                    'row_no' => 4,
                    'plu' => '7778889',
                    'name' => 'BARANG BARU BR CABANG',
                    'opening_qty' => '3.0000', 'in_ho_qty' => '0.0000', 'in_supplier_qty' => '0.0000', 'in_mutation_qty' => '0.0000',
                    'in_qty' => '0.0000', 'out_user_qty' => '0.0000', 'out_mutation_qty' => '0.0000', 'out_return_qty' => '0.0000',
                    'out_qty' => '0.0000', 'adjustment_qty' => '0.0000', 'closing_qty' => '3.0000',
                    'opening_rp' => '30000.00', 'in_rp' => '0.00', 'out_rp' => '0.00', 'adjustment_rp' => '0.00',
                    'closing_rp' => '30000.00', 'unit_price' => '10000.00', 'is_all_zero' => false,
                ],
                // 5. All-zero row (HARUS muncul di Sheet 2 PDF lengkap, tetapi tidak menumpuk di items komparasi UI)
                [
                    'row_no' => 5,
                    'plu' => '2952',
                    'name' => 'IC ATMEGA 162',
                    'opening_qty' => '0.0000', 'in_ho_qty' => '0.0000', 'in_supplier_qty' => '0.0000', 'in_mutation_qty' => '0.0000',
                    'in_qty' => '0.0000', 'out_user_qty' => '0.0000', 'out_mutation_qty' => '0.0000', 'out_return_qty' => '0.0000',
                    'out_qty' => '0.0000', 'adjustment_qty' => '0.0000', 'closing_qty' => '0.0000',
                    'opening_rp' => '0.00', 'in_rp' => '0.00', 'out_rp' => '0.00', 'adjustment_rp' => '0.00',
                    'closing_rp' => '0.00', 'unit_price' => '0.00', 'is_all_zero' => true,
                ],
            ],
        ];
    }

    public function test_open_period_cannot_be_reconciled_and_period_mismatch_requires_force(): void
    {
        $mock = $this->mock(BrCabangPdfParserService::class);
        $mock->shouldReceive('parseFile')->andReturn($this->mockParsedPdfPayload('2035-10'));

        $pdf = UploadedFile::fake()->create('LPP_OKT.pdf', 50, 'application/pdf');

        // 1. OPEN period ditolak
        $this->actingAs($this->admin)
            ->postJson("/api/v1/month-end/periods/{$this->openPeriod->id}/reconcile-pdf", [
                'pdf_file' => $pdf,
            ])
            ->assertStatus(422);

        // 2. CLOSED period tapi header periode PDF beda -> ditolak bila force tidak dicentang
        $this->actingAs($this->admin)
            ->postJson("/api/v1/month-end/periods/{$this->closedPeriod->id}/reconcile-pdf", [
                'pdf_file' => UploadedFile::fake()->create('LPP_OKT_2.pdf', 50, 'application/pdf'),
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.period_mismatch', true);
    }

    public function test_full_reconciliation_classification_xlsx_export_price_sync_and_stale_on_reopen(): void
    {
        $mock = $this->mock(BrCabangPdfParserService::class);
        $mock->shouldReceive('parseFile')->once()->andReturn($this->mockParsedPdfPayload('2035-11'));

        $uploadResp = $this->actingAs($this->admin)
            ->postJson("/api/v1/month-end/periods/{$this->closedPeriod->id}/reconcile-pdf", [
                'pdf_file' => UploadedFile::fake()->create('LPP_NOV.pdf', 120, 'application/pdf'),
                'notes' => 'Rekonsiliasi November 2035',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'DISCREPANCY')
            ->assertJsonPath('data.summary.pdf_total_items', 5)
            ->assertJsonPath('data.summary.pdf_zero_items_skipped', 1)
            ->assertJsonPath('data.summary.counts.match', 1)
            ->assertJsonPath('data.summary.counts.price_diff_only', 1)
            ->assertJsonPath('data.summary.counts.qty_diff', 1)
            ->assertJsonPath('data.summary.counts.only_in_pdf', 1)
            ->assertJsonPath('data.summary.counts.only_in_stockedp', 1);

        $recId = $uploadResp->json('data.id');

        // Cek detail API & verifikasi multi-lokasi GOOD + netralisasi transfer + pengecualian DEFECTIVE
        $detailResp = $this->actingAs($this->admin)
            ->getJson("/api/v1/month-end/reconciliations/{$recId}?match_status=PRICE_DIFF_ONLY")
            ->assertOk();

        $priceDiffRow = $detailResp->json('data.items.0');
        $this->assertEquals(10.0, (float) $priceDiffRow['sys_in_qty']);
        $this->assertEquals(9.0, (float) $priceDiffRow['sys_out_qty']);
        $this->assertEquals(11.0, (float) $priceDiffRow['sys_closing_qty']); // 5 + 6 GOOD saja, 9 DEFECTIVE diabaikan
        $this->assertSame(ReconciliationMatchStatus::PRICE_DIFF_ONLY->value, $priceDiffRow['match_status']);

        // Cek permission sync-prices (operator tanpa products.update ditolak 403, admin berhasil)
        $this->actingAs($this->operatorWithoutProductPerm)
            ->postJson("/api/v1/month-end/reconciliations/{$recId}/sync-prices", [
                'item_ids' => [$priceDiffRow['id']],
            ])
            ->assertStatus(403);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/month-end/reconciliations/{$recId}/sync-prices", [
                'item_ids' => [$priceDiffRow['id']],
            ])
            ->assertOk()
            ->assertJsonPath('data.updated_count', 1);

        $this->assertSame('705601.43', (string) $this->prodPriceDiff->fresh()->unit_price);

        // Cek Export Excel 3-Sheet
        $exportResp = $this->actingAs($this->admin)
            ->get("/api/v1/month-end/reconciliations/{$recId}/export")
            ->assertOk();

        $binary = $exportResp->streamedContent();
        $this->assertStringStartsWith('PK', $binary);

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'reconcil_xlsx_').'.xlsx';
        file_put_contents($tmpXlsx, $binary);

        try {
            $reader = new Reader();
            $reader->open($tmpXlsx);
            $sheetNames = [];
            $sheet2Rows = 0;
            $sheet3Rows = 0;
            foreach ($reader->getSheetIterator() as $sheet) {
                $sheetNames[] = $sheet->getName();
                foreach ($sheet->getRowIterator() as $_row) {
                    if ($sheet->getName() === 'Data PDF BR Cabang') {
                        $sheet2Rows++;
                    } elseif ($sheet->getName() === 'Selisih & Belum Terpetakan') {
                        $sheet3Rows++;
                    }
                }
            }
            $reader->close();

            $this->assertSame([
                'Rekonsiliasi Perbandingan',
                'Data PDF BR Cabang',
                'Selisih & Belum Terpetakan',
            ], $sheetNames);
            $this->assertSame(6, $sheet2Rows); // 1 header + 5 PDF rows (termasuk baris 0.00!)
            $this->assertSame(5, $sheet3Rows); // 1 header + 4 discrepancy rows (kecuali 1 Match)
        } finally {
            @unlink($tmpXlsx);
        }

        // Cek periode dibuka kembali menandai rekonsiliasi sebagai STALE & blokir sync-prices lanjutan
        $this->actingAs($this->admin)
            ->postJson("/api/v1/month-end/periods/{$this->closedPeriod->id}/reopen", [
                'reopen_reason' => 'Perbaikan dokumen selisih bulan November',
            ])
            ->assertOk();

        $recFresh = InventoryPeriodReconciliation::findOrFail($recId);
        $this->assertTrue($recFresh->is_stale);
        $this->assertSame('STALE', $recFresh->status);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/month-end/reconciliations/{$recId}/sync-prices", [
                'item_ids' => [$priceDiffRow['id']],
            ])
            ->assertStatus(422);
    }

    public function test_trace_item_exposes_multi_month_continuity_defective_and_backdated_movements(): void
    {
        // Buat periode Oktober 2035 dengan closing 8 (sedangkan November opening 10 -> gap kontinuitas +2)
        $octPeriod = InventoryPeriod::create([
            'period_key' => '2035-10',
            'year' => 2035,
            'month' => 10,
            'start_date' => '2035-10-01',
            'end_date' => '2035-10-31',
            'status' => PeriodStatus::CLOSED,
            'closed_at' => now()->subMonth(),
            'closed_by' => $this->admin->id,
        ]);

        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $octPeriod->id,
            'product_id' => $this->prodPriceDiff->id,
            'location_id' => $this->mainWarehouse->id,
            'condition' => StockCondition::GOOD->value,
            'opening_balance' => 8,
            'total_in' => 0,
            'total_out' => 0,
            'total_adjustment' => 0,
            'closing_balance' => 8,
            'unit_price' => 700000,
            'total_value' => 5600000,
        ]);

        // Tambahkan 1 transaksi backdated (dokumen Okt, input di Nov)
        StockMovement::create([
            'movement_id' => Str::uuid()->toString(),
            'product_id' => $this->prodPriceDiff->id,
            'location_id' => $this->mainWarehouse->id,
            'condition' => StockCondition::GOOD->value,
            'movement_type' => MovementType::RECEIPT->value,
            'quantity' => 2,
            'quantity_before' => 8,
            'quantity_after' => 10,
            'reference_type' => InventoryPeriod::class,
            'reference_id' => 999,
            'reference_number' => 'BACKDATE-OCT-01',
            'occurred_at' => '2035-10-28 09:00:00',
            'created_at' => '2035-11-02 09:00:00',
            'created_by' => $this->admin->id,
        ]);

        $mock = $this->mock(BrCabangPdfParserService::class);
        $mock->shouldReceive('parseFile')->once()->andReturn($this->mockParsedPdfPayload('2035-11'));

        $uploadResp = $this->actingAs($this->admin)
            ->postJson("/api/v1/month-end/periods/{$this->closedPeriod->id}/reconcile-pdf", [
                'pdf_file' => UploadedFile::fake()->create('LPP_NOV_TRACE.pdf', 80, 'application/pdf'),
            ])
            ->assertStatus(201);

        $recId = $uploadResp->json('data.id');
        $detail = $this->actingAs($this->admin)
            ->getJson("/api/v1/month-end/reconciliations/{$recId}?search={$this->prodPriceDiff->sku}")
            ->assertOk();

        $itemId = $detail->json('data.items.0.id');

        $traceResp = $this->actingAs($this->admin)
            ->getJson("/api/v1/month-end/reconciliations/{$recId}/items/{$itemId}/trace")
            ->assertOk()
            ->assertJsonPath('data.target_period_key', '2035-11')
            ->assertJsonPath('data.product.sku', $this->prodPriceDiff->sku);

        $breakdown = $traceResp->json('data.active_period_breakdown');
        $timeline = $traceResp->json('data.monthly_timeline');
        $movements = $traceResp->json('data.recent_movements');
        $diagnostics = implode(' ', $traceResp->json('data.diagnostics') ?? []);

        // Memuat GOOD (2 lokasi) + DEFECTIVE (1 lokasi) di periode aktif
        $this->assertCount(3, $breakdown);
        $this->assertStringContainsString('DEFECTIVE', $diagnostics);
        $this->assertStringContainsString('2035-11', $diagnostics);

        // Timeline memuat 2035-10 dan 2035-11 beserta gap kontinuitas +2.0000
        $novTimeline = collect($timeline)->firstWhere('period_key', '2035-11');
        $this->assertNotNull($novTimeline);
        $this->assertSame('2.0000', $novTimeline['continuity_gap_qty']);

        $octTimeline = collect($timeline)->firstWhere('period_key', '2035-10');
        $this->assertNotNull($octTimeline);
        $this->assertSame(1, $octTimeline['backdated_count']);

        $backdatedMov = collect($movements)->firstWhere('reference_number', 'BACKDATE-OCT-01');
        $this->assertNotNull($backdatedMov);
        $this->assertTrue($backdatedMov['is_backdated']);

        // Pastikan IDOR ke item milik rekonsiliasi lain mengembalikan 404
        $otherRec = InventoryPeriodReconciliation::create([
            'inventory_period_id' => $octPeriod->id,
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now(),
            'source_filename' => 'other.pdf',
            'status' => 'MATCHED',
            'summary_json' => [],
            'parsed_pdf_payload' => '[]',
        ]);

        $this->actingAs($this->admin)
            ->getJson("/api/v1/month-end/reconciliations/{$otherRec->id}/items/{$itemId}/trace")
            ->assertStatus(404);
    }
}
