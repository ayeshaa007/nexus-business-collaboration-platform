<?php

namespace App\Http\Resources;

use App\Enums\WalletCurrency;
use App\Models\WalletTransaction;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WalletTransaction
 */
class WalletTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $scale = WalletCurrency::from($this->currency)->scale();

        return [
            'id' => $this->public_id,
            'type' => $this->type->value,
            'typeLabel' => $this->type->label(),
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'amount' => Money::fromMinorUnits($this->amount_minor, $scale),
            'amountMinor' => $this->amount_minor,
            'currency' => $this->currency,
            'description' => $this->description,
            'balanceAfter' => Money::fromMinorUnits($this->balance_after_minor, $scale),
            'balanceAfterMinor' => $this->balance_after_minor,
            'reservedAfter' => Money::fromMinorUnits($this->reserved_after_minor, $scale),
            'reservedAfterMinor' => $this->reserved_after_minor,
            'dealId' => $this->deal?->public_id,
            'escrowId' => $this->escrow?->public_id,
            'isSimulated' => true,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
