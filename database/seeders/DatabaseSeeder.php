<?php

namespace Database\Seeders;

use App\Enums\MemberTier;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Member;
use App\Models\PointTransaction;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Stock;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\InventoryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Demo data: 3 branches, ~30 products, staff for each role, loyalty members
 * and two weeks of sales history. All staff passwords are "password".
 */
class DatabaseSeeder extends Seeder
{
    private const CATALOGUE = [
        'Groceries' => [
            ['Jasmine Rice 5kg', 2890], ['Cooking Oil 2kg', 1450], ['Instant Noodles Curry 5x79g', 520],
            ['Wholemeal Bread 400g', 420], ['Granulated Sugar 1kg', 290], ['Rolled Oats 1kg', 1190],
            ['Sardines in Tomato Sauce 425g', 650], ['Peanut Butter 340g', 980],
        ],
        'Beverages' => [
            ['Chocolate Malt Drink 1kg', 2350], ['3-in-1 White Coffee 15s', 1290], ['Fresh Milk 1L', 750],
            ['Mineral Water 1.5L x 6', 990], ['Teh Tarik Instant 12s', 1090], ['Orange Juice 1L', 680],
        ],
        'Fresh Produce' => [
            ['Chicken Breast 1kg', 1590], ['Grade A Eggs 30s', 1580], ['Bananas (per kg)', 590],
            ['Red Onions 1kg', 650], ['Fresh Tofu 2pcs', 280],
        ],
        'Household' => [
            ['Laundry Detergent 3kg', 2690], ['Dishwashing Liquid 900ml', 590], ['Kitchen Towel 6 Rolls', 1250],
            ['Bathroom Tissue 10 Rolls', 1790], ['Floor Cleaner 2L', 990],
        ],
        'Personal Care' => [
            ['Shampoo 680ml', 2190], ['Toothpaste 225g x 2', 1390], ['Body Wash 1L', 1990], ['Hand Sanitiser 500ml', 890],
        ],
        'Electronics' => [
            ['AA Batteries 8-pack', 1690], ['USB-C Cable 1m', 2490], ['LED Bulb 12W', 890],
        ],
    ];

    /** Cost as a share of selling price: groceries run on thin margins, electronics on wide ones. */
    private const COST_RATIO = [
        'Groceries' => 0.84, 'Beverages' => 0.76, 'Fresh Produce' => 0.70,
        'Household' => 0.68, 'Personal Care' => 0.62, 'Electronics' => 0.55,
    ];

    private const MEMBER_NAMES = [
        'Ahmad Faiz', 'Siti Nurhaliza Omar', 'Tan Wei Ming', 'Kavitha Raman', 'Lee Mei Ling', 'Muhammad Irfan',
        'Nurul Izzah Hamid', 'Wong Kar Hoe', 'Arjun Pillai', 'Farah Diyana', 'Chong Siew Lan', 'Hakim Zulkifli',
        'Deepa Krishnan', 'Lim Jia Hui', 'Amirul Hakimi', 'Aishah Yusof', 'Goh Boon Keat', 'Rajesh Kumar',
        'Syafiqah Ismail', 'Ng Pei Shan', 'Haziq Roslan', 'Melissa Tan', 'Zainab Abdullah', 'Kumaresan Muthu',
    ];

    public function run(): void
    {
        $branches = collect([
            ['code' => 'KLC', 'name' => 'Kuala Lumpur Central', 'city' => 'Kuala Lumpur'],
            ['code' => 'SHA', 'name' => 'Shah Alam Seksyen 13', 'city' => 'Shah Alam'],
            ['code' => 'IPH', 'name' => 'Ipoh Garden', 'city' => 'Ipoh'],
        ])->map(fn ($b) => Branch::create($b));

        $this->seedStaff($branches);
        $products = $this->seedCatalogue();
        $this->seedStock($branches, $products);

        $members = collect(self::MEMBER_NAMES)->map(function ($name, $i) use ($branches) {
            // Members joined at different times over the last two years.
            Carbon::setTestNow(Carbon::today()->subDays(720 - $i * 28)->setTime(10 + $i % 8, 15));

            return Member::create([
                'name' => $name,
                'phone' => sprintf('01%d%07d', $i % 9 + 1, 1_234_567 + $i * 7_919),
                'email' => $i % 3 === 0 ? null : str($name)->lower()->replace(' ', '.')->append('@example.com')->value(),
                'registered_branch_id' => $branches[$i % 3]->id,
            ]);
        });
        Carbon::setTestNow();

        $this->seedLongStandingMembers($members);
        $this->seedSalesHistory($branches, $products, $members);
        $this->seedStockTakes($branches);
    }

    private function seedStaff($branches): void
    {
        User::create([
            'name' => 'Aisyah Rahman',
            'email' => 'admin@retailhub.test',
            'password' => 'password',
            'role' => Role::Admin,
        ]);

        $people = [
            'KLC' => ['Daniel Lim', 'Nur Aina Kamal'],
            'SHA' => ['Priya Nair', 'Hafiz Azman'],
            'IPH' => ['Wong Mei Yee', 'Iskandar Shah'],
        ];

        foreach ($branches as $branch) {
            [$manager, $cashier] = $people[$branch->code];
            $code = strtolower($branch->code);

            User::create(['name' => $manager, 'email' => "manager.{$code}@retailhub.test", 'password' => 'password',
                'role' => Role::Manager, 'branch_id' => $branch->id]);
            User::create(['name' => $cashier, 'email' => "cashier.{$code}@retailhub.test", 'password' => 'password',
                'role' => Role::Cashier, 'branch_id' => $branch->id]);
        }

        // A former employee, to show that deactivated accounts are locked out.
        User::create(['name' => 'Former Staff', 'email' => 'former.staff@retailhub.test', 'password' => 'password',
            'role' => Role::Cashier, 'branch_id' => $branches[0]->id, 'is_active' => false]);
    }

