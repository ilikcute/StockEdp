<?php

namespace Tests\Feature\Shared;

use App\Features\Auth\Enums\RoleCode;
use App\Features\Auth\Models\User;
use App\Features\Inventory\Models\StockReceipt;
use App\Features\Location\Models\Location;
use App\Features\Product\Models\Product;
use App\Features\Supplier\Models\Supplier;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdempotencyMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Supplier $supplier;

    private Product $product;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole(RoleCode::ADMIN->value);

        $this->supplier = Supplier::factory()->create(['is_active' => true]);
        $this->product = Product::factory()->create(['is_active' => true]);
        $this->location = Location::factory()->create(['is_active' => true]);
        $this->admin->locations()->attach($this->location);
    }

    public function test_request_without_idempotency_key_behaves_normally(): void
    {
        $payload = $this->validPayload('Normal A');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/stock-receipts', $payload)
            ->assertStatus(201);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/stock-receipts', $payload)
            ->assertStatus(201);

        $this->assertSame(2, StockReceipt::count());
    }

    public function test_same_idempotency_key_and_payload_replays_response_without_duplicating_record(): void
    {
        $key = 'offline-sync-receipt-001';
        $payload = $this->validPayload('Offline Replay');

        $first = $this->actingAs($this->admin, 'sanctum')
            ->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/v1/stock-receipts', $payload);

        $first->assertStatus(201);
        $firstId = $first->json('data.id');

        $second = $this->actingAs($this->admin, 'sanctum')
            ->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/v1/stock-receipts', $payload);

        $second->assertStatus(201)
            ->assertHeader('X-Idempotency-Replayed', 'true')
            ->assertJsonPath('data.id', $firstId);

        $this->assertSame(1, StockReceipt::count());
    }

    public function test_reusing_idempotency_key_with_different_payload_returns_409(): void
    {
        $key = 'offline-sync-receipt-conflict';

        $this->actingAs($this->admin, 'sanctum')
            ->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/v1/stock-receipts', $this->validPayload('First'))
            ->assertStatus(201);

        $this->actingAs($this->admin, 'sanctum')
            ->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/v1/stock-receipts', $this->validPayload('Different Notes'))
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'IDEMPOTENCY_KEY_CONFLICT');

        $this->assertSame(1, StockReceipt::count());
    }

    public function test_failed_validation_does_not_lock_idempotency_key(): void
    {
        $key = 'offline-sync-receipt-retry';

        $this->actingAs($this->admin, 'sanctum')
            ->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/v1/stock-receipts', ['items' => []])
            ->assertStatus(422);

        $this->actingAs($this->admin, 'sanctum')
            ->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/v1/stock-receipts', $this->validPayload('Fixed After Validation'))
            ->assertStatus(201);

        $this->assertSame(1, StockReceipt::count());
    }

    private function validPayload(string $notes): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'date' => now()->format('Y-m-d'),
            'notes' => $notes,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'location_id' => $this->location->id,
                    'quantity' => 5,
                ],
            ],
        ];
    }
}
