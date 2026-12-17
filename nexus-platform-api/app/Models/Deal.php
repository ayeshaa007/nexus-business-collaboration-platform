<?php

namespace App\Models;

use App\Enums\DealCurrency;
use App\Enums\DealStatus;
use Database\Factories\DealFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Deal extends Model
{
    /** @use HasFactory<DealFactory> */
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'entrepreneur_id',
        'investor_id',
        'initiated_by_id',
        'title',
        'description',
        'proposed_amount_minor',
        'currency',
        'status',
        'expected_close_date',
        'accepted_at',
        'rejected_at',
        'closed_at',
        'last_activity_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DealStatus::class,
            'currency' => DealCurrency::class,
            'proposed_amount_minor' => 'integer',
            'expected_close_date' => 'date',
            'accepted_at' => 'datetime',
            'rejected_at' => 'datetime',
            'closed_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Deal $deal): void {
            $deal->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function entrepreneur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entrepreneur_id');
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'investor_id');
    }

    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(DealActivity::class);
    }

    public function escrow(): HasOne
    {
        return $this->hasOne(DealEscrow::class);
    }

    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(Document::class, 'deal_documents')
            ->withPivot('linked_by_user_id')
            ->withTimestamps();
    }

    public function isParticipant(User $user): bool
    {
        return $this->isEntrepreneur($user) || $this->isInvestor($user);
    }

    public function isEntrepreneur(User $user): bool
    {
        return $this->entrepreneur_id === $user->id;
    }

    public function isInvestor(User $user): bool
    {
        return $this->investor_id === $user->id;
    }

    public function counterpartFor(User $user): ?User
    {
        if ($this->isEntrepreneur($user)) {
            return $this->relationLoaded('investor') ? $this->investor : $this->investor()->first();
        }

        if ($this->isInvestor($user)) {
            return $this->relationLoaded('entrepreneur') ? $this->entrepreneur : $this->entrepreneur()->first();
        }

        return null;
    }

    public function viewerRoleFor(User $user): ?string
    {
        if ($this->isEntrepreneur($user)) {
            return 'entrepreneur';
        }

        if ($this->isInvestor($user)) {
            return 'investor';
        }

        return null;
    }

    public function isActive(): bool
    {
        return ! $this->status->isTerminal();
    }

    public function hasEscrow(): bool
    {
        if ($this->relationLoaded('escrow')) {
            return $this->escrow !== null;
        }

        return $this->escrow()->exists();
    }

    /**
     * Financial terms are frozen from acceptance onward, and whenever an
     * escrow already exists regardless of the deal status.
     */
    public function financialTermsLocked(): bool
    {
        return $this->status === DealStatus::Accepted
            || $this->hasEscrow();
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $inner) use ($user): void {
            $inner->where('entrepreneur_id', $user->id)
                ->orWhere('investor_id', $user->id);
        });
    }
}
