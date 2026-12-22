<?php

namespace App\Services;

use App\Enums\MemberTier;
use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\InsufficientStockException;
use App\Models\Branch;
use App\Models\Member;
use App\Models\PointTransaction;
use App\Models\Sale;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Point-of-sale checkout and voiding.
 *
 * Each checkout runs in one database transaction: stock, the sale, its items,
 * loyalty points and the audit log are all saved together, or not at all.
 * Stock rows are locked (SELECT ... FOR UPDATE) so two counters selling the
 * last unit at the same moment cannot push stock below zero.
 */
class CheckoutService
{
    public function __construct(
        private readonly LoyaltyService $loyalty,
        private readonly InventoryService $inventory,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $items
     */
    public function checkout(
        User $cashier,
        int $branchId,
        array $items,
        PaymentMethod $paymentMethod,
        ?int $memberId = null,
        int $redeemPoints = 0,
    ): Sale {
        $sale = DB::transaction(function () use ($cashier, $branchId, $items, $paymentMethod, $memberId, $redeemPoints) {
            $branch = Branch::findOrFail($branchId);
            $quantities = $this->mergeLines($items);
            $stocks = $this->lockStocks($branchId, $quantities);

            // Prices always come from the database, never from the client.
            $subtotal = 0;
            foreach ($quantities as $productId => $qty) {
                $subtotal += $stocks[$productId]->product->price_sen * $qty;
            }

            $member = $memberId ? Member::whereKey($memberId)->lockForUpdate()->firstOrFail() : null;
            $this->guardRedemption($member, $redeemPoints, $subtotal);

            $discount = $this->loyalty->redemptionValueSen($redeemPoints);
            $total = $subtotal - $discount;
            $pointsEarned = $member ? $this->loyalty->pointsEarned($total, $member->tier) : 0;

            $sale = Sale::create([
                'branch_id' => $branch->id,
                'user_id' => $cashier->id,
                'member_id' => $member?->id,
                'subtotal_sen' => $subtotal,
                'discount_sen' => $discount,
                'total_sen' => $total,
                'payment_method' => $paymentMethod,
                'points_earned' => $pointsEarned,
                'points_redeemed' => $redeemPoints,
                'status' => SaleStatus::Completed,
            ]);

            $sale->invoice_no = sprintf('INV-%s-%s-%06d', $branch->code, $sale->created_at->format('ymd'), $sale->id);
            $sale->save();

            foreach ($quantities as $productId => $qty) {
                $stock = $stocks[$productId];

                $sale->items()->create([
                    'product_id' => $productId,
                    'product_name' => $stock->product->name,
                    'unit_price_sen' => $stock->product->price_sen,
                    'quantity' => $qty,
                    'line_total_sen' => $stock->product->price_sen * $qty,
                ]);

                $stock->quantity -= $qty;
                $stock->save();

                $this->inventory->recordMovement($stock, $cashier, StockMovementType::Sale, -$qty, $sale->invoice_no);
            }

            if ($member) {
                $this->applyPoints($member, $sale, $redeemPoints, $pointsEarned, $total);
            }

            $this->audit->log('sale.created', $sale, [], [
                'invoice_no' => $sale->invoice_no,
                'total_sen' => $total,
                'items' => count($quantities),
                'member_id' => $member?->id,
                'points_redeemed' => $redeemPoints,
            ], $cashier, $branch->id);

            return $sale;
        });

        return $sale->load(['items', 'member', 'branch', 'cashier']);
    }

    /** Cancel a completed sale: stock goes back on the shelf and points are reversed. */
    public function void(Sale $sale, User $manager, string $reason): Sale
    {
        $sale = DB::transaction(function () use ($sale, $manager, $reason) {
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($sale->isVoided()) {
                throw new BusinessRuleException("Sale {$sale->invoice_no} has already been voided.");
            }

            foreach ($sale->items()->get() as $item) {
                $stock = Stock::where('branch_id', $sale->branch_id)
                    ->where('product_id', $item->product_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $stock->quantity += $item->quantity;
                $stock->save();

                $this->inventory->recordMovement($stock, $manager, StockMovementType::VoidReturn, $item->quantity, $sale->invoice_no, $reason);
            }

            if ($sale->member_id) {
                $this->reversePoints($sale);
            }

            $sale->update([
                'status' => SaleStatus::Voided,
                'voided_by' => $manager->id,
                'voided_at' => now(),
                'void_reason' => $reason,
            ]);

            $this->audit->log('sale.voided', $sale,
                ['status' => SaleStatus::Completed->value],
                ['status' => SaleStatus::Voided->value, 'reason' => $reason, 'total_sen' => $sale->total_sen],
                $manager,
            );

            return $sale;
        });

        return $sale->load(['items', 'member', 'branch', 'cashier', 'voidedBy']);
    }

    /**
     * The same product scanned twice becomes one line with a combined quantity.
     *
     * @return Collection<int, int> product_id => quantity, sorted by product_id
     */
    private function mergeLines(array $items): Collection
    {
        return collect($items)
            ->groupBy(fn ($line) => (int) $line['product_id'])
            ->map(fn (Collection $lines) => (int) $lines->sum('quantity'))
            ->sortKeys();
    }

    /**
     * Lock the stock rows in product_id order (a fixed order avoids deadlocks
     * between two checkouts) and make sure there is enough of everything.
     *
     * @return Collection<int, Stock> keyed by product_id
     */
    private function lockStocks(int $branchId, Collection $quantities): Collection
    {
        $stocks = Stock::with('product')
            ->where('branch_id', $branchId)
            ->whereIn('product_id', $quantities->keys())
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_id');

        foreach ($quantities as $productId => $qty) {
            $stock = $stocks->get($productId);

            if (! $stock || ! $stock->product->is_active) {
                throw new BusinessRuleException("Product #{$productId} is not available at this branch.");
            }

            if ($stock->quantity < $qty) {
                throw new InsufficientStockException($stock->product, $stock->quantity, $qty);
            }
        }

        return $stocks;
    }

    private function guardRedemption(?Member $member, int $points, int $subtotal): void
    {
        if ($points === 0) {
            return;
        }

        if (! $member) {
            throw new BusinessRuleException('Points can only be redeemed on a member purchase.');
        }

        if ($points > $member->points_balance) {
            throw new BusinessRuleException("{$member->name} only has {$member->points_balance} points.");
        }

        if ($points > $this->loyalty->maxRedeemable($member->points_balance, $subtotal)) {
            throw new BusinessRuleException('You cannot redeem more points than the bill is worth.');
        }
    }

    private function applyPoints(Member $member, Sale $sale, int $redeemed, int $earned, int $paidSen): void
    {
        if ($redeemed > 0) {
            $member->points_balance -= $redeemed;
            $this->pointEntry($member, $sale, PointTransaction::REDEEM, -$redeemed, "Redeemed on {$sale->invoice_no}");
        }

        if ($earned > 0) {
            $member->points_balance += $earned;
            $this->pointEntry($member, $sale, PointTransaction::EARN, $earned, "Earned on {$sale->invoice_no}");
        }

        $member->total_spent_sen += $paidSen;
        $member->tier = MemberTier::forLifetimeSpend($member->total_spent_sen);
        $member->save();
    }

    private function reversePoints(Sale $sale): void
    {
        $member = Member::whereKey($sale->member_id)->lockForUpdate()->firstOrFail();
        $net = $sale->points_redeemed - $sale->points_earned;   // points to give back (or take back)

        if ($member->points_balance + $net < 0) {
            throw new BusinessRuleException(
                "{$member->name} has already spent the points earned on this sale, so it cannot be voided automatically."
            );
        }

        if ($net !== 0) {
            $member->points_balance += $net;
            $this->pointEntry($member, $sale, PointTransaction::REVERSAL, $net, "Reversed: {$sale->invoice_no} voided");
        }

        $member->total_spent_sen = max(0, $member->total_spent_sen - $sale->total_sen);
        $member->tier = MemberTier::forLifetimeSpend($member->total_spent_sen);
        $member->save();
    }

    private function pointEntry(Member $member, Sale $sale, string $type, int $points, string $description): void
    {
        $member->pointTransactions()->create([
            'sale_id' => $sale->id,
            'type' => $type,
            'points' => $points,
            'balance_after' => $member->points_balance,
            'description' => $description,
        ]);
    }
}
