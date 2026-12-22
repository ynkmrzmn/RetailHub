<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function view(User $user, Sale $sale): bool
    {
        if ($user->isAdmin() || $user->isManager()) {
            return $user->canAccessBranch($sale->branch_id);
        }

        // Cashiers only see receipts they rang up themselves.
        return $sale->user_id === $user->id;
    }

    /** Voiding needs a manager (separation of duties: a cashier cannot void their own sale). */
    public function void(User $user, Sale $sale): bool
    {
        return $user->isAdmin()
            || ($user->isManager() && $user->branch_id === $sale->branch_id);
    }
}
