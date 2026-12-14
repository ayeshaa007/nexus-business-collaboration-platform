<?php

namespace App\Policies;

use App\Enums\DealStatus;
use App\Models\Deal;
use App\Models\DealEscrow;
use App\Models\User;

class DealEscrowPolicy
{
    public function view(User $viewer, DealEscrow $escrow): bool
    {
        return ! $viewer->isAdmin() && $escrow->isParticipant($viewer);
    }

    public function create(User $viewer, Deal $deal): bool
    {
        return ! $viewer->isAdmin()
            && $deal->isParticipant($viewer)
            && $deal->status === DealStatus::Accepted;
    }

    /*
     * Action policies only assert role. Lifecycle state is enforced by the
     * service so idempotent retries can reach the idempotency guard.
     */
    public function fund(User $viewer, DealEscrow $escrow): bool
    {
        return $this->view($viewer, $escrow) && $escrow->isFunder($viewer);
    }

    public function requestRelease(User $viewer, DealEscrow $escrow): bool
    {
        return $this->view($viewer, $escrow) && $escrow->isBeneficiary($viewer);
    }

    public function release(User $viewer, DealEscrow $escrow): bool
    {
        return $this->view($viewer, $escrow) && $escrow->isFunder($viewer);
    }

    public function refund(User $viewer, DealEscrow $escrow): bool
    {
        return $this->view($viewer, $escrow) && $escrow->isFunder($viewer);
    }

    public function cancel(User $viewer, DealEscrow $escrow): bool
    {
        return $this->view($viewer, $escrow);
    }

    public function viewActivity(User $viewer, DealEscrow $escrow): bool
    {
        return $this->view($viewer, $escrow);
    }
}
