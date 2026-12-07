<?php

namespace Tests\Feature\Inventory;

use App\Features\Auth\Enums\RoleCode;
use App\Features\Auth\Models\Role;
use App\Features\Auth\Models\User;
use App\Features\Inventory\Models\InventoryBalance;
use App\Features\Inventory\Models\StockAdjustment;
use App\Features\Inventory\Models\StockMovement;
use App\Features\Inventory\Models\StockTransfer;
use App\Features\Location\Models\Location;
use App\Features\Product\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed'); // Memastikan Role/Permission ter-seed
        $this->admin = User::factory()->create();
        $this->admin->roles()->attach(Role::where('code', RoleCode::ADMIN->value)->first());
    }

    public function test_can_get_balances_with_pagination_and_filter()
    {
        $product = Product::factory()->create(['name' => 'Produk A']);
        $location = Location::factory()->create();

        $this->admin->locations()->attach($location);

        InventoryBalance::create([
            'product_id' => $product->id,
            'location_id' => $location->id,
            'quantity' => 50,
        ]);

        $response = $this->actingAs($this->admin)->getJson('/api/v1/inventory/balances?search=Produk A');

        $response->assertStatus(200)
            ->assertJsonPath('data.data.0.quantity', '50.0000');
    }

    public function test_can_get_movements_with_pagination_and_filter()
    {
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        $this->admin->locations()->attach($location);

        StockMovement::create([
            'movement_id' => Str::uuid()->toString(),
            'product_id' => $product->id,
            'location_id' => $location->id,
            'movement_type' => 'RECEIPT',
            'quantity' => 10,
            'quantity_before' => 0,
            'quantity_after' => 10,
            'reference_type' => 'test',
            'reference_id' => 1,
            'occurred_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->getJson('/api/v1/inventory/movements?movement_type=RECEIPT');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data.data');
    }

    public function test_movements_transfers_and_adjustments_support_single_sided_and_same_day_date_filters()
    {
        $product = Product::factory()->create();
        $loc1 = Location::factory()->create();
        $loc2 = Location::factory()->create();
        $this->admin->locations()->attach([$loc1->id, $loc2->id]);

        StockMovement::create([
            'movement_id' => Str::uuid()->toString(),
            'product_id' => $product->id,
            'location_id' => $loc1->id,
            'movement_type' => 'RECEIPT',
            'quantity' => 5,
            'quantity_before' => 0,
            'quantity_after' => 5,
            'reference_type' => 'test',
            'reference_id' => 1,
            'reference_number' => 'MOV-SAME-DAY',
            'occurred_at' => '2026-08-10 18:45:00',
        ]);

        // Same-day range must include afternoon timestamp (<= endOfDay)
        $this->actingAs($this->admin)
            ->getJson('/api/v1/inventory/movements?start_date=2026-08-10&end_date=2026-08-10')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.reference_number', 'MOV-SAME-DAY');

        // Single-sided start_date only
        $this->actingAs($this->admin)
            ->getJson('/api/v1/inventory/movements?start_date=2026-08-10')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data');

        // Transfer single-sided start_date & DISCREPANCY status
        StockTransfer::create([
            'transfer_number' => 'TR-FILT-01',
            'origin_location_id' => $loc1->id,
            'destination_location_id' => $loc2->id,
            'transfer_date' => '2026-08-10',
            'status' => 'DISCREPANCY',
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/stock-transfers?status=DISCREPANCY&start_date=2026-08-10')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.transfer_number', 'TR-FILT-01');

        // Adjustment single-sided end_date
        StockAdjustment::create([
            'adjustment_number' => 'ADJ-FILT-01',
            'location_id' => $loc1->id,
            'adjustment_date' => '2026-08-10',
            'direction' => 'INCREASE',
            'reason_code' => 'FOUND',
            'status' => 'POSTED',
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/stock-adjustments?end_date=2026-08-10')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.adjustment_number', 'ADJ-FILT-01');
    }
}
