<?php

namespace App\Services;

use App\Enums\MeetingActivityAction;
use App\Models\Meeting;
use App\Models\MeetingActivity;
use App\Models\User;

class MeetingActivityService
{
    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        Meeting $meeting,
        ?User $actor,
        MeetingActivityAction $action,
        array $oldValues = [],
        array $newValues = [],
        array $metadata = [],
    ): MeetingActivity {
        return $meeting->activities()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'old_values' => $oldValues === [] ? null : $oldValues,
            'new_values' => $newValues === [] ? null : $newValues,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }
}
