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
use App\Features\Inventory\Models\InventoryBalance;
use App\Features\Inventory\Models\StockMovement;
use App\Features\Location\Enums\LocationType;
use App\Features\Location\Models\Location;
use App\Features\MonthEnd\Enums\PeriodStatus;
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

class DailyReconciliationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected User $viewerOnly;

    protected User $restrictedLocationUser;

    protected User $noPermUser;

    protected Category $lppEdpCategory;

    protected Category $otherCategory;

    protected Location $whMain;

    protected Location $whTech;

    protected Product $prodEdpA;

    protected Product $prodEdpB;

    protected Product $prodOtherCat;

    private int $refSeq = 1000;

    protected function setUp(): void
    {
        parent::setUp();

        $uid = substr(uniqid(), -5);

        $permView = Permission::firstOrCreate(
            ['code' => PermissionCode::DAILY_RECONCILIATION_VIEW->value],
            ['name' => 'Melihat Rekonsiliasi Harian', 'group' => 'daily_reconciliation']
        );
        $permManage = Permission::firstOrCreate(
            ['code' => PermissionCode::DAILY_RECONCILIATION_MANAGE->value],
            ['name' => 'Mengelola Rekonsiliasi Harian', 'group' => 'daily_reconciliation']
        );
        $permProdUpdate = Permission::firstOrCreate(
            ['code' => PermissionCode::PRODUCTS_UPDATE->value],
            ['name' => 'Mengubah Produk', 'group' => 'products']
        );

        $adminRole = Role::firstOrCreate(['code' => RoleCode::ADMIN->value], ['name' => 'Administrator']);
        $adminRole->permissions()->syncWithoutDetaching([$permView->id, $permManage->id, $permProdUpdate->id]);

        $this->admin = User::factory()->create(['username' => 'adm_daily_'.$uid, 'is_active' => true]);
        $this->admin->roles()->syncWithoutDetaching([$adminRole->id]);

        $supRole = Role::firstOrCreate(['code' => RoleCode::INVENTORY_SUPERVISOR->value], ['name' => 'Supervisor']);
        $supRole->permissions()->syncWithoutDetaching([$permView->id]);
        $supRole->permissions()->detach([$permManage->id]);

        $this->whMain = Location::create([
            'code' => 'WH-DLY-'.$uid,
            'name' => 'Gudang EDP Daily',
            'type' => LocationType::MAIN_WAREHOUSE->value,
            'is_active' => true,
        ]);
        $this->whTech = Location::create([
            'code' => 'TCH-DLY-'.$uid,
            'name' => 'Teknisi Daily',
            'type' => LocationType::FIELD_PERSONNEL->value,
            'is_active' => true,
        ]);

        // Pastikan viewerOnly punya akses penuh seluruh lokasi aktif
        $allActiveLocationIds = Location::query()->where('is_active', true)->pluck('id')->all();

        $this->viewerOnly = User::factory()->create(['username' => 'view_daily_'.$uid, 'is_active' => true]);
        $this->viewerOnly->roles()->syncWithoutDetaching([$supRole->id]);
        $this->viewerOnly->locations()->syncWithoutDetaching($allActiveLocationIds);

        // User dengan izin view/manage tetapi hanya boleh mengakses 1 lokasi (tidak global)
        $warehouseRole = Role::firstOrCreate(['code' => RoleCode::WAREHOUSE_OFFICER->value], ['name' => 'Petugas Gudang']);
        $warehouseRole->permissions()->syncWithoutDetaching([$permView->id, $permManage->id]);
        $this->restrictedLocationUser = User::factory()->create(['username' => 'rest_daily_'.$uid, 'is_active' => true]);
        $this->restrictedLocationUser->roles()->syncWithoutDetaching([$warehouseRole->id]);
        $this->restrictedLocationUser->locations()->sync([$this->whMain->id]);

        // Pastikan user tanpa permission daily_reconciliation tidak mendapat akses
        $techRole = Role::firstOrCreate(['code' => RoleCode::FIELD_TECHNICIAN->value], ['name' => 'Teknisi Lapangan']);
        $techRole->permissions()->detach([$permView->id, $permManage->id]);
        $this->noPermUser = User::factory()->create(['username' => 'noperm_daily_'.$uid, 'is_active' => true]);
        $this->noPermUser->roles()->syncWithoutDetaching([$techRole->id]);
        $this->noPermUser->locations()->syncWithoutDetaching([$this->whMain->id]);

        $this->lppEdpCategory = Category::firstOrCreate(
            ['code' => 'LPP-EDP-'.$uid],
            ['name' => 'Lpp Sparepart EDP BARU '.$uid, 'is_active' => true]
        );
        $this->otherCategory = Category::firstOrCreate(
            ['code' => 'OTHER-'.$uid],
            ['name' => 'Kategori Non-EDP '.$uid, 'is_active' => true]
        );
        $unit = Unit::firstOrCreate(['code' => 'PCS-DLY-'.$uid], ['name' => 'Pieces', 'symbol' => 'pcs', 'is_active' => true]);

        $this->prodEdpA = Product::create([
            'sku' => '7246'.$uid,
            'name' => 'BATTERY CMOS CR 2032 3V',
            'category_id' => $this->lppEdpCategory->id,
            'unit_id' => $unit->id,
            'unit_price' => 15000,
            'is_active' => true,
        ]);
        $this->prodEdpB = Product::create([
            'sku' => '69843'.$uid,
            'name' => 'CONNECTOR RJ45 CAT 6',
            'category_id' => $this->lppEdpCategory->id,
            'unit_id' => $unit->id,
            'unit_price' => 5000,
            'is_active' => true,
        ]);
        $this->prodOtherCat = Product::create([
            'sku' => '99881'.$uid,
            'name' => 'KERTAS HVS NON EDP',
            'category_id' => $this->otherCategory->id,
            'unit_id' => $unit->id,
            'unit_price' => 45000,
            'is_active' => true,
        ]);
    }

    public function test_provisional_lpp_computes_from_closed_prev_month_cutoff_neutralizing_transfers_and_ignoring_post_cutoff_and_defective(): void
    {
        // Bulan sebelumnya (2033-11) CLOSED dengan opening balance untuk 2033-12
        $prevClosed = InventoryPeriod::create([
            'period_key' => '2033-11',
            'year' => 2033,
            'month' => 11,
            'start_date' => '2033-11-01',
            'end_date' => '2033-11-30',
            'status' => PeriodStatus::CLOSED,
            'closed_at' => '2033-12-01 01:00:00',
            'closed_by' => $this->admin->id,
        ]);

        // Prod A memiliki 10 GOOD (6 gudang + 4 teknisi) dan 5 DEFECTIVE (diabaikan)
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $prevClosed->id,
            'product_id' => $this->prodEdpA->id,
            'location_id' => $this->whMain->id,
            'condition' => StockCondition::GOOD->value,
            'opening_balance' => 6,
            'total_in' => 0,
            'total_out' => 0,
            'total_adjustment' => 0,
            'closing_balance' => 6,
            'unit_price' => 15000,
            'total_value' => 90000,
        ]);
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $prevClosed->id,
            'product_id' => $this->prodEdpA->id,
            'location_id' => $this->whTech->id,
            'condition' => StockCondition::GOOD->value,
            'opening_balance' => 4,
            'total_in' => 0,
            'total_out' => 0,
            'total_adjustment' => 0,
            'closing_balance' => 4,
            'unit_price' => 15000,
            'total_value' => 60000,
        ]);
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $prevClosed->id,
            'product_id' => $this->prodEdpA->id,
            'location_id' => $this->whMain->id,
            'condition' => StockCondition::DEFECTIVE->value,
            'opening_balance' => 5,
            'total_in' => 0,
            'total_out' => 0,
            'total_adjustment' => 0,
            'closing_balance' => 5,
            'unit_price' => 15000,
            'total_value' => 75000,
        ]);

        // Mutasi rentang 1..8 Des 2033 untuk Prod A:
        // +5 receipt (4 Des), -2 issue (5 Des), transfer internal 3 (out + in dinetralkan), +1 adj (8 Des) => Akhir 8 Des = 10 + 5 - 2 + 1 = 14
        $this->recordMovement($this->prodEdpA->id, $this->whMain->id, StockCondition::GOOD, MovementType::RECEIPT, 5, '2033-12-04 10:00:00');
        $this->recordMovement($this->prodEdpA->id, $this->whMain->id, StockCondition::GOOD, MovementType::ISSUE, 2, '2033-12-05 14:00:00');
        $this->recordMovement($this->prodEdpA->id, $this->whMain->id, StockCondition::GOOD, MovementType::TRANSFER_OUT, 3, '2033-12-06 09:00:00');
        $this->recordMovement($this->prodEdpA->id, $this->whTech->id, StockCondition::GOOD, MovementType::TRANSFER_IN, 3, '2033-12-06 09:05:00');
        $this->recordMovement($this->prodEdpA->id, $this->whMain->id, StockCondition::GOOD, MovementType::ADJUSTMENT_IN, 1, '2033-12-08 17:00:00');
        // Mutasi 9 Des (setelah cut-off) HARUS diabaikan
        $this->recordMovement($this->prodEdpA->id, $this->whMain->id, StockCondition::GOOD, MovementType::ISSUE, 4, '2033-12-09 08:00:00');
        // Mutasi DEFECTIVE HARUS diabaikan
        $this->recordMovement($this->prodEdpA->id, $this->whMain->id, StockCondition::DEFECTIVE, MovementType::RECEIPT, 9, '2033-12-07 10:00:00');

        // Kategori lain yang tidak masuk filter kategori EDP
        $this->recordMovement($this->prodOtherCat->id, $this->whMain->id, StockCondition::GOOD, MovementType::RECEIPT, 20, '2033-12-03 10:00:00');

        $resp = $this->actingAs($this->viewerOnly)
            ->getJson("/api/v1/daily-reconciliations/provisional-lpp?start_date=2033-12-01&cutoff_date=2033-12-08&category_id={$this->lppEdpCategory->id}")
            ->assertOk()
            ->assertJsonPath('data.meta.opening_source', 'CLOSED_PREVIOUS_MONTH')
            ->assertJsonPath('data.meta.opening_period_key', '2033-11')
            ->assertJsonPath('data.summary.total_skus', 1)
            ->assertJsonPath('data.summary.qty.opening', '10.0000')
            ->assertJsonPath('data.summary.qty.in', '5.0000')
            ->assertJsonPath('data.summary.qty.out', '2.0000')
            ->assertJsonPath('data.summary.qty.adj', '1.0000')
            ->assertJsonPath('data.summary.qty.closing', '14.0000');

        $this->assertSame($this->prodEdpA->sku, $resp->json('data.rows.0.sku'));

        // Uji export XLSX LPP Sementara
        $xlsxResp = $this->actingAs($this->viewerOnly)
            ->get("/api/v1/daily-reconciliations/provisional-lpp/export?start_date=2033-12-01&cutoff_date=2033-12-08&category_id={$this->lppEdpCategory->id}")
            ->assertOk();

        $binary = $xlsxResp->streamedContent();
        $this->assertStringStartsWith('PK', $binary);

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'prov_lpp_').'.xlsx';
        file_put_contents($tmpXlsx, $binary);
        try {
            $reader = new Reader;
            $reader->open($tmpXlsx);
            $sheetName = null;
            foreach ($reader->getSheetIterator() as $sheet) {
                $sheetName = $sheet->getName();
                break;
            }
            $reader->close();
            $this->assertSame('LPP Sementara', $sheetName);
        } finally {
            @unlink($tmpXlsx);
        }
    }

    public function test_provisional_lpp_falls_back_to_live_rollback_when_previous_month_not_closed(): void
    {
        // Tidak ada period 2038-01 CLOSED; saldo live hari ini per prodEdpA adalah 12 GOOD (9 gudang + 3 teknisi)
        InventoryBalance::create([
            'product_id' => $this->prodEdpA->id,
            'location_id' => $this->whMain->id,
            'condition' => StockCondition::GOOD->value,
            'quantity' => '9.0000',
        ]);
        InventoryBalance::create([
            'product_id' => $this->prodEdpA->id,
            'location_id' => $this->whTech->id,
            'condition' => StockCondition::GOOD->value,
            'quantity' => '3.0000',
        ]);
        InventoryBalance::create([
            'product_id' => $this->prodEdpA->id,
            'location_id' => $this->whMain->id,
            'condition' => StockCondition::DEFECTIVE->value,
            'quantity' => '7.0000',
        ]);

        // Dalam rentang 1..8 Feb 2034: +5 masuk, -1 keluar -> net +4
        $this->recordMovement($this->prodEdpA->id, $this->whMain->id, StockCondition::GOOD, MovementType::RECEIPT, 5, '2034-02-02 10:00:00');
        $this->recordMovement($this->prodEdpA->id, $this->whMain->id, StockCondition::GOOD, MovementType::ISSUE, 1, '2034-02-07 10:00:00');
        // Pasca cut-off 9 Feb 2034: +2 masuk -> live saat ini 12, artinya s/d 8 Feb saldo akhir harus 12 - 2 = 10, dan saldo awal = 10 - 4 = 6
        $this->recordMovement($this->prodEdpA->id, $this->whMain->id, StockCondition::GOOD, MovementType::RECEIPT, 2, '2034-02-09 10:00:00');

        $this->actingAs($this->admin)
            ->getJson("/api/v1/daily-reconciliations/provisional-lpp?start_date=2034-02-01&cutoff_date=2034-02-08&category_id={$this->lppEdpCategory->id}")
            ->assertOk()
            ->assertJsonPath('data.meta.opening_source', 'LIVE_ROLLBACK')
            ->assertJsonPath('data.summary.qty.opening', '6.0000')
            ->assertJsonPath('data.summary.qty.in', '5.0000')
            ->assertJsonPath('data.summary.qty.out', '1.0000')
            ->assertJsonPath('data.summary.qty.closing', '10.0000')
            ->assertJsonPath('data.summary.qty.live_good', '12.0000');
    }

    public function test_daily_pdf_reconciliation_filters_category_flags_unregistered_plu_supports_trace_sync_and_export(): void
    {
        InventoryBalance::create([
            'product_id' => $this->prodEdpA->id,
            'location_id' => $this->whMain->id,
            'condition' => StockCondition::GOOD->value,
            'quantity' => '10.0000',
        ]);
        InventoryBalance::create([
            'product_id' => $this->prodEdpB->id,
            'location_id' => $this->whMain->id,
            'condition' => StockCondition::GOOD->value,
            'quantity' => '4.0000',
        ]);
        $this->recordMovement($this->prodEdpA->id, $this->whMain->id, StockCondition::GOOD, MovementType::RECEIPT, 10, '2034-03-02 09:00:00');
        $this->recordMovement($this->prodEdpB->id, $this->whMain->id, StockCondition::GOOD, MovementType::RECEIPT, 4, '2034-03-03 09:00:00');

        $pdfPayloadMismatch = $this->mockDailyParsedPayload('2034-03-01', '2034-03-07');
        $pdfPayloadValid = $this->mockDailyParsedPayload('2034-03-01', '2034-03-08');

        $mock = $this->mock(BrCabangPdfParserService::class);
        $mock->shouldReceive('parseFile')->twice()->andReturn($pdfPayloadMismatch, $pdfPayloadValid);

        // Tanggal PDF (s/d 07) beda dengan filter (s/d 08) tanpa force -> tolak 422
        $this->actingAs($this->admin)
            ->postJson('/api/v1/daily-reconciliations/reconcile-pdf', [
                'start_date' => '2034-03-01',
                'cutoff_date' => '2034-03-08',
                'category_id' => $this->lppEdpCategory->id,
                'pdf_file' => UploadedFile::fake()->create('BR_DAILY_07.pdf', 50, 'application/pdf'),
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.period_mismatch', true);

        // Upload valid (01 s/d 08) -> berhasil tersimpan tanpa butuh InventoryPeriod CLOSED
        $uploadResp = $this->actingAs($this->admin)
            ->postJson('/api/v1/daily-reconciliations/reconcile-pdf', [
                'start_date' => '2034-03-01',
                'cutoff_date' => '2034-03-08',
                'category_id' => $this->lppEdpCategory->id,
                'pdf_file' => UploadedFile::fake()->create('BR_DAILY_08.pdf', 50, 'application/pdf'),
            ])
            ->assertStatus(201);

        $recId = $uploadResp->json('data.id');
        $recModel = InventoryPeriodReconciliation::findOrFail($recId);
        $this->assertSame('DAILY', $recModel->reconciliation_scope);
        $this->assertNull($recModel->inventory_period_id);
        $this->assertSame($this->lppEdpCategory->id, $recModel->category_id);

        // Pastikan item kategori lain (prodOtherCat) dilewati, sementara PLU tak terdaftar (ONLY_IN_PDF) tetap muncul di mode 'all'
        $uploadResp->assertJsonPath('data.summary.other_category_skipped', 1)
            ->assertJsonPath('data.summary.pdf_zero_items_skipped', 1)
            ->assertJsonPath('data.summary.counts.price_diff_only', 1) // prodEdpA (qty cocok, beda harga)
            ->assertJsonPath('data.summary.counts.only_in_stockedp', 1) // prodEdpB (tidak ada di PDF)
            ->assertJsonPath('data.summary.counts.only_in_pdf', 1); // 999999 (belum di master)

        // Filter product_scope=registered mengecualikan ONLY_IN_PDF yang belum di master
        $regDetail = $this->actingAs($this->viewerOnly)
            ->getJson("/api/v1/daily-reconciliations/{$recId}?product_scope=registered")
            ->assertOk();
        $this->assertSame(2, $regDetail->json('data.pagination.total'));

        $allDetail = $this->actingAs($this->viewerOnly)
            ->getJson("/api/v1/daily-reconciliations/{$recId}?product_scope=all")
            ->assertOk();
        $this->assertSame(3, $allDetail->json('data.pagination.total'));

        // Trace item pada rekonsiliasi harian (tanpa inventory_period_id) harus berjalan mulus
        $priceDiffItem = collect($allDetail->json('data.items'))->firstWhere('sku', $this->prodEdpA->sku);
        $this->actingAs($this->viewerOnly)
            ->getJson("/api/v1/daily-reconciliations/{$recId}/items/{$priceDiffItem['id']}/trace")
            ->assertOk()
            ->assertJsonPath('data.target_period_key', '2034-03-08')
            ->assertJsonPath('data.product.sku', $this->prodEdpA->sku);

        // Sinkron harga (admin punya daily_reconciliation.manage + products.update)
        $this->actingAs($this->admin)
            ->postJson("/api/v1/daily-reconciliations/{$recId}/sync-prices", [
                'item_ids' => [$priceDiffItem['id']],
            ])
            ->assertOk()
            ->assertJsonPath('data.updated_count', 1);
        $this->assertSame('16500.00', (string) $this->prodEdpA->fresh()->unit_price);

        // Export Excel 3-Sheet
        $exportResp = $this->actingAs($this->viewerOnly)
            ->get("/api/v1/daily-reconciliations/{$recId}/export")
            ->assertOk();
        $this->assertStringStartsWith('PK', $exportResp->streamedContent());
    }

    public function test_daily_reconciliation_rbac_and_global_location_enforcement(): void
    {
        // Tanpa permission daily_reconciliation.view -> 403
        $this->actingAs($this->noPermUser)
            ->getJson('/api/v1/daily-reconciliations/provisional-lpp')
            ->assertStatus(403);

        // viewerOnly punya daily_reconciliation.view tetapi TIDAK punya manage -> upload PDF harus 403
        $this->actingAs($this->viewerOnly)
            ->postJson('/api/v1/daily-reconciliations/reconcile-pdf', [
                'start_date' => '2034-03-01',
                'cutoff_date' => '2034-03-08',
                'pdf_file' => UploadedFile::fake()->create('test.pdf', 10, 'application/pdf'),
            ])
            ->assertStatus(403);

        // User punya permission tetapi lokasi tidak global (hanya 1 dari >=2 lokasi aktif) -> 403
        $this->actingAs($this->restrictedLocationUser)
            ->getJson('/api/v1/daily-reconciliations/provisional-lpp')
            ->assertStatus(403);
    }

    private function recordMovement(
        int $productId,
        int $locationId,
        StockCondition $condition,
        MovementType $type,
        int $qty,
        string $occurredAt
    ): void {
        StockMovement::create([
            'movement_id' => Str::uuid()->toString(),
            'product_id' => $productId,
            'location_id' => $locationId,
            'condition' => $condition->value,
            'movement_type' => $type->value,
            'quantity' => $qty,
            'quantity_before' => 0,
            'quantity_after' => $qty,
            'reference_type' => Product::class,
            'reference_id' => $this->refSeq++,
            'reference_number' => 'DLY-TEST-'.substr(Str::uuid()->toString(), 0, 8),
            'occurred_at' => $occurredAt,
            'created_at' => $occurredAt,
            'created_by' => $this->admin->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function mockDailyParsedPayload(string $startDate, string $endDate): array
    {
        return [
            'branch_label' => 'G175 - IDM LAMPUNG',
            'period_label' => "{$startDate} s/d {$endDate}",
            'period_key' => substr($endDate, 0, 7),
            'period_start' => $startDate,
            'period_end' => $endDate,
            'footer_qty' => null,
            'footer_rp' => null,
            'grand_totals_verified' => true,
            'items' => [
                // 1. Beda harga saja pada kategori EDP (qty cocok 100%: Awal 0 + Masuk 10 = Akhir 10)
                [
                    'row_no' => 1,
                    'plu' => $this->prodEdpA->sku,
                    'name' => $this->prodEdpA->name,
                    'opening_qty' => '0.0000',
                    'in_ho_qty' => '10.0000',
                    'in_supplier_qty' => '0.0000',
                    'in_mutation_qty' => '0.0000',
                    'in_qty' => '10.0000',
                    'out_user_qty' => '0.0000',
                    'out_mutation_qty' => '0.0000',
                    'out_return_qty' => '0.0000',
                    'out_qty' => '0.0000',
                    'adjustment_qty' => '0.0000',
                    'closing_qty' => '10.0000',
                    'opening_rp' => '0.00',
                    'in_rp' => '165000.00',
                    'out_rp' => '0.00',
                    'adjustment_rp' => '0.00',
                    'closing_rp' => '165000.00',
                    'unit_price' => '16500.00',
                    'is_all_zero' => false,
                ],
                // 2. Item kategori lain (HARUS dilewati saat filter category = Lpp Sparepart EDP BARU)
                [
                    'row_no' => 2,
                    'plu' => $this->prodOtherCat->sku,
                    'name' => $this->prodOtherCat->name,
                    'opening_qty' => '0.0000',
                    'in_ho_qty' => '20.0000',
                    'in_supplier_qty' => '0.0000',
                    'in_mutation_qty' => '0.0000',
                    'in_qty' => '20.0000',
                    'out_user_qty' => '0.0000',
                    'out_mutation_qty' => '0.0000',
                    'out_return_qty' => '0.0000',
                    'out_qty' => '0.0000',
                    'adjustment_qty' => '0.0000',
                    'closing_qty' => '20.0000',
                    'opening_rp' => '0.00',
                    'in_rp' => '900000.00',
                    'out_rp' => '0.00',
                    'adjustment_rp' => '0.00',
                    'closing_rp' => '900000.00',
                    'unit_price' => '45000.00',
                    'is_all_zero' => false,
                ],
                // 3. PLU aktif belum terdaftar di master StockEdp (ONLY_IN_PDF)
                [
                    'row_no' => 3,
                    'plu' => '999999',
                    'name' => 'BARANG TAK TERDAFTAR MASTER',
                    'opening_qty' => '1.0000',
                    'in_ho_qty' => '0.0000',
                    'in_supplier_qty' => '0.0000',
                    'in_mutation_qty' => '0.0000',
                    'in_qty' => '0.0000',
                    'out_user_qty' => '0.0000',
                    'out_mutation_qty' => '0.0000',
                    'out_return_qty' => '0.0000',
                    'out_qty' => '0.0000',
                    'adjustment_qty' => '0.0000',
                    'closing_qty' => '1.0000',
                    'opening_rp' => '25000.00',
                    'in_rp' => '0.00',
                    'out_rp' => '0.00',
                    'adjustment_rp' => '0.00',
                    'closing_rp' => '25000.00',
                    'unit_price' => '25000.00',
                    'is_all_zero' => false,
                ],
                // 4. Baris nol penuh (dilewati di UI)
                [
                    'row_no' => 4,
                    'plu' => '000000',
                    'name' => 'PLU NOL',
                    'opening_qty' => '0.0000',
                    'in_ho_qty' => '0.0000',
                    'in_supplier_qty' => '0.0000',
                    'in_mutation_qty' => '0.0000',
                    'in_qty' => '0.0000',
                    'out_user_qty' => '0.0000',
                    'out_mutation_qty' => '0.0000',
                    'out_return_qty' => '0.0000',
                    'out_qty' => '0.0000',
                    'adjustment_qty' => '0.0000',
                    'closing_qty' => '0.0000',
                    'opening_rp' => '0.00',
                    'in_rp' => '0.00',
                    'out_rp' => '0.00',
                    'adjustment_rp' => '0.00',
                    'closing_rp' => '0.00',
                    'unit_price' => '0.00',
                    'is_all_zero' => true,
                ],
            ],
        ];
    }
}
