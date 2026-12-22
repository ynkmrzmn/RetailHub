<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How many units of one product a branch has on its shelves.
 */
class Stock extends Model
{
    use HasFactory;

    protected $fillable = ['branch_id', 'product_id', 'quantity', 'reorder_level'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'reorder_level' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    public function isLow(): bool
    {
        return $this->quantity <= $this->reorder_level;
    }

    public function scopeLow(Builder $query): Builder
    {
        return $query->whereColumn('quantity', '<=', 'reorder_level');
    }
}
