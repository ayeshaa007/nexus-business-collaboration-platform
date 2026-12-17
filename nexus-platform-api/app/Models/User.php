<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'role', 'avatar_url', 'bio'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, MustVerifyEmailTrait, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->public_id ??= (string) Str::ulid();
        });
    }

    public function entrepreneurProfile(): HasOne
    {
        return $this->hasOne(EntrepreneurProfile::class);
    }

    public function investorProfile(): HasOne
    {
        return $this->hasOne(InvestorProfile::class);
    }

    public function sentCollaborationRequests(): HasMany
    {
        return $this->hasMany(CollaborationRequest::class, 'sender_id');
    }

    public function receivedCollaborationRequests(): HasMany
    {
        return $this->hasMany(CollaborationRequest::class, 'recipient_id');
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class);
    }

    public function entrepreneurialDeals(): HasMany
    {
        return $this->hasMany(Deal::class, 'entrepreneur_id');
    }

    public function investmentDeals(): HasMany
    {
        return $this->hasMany(Deal::class, 'investor_id');
    }

    public function initiatedDeals(): HasMany
    {
        return $this->hasMany(Deal::class, 'initiated_by_id');
    }

    public function dealActivities(): HasMany
    {
        return $this->hasMany(DealActivity::class, 'actor_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'owner_id');
    }

    public function receivedDocumentShares(): HasMany
    {
        return $this->hasMany(DocumentShare::class, 'shared_with_user_id');
    }

    public function createdDocumentShares(): HasMany
    {
        return $this->hasMany(DocumentShare::class, 'shared_by_user_id');
    }

    public function documentActivityLogs(): HasMany
    {
        return $this->hasMany(DocumentActivityLog::class, 'actor_id');
    }

    public function organizedMeetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'organizer_id');
    }

    public function meetingInvitations(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);
    }

    public function meetings(): BelongsToMany
    {
        return $this->belongsToMany(Meeting::class, 'meeting_participants')
            ->withPivot('invitation_status', 'responded_at')
            ->withTimestamps();
    }

    public function meetingActivities(): HasMany
    {
        return $this->hasMany(MeetingActivity::class, 'actor_id');
    }

    public function wallets(): HasMany
    {
        return $this->hasMany(Wallet::class);
    }

    public function initiatedEscrows(): HasMany
    {
        return $this->hasMany(DealEscrow::class, 'initiated_by_id');
    }

    public function fundedEscrows(): HasMany
    {
        return $this->hasMany(DealEscrow::class, 'funder_id');
    }

    public function beneficiaryEscrows(): HasMany
    {
        return $this->hasMany(DealEscrow::class, 'beneficiary_id');
    }

    public function conversationParticipants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants')
            ->withPivot('last_read_at')
            ->withTimestamps();
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function hasRole(UserRole ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /**
     * Load the profile relationship that belongs to this user's role.
     */
    public function loadProfile(): static
    {
        if ($this->role === UserRole::Entrepreneur) {
            $this->loadMissing('entrepreneurProfile');
        } elseif ($this->role === UserRole::Investor) {
            $this->loadMissing('investorProfile');
        }

        return $this;
    }

    /**
     * Create an empty profile record for this user's role.
     */
    public function createRoleProfile(): void
    {
        if ($this->role === UserRole::Entrepreneur) {
            $this->entrepreneurProfile()->firstOrCreate([]);
        } elseif ($this->role === UserRole::Investor) {
            $this->investorProfile()->firstOrCreate([]);
        }
    }
}
