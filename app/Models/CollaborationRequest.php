<?php

namespace App\Models;

use App\Enums\CollaborationRequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CollaborationRequest extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'sender_id',
        'recipient_id',
        'message',
        'status',
        'active_pending_key',
        'responded_at',
        'cancelled_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CollaborationRequestStatus::class,
            'responded_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CollaborationRequest $request): void {
            $request->public_id ??= (string) Str::ulid();
        });
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', CollaborationRequestStatus::Pending);
    }

    public function scopeIncomingFor(Builder $query, User $user): Builder
    {
        return $query->where('recipient_id', $user->id);
    }

    public function scopeOutgoingFor(Builder $query, User $user): Builder
    {
        return $query->where('sender_id', $user->id);
    }

    public function scopeBetweenUsers(Builder $query, User $first, User $second): Builder
    {
        return $query->where(function (Builder $inner) use ($first, $second): void {
            $inner->where(function (Builder $pair) use ($first, $second): void {
                $pair->where('sender_id', $first->id)->where('recipient_id', $second->id);
            })->orWhere(function (Builder $pair) use ($first, $second): void {
                $pair->where('sender_id', $second->id)->where('recipient_id', $first->id);
            });
        });
    }

    public static function pendingKeyFor(int $firstUserId, int $secondUserId): string
    {
        $ids = [$firstUserId, $secondUserId];
        sort($ids);

        return $ids[0].':'.$ids[1];
    }
}
