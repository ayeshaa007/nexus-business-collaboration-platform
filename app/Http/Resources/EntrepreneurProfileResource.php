<?php

namespace App\Http\Resources;

use App\Models\EntrepreneurProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EntrepreneurProfile
 */
class EntrepreneurProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'startupName' => $this->startup_name,
            'pitchSummary' => $this->pitch_summary,
            'fundingNeeded' => $this->funding_needed,
            'industry' => $this->industry,
            'location' => $this->location,
            'foundedYear' => $this->founded_year,
            'teamSize' => $this->team_size,
        ];
    }
}
