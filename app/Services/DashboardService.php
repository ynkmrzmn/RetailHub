<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Stock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function summary(?int $branchId): array
    {
        $today = CarbonImmutable::today();

        $todaySales = Sale::completed()->forBranch($branchId)->where('created_at', '>=', $today);
        $revenueToday = (int) (clone $todaySales)->sum('total_sen');
        $countToday = (clone $todaySales)->count();

        $lowStock = Stock::with(['product:id,name,sku', 'branch:id,code'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->low()
            ->orderBy('quantity')
            ->limit(8)
            ->get();

        return [
            'today' => [
                'revenue' => $revenueToday / 100,
                'transactions' => $countToday,
                'average_basket' => $countToday ? round($revenueToday / $countToday / 100, 2) : 0,
                'members_served' => (clone $todaySales)->whereNotNull('member_id')->distinct()->count('member_id'),
            ],
            'low_stock_count' => Stock::when($branchId, fn ($q) => $q->where('branch_id', $branchId))->low()->count(),
            'low_stock' => $lowStock->map(fn (Stock $s) => [
                'stock_id' => $s->id,
                'product' => $s->product->name,
                'sku' => $s->product->sku,
                'branch' => $s->branch->code,
                'quantity' => $s->quantity,
                'reorder_level' => $s->reorder_level,
            ]),
            'trend' => $this->dailyTrend($branchId, $today->subDays(6), $today),
            'top_products' => $this->topProducts($branchId, $today->subDays(29)),
            'payment_mix' => $this->paymentMix($branchId, $today->subDays(29)),
        ];
    }

    /** Revenue for each of the last 7 days, including days with no sales. */
    private function dailyTrend(?int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = Sale::completed()->forBranch($branchId)
            ->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) as day, SUM(total_sen) as revenue, COUNT(*) as transactions')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $trend = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $row = $rows->get($day->toDateString());
            $trend[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('D j/n'),
                'revenue' => $row ? (int) $row->revenue / 100 : 0,
                'transactions' => $row ? (int) $row->transactions : 0,
            ];
        }

        return $trend;
    }

    private function topProducts(?int $branchId, CarbonImmutable $from): array
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->where('sales.created_at', '>=', $from)
            ->when($branchId, fn ($q) => $q->where('sales.branch_id', $branchId))
            ->groupBy('sale_items.product_id', 'sale_items.product_name')
            ->select('sale_items.product_id', 'sale_items.product_name')
            ->selectRaw('SUM(sale_items.quantity) as units, SUM(sale_items.line_total_sen) as revenue_sen')
            ->orderByDesc('units')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'product_id' => $row->product_id,
                'name' => $row->product_name,
                'units' => (int) $row->units,
                'revenue' => (int) $row->revenue_sen / 100,
            ])
            ->all();
    }

    private function paymentMix(?int $branchId, CarbonImmutable $from): array
    {
        return Sale::completed()->forBranch($branchId)
            ->where('created_at', '>=', $from)
            ->select('payment_method', DB::raw('COUNT(*) as transactions'), DB::raw('SUM(total_sen) as revenue_sen'))
            ->groupBy('payment_method')
            ->get()
            ->map(fn ($row) => [
                'method' => $row->payment_method->value,
                'transactions' => (int) $row->transactions,
                'revenue' => (int) $row->revenue_sen / 100,
            ])
            ->all();
    }
}
