<?php

namespace App\Services;

use App\Enums\EscrowActivityAction;
use App\Models\DealEscrow;
use App\Models\EscrowActivity;
use App\Models\User;

class EscrowActivityService
{
    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        DealEscrow $escrow,
        ?User $actor,
        EscrowActivityAction $action,
        array $oldValues = [],
        array $newValues = [],
        array $metadata = [],
    ): EscrowActivity {
        return $escrow->activities()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'old_values' => $oldValues === [] ? null : $oldValues,
            'new_values' => $newValues === [] ? null : $newValues,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }
}
