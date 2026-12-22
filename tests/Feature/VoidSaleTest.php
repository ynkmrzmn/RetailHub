<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\Branch;
use App\Models\Member;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Stock;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VoidSaleTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Stock $stock;
    private Member $member;
    private Sale $sale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
        $product = Product::factory()->priced(5000)->create();   // RM 50
        $this->stock = Stock::factory()->create(['branch_id' => $this->branch->id, 'product_id' => $product->id, 'quantity' => 10]);
        $this->member = Member::factory()->withPoints(200)->create();

        $cashier = User::factory()->cashier()->forBranch($this->branch)->create();

        // RM 100 bill, 200 points redeemed (RM 2), RM 98 paid, 98 points earned.
        $this->sale = app(CheckoutService::class)->checkout(
            $cashier, $this->branch->id,
            [['product_id' => $product->id, 'quantity' => 2]],
            PaymentMethod::Card, $this->member->id, 200,
        );
    }

    public function test_a_manager_can_void_a_sale_and_everything_is_reversed(): void
    {
        $this->assertSame(8, $this->stock->fresh()->quantity);
        $this->assertSame(98, $this->member->fresh()->points_balance);

        Sanctum::actingAs(User::factory()->manager()->forBranch($this->branch)->create());

        $this->postJson("/api/sales/{$this->sale->id}/void", ['reason' => 'Wrong item scanned'])
            ->assertOk()
            ->assertJsonPath('data.status', 'voided')
            ->assertJsonPath('data.void_reason', 'Wrong item scanned');

        $this->assertSame(10, $this->stock->fresh()->quantity);

        $member = $this->member->fresh();
        $this->assertSame(200, $member->points_balance);   // redeemed points back, earned points removed
        $this->assertSame(0, $member->total_spent_sen);

        $this->assertDatabaseHas('stock_movements', ['type' => 'void_return', 'quantity_change' => 2]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sale.voided', 'auditable_id' => $this->sale->id]);
    }

    public function test_cashiers_cannot_void_sales(): void
    {
        Sanctum::actingAs(User::factory()->cashier()->forBranch($this->branch)->create());

        $this->postJson("/api/sales/{$this->sale->id}/void", ['reason' => 'Trying my luck'])->assertForbidden();
        $this->assertSame('completed', $this->sale->fresh()->status->value);
    }

    public function test_managers_cannot_void_sales_in_other_branches(): void
    {
        Sanctum::actingAs(User::factory()->manager()->forBranch(Branch::factory()->create())->create());

        $this->postJson("/api/sales/{$this->sale->id}/void", ['reason' => 'Not my branch'])->assertForbidden();
    }

    public function test_a_sale_cannot_be_voided_twice(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson("/api/sales/{$this->sale->id}/void", ['reason' => 'Duplicate charge'])->assertOk();
        $this->postJson("/api/sales/{$this->sale->id}/void", ['reason' => 'Duplicate charge'])->assertUnprocessable();

        $this->assertSame(10, $this->stock->fresh()->quantity);
    }

    public function test_a_reason_is_required(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson("/api/sales/{$this->sale->id}/void", [])->assertJsonValidationErrors('reason');
    }
}
