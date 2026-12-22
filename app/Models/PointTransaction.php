<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PointTransaction extends Model
{
    public const UPDATED_AT = null;

    public const EARN = 'earn';
    public const REDEEM = 'redeem';
    public const REVERSAL = 'reversal';

    protected $fillable = ['member_id', 'sale_id', 'type', 'points', 'balance_after', 'description'];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'balance_after' => 'integer',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
