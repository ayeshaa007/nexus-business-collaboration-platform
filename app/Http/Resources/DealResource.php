<?php

namespace App\Http\Resources;

use App\Models\Deal;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin Deal
 */
class DealResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User|null $viewer */
        $viewer = $request->user();
        $permissions = $this->permissionsFor($viewer);
        $counterpart = $viewer === null ? null : $this->counterpartFor($viewer);

        return [
            'id' => $this->public_id,
            'title' => $this->title,
            'description' => $this->description,
            'proposedAmount' => Money::fromMinorUnits(
                $this->proposed_amount_minor,
                $this->currency->scale(),
            ),
            'proposedAmountMinor' => $this->proposed_amount_minor,
            'currency' => $this->currency->value,
            'currencyLabel' => $this->currency->label(),
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'isActive' => $this->isActive(),
            'financialTermsLocked' => $this->financialTermsLocked(),
            'expectedCloseDate' => $this->expected_close_date?->toDateString(),
            'acceptedAt' => $this->accepted_at?->toIso8601String(),
            'rejectedAt' => $this->rejected_at?->toIso8601String(),
            'closedAt' => $this->closed_at?->toIso8601String(),
            'lastActivityAt' => $this->last_activity_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'initiatedBy' => $this->initiatedBy === null ? null : new UserResource($this->initiatedBy),
            'entrepreneur' => $this->entrepreneur === null ? null : new UserResource($this->entrepreneur),
            'investor' => $this->investor === null ? null : new UserResource($this->investor),
            'counterpart' => $counterpart === null ? null : new UserResource($counterpart),
            'viewerRole' => $viewer === null ? null : $this->viewerRoleFor($viewer),
            'isInitiator' => $viewer !== null && $this->initiated_by_id === $viewer->id,
            'allowedTransitions' => $permissions['transition']
                ? array_map(
                    fn ($status): array => [
                        'value' => $status->value,
                        'label' => $status->label(),
                    ],
                    $this->status->allowedTransitions(),
                )
                : [],
            'permissions' => $permissions,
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
                'update' => false,
                'transition' => false,
                'viewActivity' => false,
                'viewDocuments' => false,
                'linkDocument' => false,
            ];
        }

        $gate = Gate::forUser($viewer);

        return [
            'view' => $gate->allows('view', $this->resource),
            'update' => $gate->allows('update', $this->resource),
            'transition' => $gate->allows('transition', $this->resource),
            'viewActivity' => $gate->allows('viewActivity', $this->resource),
            'viewDocuments' => $gate->allows('viewDocuments', $this->resource),
            'linkDocument' => $gate->allows('linkDocument', $this->resource),
        ];
    }
}
