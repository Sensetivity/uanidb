<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Admins cannot delete themselves, so at least one admin always remains.
     */
    public function delete(User $user, User $model): bool
    {
        return $user->is_admin && $user->isNot($model);
    }

    public function forceDelete(User $user, User $model): bool
    {
        return $this->delete($user, $model);
    }
}
