<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Sale */
class SaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_no' => $this->invoice_no,
            'status' => $this->status->value,
            'subtotal' => $this->subtotal_sen / 100,
            'discount' => $this->discount_sen / 100,
            'total' => $this->total_sen / 100,
            'payment_method' => $this->payment_method->value,
            'points_earned' => $this->points_earned,
            'points_redeemed' => $this->points_redeemed,
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch->id,
                'code' => $this->branch->code,
                'name' => $this->branch->name,
            ]),
            'cashier' => $this->whenLoaded('cashier', fn () => $this->cashier?->name),
            'member' => $this->whenLoaded('member', fn () => $this->member ? [
                'id' => $this->member->id,
                'member_no' => $this->member->member_no,
                'name' => $this->member->name,
                'tier' => $this->member->tier->value,
                'points_balance' => $this->member->points_balance,
            ] : null),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'name' => $item->product_name,
                'unit_price' => $item->unit_price_sen / 100,
                'quantity' => $item->quantity,
                'line_total' => $item->line_total_sen / 100,
            ])),
            'voided_by' => $this->whenLoaded('voidedBy', fn () => $this->voidedBy?->name),
            'voided_at' => $this->voided_at?->toIso8601String(),
            'void_reason' => $this->void_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
