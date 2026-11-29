<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A 6-digit code emailed to someone (App\Support\SignInCodes): to sign in on a computer or
 * phone they have not used before, or to choose a new password. Kept encrypted, usable
 * once, for 10 minutes and 5 tries. Gone a week after it ended.
 *
 * @property int $id
 * @property int $user_id
 * @property string $purpose
 * @property string $code
 * @property int $attempts
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property string $mail_status
 * @property string|null $mail_error
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
#[Fillable(['user_id', 'purpose', 'code', 'attempts', 'expires_at', 'used_at', 'mail_status', 'mail_error', 'ip', 'user_agent'])]
#[Hidden(['code'])]
class SignInCode extends Model
{
    use Prunable;

    public const DEVICE = 'device';

    public const PASSWORD = 'password';

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Still usable: not used, not expired, tries left. */
    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture() && $this->attempts < (int) config('oha.sign_in.code_attempts');
    }

    /** What it is for, as an Administrator reads it. */
    public function purposeLabel(): string
    {
        return $this->purpose === self::PASSWORD ? 'Forgotten password' : 'Sign-in on a new device';
    }

    /**
     * Still usable.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('used_at')->where('expires_at', '>', now())->where('attempts', '<', (int) config('oha.sign_in.code_attempts'));
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now()->subWeek());
    }

    protected function casts(): array
    {
        return [
            'code' => 'encrypted',
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
