<?php

namespace Tests\Feature;

use App\Enums\MemberTier;
use App\Models\Branch;
use App\Models\Member;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $cashier;
    private Product $rice;   // RM 28.90
    private Product $milk;   // RM 7.50

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create(['code' => 'KLC']);
        $this->cashier = User::factory()->cashier()->forBranch($this->branch)->create();
        $this->rice = Product::factory()->priced(2890)->create(['name' => 'Jasmine Rice 5kg']);
        $this->milk = Product::factory()->priced(750)->create(['name' => 'Fresh Milk 1L']);

        Stock::factory()->create(['branch_id' => $this->branch->id, 'product_id' => $this->rice->id, 'quantity' => 10]);
        Stock::factory()->create(['branch_id' => $this->branch->id, 'product_id' => $this->milk->id, 'quantity' => 5]);

        Sanctum::actingAs($this->cashier);
    }

    /** 2 x rice + 1 x milk = RM 65.30 */
    private function basket(array $extra = []): array
    {
        return [
            'items' => [
                ['product_id' => $this->rice->id, 'quantity' => 2],
                ['product_id' => $this->milk->id, 'quantity' => 1],
            ],
            'payment_method' => 'cash',
            ...$extra,
        ];
    }

    private function stockOf(Product $product, ?Branch $branch = null): int
    {
        return Stock::where('branch_id', ($branch ?? $this->branch)->id)->where('product_id', $product->id)->value('quantity');
    }

    public function test_checkout_records_the_sale_and_deducts_stock(): void
    {
        $response = $this->postJson('/api/sales', $this->basket())->assertCreated();

        $response->assertJsonPath('data.subtotal', 65.3)
            ->assertJsonPath('data.total', 65.3)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonCount(2, 'data.items');

        $this->assertMatchesRegularExpression('/^INV-KLC-\d{6}-\d{6}$/', $response->json('data.invoice_no'));
        $this->assertSame(8, $this->stockOf($this->rice));
        $this->assertSame(4, $this->stockOf($this->milk));
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sale.created', 'user_id' => $this->cashier->id]);
    }

    public function test_prices_sent_by_the_client_are_ignored(): void
    {
        $payload = $this->basket();
        $payload['items'][0]['price'] = 0.01;
        $payload['total'] = 1;

        $this->postJson('/api/sales', $payload)
            ->assertCreated()
            ->assertJsonPath('data.total', 65.3);
    }

    public function test_the_same_product_twice_is_merged_into_one_line(): void
    {
        $this->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->milk->id, 'quantity' => 1],
                ['product_id' => $this->milk->id, 'quantity' => 2],
            ],
            'payment_method' => 'card',
        ])->assertCreated()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.quantity', 3);

        $this->assertSame(2, $this->stockOf($this->milk));
    }

    public function test_checkout_fails_and_changes_nothing_when_stock_runs_out(): void
    {
        $this->postJson('/api/sales', [
            'items' => [
                ['product_id' => $this->rice->id, 'quantity' => 1],
                ['product_id' => $this->milk->id, 'quantity' => 6],
            ],
            'payment_method' => 'cash',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Not enough stock for Fresh Milk 1L: 5 left, 6 requested.')
            ->assertJsonPath('available', 5);

        // The whole transaction rolled back, including the rice line that was fine.
        $this->assertSame(0, Sale::count());
        $this->assertSame(10, $this->stockOf($this->rice));
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_gold_members_earn_one_and_a_half_points_per_ringgit(): void
    {
        $member = Member::factory()->gold()->create();

        $this->postJson('/api/sales', $this->basket(['member_id' => $member->id]))
            ->assertCreated()
            ->assertJsonPath('data.points_earned', 97);   // RM 65 x 1.5 = 97.5, rounded down

        $member->refresh();
        $this->assertSame(97, $member->points_balance);
        $this->assertSame(MemberTier::Gold->threshold() + 6530, $member->total_spent_sen);
        $this->assertDatabaseHas('point_transactions', ['member_id' => $member->id, 'type' => 'earn', 'points' => 97]);
    }

    public function test_members_can_pay_part_of_the_bill_with_points(): void
    {
        $member = Member::factory()->withPoints(500)->create();

        $this->postJson('/api/sales', $this->basket(['member_id' => $member->id, 'redeem_points' => 500]))
            ->assertCreated()
            ->assertJsonPath('data.discount', 5)        // 500 points = RM 5.00
            ->assertJsonPath('data.total', 60.3)
            ->assertJsonPath('data.points_earned', 60);  // earned on the RM 60.30 actually paid

        $this->assertSame(60, $member->fresh()->points_balance);
        $this->assertDatabaseHas('point_transactions', ['member_id' => $member->id, 'type' => 'redeem', 'points' => -500]);
    }

    public function test_cannot_redeem_more_points_than_the_member_has(): void
    {
        $member = Member::factory()->withPoints(100)->create();

        $this->postJson('/api/sales', $this->basket(['member_id' => $member->id, 'redeem_points' => 101]))
            ->assertUnprocessable();

        $this->assertSame(100, $member->fresh()->points_balance);
        $this->assertSame(10, $this->stockOf($this->rice));
    }

    public function test_points_cannot_be_redeemed_without_a_member(): void
    {
        $this->postJson('/api/sales', $this->basket(['redeem_points' => 100]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Points can only be redeemed on a member purchase.');
    }

    public function test_a_member_moves_up_a_tier_when_lifetime_spend_passes_the_threshold(): void
    {
        $member = Member::factory()->create(['total_spent_sen' => 99_000]);   // RM 990

        $this->postJson('/api/sales', $this->basket(['member_id' => $member->id]))->assertCreated();

        $this->assertSame(MemberTier::Gold, $member->fresh()->tier);
    }

    public function test_a_cashier_cannot_ring_up_a_sale_in_another_branch(): void
    {
        $otherBranch = Branch::factory()->create();
        Stock::factory()->create(['branch_id' => $otherBranch->id, 'product_id' => $this->rice->id, 'quantity' => 10]);
        Stock::factory()->create(['branch_id' => $otherBranch->id, 'product_id' => $this->milk->id, 'quantity' => 5]);

        $this->postJson('/api/sales', $this->basket(['branch_id' => $otherBranch->id]))->assertCreated();

        // The branch_id sent by the client was ignored: the sale happened in the cashier's own branch.
        $this->assertSame($this->branch->id, Sale::sole()->branch_id);
        $this->assertSame(10, $this->stockOf($this->rice, $otherBranch));
    }

    public function test_an_admin_must_choose_a_branch_before_selling(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/sales', $this->basket())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('branch_id');

        $this->postJson('/api/sales', $this->basket(['branch_id' => $this->branch->id]))->assertCreated();
    }

    public function test_the_cart_is_validated(): void
    {
        $this->postJson('/api/sales', ['items' => [], 'payment_method' => 'bitcoin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items', 'payment_method']);
    }
}
