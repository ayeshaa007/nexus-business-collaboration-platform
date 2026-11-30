<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Any authenticated user may view another user's public profile.
     */
    public function view(User $viewer, User $user): bool
    {
        return true;
    }

    /**
     * Users may update their own profile. Administrators may also update others.
     */
    public function update(User $viewer, User $user): bool
    {
        return $viewer->is($user) || $viewer->isAdmin();
    }
}
