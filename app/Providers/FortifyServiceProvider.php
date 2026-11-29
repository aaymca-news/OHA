<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\SignInOrAskForCode;
use App\Actions\Fortify\UpdateUserPassword;
use App\Demo\Sandboxes;
use App\Enums\Role;
use App\Http\Responses\LogoutResponse;
use App\Models\User;
use App\Support\AccessReview;
use App\Support\AccountLock;
use App\Support\Audit;
use App\Support\DateFormats;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Signing out: the front page, or in a demo, back to "Choose who to be".
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        // A deactivated account cannot sign in, even with the right password; nor a locked one.
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()->where('email', Str::lower((string) $request->input('email')))->first();
            // On the demo site, only its Super Administrator signs in with a password, and only
            // in the showcase (visitors choose who to be, one click each, in their own demo).
            if (config('oha.demo') && ($user?->role !== Role::SuperAdmin || (Sandboxes::enabled() && ! Sandboxes::showcase()))) {
                return null;
            }

            if ($user === null || ! $user->active) {
                return null;
            }

            // Locked after repeated failed sign-ins (29 Nov 2026): even the right password waits.
            if ($user->isLocked()) {
                throw ValidationException::withMessages([Fortify::username() => AccountLock::message($user)]);
            }

            if (! Hash::check((string) $request->input('password'), $user->password)) {
                if (AccountLock::recordFailure($user)) {
                    Audit::record(null, 'auth.sign_in_failed', $user);
                    throw ValidationException::withMessages([Fortify::username() => AccountLock::message($user)]);
                }

                return null;
            }

            // A National General Secretary's or Board Chairperson's last day of access has passed.
            if ($user->accessHasEnded()) {
                throw ValidationException::withMessages([Fortify::username() => 'Your access to the platform ended on '.$user->access_ends_on?->format(DateFormats::DAY).'. If this is a mistake, ask a Technical Administrator at AAYMCA.']);
            }

            // Paused: the yearly access review was not answered in time (29 Nov 2026).
            if ($user->isSuspended()) {
                throw ValidationException::withMessages([Fortify::username() => AccessReview::SUSPENDED_MESSAGE]);
            }

            AccountLock::clear($user);

            return $user;
        });

        // Signing in: on a computer or phone not used before, an emailed code first (29 Nov 2026).
        Fortify::authenticateThrough(fn (Request $request) => array_filter([
            config('fortify.limiters.login') ? null : EnsureLoginIsNotThrottled::class,
            config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
            SignInOrAskForCode::class,
            PrepareAuthenticatedSession::class,
        ]));

        // A forgotten password is reset with an emailed code, not a link (PasswordCodeController).
        Fortify::loginView(fn () => view('auth.login'));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));

        // Each account locks by itself after 5 failures (AccountLock). This only slows one
        // address trying many accounts: 20 sign-ins a minute is more than any office needs.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by('ip|'.$request->ip()));
    }
}
