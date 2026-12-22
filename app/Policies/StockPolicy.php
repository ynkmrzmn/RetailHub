<?php

namespace App\Policies;

use App\Models\Stock;
use App\Models\User;

class StockPolicy
{
    public function view(User $user, Stock $stock): bool
    {
        return $user->canAccessBranch($stock->branch_id);
    }

    /** Restocking and stock takes: admins anywhere, managers in their own branch. */
    public function manage(User $user, Stock $stock): bool
    {
        return $user->isAdmin()
            || ($user->isManager() && $user->branch_id === $stock->branch_id);
    }
}
