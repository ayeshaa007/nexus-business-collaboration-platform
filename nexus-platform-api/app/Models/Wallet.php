<?php

namespace App\Models;

use App\Enums\WalletCurrency;
use Database\Factories\WalletFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

class Wallet extends Model
{
    /** @use HasFactory<WalletFactory> */
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'currency',
        'balance_minor',
        'reserved_minor',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'currency' => WalletCurrency::class,
            'balance_minor' => 'integer',
            'reserved_minor' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Wallet $wallet): void {
            $wallet->public_id ??= (string) Str::ulid();
        });

        static::updating(function (Wallet $wallet): void {
            if ($wallet->isDirty(['user_id', 'currency'])) {
                throw new LogicException('Wallet owner and currency are immutable.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Wallets cannot be deleted.');
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function availableMinor(): int
    {
        return $this->balance_minor;
    }

    public function totalMinor(): int
    {
        return $this->balance_minor + $this->reserved_minor;
    }
}
