<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Branch;
use App\Models\Product;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $branchId = $this->branchScope($request);
        $showInactive = $request->user()->isAdmin() && $request->boolean('include_inactive');

        $products = Product::query()
            ->with('category')
            ->when($branchId, fn ($q) => $q->with(['stocks' => fn ($s) => $s->where('branch_id', $branchId)]))
            ->when(! $showInactive, fn ($q) => $q->active())
            ->search($request->string('search')->trim()->value())
            ->when($request->integer('category_id'), fn ($q, $id) => $q->where('category_id', $id))
            ->orderBy('name')
            ->paginate($this->perPage($request, 20));

        return ProductResource::collection($products);
    }

    /** Barcode or SKU lookup for the POS scanner. */
    public function lookup(Request $request): ProductResource
    {
        $request->validate(['code' => ['required', 'string', 'max:30']]);
        $branchId = $this->requireBranch($request);
        $code = $request->string('code')->trim()->value();

        $product = Product::active()
            ->where(fn ($q) => $q->where('barcode', $code)->orWhere('sku', $code))
            ->with(['category', 'stocks' => fn ($s) => $s->where('branch_id', $branchId)])
            ->firstOrFail();

        return new ProductResource($product);
    }

    public function show(Request $request, Product $product): ProductResource
    {
        $branchId = $this->branchScope($request);

        return new ProductResource($product->load([
            'category',
            'stocks' => fn ($s) => $s->when($branchId, fn ($q) => $q->where('branch_id', $branchId)),
        ]));
    }

    public function store(StoreProductRequest $request, AuditLogger $audit): ProductResource
    {
        $product = DB::transaction(function () use ($request, $audit) {
            $product = Product::create([
                ...Arr::except($request->validated(), ['price', 'cost']),
                'price_sen' => $this->toSen($request->input('price')),
                'cost_sen' => $this->toSen($request->input('cost', 0)),
            ]);

            // Every branch gets a stock row (starting at zero) so the product
            // shows up in each branch's inventory right away.
            Branch::pluck('id')->each(fn ($branchId) => $product->stocks()->create([
                'branch_id' => $branchId,
                'quantity' => 0,
            ]));

            $audit->log('product.created', $product, [], $product->only(['sku', 'name', 'price_sen', 'category_id']));

            return $product;
        });

        return new ProductResource($product->load('category'));
    }

    public function update(UpdateProductRequest $request, Product $product, AuditLogger $audit): ProductResource
    {
        $data = Arr::except($request->validated(), ['price', 'cost']);
        if ($request->has('price')) {
            $data['price_sen'] = $this->toSen($request->input('price'));
        }
        if ($request->has('cost')) {
            $data['cost_sen'] = $this->toSen($request->input('cost') ?? 0);
        }

        $product->fill($data);
        $changed = $product->getDirty();

        if ($changed) {
            $old = Arr::only($product->getOriginal(), array_keys($changed));
            $product->save();

            // Price changes are the classic place for fraud, so record before and after.
            $audit->log('product.updated', $product, $old, $changed);
        }

        return new ProductResource($product->load('category'));
    }

    private function toSen(int|float|string|null $ringgit): int
    {
        return (int) round(((float) $ringgit) * 100);
    }
}
