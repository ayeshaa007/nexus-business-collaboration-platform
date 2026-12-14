<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MeetingRoomSession extends Model
{
    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'meeting_room_id',
        'user_id',
        'token_hash',
        'joined_at',
        'last_seen_at',
        'expires_at',
        'left_at',
        'ended_reason',
        'ip_address',
        'user_agent',
    ];

    /**
     * @var array<int, string>
     */
    protected $hidden = [
        'token_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'expires_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (MeetingRoomSession $session): void {
            $session->public_id ??= (string) Str::ulid();
        });
    }

    public function meetingRoom(): BelongsTo
    {
        return $this->belongsTo(MeetingRoom::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isActive(): bool
    {
        return $this->left_at === null && ! $this->isExpired();
    }
}
