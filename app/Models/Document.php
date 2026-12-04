<?php

namespace App\Models;

use App\Enums\DocumentCategory;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'owner_id',
        'original_name',
        'stored_path',
        'mime_type',
        'extension',
        'size',
        'category',
        'description',
        'disk',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => DocumentCategory::class,
            'size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Document $document): void {
            $document->public_id ??= (string) Str::ulid();
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(DocumentShare::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(DocumentActivityLog::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner_id === $user->id;
    }

    /**
     * Resolve the viewer's active (non-revoked, non-expired) share.
     */
    public function activeShareFor(User $user): ?DocumentShare
    {
        if ($this->relationLoaded('shares')) {
            return $this->shares->first(
                fn (DocumentShare $share): bool => $share->shared_with_user_id === $user->id
                    && $share->isActive(),
            );
        }

        return $this->shares()
            ->where('shared_with_user_id', $user->id)
            ->active()
            ->first();
    }

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('owner_id', $user->id);
    }

    public function scopeSharedWith(Builder $query, User $user): Builder
    {
        return $query->whereHas('shares', function (Builder $share) use ($user): void {
            $share->where('shared_with_user_id', $user->id)->active();
        });
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $inner) use ($user): void {
            $inner->where('owner_id', $user->id)
                ->orWhereHas('shares', function (Builder $share) use ($user): void {
                    $share->where('shared_with_user_id', $user->id)->active();
                });
        });
    }
}
