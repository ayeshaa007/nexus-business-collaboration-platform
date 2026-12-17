<?php

namespace App\Models;

use App\Enums\EscrowStatus;
use Database\Factories\DealEscrowFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

class DealEscrow extends Model
{
    /** @use HasFactory<DealEscrowFactory> */
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'deal_id',
        'initiated_by_id',
        'funder_id',
        'beneficiary_id',
        'amount_minor',
        'currency',
        'status',
        'funded_at',
        'release_requested_at',
        'released_at',
        'refunded_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EscrowStatus::class,
            'amount_minor' => 'integer',
            'funded_at' => 'datetime',
            'release_requested_at' => 'datetime',
            'released_at' => 'datetime',
            'refunded_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DealEscrow $escrow): void {
            $escrow->public_id ??= (string) Str::ulid();
        });

        static::updating(function (DealEscrow $escrow): void {
            if ($escrow->isDirty([
                'deal_id',
                'initiated_by_id',
                'funder_id',
                'beneficiary_id',
                'amount_minor',
                'currency',
            ])) {
                throw new LogicException('Escrow financial terms are immutable after creation.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Escrows cannot be deleted.');
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_id');
    }

    public function funder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'funder_id');
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beneficiary_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(EscrowActivity::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class, 'deal_escrow_id');
    }

    public function isFunder(User $user): bool
    {
        return $this->funder_id === $user->id;
    }

    public function isBeneficiary(User $user): bool
    {
        return $this->beneficiary_id === $user->id;
    }

    public function isParticipant(User $user): bool
    {
        return $this->isFunder($user) || $this->isBeneficiary($user);
    }

    public function counterpartFor(User $user): ?User
    {
        if ($this->isFunder($user)) {
            return $this->relationLoaded('beneficiary')
                ? $this->beneficiary
                : $this->beneficiary()->first();
        }

        if ($this->isBeneficiary($user)) {
            return $this->relationLoaded('funder')
                ? $this->funder
                : $this->funder()->first();
        }

        return null;
    }

    public function viewerRoleFor(User $user): ?string
    {
        if ($this->isFunder($user)) {
            return 'funder';
        }

        if ($this->isBeneficiary($user)) {
            return 'beneficiary';
        }

        return null;
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $inner) use ($user): void {
            $inner->where('funder_id', $user->id)
                ->orWhere('beneficiary_id', $user->id);
        });
    }
}
