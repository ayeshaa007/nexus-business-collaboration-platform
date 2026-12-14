<?php

namespace App\Models;

use App\Enums\MeetingRoomStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class MeetingRoom extends Model
{
    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'meeting_id',
        'status',
        'started_at',
        'ended_at',
        'started_by_id',
        'ended_by_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MeetingRoomStatus::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (MeetingRoom $room): void {
            $room->public_id ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(MeetingRoomSession::class);
    }

    public function signals(): HasMany
    {
        return $this->hasMany(MeetingSignal::class);
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_id');
    }

    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by_id');
    }

    public function isActive(): bool
    {
        return $this->status === MeetingRoomStatus::Active;
    }
}
