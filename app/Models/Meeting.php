<?php

namespace App\Models;

use App\Enums\MeetingStatus;
use App\Enums\MeetingType;
use Database\Factories\MeetingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Meeting extends Model
{
    /** @use HasFactory<MeetingFactory> */
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'organizer_id',
        'deal_id',
        'title',
        'description',
        'agenda',
        'starts_at',
        'ends_at',
        'timezone',
        'status',
        'meeting_type',
        'location',
        'cancelled_at',
        'cancellation_reason',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MeetingStatus::class,
            'meeting_type' => MeetingType::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Meeting $meeting): void {
            $meeting->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);
    }

    /**
     * Convenience alias used for scoped route binding of invited users.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'meeting_participants')
            ->withPivot('invitation_status', 'responded_at')
            ->withTimestamps();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(MeetingActivity::class);
    }

    public function room(): HasOne
    {
        return $this->hasOne(MeetingRoom::class);
    }

    public function isOrganizer(User $user): bool
    {
        return $this->organizer_id === $user->id;
    }

    public function participantFor(User $user): ?MeetingParticipant
    {
        if ($this->relationLoaded('participants')) {
            return $this->participants->firstWhere('user_id', $user->id);
        }

        return $this->participants()->where('user_id', $user->id)->first();
    }

    public function isInvited(User $user): bool
    {
        return $this->participantFor($user) !== null;
    }

    public function isParticipant(User $user): bool
    {
        return $this->isOrganizer($user) || $this->isInvited($user);
    }

    public function isScheduled(): bool
    {
        return $this->status === MeetingStatus::Scheduled;
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $inner) use ($user): void {
            $inner->where('organizer_id', $user->id)
                ->orWhereHas('participants', function (Builder $participant) use ($user): void {
                    $participant->where('user_id', $user->id);
                });
        });
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('starts_at', '>=', now());
    }
}
