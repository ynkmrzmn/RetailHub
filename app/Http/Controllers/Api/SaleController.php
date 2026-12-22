<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\CheckoutRequest;
use App\Http\Requests\VoidSaleRequest;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SaleController extends Controller
{
    public function __construct(private readonly CheckoutService $checkout)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $sales = Sale::query()
            ->with(['branch', 'cashier', 'member'])
            ->forBranch($this->branchScope($request))
            // Least privilege: cashiers only see their own transactions.
            ->when(! $user->isAdmin() && ! $user->isManager(), fn ($q) => $q->where('user_id', $user->id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->date('from'), fn ($q, $from) => $q->where('created_at', '>=', $from->startOfDay()))
            ->when($request->date('to'), fn ($q, $to) => $q->where('created_at', '<=', $to->endOfDay()))
            ->when($request->filled('search'), fn ($q) => $q->where('invoice_no', 'like', '%'.$request->input('search').'%'))
            ->latest('id')
            ->paginate($this->perPage($request, 20));

        return SaleResource::collection($sales);
    }

    public function store(CheckoutRequest $request): JsonResponse
    {
        $sale = $this->checkout->checkout(
            cashier: $request->user(),
            branchId: $this->requireBranch($request),
            items: $request->validated('items'),
            paymentMethod: PaymentMethod::from($request->validated('payment_method')),
            memberId: $request->validated('member_id'),
            redeemPoints: (int) $request->validated('redeem_points', 0),
        );

        return (new SaleResource($sale))->response()->setStatusCode(201);
    }

    public function show(Sale $sale): SaleResource
    {
        $this->authorize('view', $sale);

        return new SaleResource($sale->load(['items', 'member', 'branch', 'cashier', 'voidedBy']));
    }

    public function void(VoidSaleRequest $request, Sale $sale): SaleResource
    {
        $this->authorize('void', $sale);

        return new SaleResource($this->checkout->void($sale, $request->user(), $request->input('reason')));
    }
}
