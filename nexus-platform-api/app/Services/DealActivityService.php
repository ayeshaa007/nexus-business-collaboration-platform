<?php

namespace App\Services;

use App\Enums\DealActivityAction;
use App\Models\Deal;
use App\Models\DealActivity;
use App\Models\User;

class DealActivityService
{
    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        Deal $deal,
        ?User $actor,
        DealActivityAction $action,
        array $oldValues = [],
        array $newValues = [],
        array $metadata = [],
    ): DealActivity {
        $activity = $deal->activities()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'old_values' => $oldValues === [] ? null : $oldValues,
            'new_values' => $newValues === [] ? null : $newValues,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);

        $deal->forceFill(['last_activity_at' => now()])->save();

        return $activity;
    }
}
