<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    use AuthorizesRequests;

    /**
     * Which branch a request is about.
     *
     * Managers and cashiers are always locked to their own branch, whatever the
     * client sends. Admins may pick one with ?branch_id=, or leave it empty to
     * see every branch.
     */
    protected function branchScope(Request $request): ?int
    {
        $user = $request->user();

        if (! $user->isAdmin()) {
            return $user->branch_id;
        }

        return $request->integer('branch_id') ?: null;
    }

    /** Page size from ?per_page=, kept between 1 and 100. */
    protected function perPage(Request $request, int $default = 20): int
    {
        return max(1, min($request->integer('per_page', $default), 100));
    }

    /** Like branchScope(), but for actions that must happen in one specific branch. */
    protected function requireBranch(Request $request): int
    {
        $branchId = $this->branchScope($request);

        if (! $branchId) {
            throw ValidationException::withMessages([
                'branch_id' => 'Please choose a branch first.',
            ]);
        }

        return $branchId;
    }
}
