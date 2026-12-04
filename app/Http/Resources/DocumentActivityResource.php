<?php

namespace App\Http\Resources;

use App\Models\DocumentActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DocumentActivityLog
 */
class DocumentActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'action' => $this->action->value,
            'actor' => $this->actor === null ? null : new UserResource($this->actor),
            // Share recipient details are only revealed to the document owner.
            'metadata' => ($this->viewer_is_owner ?? false) ? ($this->metadata ?? []) : [],
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
