<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Member;
use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use App\Services\CheckoutService;
use App\Enums\PaymentMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Role-based access control: what admins, managers and cashiers may and may not do.
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Branch $otherBranch;
    private Stock $stock;
    private Stock $otherStock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
        $this->otherBranch = Branch::factory()->create();
        $product = Product::factory()->create();
        $this->stock = Stock::factory()->create(['branch_id' => $this->branch->id, 'product_id' => $product->id, 'quantity' => 20]);
        $this->otherStock = Stock::factory()->create(['branch_id' => $this->otherBranch->id, 'product_id' => $product->id, 'quantity' => 20]);
    }

    private function cashier(?Branch $branch = null): User
    {
        return User::factory()->cashier()->forBranch($branch ?? $this->branch)->create();
    }

    private function manager(?Branch $branch = null): User
    {
        return User::factory()->manager()->forBranch($branch ?? $this->branch)->create();
    }

    public function test_cashiers_cannot_restock(): void
    {
        Sanctum::actingAs($this->cashier());

        $this->postJson("/api/inventory/{$this->stock->id}/restock", ['quantity' => 10])->assertForbidden();
        $this->assertSame(20, $this->stock->fresh()->quantity);
    }

    public function test_managers_can_restock_their_own_branch(): void
    {
        Sanctum::actingAs($this->manager());

        $this->postJson("/api/inventory/{$this->stock->id}/restock", ['quantity' => 30, 'note' => 'Supplier delivery'])
            ->assertOk()
            ->assertJsonPath('data.quantity', 50);

        $this->assertDatabaseHas('stock_movements', ['stock_id' => $this->stock->id, 'type' => 'restock', 'quantity_change' => 30]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'stock.restocked']);
    }

    public function test_managers_cannot_touch_another_branchs_stock(): void
    {
        Sanctum::actingAs($this->manager());

        $this->postJson("/api/inventory/{$this->otherStock->id}/restock", ['quantity' => 10])->assertForbidden();
        $this->getJson("/api/inventory/{$this->otherStock->id}/movements")->assertForbidden();
    }

    public function test_inventory_lists_are_limited_to_the_users_branch(): void
    {
        Sanctum::actingAs($this->manager());

        // Asking for another branch is ignored for non-admins.
        $this->getJson("/api/inventory?branch_id={$this->otherBranch->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->stock->id);
    }

    public function test_only_admins_can_create_products(): void
    {
        $category = Category::factory()->create();
        $payload = ['sku' => 'BEV-9001', 'name' => 'Iced Lemon Tea 1.5L', 'category_id' => $category->id, 'price' => 4.9];

        Sanctum::actingAs($this->manager());
        $this->postJson('/api/products', $payload)->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson('/api/products', $payload)
            ->assertCreated()
            ->assertJsonPath('data.price', 4.9);

        $product = Product::where('sku', 'BEV-9001')->sole();
        $this->assertSame(490, $product->price_sen);
        // A zero-stock row was created in every branch.
        $this->assertSame(2, $product->stocks()->count());
    }

    public function test_price_changes_are_recorded_in_the_audit_log(): void
    {
        $product = Product::factory()->priced(1000)->create();
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson("/api/products/{$product->id}", ['price' => 12.5])->assertOk();

        $log = AuditLog::where('action', 'product.updated')->sole();
        $this->assertSame(['price_sen' => 1000], $log->old_values);
        $this->assertSame(['price_sen' => 1250], $log->new_values);
    }

    public function test_cashiers_do_not_see_cost_prices(): void
    {
        Sanctum::actingAs($this->cashier());
        $this->assertArrayNotHasKey('cost', $this->getJson('/api/products')->assertOk()->json('data.0'));

        Sanctum::actingAs($this->manager());
        $this->assertArrayHasKey('cost', $this->getJson('/api/products')->assertOk()->json('data.0'));
    }

    public function test_audit_log_access_is_limited_to_managers_and_admins(): void
    {
        AuditLog::create(['action' => 'test.mine', 'branch_id' => $this->branch->id]);
        AuditLog::create(['action' => 'test.other', 'branch_id' => $this->otherBranch->id]);

        Sanctum::actingAs($this->cashier());
        $this->getJson('/api/audit-logs')->assertForbidden();

        Sanctum::actingAs($this->manager());
        $this->getJson('/api/audit-logs?action=test')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'test.mine');

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/audit-logs?action=test')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_audit_logs_cannot_be_edited_or_deleted(): void
    {
        $log = AuditLog::create(['action' => 'auth.login']);

        $this->expectException(\LogicException::class);
        $log->update(['action' => 'something.else']);
    }

    public function test_cashiers_only_see_their_own_sales(): void
    {
        $me = $this->cashier();
        $colleague = $this->cashier();
        $checkout = app(CheckoutService::class);
        $line = [['product_id' => $this->stock->product_id, 'quantity' => 1]];

        $mine = $checkout->checkout($me, $this->branch->id, $line, PaymentMethod::Cash);
        $theirs = $checkout->checkout($colleague, $this->branch->id, $line, PaymentMethod::Cash);

        Sanctum::actingAs($me);
        $this->getJson('/api/sales')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson("/api/sales/{$theirs->id}")->assertForbidden();

        Sanctum::actingAs($this->manager());
        $this->getJson('/api/sales')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_member_phone_numbers_are_masked_for_cashiers_in_lists(): void
    {
        Member::factory()->create(['phone' => '0123456789']);

        Sanctum::actingAs($this->cashier());
        $this->getJson('/api/members')->assertOk()->assertJsonPath('data.0.phone', '012***6789');

        Sanctum::actingAs($this->manager());
        $this->getJson('/api/members')->assertOk()->assertJsonPath('data.0.phone', '0123456789');
    }
}
