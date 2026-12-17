<?php

namespace App\Models;

use App\Enums\EscrowActivityAction;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

class EscrowActivity extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'deal_escrow_id',
        'actor_id',
        'action',
        'old_values',
        'new_values',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => EscrowActivityAction::class,
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (EscrowActivity $activity): void {
            $activity->public_id ??= (string) Str::ulid();
        });

        static::updating(function (): void {
            throw new LogicException('Escrow activities are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Escrow activities cannot be deleted.');
        });
    }

    public function escrow(): BelongsTo
    {
        return $this->belongsTo(DealEscrow::class, 'deal_escrow_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
