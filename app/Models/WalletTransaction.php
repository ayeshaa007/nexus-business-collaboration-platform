<?php

namespace App\Models;

use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

class WalletTransaction extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'wallet_id',
        'deal_id',
        'deal_escrow_id',
        'type',
        'status',
        'amount_minor',
        'currency',
        'description',
        'idempotency_key',
        'balance_after_minor',
        'reserved_after_minor',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => WalletTransactionType::class,
            'status' => WalletTransactionStatus::class,
            'amount_minor' => 'integer',
            'balance_after_minor' => 'integer',
            'reserved_after_minor' => 'integer',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (WalletTransaction $transaction): void {
            $transaction->public_id ??= (string) Str::ulid();
        });

        // Financial records are append-only. Corrections are new transactions.
        static::updating(function (): void {
            throw new LogicException('Wallet transactions are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Wallet transactions cannot be deleted.');
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function escrow(): BelongsTo
    {
        return $this->belongsTo(DealEscrow::class, 'deal_escrow_id');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }
}
