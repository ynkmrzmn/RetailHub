<?php

namespace App\Models;

use App\Enums\MemberTier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A loyalty-card customer.
 */
class Member extends Model
{
    use HasFactory;

    protected $fillable = [
        'member_no',
        'name',
        'phone',
        'email',
        'tier',
        'points_balance',
        'total_spent_sen',
        'registered_branch_id',
    ];

    protected function casts(): array
    {
        return [
            'tier' => MemberTier::class,
            'points_balance' => 'integer',
            'total_spent_sen' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Give every new member a readable card number such as M000042.
        static::created(function (Member $member) {
            if (! $member->member_no) {
                $member->forceFill(['member_no' => sprintf('M%06d', $member->id)])->saveQuietly();
            }
        });
    }

    public function pointTransactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class)->latest('id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")
                ->orWhere('member_no', $term);
        });
    }
}
