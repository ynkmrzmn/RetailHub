<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Member;
use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryAndMembersTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
        $this->manager = User::factory()->manager()->forBranch($this->branch)->create();
        Sanctum::actingAs($this->manager);
    }

    public function test_a_stock_take_sets_the_counted_quantity_and_records_the_difference(): void
    {
        $stock = Stock::factory()->create(['branch_id' => $this->branch->id, 'quantity' => 40]);

        $this->postJson("/api/inventory/{$stock->id}/adjust", ['quantity' => 37, 'reason' => '3 units damaged'])
            ->assertOk()
            ->assertJsonPath('data.quantity', 37);

        $this->assertDatabaseHas('stock_movements', [
            'stock_id' => $stock->id, 'type' => 'adjustment', 'quantity_change' => -3, 'quantity_after' => 37,
        ]);

        $this->getJson("/api/inventory/{$stock->id}/movements")
            ->assertOk()
            ->assertJsonPath('data.0.note', '3 units damaged');
    }

    public function test_a_stock_take_needs_a_reason(): void
    {
        $stock = Stock::factory()->create(['branch_id' => $this->branch->id]);

        $this->postJson("/api/inventory/{$stock->id}/adjust", ['quantity' => 1])->assertJsonValidationErrors('reason');
    }

    public function test_low_stock_filter(): void
    {
        $low = Stock::factory()->create(['branch_id' => $this->branch->id, 'quantity' => 3, 'reorder_level' => 10]);
        Stock::factory()->create(['branch_id' => $this->branch->id, 'quantity' => 50, 'reorder_level' => 10]);

        $this->getJson('/api/inventory?low_only=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $low->id)
            ->assertJsonPath('data.0.is_low', true);
    }

    public function test_barcode_lookup_returns_the_product_with_branch_stock(): void
    {
        $product = Product::factory()->create(['barcode' => '9551234567890']);
        Stock::factory()->create(['branch_id' => $this->branch->id, 'product_id' => $product->id, 'quantity' => 12]);

        $this->getJson('/api/products/lookup?code=9551234567890')
            ->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.stock.quantity', 12);

        $this->getJson('/api/products/lookup?code=0000000000000')->assertNotFound();
    }

    public function test_registering_a_member_normalises_the_phone_number(): void
    {
        $response = $this->postJson('/api/members', ['name' => 'Tan Mei Ling', 'phone' => '+60 12-345 6789'])
            ->assertCreated()
            ->assertJsonPath('data.phone', '0123456789')
            ->assertJsonPath('data.tier', 'silver');

        $this->assertMatchesRegularExpression('/^M\d{6}$/', $response->json('data.member_no'));

        $this->getJson('/api/members/lookup?q=012-345%206789')
            ->assertOk()
            ->assertJsonPath('data.name', 'Tan Mei Ling');
    }

    public function test_a_phone_number_can_only_be_registered_once(): void
    {
        Member::factory()->create(['phone' => '0123456789']);

        $this->postJson('/api/members', ['name' => 'Someone Else', 'phone' => '012 345 6789'])
            ->assertJsonValidationErrors('phone');
    }

    public function test_the_dashboard_summarises_todays_trading(): void
    {
        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'today' => ['revenue', 'transactions', 'average_basket', 'members_served'],
                'low_stock_count', 'low_stock', 'trend', 'top_products', 'payment_mix',
            ])
            ->assertJsonCount(7, 'trend');
    }
}
