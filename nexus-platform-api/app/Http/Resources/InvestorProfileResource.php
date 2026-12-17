<?php

namespace App\Http\Resources;

use App\Models\InvestorProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InvestorProfile
 */
class InvestorProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'investmentInterests' => $this->investment_interests ?? [],
            'investmentStage' => $this->investment_stage ?? [],
            'portfolioCompanies' => $this->portfolio_companies ?? [],
            'totalInvestments' => $this->total_investments ?? 0,
            'minimumInvestment' => $this->minimum_investment,
            'maximumInvestment' => $this->maximum_investment,
            'location' => $this->location,
        ];
    }
}
