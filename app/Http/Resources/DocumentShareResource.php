<?php

namespace App\Http\Resources;

use App\Models\DocumentShare;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DocumentShare
 */
class DocumentShareResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'permission' => $this->permission->value,
            'recipient' => $this->sharedWith === null ? null : new UserResource($this->sharedWith),
            'sharedBy' => $this->sharedBy === null ? null : new UserResource($this->sharedBy),
            'expiresAt' => $this->expires_at?->toIso8601String(),
            'revokedAt' => $this->revoked_at?->toIso8601String(),
            'isActive' => $this->isActive(),
            'isExpired' => $this->isExpired(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
