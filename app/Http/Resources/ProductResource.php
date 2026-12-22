<?php

namespace App\Http\Resources;

use App\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Product */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // When the query loaded stock for one branch, show that branch's level.
        $stock = $this->relationLoaded('stocks') ? $this->stocks->first() : null;

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'name' => $this->name,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name' => $this->category->name,
            ]),
            'category_id' => $this->category_id,
            'price' => $this->price_sen / 100,
            // Cost prices and margins are for managers and admins only.
            'cost' => $this->when($request->user()?->role !== Role::Cashier, fn () => $this->cost_sen / 100),
            'is_active' => $this->is_active,
            'stock' => $this->when($stock !== null, fn () => [
                'id' => $stock->id,
                'quantity' => $stock->quantity,
                'reorder_level' => $stock->reorder_level,
                'is_low' => $stock->isLow(),
            ]),
        ];
    }
}
