<?php

namespace App\Http\Resources;

use App\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Member */
class MemberResource extends JsonResource
{
    /** Set to true on the member detail page, where full contact details are shown. */
    public bool $showContact = false;

    public function withContact(): static
    {
        $this->showContact = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        // Personal data protection: in lists, cashiers see masked phone numbers and no email.
        $masked = ! $this->showContact && $request->user()?->role === Role::Cashier;

        return [
            'id' => $this->id,
            'member_no' => $this->member_no,
            'name' => $this->name,
            'phone' => $masked ? self::maskPhone($this->phone) : $this->phone,
            'email' => $masked ? null : $this->email,
            'tier' => $this->tier->value,
            'points_balance' => $this->points_balance,
            'points_value' => $this->points_balance / 100,
            'total_spent' => $this->total_spent_sen / 100,
            'created_at' => $this->created_at?->toIso8601String(),
            'point_transactions' => $this->whenLoaded('pointTransactions', fn () => $this->pointTransactions->map(fn ($t) => [
                'id' => $t->id,
                'type' => $t->type,
                'points' => $t->points,
                'balance_after' => $t->balance_after,
                'description' => $t->description,
                'created_at' => $t->created_at?->toIso8601String(),
            ])),
        ];
    }

    public static function maskPhone(string $phone): string
    {
        return substr($phone, 0, 3).str_repeat('*', max(strlen($phone) - 7, 0)).substr($phone, -4);
    }
}
