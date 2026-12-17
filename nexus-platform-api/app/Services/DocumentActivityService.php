<?php

namespace App\Services;

use App\Enums\DocumentActivityAction;
use App\Models\Document;
use App\Models\DocumentActivityLog;
use App\Models\User;

class DocumentActivityService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        Document $document,
        ?User $actor,
        DocumentActivityAction $action,
        array $metadata = [],
    ): DocumentActivityLog {
        return $document->activityLogs()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }
}
