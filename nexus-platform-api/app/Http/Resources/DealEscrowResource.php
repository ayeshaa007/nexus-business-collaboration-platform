<?php

namespace App\Http\Resources;

use App\Enums\EscrowStatus;
use App\Enums\WalletCurrency;
use App\Models\DealEscrow;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin DealEscrow
 */
class DealEscrowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User|null $viewer */
        $viewer = $request->user();
        $permissions = $this->permissionsFor($viewer);
        $scale = WalletCurrency::from($this->currency)->scale();
        $counterpart = $viewer === null ? null : $this->counterpartFor($viewer);

        return [
            'id' => $this->public_id,
            'amount' => Money::fromMinorUnits($this->amount_minor, $scale),
            'amountMinor' => $this->amount_minor,
            'currency' => $this->currency,
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'isTerminal' => $this->status->isTerminal(),
            'isPartial' => $this->deal !== null
                && $this->amount_minor < $this->deal->proposed_amount_minor,
            'deal' => $this->deal === null ? null : [
                'id' => $this->deal->public_id,
                'title' => $this->deal->title,
                'status' => $this->deal->status->value,
                'statusLabel' => $this->deal->status->label(),
                'proposedAmount' => Money::fromMinorUnits(
                    $this->deal->proposed_amount_minor,
                    $this->deal->currency->scale(),
                ),
                'proposedAmountMinor' => $this->deal->proposed_amount_minor,
                'currency' => $this->deal->currency->value,
            ],
            'initiatedBy' => $this->initiatedBy === null ? null : new UserResource($this->initiatedBy),
            'funder' => $this->funder === null ? null : new UserResource($this->funder),
            'beneficiary' => $this->beneficiary === null ? null : new UserResource($this->beneficiary),
            'counterpart' => $counterpart === null ? null : new UserResource($counterpart),
            'viewerRole' => $viewer === null ? null : $this->viewerRoleFor($viewer),
            'fundedAt' => $this->funded_at?->toIso8601String(),
            'releaseRequestedAt' => $this->release_requested_at?->toIso8601String(),
            'releasedAt' => $this->released_at?->toIso8601String(),
            'refundedAt' => $this->refunded_at?->toIso8601String(),
            'cancelledAt' => $this->cancelled_at?->toIso8601String(),
            'cancellationReason' => $this->cancellation_reason,
            'activityCount' => $this->whenCounted('activities'),
            'isSimulated' => true,
            'permissions' => $permissions,
            'allowedActions' => array_keys(array_filter($permissions, static fn (bool $allowed): bool => $allowed)),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function permissionsFor(?User $viewer): array
    {
        if ($viewer === null) {
            return [
                'view' => false,
                'fund' => false,
                'requestRelease' => false,
                'release' => false,
                'refund' => false,
                'cancel' => false,
                'viewActivity' => false,
            ];
        }

        $gate = Gate::forUser($viewer);

        return [
            'view' => $gate->allows('view', $this->resource),
            'fund' => $gate->allows('fund', $this->resource) && $this->status === EscrowStatus::Pending,
            'requestRelease' => $gate->allows('requestRelease', $this->resource) && $this->status === EscrowStatus::Funded,
            'release' => $gate->allows('release', $this->resource) && $this->status === EscrowStatus::ReleaseRequested,
            'refund' => $gate->allows('refund', $this->resource)
                && in_array($this->status, [EscrowStatus::Funded, EscrowStatus::ReleaseRequested], true),
            'cancel' => $gate->allows('cancel', $this->resource) && $this->status === EscrowStatus::Pending,
            'viewActivity' => $gate->allows('viewActivity', $this->resource),
        ];
    }
}
