<?php

namespace App\Exceptions;

use App\Models\Product;
use Illuminate\Http\JsonResponse;

class InsufficientStockException extends BusinessRuleException
{
    public function __construct(
        public readonly Product $product,
        public readonly int $available,
        public readonly int $requested,
    ) {
        parent::__construct(
            "Not enough stock for {$product->name}: {$available} left, {$requested} requested."
        );
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'product_id' => $this->product->id,
            'available' => $this->available,
        ], 422);
    }
}
