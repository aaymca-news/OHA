<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'title', 'movement_id', 'active', 'avatar_disk', 'avatar_path', 'access_ends_on'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Match the column defaults, so a user created in code knows them before it is re-read.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'staff',
        'active' => true,
    ];

    /**
     * Movements this staff member is assigned to assess.
     *
     * @return BelongsToMany<Movement, $this>
     */
    public function assignedMovements(): BelongsToMany
    {
        return $this->belongsToMany(Movement::class);
    }

    /**
     * The movement whose Board Chairperson or National General Secretary this is. NULL
     * for Secretariat users.
     *
     * @return BelongsTo<Movement, $this>
     */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(Movement::class);
    }

    /**
     * Who may do an assessor's work on a movement (decided 12 Nov 2026): the AAYMCA staff
     * assigned to it, and every Administrator and the Super Administrator, assigned or not.
     * Only the Administrators assign staff; staff never assign themselves.
     */
    public function canAssess(Movement $movement): bool
    {
        return $this->active && ($this->isAdmin() || $this->isAssignedTo($movement));
    }

    /** Whether this AAYMCA user was given this movement to assess (by an Administrator). */
    public function isAssignedTo(Movement $movement): bool
    {
        return $this->active
            && $this->isAssessor()
            && $this->assignedMovements()->whereKey($movement->id)->exists();
    }

    public function isSecretariat(): bool
    {
        return ! $this->role->isMovementRole();
    }

    /** Staff and both kinds of Administrator assess. */
    public function isAssessor(): bool
    {
        return $this->isSecretariat();
    }

    /**
     * An Administrator or a Super Administrator: they approve the form, report and
     * ODP, see all work in progress, assign assessors and manage users.
     */
    public function isAdmin(): bool
    {
        return $this->role->isAdministrator();
    }

    /** The only role that gives or takes away an Administrator role. */
    public function isSuperAdmin(): bool
    {
        return $this->role === Role::SuperAdmin;
    }

    /** Those who see every assessment while it is still in progress, and its audit trail. */
    public function oversees(): bool
    {
        return $this->active && $this->isAdmin();
    }

    /**
     * The movements whose work this person follows: null for the Administrators (every
     * movement), otherwise the ones they are assigned to assess.
     *
     * @return list<int>|null
     */
    public function visibleMovementIds(): ?array
    {
        return $this->oversees() ? null : $this->assignedMovements()->pluck('movements.id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    /**
     * The active Administrators and Super Administrators: who approve, and who are told.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAdministrators(Builder $query): void
    {
        $query->whereIn('role', [Role::Admin, Role::SuperAdmin])->where('active', true);
    }

    /** Only the Administrators assign staff to assess a movement. */
    public function canAssignAssessors(): bool
    {
        return $this->active && $this->isAdmin();
    }

    /** The Board Chairperson of this movement, who signs its ODP. */
    public function isChairOf(Movement $movement): bool
    {
        return $this->role === Role::Board && $this->movement_id === $movement->id;
    }

    /** The National General Secretary of this movement, who supplies its evidence. */
    public function isGeneralSecretaryOf(Movement $movement): bool
    {
        return $this->role === Role::Ngs && $this->movement_id === $movement->id;
    }

    /** One of this movement's own users (its Board Chairperson or National General Secretary). */
    public function isOfMovement(Movement $movement): bool
    {
        return $this->role->isMovementRole() && $this->movement_id === $movement->id;
    }

    /** Deleted (DeleteUser): gone from Users & Roles; the row stays for the audit trail. */
    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }

    /** An invited user who has not yet set a password. */
    public function isInvitationPending(): bool
    {
        return $this->email_verified_at === null;
    }

    /** Sign-in refused for now, after too many failed sign-ins (App\Support\AccountLock). */
    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /**
     * When a National General Secretary's or Board Chairperson's yearly access review falls
     * due (decided 29 Nov 2026): a year after AAYMCA last confirmed them, or after they joined
     * (accepted their invitation). Null for AAYMCA staff.
     */
    public function accessReviewDueOn(): ?CarbonInterface
    {
        if (! $this->role->isMovementRole()) {
            return null;
        }
        $from = $this->access_reviewed_at ?? $this->email_verified_at ?? $this->created_at;

        return $from?->copy()->setTimezone((string) config('oha.timezone'))->startOfDay()->addYear();
    }

    /** Sign-in paused: the yearly access review was not answered in time. */
    public function isSuspended(): bool
    {
        return $this->access_suspended_at !== null;
    }

    /**
     * A National General Secretary or Board Chairperson whose last day of access has passed
     * (decided 29 Nov 2026). The day ends at midnight in Nairobi, where AAYMCA is.
     */
    public function accessHasEnded(): bool
    {
        return $this->access_ends_on !== null
            && $this->access_ends_on->toDateString() < now(config('oha.timezone'))->toDateString();
    }

    /** Their profile photo, if they added one; the file name changes with the photo, so browsers never show an old one. */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path !== null
            ? route('avatars.show', ['user' => $this->id, 'v' => substr(basename($this->avatar_path), 0, 12)])
            : null;
    }

    /** Up to two initials, shown when there is no photo. */
    public function initials(): string
    {
        return collect(preg_split('/\s+/u', trim($this->name)) ?: [])->filter()
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))->take(2)->implode('');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'active' => 'boolean',
            'deleted_at' => 'datetime',
            'failed_sign_ins' => 'integer',
            'failed_sign_ins_since' => 'datetime',
            'locked_until' => 'datetime',
            'access_ends_on' => 'date',
            'access_reviewed_at' => 'datetime',
            'access_suspended_at' => 'datetime',
        ];
    }
}
