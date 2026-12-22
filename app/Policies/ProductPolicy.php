<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

/** Only head-office admins can add products or change prices. */
class ProductPolicy
{
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Product $product): bool
    {
        return $user->isAdmin();
    }
}
