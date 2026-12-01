<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    /**
     * Any authenticated user may view a public profile, except administrator
     * profiles which stay visible only to the administrator themselves.
     */
    public function view(User $viewer, User $user): bool
    {
        if ($viewer->is($user) || $viewer->isAdmin()) {
            return true;
        }

        return $user->role !== UserRole::Admin;
    }

    /**
     * Users may update their own profile. Administrators may also update others.
     */
    public function update(User $viewer, User $user): bool
    {
        return $viewer->is($user) || $viewer->isAdmin();
    }
}
