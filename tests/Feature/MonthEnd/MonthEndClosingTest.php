<?php

namespace Tests\Feature\MonthEnd;

use App\Features\Auth\Enums\PermissionCode;
use App\Features\Auth\Enums\RoleCode;
use App\Features\Auth\Models\Permission;
use App\Features\Auth\Models\Role;
use App\Features\Auth\Models\User;
use App\Features\Category\Models\Category;
use App\Features\Inventory\Enums\MovementType;
use App\Features\Inventory\Enums\ReceiptStatus;
use App\Features\Inventory\Enums\StockCondition;
use App\Features\Inventory\Models\InventoryBalance;
use App\Features\Inventory\Models\StockMovement;
use App\Features\Inventory\Models\StockReceipt;
use App\Features\Location\Enums\LocationType;
use App\Features\Location\Models\Location;
use App\Features\MonthEnd\Enums\PeriodStatus;
use App\Features\MonthEnd\Models\InventoryPeriod;
use App\Features\MonthEnd\Models\InventoryPeriodSnapshot;
use App\Features\Product\Models\Product;
use App\Features\Rma\Enums\RmaStatus;
use App\Features\Rma\Models\VendorRma;
use App\Features\Supplier\Models\Supplier;
use App\Features\Unit\Models\Unit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonthEndClosingTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;
    protected User $regularUser;
    protected Location $warehouse;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $uid = substr(uniqid(), -5);

        // Setup Admin User with month_end permissions
        $this->admin = User::factory()->create([
            'username' => 'admin_close_'.$uid,
            'is_active' => true,
        ]);

        $adminRole = Role::firstOrCreate(['code' => RoleCode::ADMIN->value], ['name' => 'Administrator']);
        $this->admin->roles()->syncWithoutDetaching([$adminRole->id]);

        $perms = [
            PermissionCode::MONTH_END_VIEW->value,
            PermissionCode::MONTH_END_CLOSE->value,
            PermissionCode::MONTH_END_REOPEN->value,
        ];
        foreach ($perms as $permCode) {
            $perm = Permission::firstOrCreate(['code' => $permCode], ['name' => $permCode, 'group' => 'month_end']);
            $adminRole->permissions()->syncWithoutDetaching([$perm->id]);
        }

        // Regular user without month_end permissions
        $this->regularUser = User::factory()->create([
            'username' => 'regular_'.$uid,
            'is_active' => true,
        ]);

        $category = Category::firstOrCreate(['code' => 'CAT-CLOSE'], ['name' => 'Hardware', 'is_active' => true]);
        $unit = Unit::firstOrCreate(['code' => 'PCS'], ['name' => 'Pieces', 'symbol' => 'pcs', 'is_active' => true]);

        $this->product = Product::create([
            'sku' => 'SKU-CLOSE-'.$uid,
            'name' => 'Produk Tutup Buku',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'unit_price' => 200000,
            'is_active' => true,
        ]);

        $this->warehouse = Location::create([
            'code' => 'WH-CLOSE-'.$uid,
            'name' => 'Gudang Tutup Buku',
            'type' => LocationType::MAIN_WAREHOUSE->value,
            'is_active' => true,
        ]);

        // Beri stok saldo berjalan
        InventoryBalance::create([
            'product_id' => $this->product->id,
            'location_id' => $this->warehouse->id,
            'condition' => 'GOOD',
            'quantity' => 25,
        ]);
    }

    public function test_regular_user_cannot_close_period(): void
    {
        $payload = [
            'year' => 2026,
            'month' => 5,
            'notes' => 'Tutup buku oleh user biasa',
        ];

        $response = $this->actingAs($this->regularUser)->postJson('/api/v1/month-end/periods/close', $payload);

        $response->assertStatus(403);
    }

    public function test_admin_can_close_period_and_freeze_snapshots(): void
    {
        $payload = [
            'year' => 2026,
            'month' => 5,
            'notes' => 'Tutup buku resmi Mei 2026',
            'force' => true,
        ];

        $response = $this->actingAs($this->admin)->postJson('/api/v1/month-end/periods/close', $payload);

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        // Verifikasi database record InventoryPeriod
        $period = InventoryPeriod::where('period_key', '2026-05')->first();
        $this->assertNotNull($period);
        $this->assertEquals(PeriodStatus::CLOSED, $period->status);
        $this->assertEquals($this->admin->id, $period->closed_by);
        $this->assertNotNull($period->closed_at);

        // Verifikasi snapshot persediaan terbuat
        $snapshot = InventoryPeriodSnapshot::where('inventory_period_id', $period->id)
            ->where('product_id', $this->product->id)
            ->where('location_id', $this->warehouse->id)
            ->where('condition', 'GOOD')
            ->first();

        $this->assertNotNull($snapshot);
        $this->assertEquals(25, (float) $snapshot->closing_balance);
        $this->assertEquals(200000, (float) $snapshot->unit_price);
        $this->assertEquals(5000000, (float) $snapshot->total_value); // 25 * 200,000 = 5,000,000
    }

    public function test_it_lists_closed_periods_and_snapshots(): void
    {
        // Tutup periode terlebih dahulu
        $this->actingAs($this->admin)->postJson('/api/v1/month-end/periods/close', [
            'year' => 2026,
            'month' => 6,
            'force' => true,
        ]);

        $period = InventoryPeriod::where('period_key', '2026-06')->first();

        // 1. List periods
        $response = $this->actingAs($this->admin)->getJson('/api/v1/month-end/periods');
        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        // 2. View Snapshots for this period
        $snapshotRes = $this->actingAs($this->admin)->getJson("/api/v1/month-end/periods/{$period->id}/snapshots");
        $snapshotRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.period.period_key', '2026-06')
            ->assertJsonStructure([
                'data' => [
                    'category_breakdown',
                ],
            ]);
    }

    public function test_it_returns_approaching_period_closing_alert(): void
    {
        $today = \Carbon\Carbon::today();

        InventoryPeriod::create([
            'period_key' => $today->format('Y-m'),
            'year' => $today->year,
            'month' => $today->month,
            'start_date' => $today->copy()->startOfMonth()->toDateString(),
            'end_date' => $today->copy()->addDays(2)->toDateString(),
            'status' => PeriodStatus::OPEN,
        ]);

        $response = $this->actingAs($this->admin)->getJson('/api/v1/month-end/approaching-alert');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.days_remaining', 2);
    }

    public function test_close_period_blocks_when_draft_exists_without_force(): void
    {
        $supplier = Supplier::create([
            'code' => 'SUP-DRAFT-'.substr(uniqid(), -5),
            'name' => 'Supplier Draft Check',
            'is_active' => true,
        ]);

        $receipt = StockReceipt::create([
            'receipt_number' => 'RCV-DRAFT-'.substr(uniqid(), -5),
            'supplier_id' => $supplier->id,
            'date' => '2026-05-12',
            'status' => ReceiptStatus::DRAFT->value,
            'created_by' => $this->admin->id,
        ]);
        $receipt->items()->create([
            'product_id' => $this->product->id,
            'location_id' => $this->warehouse->id,
            'quantity' => 3,
        ]);

        $blockedRes = $this->actingAs($this->admin)->postJson('/api/v1/month-end/periods/close', [
            'year' => 2026,
            'month' => 5,
            'force' => false,
        ]);

        $blockedRes->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertStringContainsString('DRAFT', $blockedRes->json('message'));

        // Dengan force=true, tetap bisa ditutup
        $forcedRes = $this->actingAs($this->admin)->postJson('/api/v1/month-end/periods/close', [
            'year' => 2026,
            'month' => 5,
            'force' => true,
        ]);

        $forcedRes->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_close_period_tracks_rma_dispatch_rolls_back_post_cutoff_and_skips_reopened_month(): void
    {
        // Ubah saldo berjalan GOOD menjadi 17 (seolah ada penerimaan +2 pada Juni setelah cut-off Mei)
        InventoryBalance::where('product_id', $this->product->id)
            ->where('location_id', $this->warehouse->id)
            ->where('condition', 'GOOD')
            ->update(['quantity' => 17]);

        // Saldo berjalan DEFECTIVE = 8
        InventoryBalance::create([
            'product_id' => $this->product->id,
            'location_id' => $this->warehouse->id,
            'condition' => StockCondition::DEFECTIVE->value,
            'quantity' => 8,
        ]);

        // Mutasi di dalam bulan Mei 2026: +20 RECEIPT, -5 ISSUE (GOOD), -2 RMA_DISPATCH (DEFECTIVE)
        $this->recordTestMovement(StockCondition::GOOD->value, MovementType::RECEIPT->value, '20.0000', '0.0000', '20.0000', '2026-05-10 10:00:00', 1);
        $this->recordTestMovement(StockCondition::GOOD->value, MovementType::ISSUE->value, '5.0000', '20.0000', '15.0000', '2026-05-18 14:00:00', 2);
        $this->recordTestMovement(StockCondition::DEFECTIVE->value, MovementType::RMA_DISPATCH->value, '2.0000', '10.0000', '8.0000', '2026-05-20 09:00:00', 3);

        // Mutasi SETELAH cut-off Mei (bulan Juni): +2 RECEIPT (tidak boleh masuk saldo Mei)
        $this->recordTestMovement(StockCondition::GOOD->value, MovementType::RECEIPT->value, '2.0000', '15.0000', '17.0000', '2026-06-03 11:00:00', 4);

        // Tutup periode Mei 2026 -> pastikan Juni +2 ter-rollback & RMA_DISPATCH tercatat
        $closeRes = $this->actingAs($this->admin)->postJson('/api/v1/month-end/periods/close', [
            'year' => 2026,
            'month' => 5,
            'force' => true,
        ]);
        $closeRes->assertStatus(200);

        $mayPeriod = InventoryPeriod::where('period_key', '2026-05')->firstOrFail();

        $goodSnap = InventoryPeriodSnapshot::where('inventory_period_id', $mayPeriod->id)
            ->where('product_id', $this->product->id)
            ->where('location_id', $this->warehouse->id)
            ->where('condition', StockCondition::GOOD->value)
            ->firstOrFail();
        $this->assertEquals('15.0000', $goodSnap->closing_balance);
        $this->assertEquals('20.0000', $goodSnap->total_in);
        $this->assertEquals('5.0000', $goodSnap->total_out);
        $this->assertEquals('0.0000', $goodSnap->opening_balance);

        $defSnap = InventoryPeriodSnapshot::where('inventory_period_id', $mayPeriod->id)
            ->where('product_id', $this->product->id)
            ->where('location_id', $this->warehouse->id)
            ->where('condition', StockCondition::DEFECTIVE->value)
            ->firstOrFail();
        $this->assertEquals('2.0000', $defSnap->total_out);
        $this->assertEquals('8.0000', $defSnap->closing_balance);
        $this->assertEquals('10.0000', $defSnap->opening_balance);

        // Tutup bulan sama dua kali harus ditolak (422)
        $this->actingAs($this->admin)->postJson('/api/v1/month-end/periods/close', [
            'year' => 2026,
            'month' => 5,
            'force' => true,
        ])->assertStatus(422);

        // Buat periode antara (2026-06) berstatus OPEN (reopened), lalu tutup 2026-07:
        // tidak boleh melompat mengambil saldo 2026-05
        InventoryPeriod::create([
            'period_key' => '2026-06',
            'year' => 2026,
            'month' => 6,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
            'status' => PeriodStatus::OPEN,
        ]);

        $this->recordTestMovement(StockCondition::GOOD->value, MovementType::RECEIPT->value, '1.0000', '17.0000', '18.0000', '2026-07-05 10:00:00', 5);
        InventoryBalance::where('product_id', $this->product->id)
            ->where('location_id', $this->warehouse->id)
            ->where('condition', 'GOOD')
            ->update(['quantity' => 18]);

        $this->actingAs($this->admin)->postJson('/api/v1/month-end/periods/close', [
            'year' => 2026,
            'month' => 7,
            'force' => true,
        ])->assertStatus(200);

        $julyPeriod = InventoryPeriod::where('period_key', '2026-07')->firstOrFail();
        $julyGoodSnap = InventoryPeriodSnapshot::where('inventory_period_id', $julyPeriod->id)
            ->where('product_id', $this->product->id)
            ->where('location_id', $this->warehouse->id)
            ->where('condition', StockCondition::GOOD->value)
            ->firstOrFail();

        $this->assertEquals('18.0000', $julyGoodSnap->closing_balance);
        $this->assertEquals('17.0000', $julyGoodSnap->opening_balance);
    }

    public function test_snapshots_location_filter_for_print_and_filtered_export_and_restricted_user_scoping(): void
    {
        $uid = substr(uniqid(), -5);
        $secondCat = Category::create(['code' => 'CAT-EXP-'.$uid, 'name' => 'Kabel & Konektor', 'is_active' => true]);
        $secondProd = Product::create([
            'sku' => 'SKU-EXP-'.$uid,
            'name' => 'Kabel LAN Cat6',
            'category_id' => $secondCat->id,
            'unit_id' => $this->product->unit_id,
            'unit_price' => 50000,
            'is_active' => true,
        ]);
        $secondLoc = Location::create([
            'code' => 'WH-SEC-'.$uid,
            'name' => 'Gudang Cabang Kedua',
            'type' => LocationType::MAIN_WAREHOUSE->value,
            'is_active' => true,
        ]);

        InventoryBalance::create([
            'product_id' => $secondProd->id,
            'location_id' => $secondLoc->id,
            'condition' => 'GOOD',
            'quantity' => 10,
        ]);

        // Draft di kedua lokasi untuk cek scoping summary()
        $supplier = Supplier::create([
            'code' => 'SUP-SC-'.$uid,
            'name' => 'Supplier Scope',
            'is_active' => true,
        ]);
        $draftA = StockReceipt::create([
            'receipt_number' => 'RCV-A-'.$uid,
            'supplier_id' => $supplier->id,
            'date' => '2026-08-10',
            'status' => ReceiptStatus::DRAFT->value,
            'created_by' => $this->admin->id,
        ]);
        $draftA->items()->create(['product_id' => $this->product->id, 'location_id' => $this->warehouse->id, 'quantity' => 1]);

        $draftB = StockReceipt::create([
            'receipt_number' => 'RCV-B-'.$uid,
            'supplier_id' => $supplier->id,
            'date' => '2026-08-10',
            'status' => ReceiptStatus::DRAFT->value,
            'created_by' => $this->admin->id,
        ]);
        $draftB->items()->create(['product_id' => $secondProd->id, 'location_id' => $secondLoc->id, 'quantity' => 2]);

        $this->actingAs($this->admin)->postJson('/api/v1/month-end/periods/close', [
            'year' => 2026,
            'month' => 8,
            'force' => true,
        ])->assertStatus(200);

        $period = InventoryPeriod::where('period_key', '2026-08')->firstOrFail();

        // 1. Cek locations & for_print=1 meski per_page=1
        $printRes = $this->actingAs($this->admin)->getJson(
            "/api/v1/month-end/periods/{$period->id}/snapshots?per_page=1&for_print=1"
        );
        $printRes->assertStatus(200)
            ->assertJsonStructure(['data' => ['locations']]);
        $this->assertGreaterThanOrEqual(2, count($printRes->json('data.snapshots')));

        // 2. Ekspor Excel (.xlsx) dengan filter location_id & category_id
        $xlsxRes = $this->actingAs($this->admin)->get(
            "/api/v1/month-end/periods/{$period->id}/export?format=xlsx&location_id={$secondLoc->id}&category_id={$secondCat->id}"
        );
        $xlsxRes->assertStatus(200)
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $xlsxContent = $xlsxRes->streamedContent();
        $this->assertStringStartsWith('PK', $xlsxContent);

        // 3. Ekspor CSV terfilter hanya memuat item yang sesuai filter
        $csvRes = $this->actingAs($this->admin)->get(
            "/api/v1/month-end/periods/{$period->id}/export?format=csv&location_id={$secondLoc->id}&search={$secondProd->sku}"
        );
        $csvRes->assertStatus(200);
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString($secondProd->sku, $csvContent);
        $this->assertStringNotContainsString($this->product->sku, $csvContent);

        // 4. Restricted officer (hanya punya akses ke $this->warehouse)
        $officerRole = Role::firstOrCreate(['code' => RoleCode::WAREHOUSE_OFFICER->value], ['name' => 'Warehouse Officer']);
        $viewPerm = Permission::firstOrCreate(['code' => PermissionCode::MONTH_END_VIEW->value], ['name' => PermissionCode::MONTH_END_VIEW->value, 'group' => 'month_end']);
        $officerRole->permissions()->syncWithoutDetaching([$viewPerm->id]);

        $restrictedUser = User::factory()->create(['username' => 'officer_me_'.$uid, 'is_active' => true]);
        $restrictedUser->roles()->sync([$officerRole->id]);
        $restrictedUser->locations()->sync([$this->warehouse->id]);

        // index() hanya menghitung valuasi milik $this->warehouse (25 * 200.000 = 5.000.000)
        $indexRes = $this->actingAs($restrictedUser)->getJson('/api/v1/month-end/periods');
        $indexRes->assertStatus(200);
        $targetPeriod = collect($indexRes->json('data'))->firstWhere('id', $period->id);
        $this->assertNotNull($targetPeriod);
        $this->assertEquals(1, $targetPeriod['snapshots_count']);
        $this->assertEquals(5000000, $targetPeriod['total_valuation']);

        // summary() hanya melihat 1 draft receipt milik $this->warehouse
        $sumRes = $this->actingAs($restrictedUser)->getJson('/api/v1/month-end/summary?year=2026&month=8');
        $sumRes->assertStatus(200);
        $this->assertSame(['1 Penerimaan Barang (Receipts) Draft'], $sumRes->json('data.pending_documents'));

        // export() ke lokasi terlarang ditolak 403
        $this->actingAs($restrictedUser)->get(
            "/api/v1/month-end/periods/{$period->id}/export?location_id={$secondLoc->id}"
        )->assertStatus(403);
    }

    public function test_close_period_blocks_when_vendor_rma_draft_exists_and_respects_location_scope(): void
    {
        $uid = substr(uniqid(), -5);
        $supplier = Supplier::create([
            'code' => 'SUP-RMA-'.$uid,
            'name' => 'Supplier RMA Test',
            'is_active' => true,
        ]);

        $otherLoc = Location::create([
            'code' => 'WH-RMA-OTHER-'.$uid,
            'name' => 'Gudang Lain RMA',
            'type' => LocationType::MAIN_WAREHOUSE->value,
            'is_active' => true,
        ]);

        $rma = VendorRma::create([
            'rma_number' => 'RMA-DRAFT-'.$uid,
            'supplier_id' => $supplier->id,
            'origin_location_id' => $otherLoc->id,
            'status' => RmaStatus::DRAFT,
            'dispatch_date' => '2026-09-14',
            'created_by' => $this->admin->id,
        ]);
        $rma->refresh();

        // Penutupan September 2026 tanpa force harus ditolak karena ada RMA Draft
        $blocked = $this->actingAs($this->admin)->postJson('/api/v1/month-end/periods/close', [
            'year' => 2026,
            'month' => 9,
            'force' => false,
        ]);
        $blocked->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertStringContainsString('Klaim RMA Vendor Draft', $blocked->json('message'));

        // Petugas terbatas di $this->warehouse tidak melihat draft RMA milik $otherLoc di summary()
        $officerRole = Role::firstOrCreate(['code' => RoleCode::WAREHOUSE_OFFICER->value], ['name' => 'Warehouse Officer']);
        $viewPerm = Permission::firstOrCreate(['code' => PermissionCode::MONTH_END_VIEW->value], ['name' => PermissionCode::MONTH_END_VIEW->value, 'group' => 'month_end']);
        $officerRole->permissions()->syncWithoutDetaching([$viewPerm->id]);

        $officer = User::factory()->create(['username' => 'officer_rma_'.$uid, 'is_active' => true]);
        $officer->roles()->sync([$officerRole->id]);
        $officer->locations()->sync([$this->warehouse->id]);

        $sumRes = $this->actingAs($officer)->getJson('/api/v1/month-end/summary?year=2026&month=9');
        $sumRes->assertStatus(200)
            ->assertJsonPath('data.pending_count', 0);
    }

    public function test_export_separates_adjustments_from_in_out_and_outputs_20_columns_with_rupiah_values(): void
    {
        // Uji pemisahan Masuk/Keluar murni vs Penyesuaian netto (termasuk ketika ADJUSTMENT_IN dan ADJUSTMENT_OUT terjadi bersama)
        // Saldo awal = 10, RECEIPT = +5, ISSUE = -2, ADJUSTMENT_IN = +8, ADJUSTMENT_OUT = -3 => Saldo akhir = 18
        InventoryBalance::where('product_id', $this->product->id)
            ->where('location_id', $this->warehouse->id)
            ->where('condition', StockCondition::GOOD->value)
            ->update(['quantity' => 18]);

        $this->recordTestMovement(StockCondition::GOOD->value, MovementType::RECEIPT->value, '5.0000', '10.0000', '15.0000', '2026-10-05 10:00:00', 101);
        $this->recordTestMovement(StockCondition::GOOD->value, MovementType::ISSUE->value, '2.0000', '15.0000', '13.0000', '2026-10-08 10:00:00', 102);
        $this->recordTestMovement(StockCondition::GOOD->value, MovementType::ADJUSTMENT_IN->value, '8.0000', '13.0000', '21.0000', '2026-10-12 10:00:00', 103);
        $this->recordTestMovement(StockCondition::GOOD->value, MovementType::ADJUSTMENT_OUT->value, '3.0000', '21.0000', '18.0000', '2026-10-15 10:00:00', 104);

        $this->actingAs($this->admin)->postJson('/api/v1/month-end/periods/close', [
            'year' => 2026,
            'month' => 10,
            'force' => true,
        ])->assertStatus(200);

        $period = InventoryPeriod::where('period_key', '2026-10')->firstOrFail();

        $csvRes = $this->actingAs($this->admin)->get(
            "/api/v1/month-end/periods/{$period->id}/export?format=csv&search={$this->product->sku}"
        );
        $csvRes->assertStatus(200);

        $raw = ltrim($csvRes->streamedContent(), "\xEF\xBB\xBF");
        $lines = array_values(array_filter(preg_split("/\r\n|\n|\r/", trim($raw))));
        $this->assertCount(2, $lines);

        $headers = str_getcsv($lines[0]);
        $row = str_getcsv($lines[1]);

        $this->assertSame([
            'Periode', 'Kategori', 'SKU', 'Nama Produk', 'Barcode', 'Satuan',
            'Kode Lokasi', 'Lokasi', 'Kondisi',
            'Saldo Awal (Qty)', 'Saldo Awal (Rp)',
            'Masuk (Qty)', 'Masuk (Rp)',
            'Keluar (Qty)', 'Keluar (Rp)',
            'Penyesuaian (Qty)', 'Penyesuaian (Rp)',
            'Saldo Akhir (Qty)', 'Saldo Akhir (Rp)',
            'Harga Satuan',
        ], $headers);

        $this->assertCount(20, $row);
        $this->assertSame('2026-10', $row[0]);
        $this->assertSame($this->product->sku, $row[2]);
        $this->assertEquals('10.0000', $row[9]);     // Saldo Awal (Qty)
        $this->assertEquals('2000000.00', $row[10]); // Saldo Awal (Rp) = 10 * 200.000
        $this->assertEquals('5.0000', $row[11]);     // Masuk murni (Qty) = 5 (tanpa ADJUSTMENT_IN)
        $this->assertEquals('1000000.00', $row[12]); // Masuk (Rp) = 5 * 200.000
        $this->assertEquals('2.0000', $row[13]);     // Keluar murni (Qty) = 2 (tanpa ADJUSTMENT_OUT)
        $this->assertEquals('400000.00', $row[14]);  // Keluar (Rp) = 2 * 200.000
        $this->assertEquals('5.0000', $row[15]);     // Penyesuaian neto (Qty) = 8 - 3 = 5
        $this->assertEquals('1000000.00', $row[16]); // Penyesuaian (Rp) = 5 * 200.000
        $this->assertEquals('18.0000', $row[17]);    // Saldo Akhir (Qty) = 10 + 5 - 2 + 5
        $this->assertEquals('3600000.00', $row[18]); // Saldo Akhir (Rp) = 2000000 + 1000000 - 400000 + 1000000
        $this->assertEquals('200000.00', $row[19]);  // Harga Satuan

        // Pastikan ekspor .xlsx juga ter-stream valid dengan filter yang sama
        $xlsxRes = $this->actingAs($this->admin)->get(
            "/api/v1/month-end/periods/{$period->id}/export?format=xlsx&search={$this->product->sku}"
        );
        $xlsxRes->assertStatus(200)
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $xlsxRes->streamedContent());
    }

    private function recordTestMovement(
        string $condition,
        string $movementType,
        string $quantity,
        string $before,
        string $after,
        string $occurredAt,
        int $referenceId
    ): void {
        StockMovement::create([
            'movement_id' => Str::uuid()->toString(),
            'product_id' => $this->product->id,
            'location_id' => $this->warehouse->id,
            'condition' => $condition,
            'movement_type' => $movementType,
            'quantity' => $quantity,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'reference_type' => StockReceipt::class,
            'reference_id' => $referenceId,
            'reference_number' => "REF-{$referenceId}",
            'occurred_at' => $occurredAt,
            'created_by' => $this->admin->id,
        ]);
    }
}
