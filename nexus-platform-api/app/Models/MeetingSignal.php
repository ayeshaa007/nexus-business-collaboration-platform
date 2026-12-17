<?php

namespace App\Models;

use App\Enums\MeetingSignalType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingSignal extends Model
{
    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'meeting_room_id',
        'room_sequence',
        'sender_id',
        'target_user_id',
        'type',
        'payload',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'room_sequence' => 'integer',
            'type' => MeetingSignalType::class,
            'payload' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function meetingRoom(): BelongsTo
    {
        return $this->belongsTo(MeetingRoom::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
