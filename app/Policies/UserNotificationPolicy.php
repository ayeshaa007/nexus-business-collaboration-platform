<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserNotification;

class UserNotificationPolicy
{
    public function view(User $viewer, UserNotification $notification): bool
    {
        return $viewer->id === $notification->user_id;
    }

    public function update(User $viewer, UserNotification $notification): bool
    {
        return $viewer->id === $notification->user_id;
    }
}
