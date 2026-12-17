<?php

namespace App\Http\Resources;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isOwner = $viewer !== null && $this->isOwnedBy($viewer);
        $share = $viewer !== null && ! $isOwner ? $this->activeShareFor($viewer) : null;

        return [
            'id' => $this->public_id,
            'name' => $this->original_name,
            'category' => $this->category->value,
            'categoryLabel' => $this->category->label(),
            'mimeType' => $this->mime_type,
            'extension' => $this->extension,
            'size' => $this->size,
            'description' => $this->description,
            'owner' => $this->owner === null ? null : new UserResource($this->owner),
            'isOwner' => $isOwner,
            'sharedWithMe' => $share !== null,
            'permission' => $isOwner ? 'owner' : $share?->permission->value,
            'shareExpiresAt' => $share?->expires_at?->toIso8601String(),
            'activeShareCount' => (int) ($this->active_shares_count ?? 0),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