    private function seedCatalogue()
    {
        $products = collect();
        $n = 1;

        foreach (self::CATALOGUE as $categoryName => $items) {
            $category = Category::create(['name' => $categoryName]);
            $costRatio = self::COST_RATIO[$categoryName];
            $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $categoryName), 0, 3));

            foreach ($items as [$name, $priceSen]) {
                $products->push(Product::create([
                    'sku' => sprintf('%s-%04d', $prefix, $n),
                    'barcode' => '955'.str_pad((string) (1_000_000_000 + $n * 7_331), 10, '0', STR_PAD_LEFT),
                    'name' => $name,
                    'category_id' => $category->id,
                    'price_sen' => $priceSen,
                    // Margins differ by category, with a little variation per product.
                    'cost_sen' => (int) round($priceSen * ($costRatio + (($n * 37) % 7 - 3) / 100)),
                ]));
                $n++;
            }
        }

        return $products;
    }

    private function seedStock($branches, $products): void
    {
        foreach ($branches as $branch) {
            // A few lines per branch start the fortnight thin, so they run low naturally.
            $thin = $products->random(5)->pluck('id')->all();

            foreach ($products as $product) {
                Stock::create([
                    'branch_id' => $branch->id,
                    'product_id' => $product->id,
                    'quantity' => in_array($product->id, $thin) ? random_int(22, 34) : random_int(80, 220),
                    'reorder_level' => random_int(2, 4) * 5,
                ]);
            }
        }
    }

    /** A few members carried over from an older loyalty system, so every tier appears in the demo. */
    private function seedLongStandingMembers($members): void
    {
        Carbon::setTestNow(Carbon::today()->subDays(20)->setTime(9, 0));

        foreach ([[0, 620_000, 1_850], [1, 145_000, 920], [2, 118_000, 640], [3, 102_500, 380]] as [$i, $spentSen, $points]) {
            $member = $members[$i];
            $member->update([
                'total_spent_sen' => $spentSen,
                'points_balance' => $points,
                'tier' => MemberTier::forLifetimeSpend($spentSen),
            ]);
            $member->pointTransactions()->create([
                'type' => PointTransaction::EARN,
                'points' => $points,
                'balance_after' => $points,
                'description' => 'Opening balance from previous loyalty system',
            ]);
        }

        Carbon::setTestNow();
    }

    /** Ring up two weeks of realistic sales through the real checkout code. */
    private function seedSalesHistory($branches, $products, $members): void
    {
        $checkout = app(CheckoutService::class);
        $cashiers = User::where('role', Role::Cashier)->where('is_active', true)->get()->keyBy('branch_id');
        $managers = User::where('role', Role::Manager)->get()->keyBy('branch_id');
        $methods = [PaymentMethod::Cash, PaymentMethod::Card, PaymentMethod::Card, PaymentMethod::EWallet, PaymentMethod::EWallet];
        $now = Carbon::now();
        $today = Carbon::today();
        $minutesSoFarToday = max(2, (int) $today->diffInMinutes($now));

        for ($daysAgo = 13; $daysAgo >= 0; $daysAgo--) {
            foreach ($branches as $branch) {
                $salesToday = random_int(6, 14);

                for ($i = 0; $i < $salesToday; $i++) {
                    // Pretend the clock is at that moment so timestamps and invoice numbers match.
                    Carbon::setTestNow($daysAgo === 0
                        ? $now->copy()->subMinutes(random_int(1, min($minutesSoFarToday - 1, 600)))
                        : $today->copy()->subDays($daysAgo)->setTime(random_int(9, 21), random_int(0, 59), random_int(0, 59)));

                    $items = $products->random(random_int(1, 5))->map(fn ($p) => [
                        'product_id' => $p->id,
                        'quantity' => random_int(1, 3),
                    ])->values()->all();

                    $member = random_int(1, 100) <= 45 ? $members->random()->refresh() : null;
                    $redeem = ($member && $member->points_balance >= 300 && random_int(1, 100) <= 35)
                        ? min($member->points_balance, 500)
                        : 0;

                    try {
                        $sale = $checkout->checkout(
                            $cashiers[$branch->id], $branch->id, $items,
                            $methods[array_rand($methods)], $member?->id, $redeem,
                        );
                    } catch (BusinessRuleException) {
                        continue;   // e.g. redeeming more than a small bill is worth
                    }

                    // An occasional void, done by the branch manager.
                    if (random_int(1, 100) <= 3) {
                        $checkout->void($sale, $managers[$branch->id], 'Customer changed their mind at the counter');
                    }
                }
            }
        }

        Carbon::setTestNow();
    }

    /** Month-end stock takes that find a few damaged or missing units. */
    private function seedStockTakes($branches): void
    {
        $inventory = app(InventoryService::class);
        $managers = User::where('role', Role::Manager)->get()->keyBy('branch_id');

        foreach ($branches as $branch) {
            $stocks = Stock::where('branch_id', $branch->id)->inRandomOrder()->limit(4)->get();

            foreach ($stocks as $stock) {
                try {
                    $missing = random_int(1, min(3, max(1, $stock->quantity)));
                    $inventory->adjust(
                        $stock,
                        max(0, $stock->quantity - $missing),
                        $managers[$branch->id],
                        "Stock take: {$missing} unit(s) damaged or missing",
                    );
                } catch (BusinessRuleException) {
                    // Count matched the system already; nothing to write off.
                }
            }
        }
    }
}
