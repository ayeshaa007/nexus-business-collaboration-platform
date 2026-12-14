<?php

namespace App\Models;

use App\Enums\LedgerAccountType;
use App\Enums\LedgerEntryDirection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

class LedgerEntry extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'wallet_transaction_id',
        'account_type',
        'account_key',
        'direction',
        'amount_minor',
        'currency',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'account_type' => LedgerAccountType::class,
            'direction' => LedgerEntryDirection::class,
            'amount_minor' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (LedgerEntry $entry): void {
            $entry->public_id ??= (string) Str::ulid();
        });

        static::updating(function (): void {
            throw new LogicException('Ledger entries are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Ledger entries cannot be deleted.');
        });
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class, 'wallet_transaction_id');
    }
}
