<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    private ?User $viewer = null;

    /**
     * Explicitly set the viewer for responses where no session is established
     * (for example the token returned by registration or login).
     */
    public function forViewer(?User $viewer): static
    {
        $this->viewer = $viewer;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $this->viewer ?? $request->user();
        $canSeeEmail = $viewer !== null
            && ($viewer->is($this->resource) || $viewer->isAdmin());

        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'email' => $this->when($canSeeEmail, $this->email),
            'emailVerified' => $this->hasVerifiedEmail(),
            'role' => $this->role->value,
            'avatarUrl' => $this->avatar_url,
            'bio' => $this->bio,
            'createdAt' => $this->created_at?->toIso8601String(),
            'profile' => $this->profilePayload(),
        ];
    }

    /**
     * Only expose the profile that matches the user's assigned role.
     *
     * @return array<string, mixed>|null
     */
    private function profilePayload(): ?array
    {
        if ($this->role === UserRole::Entrepreneur && $this->relationLoaded('entrepreneurProfile')) {
            return (new EntrepreneurProfileResource($this->entrepreneurProfile))->resolve();
        }

        if ($this->role === UserRole::Investor && $this->relationLoaded('investorProfile')) {
            return (new InvestorProfileResource($this->investorProfile))->resolve();
        }

        return null;
    }
}
