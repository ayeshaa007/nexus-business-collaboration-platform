<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Models\Wallet;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin Wallet
 */
class WalletResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User|null $viewer */
        $viewer = $request->user();
        $scale = $this->currency->scale();

        return [
            'id' => $this->public_id,
            'currency' => $this->currency->value,
            'currencyLabel' => $this->currency->label(),
            'balance' => Money::fromMinorUnits($this->balance_minor, $scale),
            'balanceMinor' => $this->balance_minor,
            'reserved' => Money::fromMinorUnits($this->reserved_minor, $scale),
            'reservedMinor' => $this->reserved_minor,
            'total' => Money::fromMinorUnits($this->totalMinor(), $scale),
            'totalMinor' => $this->totalMinor(),
            'isSimulated' => true,
            'permissions' => $this->permissionsFor($viewer),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function permissionsFor(?User $viewer): array
    {
        if ($viewer === null) {
            return ['view' => false, 'deposit' => false, 'withdraw' => false];
        }

        $gate = Gate::forUser($viewer);

        return [
            'view' => $gate->allows('view', $this->resource),
            'deposit' => $gate->allows('deposit', $this->resource),
            'withdraw' => $gate->allows('withdraw', $this->resource),
        ];
    }
}
