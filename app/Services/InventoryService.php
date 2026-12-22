<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class InventoryService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** Goods received from a supplier. */
    public function restock(Stock $stock, int $quantity, User $user, ?string $note = null): Stock
    {
        return DB::transaction(function () use ($stock, $quantity, $user, $note) {
            $stock = Stock::whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $before = $stock->quantity;

            $stock->quantity += $quantity;
            $stock->save();

            $this->recordMovement($stock, $user, StockMovementType::Restock, $quantity, note: $note);

            $this->audit->log('stock.restocked', $stock,
                ['quantity' => $before],
                ['quantity' => $stock->quantity, 'note' => $note],
                $user,
            );

            return $stock;
        });
    }

    /**
     * Stock take: set the quantity to what was physically counted (and,
     * optionally, change the reorder level). The reason is required so that
     * shrinkage can be explained later.
     */
    public function adjust(Stock $stock, int $countedQuantity, User $user, string $reason, ?int $reorderLevel = null): Stock
    {
        return DB::transaction(function () use ($stock, $countedQuantity, $user, $reason, $reorderLevel) {
            $stock = Stock::whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $old = $stock->only(['quantity', 'reorder_level']);

            $change = $countedQuantity - $stock->quantity;
            $reorderChanged = $reorderLevel !== null && $reorderLevel !== $stock->reorder_level;

            if ($change === 0 && ! $reorderChanged) {
                throw new BusinessRuleException('Nothing to change: the quantity and reorder level are the same as before.');
            }

            $stock->quantity = $countedQuantity;
            if ($reorderLevel !== null) {
                $stock->reorder_level = $reorderLevel;
            }
            $stock->save();

            if ($change !== 0) {
                $this->recordMovement($stock, $user, StockMovementType::Adjustment, $change, note: $reason);
            }

            $this->audit->log('stock.adjusted', $stock,
                $old,
                $stock->only(['quantity', 'reorder_level']) + ['reason' => $reason],
                $user,
            );

            return $stock;
        });
    }

    public function recordMovement(
        Stock $stock,
        ?User $user,
        StockMovementType $type,
        int $change,
        ?string $reference = null,
        ?string $note = null,
    ): StockMovement {
        return $stock->movements()->create([
            'user_id' => $user?->id,
            'type' => $type,
            'quantity_change' => $change,
            'quantity_after' => $stock->quantity,
            'reference' => $reference,
            'note' => $note,
        ]);
    }
}
