<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A computer or phone someone has signed in on with an emailed code (App\Support\KnownDevices):
 * there they are not asked for a code again. Known by a random token in a cookie, of which
 * only the hash is kept.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property string $label
 * @property string|null $ip
 * @property Carbon|null $last_used_at
 * @property Carbon $created_at
 */
#[Fillable(['user_id', 'token_hash', 'label', 'ip', 'last_used_at'])]
class KnownDevice extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }
}
