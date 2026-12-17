<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Wallet;

class WalletPolicy
{
    public function view(User $viewer, Wallet $wallet): bool
    {
        return ! $viewer->isAdmin() && $wallet->user_id === $viewer->id;
    }

    public function deposit(User $viewer, Wallet $wallet): bool
    {
        return $this->view($viewer, $wallet);
    }

    public function withdraw(User $viewer, Wallet $wallet): bool
    {
        return $this->view($viewer, $wallet);
    }
}
