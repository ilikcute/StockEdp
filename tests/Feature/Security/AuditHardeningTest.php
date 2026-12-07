<?php

namespace Tests\Feature\Security;

use App\Features\Auth\Enums\PermissionCode;
use App\Features\Auth\Enums\RoleCode;
use App\Features\Auth\Models\Permission;
use App\Features\Auth\Models\Role;
use App\Features\Auth\Models\User;
use App\Features\Category\Models\Category;
use App\Features\Inventory\Actions\CompleteStockOpnameAction;
use App\Features\Inventory\Actions\DeleteStockAdjustmentAction;
use App\Features\Inventory\Actions\DeleteStockIssueAction;
use App\Features\Inventory\Actions\DeleteStockReceiptAction;
use App\Features\Inventory\Actions\DeleteStockTransferAction;
use App\Features\Inventory\Actions\InputCountAction;
use App\Features\Inventory\Actions\PostStockOpnameAction;
use App\Features\Inventory\Actions\ReceiveStockTransferAction;
use App\Features\Inventory\Actions\StartStockOpnameAction;
use App\Features\Inventory\Enums\AdjustmentReason;
use App\Features\Inventory\Enums\AdjustmentStatus;
use App\Features\Inventory\Enums\IssueStatus;
use App\Features\Inventory\Enums\MovementType;
use App\Features\Inventory\Enums\OpnameStatus;
use App\Features\Inventory\Enums\ReceiptStatus;
use App\Features\Inventory\Enums\StockCondition;
use App\Features\Inventory\Enums\TransferStatus;
use App\Features\Inventory\Enums\TransferType;
use App\Features\Inventory\Models\InventoryBalance;
use App\Features\Inventory\Models\StockAdjustment;
use App\Features\Inventory\Models\StockIssue;
use App\Features\Inventory\Models\StockMovement;
use App\Features\Inventory\Models\StockOpname;
use App\Features\Inventory\Models\StockReceipt;
use App\Features\Inventory\Models\StockTransfer;
use App\Features\Inventory\Models\StockTransferItem;
use App\Features\Inventory\Repositories\Eloquent\StockMovementRepository;
use App\Features\Inventory\Services\InventoryFreezeService;
use App\Features\Inventory\Services\InventoryReconciliationService;
use App\Features\Location\Enums\LocationType;
use App\Features\Location\Models\Location;
use App\Features\MonthEnd\Actions\CloseInventoryPeriodAction;
use App\Features\MonthEnd\Enums\PeriodStatus;
use App\Features\MonthEnd\Models\InventoryPeriod;
use App\Features\MonthEnd\Models\InventoryPeriodSnapshot;
use App\Features\Product\Models\Product;
use App\Features\ProductSerial\Enums\SerialMovementType;
use App\Features\ProductSerial\Enums\SerialStatus;
use App\Features\ProductSerial\Models\ProductSerial;
use App\Features\ProductSerial\Models\ProductSerialMovement;
use App\Features\Rma\Enums\RmaStatus;
use App\Features\Rma\Models\VendorRma;
use App\Features\Store\Models\Store;
use App\Features\StoreAllocation\Actions\CreateStoreAllocationAction;
use App\Features\StoreAllocation\Actions\DeleteStoreAllocationAction;
use App\Features\Supplier\Models\Supplier;
use App\Features\Unit\Models\Unit;
use App\Shared\Exceptions\DomainException;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $officerA;

    protected Location $locA;

    protected Location $locB;

    protected Product $product;

    protected Supplier $supplier;

    protected Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $uid = substr(uniqid(), -5);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->roles()->attach(Role::where('code', RoleCode::ADMIN->value)->first());

        $this->locA = Location::create([
            'code' => 'LOC-A-'.$uid,
            'name' => 'Gudang Alpha',
            'type' => LocationType::MAIN_WAREHOUSE->value,
            'is_active' => true,
        ]);
        $this->locB = Location::create([
            'code' => 'LOC-B-'.$uid,
            'name' => 'Gudang Beta',
            'type' => LocationType::MAIN_WAREHOUSE->value,
            'is_active' => true,
        ]);

        $officerRole = Role::where('code', RoleCode::WAREHOUSE_OFFICER->value)->first();
        $this->officerA = User::factory()->create(['is_active' => true]);
        $this->officerA->roles()->attach($officerRole);
        $this->officerA->locations()->attach($this->locA->id);

        $cat = Category::create(['code' => 'CAT-AUD-'.$uid, 'name' => 'Audit Cat', 'is_active' => true]);
        $unit = Unit::create(['code' => 'UNT-AUD-'.$uid, 'name' => 'Unit', 'symbol' => 'PCS', 'is_active' => true]);

        $this->product = Product::create([
            'sku' => 'SKU-AUD-'.$uid,
            'name' => 'EDC Audit Unit',
            'category_id' => $cat->id,
            'unit_id' => $unit->id,
            'minimum_stock' => '5.0000',
            'unit_price' => '100000.00',
            'is_active' => true,
        ]);

        $this->supplier = Supplier::create([
            'code' => 'SUP-AUD-'.$uid,
            'name' => 'Vendor Audit',
            'is_active' => true,
        ]);

        $this->store = Store::create([
            'code' => 'STR-AUD-'.$uid,
            'name' => 'Toko Audit',
            'is_active' => true,
        ]);
    }

    public function test_deactivated_user_is_rejected_on_api_routes_and_deactivation_revokes_tokens_and_sessions(): void
    {
        $inactiveUser = User::factory()->create(['is_active' => false]);

        $this->actingAs($inactiveUser)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->actingAs($inactiveUser)->getJson('/api/v1/inventory/balances')->assertStatus(401);
        $this->actingAs($inactiveUser)->getJson('/api/v1/vendor-rmas')->assertStatus(401);

        $victim = User::factory()->create(['is_active' => true]);
        $sessionId = 'sess-'.Str::random(12);

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->insert([
                'id' => $sessionId,
                'user_id' => $victim->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => 'payload',
                'last_activity' => time(),
            ]);
        }

        $this->actingAs($this->admin)
            ->patchJson("/api/v1/users/{$victim->id}/status", ['is_active' => false])
            ->assertOk();

        if (Schema::hasTable('sessions')) {
            $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
        }
    }

    public function test_password_update_revokes_other_database_sessions(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password-123'),
            'is_active' => true,
        ]);

        $otherSessionId = 'other-sess-'.Str::random(12);
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->insert([
                'id' => $otherSessionId,
                'user_id' => $user->id,
                'ip_address' => '127.0.0.2',
                'user_agent' => 'OtherDevice',
                'payload' => 'payload',
                'last_activity' => time(),
            ]);
        }

        $this->actingAs($user, 'web')
            ->patchJson('/api/v1/auth/profile/password', [
                'current_password' => 'old-password-123',
                'password' => 'new-password-456',
                'password_confirmation' => 'new-password-456',
            ])
            ->assertOk();

        if (Schema::hasTable('sessions')) {
            $this->assertDatabaseMissing('sessions', ['id' => $otherSessionId]);
        }
    }

    public function test_location_scope_idor_is_enforced_across_rma_allocations_serials_and_month_end(): void
    {
        // Grant all relevant view/manage permissions directly to officerA's role (locations remain scoped to locA only)
        $role = $this->officerA->roles()->first();
        $permIds = Permission::whereIn('code', [
            PermissionCode::VENDOR_RMAS_VIEW->value,
            PermissionCode::VENDOR_RMAS_MANAGE->value,
            PermissionCode::MONTH_END_VIEW->value,
            PermissionCode::PRODUCT_SERIALS_VIEW->value,
            PermissionCode::STORE_ALLOCATIONS_VIEW->value,
        ])->pluck('id');
        $role->permissions()->syncWithoutDetaching($permIds);

        // 1. Vendor RMA scoping
        $rmaA = VendorRma::create([
            'rma_number' => 'RMA-SCOPE-A',
            'supplier_id' => $this->supplier->id,
            'origin_location_id' => $this->locA->id,
            'status' => RmaStatus::DRAFT,
            'created_by' => $this->admin->id,
        ]);
        $rmaB = VendorRma::create([
            'rma_number' => 'RMA-SCOPE-B',
            'supplier_id' => $this->supplier->id,
            'origin_location_id' => $this->locB->id,
            'status' => RmaStatus::DRAFT,
            'created_by' => $this->admin->id,
        ]);
        $rmaB->items()->create([
            'product_id' => $this->product->id,
            'quantity' => 1,
        ]);

        $this->actingAs($this->officerA)->getJson('/api/v1/vendor-rmas')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.rma_number', 'RMA-SCOPE-A');

        $this->actingAs($this->officerA)->getJson("/api/v1/vendor-rmas/{$rmaB->id}")->assertStatus(403);
        $this->actingAs($this->officerA)->postJson("/api/v1/vendor-rmas/{$rmaB->id}/dispatch")->assertStatus(403);
        $this->actingAs($this->officerA)->postJson("/api/v1/vendor-rmas/{$rmaB->id}/cancel")->assertStatus(403);
        $this->actingAs($this->officerA)->postJson('/api/v1/vendor-rmas', [
            'supplier_id' => $this->supplier->id,
            'origin_location_id' => $this->locB->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->assertStatus(403);

        // 2. Store Allocation scoping (technician view-only without CREATE_FOR_OTHERS)
        $techRole = Role::where('code', RoleCode::FIELD_TECHNICIAN->value)->first();
        $techA = User::factory()->create(['is_active' => true]);
        $techA->roles()->attach($techRole);
        $bagA = Location::create(['code' => 'BAG-A-'.uniqid(), 'name' => 'Bag A', 'type' => LocationType::FIELD_PERSONNEL->value, 'user_id' => $techA->id, 'is_active' => true]);
        $techA->locations()->attach($bagA->id);

        $techB = User::factory()->create(['is_active' => true]);
        $techB->roles()->attach($techRole);
        $bagB = Location::create(['code' => 'BAG-B-'.uniqid(), 'name' => 'Bag B', 'type' => LocationType::FIELD_PERSONNEL->value, 'user_id' => $techB->id, 'is_active' => true]);
        $techB->locations()->attach($bagB->id);

        InventoryBalance::create(['product_id' => $this->product->id, 'location_id' => $bagA->id, 'condition' => StockCondition::GOOD->value, 'quantity' => '5.0000']);
        InventoryBalance::create(['product_id' => $this->product->id, 'location_id' => $bagB->id, 'condition' => StockCondition::GOOD->value, 'quantity' => '5.0000']);

        $allocA = app(CreateStoreAllocationAction::class)->execute([
            'store_id' => $this->store->id,
            'technician_user_id' => $techA->id,
            'technician_location_id' => $bagA->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ], $this->admin->id);

        $allocB = app(CreateStoreAllocationAction::class)->execute([
            'store_id' => $this->store->id,
            'technician_user_id' => $techB->id,
            'technician_location_id' => $bagB->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ], $this->admin->id);

        $this->actingAs($techA)->getJson('/api/v1/store-allocations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $allocA->id);
        $this->actingAs($techA)->getJson("/api/v1/store-allocations/{$allocB->id}")->assertStatus(403);

        // 3. Product Serial scoping
        $serialA = ProductSerial::create([
            'serial_number' => 'SN-LOC-A',
            'product_id' => $this->product->id,
            'current_location_id' => $this->locA->id,
            'current_condition' => StockCondition::GOOD,
            'status' => SerialStatus::IN_STOCK,
        ]);
        $serialB = ProductSerial::create([
            'serial_number' => 'SN-LOC-B',
            'product_id' => $this->product->id,
            'current_location_id' => $this->locB->id,
            'current_condition' => StockCondition::GOOD,
            'status' => SerialStatus::IN_STOCK,
        ]);

        $this->actingAs($this->officerA)->getJson('/api/v1/product-serials')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.serial_number', $serialA->serial_number);
        $this->actingAs($this->officerA)->getJson("/api/v1/product-serials/{$serialB->id}")->assertStatus(403);
        $this->actingAs($this->officerA)->getJson("/api/v1/product-serials/lookup?sn={$serialB->serial_number}")->assertStatus(403);

        // 4. MonthEnd snapshots scoping
        $period = InventoryPeriod::create([
            'period_key' => '2026-03',
            'year' => 2026,
            'month' => 3,
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-31',
            'status' => PeriodStatus::CLOSED,
            'closed_at' => now(),
            'closed_by' => $this->admin->id,
        ]);
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $period->id,
            'product_id' => $this->product->id,
            'location_id' => $this->locA->id,
            'condition' => 'GOOD',
            'opening_balance' => '5.0000',
            'total_in' => '0.0000',
            'total_out' => '0.0000',
            'total_adjustment' => '0.0000',
            'closing_balance' => '5.0000',
            'unit_price' => '100000.00',
            'total_value' => '500000.00',
        ]);
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $period->id,
            'product_id' => $this->product->id,
            'location_id' => $this->locB->id,
            'condition' => 'GOOD',
            'opening_balance' => '8.0000',
            'total_in' => '0.0000',
            'total_out' => '0.0000',
            'total_adjustment' => '0.0000',
            'closing_balance' => '8.0000',
            'unit_price' => '100000.00',
            'total_value' => '800000.00',
        ]);

        $this->actingAs($this->officerA)->getJson("/api/v1/month-end/periods/{$period->id}/snapshots?location_id={$this->locB->id}")
            ->assertStatus(403);
        $this->actingAs($this->officerA)->getJson("/api/v1/month-end/periods/{$period->id}/snapshots")
            ->assertOk()
            ->assertJsonCount(1, 'data.snapshots')
            ->assertJsonPath('data.snapshots.0.location_id', $this->locA->id);
    }

    public function test_stock_opname_and_low_stock_dashboard_isolate_good_from_defective_balances(): void
    {
        InventoryBalance::create([
            'product_id' => $this->product->id,
            'location_id' => $this->locA->id,
            'condition' => StockCondition::GOOD->value,
            'quantity' => '2.0000',
        ]);
        InventoryBalance::create([
            'product_id' => $this->product->id,
            'location_id' => $this->locA->id,
            'condition' => StockCondition::DEFECTIVE->value,
            'quantity' => '10.0000',
        ]);

        // Low stock report & dashboard must count product as low stock (GOOD = 2 < 5, ignoring 10 DEFECTIVE)
        $this->actingAs($this->admin)
            ->getJson("/api/v1/reports/low-stock?location_id={$this->locA->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.on_hand_quantity', '2.0000')
            ->assertJsonPath('data.data.0.shortage_quantity', '3.0000');

        $this->actingAs($this->admin)
            ->getJson("/api/v1/dashboard?location_id={$this->locA->id}")
            ->assertOk()
            ->assertJsonPath('data.inventory_health.low_stock_count', 1);

        // Start, Count, Complete, and Post opname cleanly even when product has both GOOD and DEFECTIVE rows
        $opname = StockOpname::create([
            'opname_number' => 'SOP-COND-1',
            'location_id' => $this->locA->id,
            'opname_date' => now()->toDateString(),
            'status' => OpnameStatus::DRAFT,
            'created_by' => $this->officerA->id,
        ]);

        $started = app(StartStockOpnameAction::class)->execute($opname, $this->officerA->id);
        $this->assertCount(1, $started->items);
        $this->assertEquals('2.0000', (string) $started->items->first()->snapshot_quantity);

        app(InputCountAction::class)->execute($started, $started->items->first()->id, ['counted_quantity' => '3.0000'], $this->officerA->id);
        $completed = app(CompleteStockOpnameAction::class)->execute($started->fresh(), $this->officerA->id);
        app(PostStockOpnameAction::class)->execute($completed, $this->admin->id);

        $this->assertDatabaseHas('inventory_balances', [
            'product_id' => $this->product->id,
            'location_id' => $this->locA->id,
            'condition' => StockCondition::GOOD->value,
            'quantity' => '3.0000',
        ]);
        $this->assertDatabaseHas('inventory_balances', [
            'product_id' => $this->product->id,
            'location_id' => $this->locA->id,
            'condition' => StockCondition::DEFECTIVE->value,
            'quantity' => '10.0000',
        ]);
    }

    public function test_receive_transfer_validates_current_period_lock_and_foreign_item_ids(): void
    {
        $transfer = StockTransfer::create([
            'transfer_number' => 'TRF-LCK-1',
            'origin_location_id' => $this->locA->id,
            'destination_location_id' => $this->locB->id,
            'transfer_date' => now()->subMonth()->toDateString(),
            'status' => TransferStatus::IN_TRANSIT,
            'transfer_type' => TransferType::TRANSFER,
            'created_by' => $this->admin->id,
        ]);
        $item = $transfer->items()->create([
            'product_id' => $this->product->id,
            'condition' => StockCondition::GOOD,
            'quantity' => '5.0000',
        ]);

        $otherTransfer = StockTransfer::create([
            'transfer_number' => 'TRF-LCK-2',
            'origin_location_id' => $this->locA->id,
            'destination_location_id' => $this->locB->id,
            'transfer_date' => now()->toDateString(),
            'status' => TransferStatus::DRAFT,
            'transfer_type' => TransferType::TRANSFER,
            'created_by' => $this->admin->id,
        ]);
        $foreignItem = $otherTransfer->items()->create([
            'product_id' => $this->product->id,
            'condition' => StockCondition::GOOD,
            'quantity' => '2.0000',
        ]);

        // Reject foreign item_id belonging to another transfer
        try {
            app(ReceiveStockTransferAction::class)->execute($transfer, $this->admin->id, [$foreignItem->id => '2.0000']);
            $this->fail('Expected DomainException for foreign item_id.');
        } catch (DomainException $e) {
            $this->assertEquals(422, $e->status());
        }

        // Close CURRENT month while transfer_date was last month (OPEN): must reject because occurred_at is now()
        $now = now();
        InventoryPeriod::create([
            'period_key' => $now->format('Y-m'),
            'year' => $now->year,
            'month' => $now->month,
            'start_date' => $now->copy()->startOfMonth()->toDateString(),
            'end_date' => $now->copy()->endOfMonth()->toDateString(),
            'status' => PeriodStatus::CLOSED,
            'closed_at' => $now,
            'closed_by' => $this->admin->id,
        ]);

        try {
            app(ReceiveStockTransferAction::class)->execute($transfer, $this->admin->id, [$item->id => '5.0000']);
            $this->fail('Expected DomainException when current period is CLOSED.');
        } catch (DomainException $e) {
            $this->assertEquals(422, $e->status());
        }
    }

    public function test_delete_actions_and_reconciliation_enforce_freeze_and_restore_conditions(): void
    {
        // Freeze locA
        $opname = StockOpname::create([
            'opname_number' => 'SOP-FRZ-1',
            'location_id' => $this->locA->id,
            'opname_date' => now()->toDateString(),
            'status' => OpnameStatus::IN_PROGRESS,
            'created_by' => $this->admin->id,
        ]);
        app(InventoryFreezeService::class)->freezeLocation($this->locA->id, $opname->id);

        $receipt = StockReceipt::create([
            'receipt_number' => 'RCP-FRZ-1',
            'supplier_id' => $this->supplier->id,
            'date' => now()->toDateString(),
            'status' => ReceiptStatus::POSTED,
            'created_by' => $this->admin->id,
        ]);
        $receipt->items()->create(['product_id' => $this->product->id, 'location_id' => $this->locA->id, 'quantity' => '5.0000']);

        $issue = StockIssue::create([
            'issue_number' => 'ISS-FRZ-1',
            'purpose' => 'Test',
            'date' => now()->toDateString(),
            'status' => IssueStatus::POSTED,
            'created_by' => $this->admin->id,
        ]);
        $issue->items()->create(['product_id' => $this->product->id, 'location_id' => $this->locA->id, 'quantity' => '2.0000']);

        $adj = StockAdjustment::create([
            'adjustment_number' => 'ADJ-FRZ-1',
            'location_id' => $this->locA->id,
            'adjustment_date' => now()->toDateString(),
            'direction' => 'INCREASE',
            'reason_code' => AdjustmentReason::FOUND,
            'status' => AdjustmentStatus::POSTED,
            'created_by' => $this->admin->id,
        ]);
        $adj->items()->create(['product_id' => $this->product->id, 'quantity' => '1.0000']);

        $trf = StockTransfer::create([
            'transfer_number' => 'TRF-FRZ-1',
            'origin_location_id' => $this->locA->id,
            'destination_location_id' => $this->locB->id,
            'transfer_date' => now()->toDateString(),
            'status' => TransferStatus::IN_TRANSIT,
            'transfer_type' => TransferType::TRANSFER,
            'created_by' => $this->admin->id,
        ]);
        $trf->items()->create(['product_id' => $this->product->id, 'condition' => StockCondition::GOOD, 'quantity' => '1.0000']);

        foreach ([
            fn () => app(DeleteStockReceiptAction::class)->execute($receipt, $this->admin->id),
            fn () => app(DeleteStockIssueAction::class)->execute($issue, $this->admin->id),
            fn () => app(DeleteStockTransferAction::class)->execute($trf, $this->admin->id),
            fn () => app(DeleteStockAdjustmentAction::class)->execute($adj, $this->admin->id),
        ] as $callback) {
            try {
                $callback();
                $this->fail('Expected DomainException LOCATION_FROZEN.');
            } catch (DomainException $e) {
                $this->assertEquals(409, $e->status());
            }
        }

        // Reconciliation on frozen locA also rejected
        StockMovement::create([
            'movement_id' => Str::uuid()->toString(),
            'product_id' => $this->product->id,
            'location_id' => $this->locA->id,
            'condition' => 'GOOD',
            'movement_type' => MovementType::RECEIPT->value,
            'quantity' => 5,
            'quantity_before' => 0,
            'quantity_after' => 5,
            'reference_type' => 'test',
            'reference_id' => 1,
            'occurred_at' => now(),
            'created_by' => $this->admin->id,
        ]);
        try {
            app(InventoryReconciliationService::class)->reconcileBalances(["{$this->locA->id}_{$this->product->id}_GOOD"], $this->admin->id);
            $this->fail('Expected DomainException LOCATION_FROZEN on reconciliation.');
        } catch (DomainException $e) {
            $this->assertEquals(409, $e->status());
        }

        // Unfreeze locA and verify DEFECTIVE transfer rollback + StoreAllocation pulled serial GOOD restoration
        app(InventoryFreezeService::class)->unfreezeLocation($this->locA->id, $opname->id);

        InventoryBalance::create(['product_id' => $this->product->id, 'location_id' => $this->locA->id, 'condition' => StockCondition::DEFECTIVE->value, 'quantity' => '1.0000']);
        InventoryBalance::create(['product_id' => $this->product->id, 'location_id' => $this->locB->id, 'condition' => StockCondition::DEFECTIVE->value, 'quantity' => '3.0000']);

        $defTransfer = StockTransfer::create([
            'transfer_number' => 'TRF-DEF-DEL',
            'origin_location_id' => $this->locA->id,
            'destination_location_id' => $this->locB->id,
            'transfer_date' => now()->toDateString(),
            'status' => TransferStatus::RECEIVED,
            'transfer_type' => TransferType::RETURN,
            'created_by' => $this->admin->id,
        ]);
        $defTransfer->items()->create([
            'product_id' => $this->product->id,
            'condition' => StockCondition::DEFECTIVE,
            'quantity' => '3.0000',
            'received_quantity' => '3.0000',
        ]);

        app(DeleteStockTransferAction::class)->execute($defTransfer, $this->admin->id);
        $this->assertDatabaseHas('inventory_balances', ['product_id' => $this->product->id, 'location_id' => $this->locA->id, 'condition' => 'DEFECTIVE', 'quantity' => '4.0000']);
        $this->assertDatabaseHas('inventory_balances', ['product_id' => $this->product->id, 'location_id' => $this->locB->id, 'condition' => 'DEFECTIVE', 'quantity' => '0.0000']);

        // StoreAllocation delete restores pulled serial current_condition back to GOOD when prior movement history exists
        InventoryBalance::create(['product_id' => $this->product->id, 'location_id' => $this->locA->id, 'condition' => StockCondition::GOOD->value, 'quantity' => '5.0000']);
        $priorSerial = ProductSerial::create([
            'serial_number' => 'SN-RESTORE-COND',
            'product_id' => $this->product->id,
            'current_store_id' => $this->store->id,
            'current_condition' => StockCondition::GOOD,
            'status' => SerialStatus::INSTALLED,
        ]);
        ProductSerialMovement::create([
            'product_serial_id' => $priorSerial->id,
            'movement_type' => SerialMovementType::STORE_ALLOCATION_INSTALL,
            'to_store_id' => $this->store->id,
            'from_condition' => 'GOOD',
            'to_condition' => 'GOOD',
            'from_status' => 'IN_STOCK',
            'to_status' => 'INSTALLED',
            'reference_type' => \App\Features\StoreAllocation\Models\StoreAllocation::class,
            'reference_id' => 999999,
            'user_id' => $this->admin->id,
            'occurred_at' => now()->subDay(),
        ]);

        $alloc = app(CreateStoreAllocationAction::class)->execute([
            'store_id' => $this->store->id,
            'technician_user_id' => $this->admin->id,
            'technician_location_id' => $this->locA->id,
            'items' => [[
                'product_id' => $this->product->id,
                'quantity' => 1,
                'pulled_product_id' => $this->product->id,
                'pulled_quantity' => 1,
                'pulled_serial_number' => $priorSerial->serial_number,
                'defective_reason' => 'Rusak',
            ]],
        ], $this->admin->id);

        app(DeleteStoreAllocationAction::class)->execute($alloc, $this->admin->id);
        $priorSerial->refresh();
        $this->assertEquals(SerialStatus::INSTALLED, $priorSerial->status);
        $this->assertEquals(StockCondition::GOOD, $priorSerial->current_condition);
    }

    public function test_pagination_sort_allowlist_wildcard_escaping_and_month_end_guards(): void
    {
        StockTransfer::create([
            'transfer_number' => 'TRF-WILDCARD-001',
            'origin_location_id' => $this->locA->id,
            'destination_location_id' => $this->locB->id,
            'transfer_date' => now()->toDateString(),
            'status' => TransferStatus::DRAFT,
            'transfer_type' => TransferType::TRANSFER,
            'created_by' => $this->admin->id,
        ]);

        // Unescaped '%' in search should return 0 results instead of matching TRF-WILDCARD-001
        $this->actingAs($this->admin)
            ->getJson('/api/v1/stock-transfers?sort_field=non_existent_col&sort_direction=INVALID&per_page=9999&search=%25')
            ->assertOk()
            ->assertJsonPath('data.meta.per_page', 100)
            ->assertJsonCount(0, 'data.data');

        // StockMovementRequest validates invalid sort_by/per_page at HTTP layer, while repository clamps safely if called directly
        $this->actingAs($this->admin)
            ->getJson('/api/v1/inventory/movements?sort_by=injected_col&per_page=9999')
            ->assertStatus(422);

        $repoPaginator = app(StockMovementRepository::class)->getPaginatedMovements([], 'injected_col', 'INVALID', 9999);
        $this->assertEquals(100, $repoPaginator->perPage());

        $this->actingAs($this->admin)
            ->getJson('/api/v1/month-end/summary?year=1800&month=13')
            ->assertStatus(422);

        // Reopened previous month must NOT be treated as valid closed opening balance for subsequent close
        $reopenedPrev = InventoryPeriod::create([
            'period_key' => '2026-01',
            'year' => 2026,
            'month' => 1,
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
            'status' => PeriodStatus::OPEN,
        ]);
        InventoryPeriodSnapshot::create([
            'inventory_period_id' => $reopenedPrev->id,
            'product_id' => $this->product->id,
            'location_id' => $this->locA->id,
            'condition' => 'GOOD',
            'opening_balance' => '999.0000',
            'total_in' => '0.0000',
            'total_out' => '0.0000',
            'total_adjustment' => '0.0000',
            'closing_balance' => '999.0000',
            'unit_price' => '100000.00',
            'total_value' => '99900000.00',
        ]);
        InventoryBalance::create([
            'product_id' => $this->product->id,
            'location_id' => $this->locA->id,
            'condition' => 'GOOD',
            'quantity' => '12.0000',
        ]);

        $feb = app(CloseInventoryPeriodAction::class)->execute(2026, 2, $this->admin->id, 'Clean close', true);
        $this->assertDatabaseHas('inventory_period_snapshots', [
            'inventory_period_id' => $feb->id,
            'product_id' => $this->product->id,
            'location_id' => $this->locA->id,
            'closing_balance' => '12.0000',
        ]);
    }
}
