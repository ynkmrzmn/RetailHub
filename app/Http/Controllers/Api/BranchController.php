<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Small lookup lists used to fill drop-downs in the UI. */
class BranchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $branches = Branch::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->whereKey($user->branch_id))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'city']);

        return response()->json(['data' => $branches]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => Category::orderBy('name')->get(['id', 'name'])]);
    }
}
