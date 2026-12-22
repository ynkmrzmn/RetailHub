<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustStockRequest;
use App\Http\Requests\RestockRequest;
use App\Http\Resources\StockMovementResource;
use App\Http\Resources\StockResource;
use App\Models\Product;
use App\Models\Stock;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InventoryController extends Controller
{
    public function __construct(private readonly InventoryService $inventory)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $branchId = $this->branchScope($request);
        $search = $request->string('search')->trim()->value();

        $stocks = Stock::query()
            ->with(['product.category', 'branch'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($request->boolean('low_only'), fn ($q) => $q->low())
            ->when($search, fn ($q) => $q->whereHas('product', fn ($p) => $p->search($search)))
            ->orderBy(Product::select('name')->whereColumn('products.id', 'stocks.product_id'))
            ->orderBy('branch_id')
            ->paginate($this->perPage($request, 25));

        return StockResource::collection($stocks);
    }

    public function restock(RestockRequest $request, Stock $stock): StockResource
    {
        $this->authorize('manage', $stock);

        $stock = $this->inventory->restock(
            $stock,
            $request->integer('quantity'),
            $request->user(),
            $request->input('note'),
        );

        return new StockResource($stock->load(['product.category', 'branch']));
    }

    public function adjust(AdjustStockRequest $request, Stock $stock): StockResource
    {
        $this->authorize('manage', $stock);

        $stock = $this->inventory->adjust(
            $stock,
            $request->integer('quantity'),
            $request->user(),
            $request->input('reason'),
            $request->filled('reorder_level') ? $request->integer('reorder_level') : null,
        );

        return new StockResource($stock->load(['product.category', 'branch']));
    }

    public function movements(Stock $stock): AnonymousResourceCollection
    {
        $this->authorize('view', $stock);

        return StockMovementResource::collection(
            $stock->movements()->with('user')->limit(50)->get()
        );
    }
}
