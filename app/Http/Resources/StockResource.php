<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Stock */
class StockResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quantity' => $this->quantity,
            'reorder_level' => $this->reorder_level,
            'is_low' => $this->isLow(),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch->id,
                'code' => $this->branch->code,
                'name' => $this->branch->name,
            ]),
            'product' => $this->whenLoaded('product', fn () => [
                'id' => $this->product->id,
                'sku' => $this->product->sku,
                'name' => $this->product->name,
                'price' => $this->product->price_sen / 100,
                'category' => $this->product->relationLoaded('category') ? $this->product->category->name : null,
            ]),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
