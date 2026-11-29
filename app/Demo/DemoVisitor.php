<?php

namespace App\Demo;

use App\Support\KnownDevices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notifiable;

/**
 * A demo site visitor: their account (name, email, password) and the demo that is theirs
 * (sandbox_key). Not one of the platform's users: in their demo they are the
 * Administrator, the assessor or a movement's people in turn. Kept in the main schema
 * (connection "pgsql"), whatever demo a request is using.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $sandbox_key
 * @property list<string>|null $known_devices SHA-256 of each device token confirmed with an emailed code
 */
class DemoVisitor extends Authenticatable
{
    use Notifiable;

    protected $connection = 'pgsql';

    protected $table = 'demo_visitors';

    protected $fillable = ['name', 'email', 'password', 'sandbox_key'];

    protected $hidden = ['password', 'remember_token'];

    /** No "remember me" for visitors: their demo is remembered by its own cookie. */
    protected $rememberTokenName = '';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['password' => 'hashed', 'known_devices' => 'array'];
    }

    /**
     * Whether this browser is one the visitor confirmed with an emailed code (or registered
     * or chose a new password on), as on the live site (decided 29 Nov 2026).
     */
    public function knowsDevice(Request $request): bool
    {
        $token = $request->cookie(KnownDevices::COOKIE);

        return is_string($token) && $token !== '' && in_array(hash('sha256', $token), $this->known_devices ?? [], true);
    }

    /** Remembers this browser for the visitor (at most their 20 latest devices). */
    public function rememberDevice(Request $request): void
    {
        $hash = hash('sha256', KnownDevices::token($request));
        $devices = array_values(array_diff($this->known_devices ?? [], [$hash]));
        $this->forceFill(['known_devices' => array_slice([...$devices, $hash], -20)])->save();
    }

    /** The visitor whose demo this is, if any. */
    public static function forSandbox(?string $key): ?self
    {
        return $key === null ? null : self::query()->where('sandbox_key', $key)->first();
    }

    /** @param  Builder<self>  $query */
    public function scopeEmail(Builder $query, string $email): void
    {
        $query->where('email', mb_strtolower(trim($email)));
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new DemoPasswordReset($token));
    }
}
