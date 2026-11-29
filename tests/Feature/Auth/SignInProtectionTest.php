<?php

use App\Models\AuditEvent;
use App\Models\Movement;
use App\Models\User;
use App\Notifications\AccountLockedNotice;
use App\Support\KnownDevices;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/*
 * Sign-in protection, phase 1 (decided 29 Nov 2026): an account locks for 15 minutes after
 * 5 failed sign-ins and its owner is told; signing out after 30 minutes without activity,
 * unless "Keep me signed in" (14 days) was ticked; a National General Secretary's or Board
 * Chairperson's last day of access; and every visit over HTTPS on the live site.
 */

beforeEach(function () {
    Notification::fake();
    $this->user = User::factory()->create(['email' => 'tendai.moyo@aaymca.test']);
    $this->admin = User::factory()->admin()->create();
    $this->withCookie(KnownDevices::COOKIE, knownDevice($this->user));
    $this->signIn = fn (string $password = 'password') => $this->post(route('login.store'), ['email' => 'tendai.moyo@aaymca.test', 'password' => $password]);
});

it('locks an account for 15 minutes after 5 failed sign-ins in 15 minutes, and tells its owner', function () {
    foreach (range(1, 4) as $attempt) {
        ($this->signIn)('wrong')->assertSessionHasErrors('email');
    }
    expect($this->user->refresh()->isLocked())->toBeFalse();
    Notification::assertNothingSent();

    ($this->signIn)('wrong')->assertSessionHasErrors(['email' => 'This account is locked after 5 failed sign-ins. Try again in 15 minutes, or ask a Technical Administrator to unlock it.']);
    expect($this->user->refresh()->isLocked())->toBeTrue()
        ->and(AuditEvent::query()->where('action', 'auth.account_locked')->where('subject_id', $this->user->id)->exists())->toBeTrue();
    Notification::assertSentTo($this->user, AccountLockedNotice::class, fn (AccountLockedNotice $n) => $n->attempts === 5 && $n->minutes === 15);

    // Even the right password waits; after 15 minutes it works, and the count starts again.
    ($this->signIn)()->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->travel(16)->minutes();
    ($this->signIn)()->assertRedirect('/dashboard');
    expect($this->user->refresh()->failed_sign_ins)->toBe(0)->and($this->user->locked_until)->toBeNull();
});

it('counts only failures close together: a slow mistake now and then never locks', function () {
    foreach (range(1, 4) as $attempt) {
        ($this->signIn)('wrong');
    }
    $this->travel(16)->minutes();
    ($this->signIn)('wrong');

    expect($this->user->refresh()->isLocked())->toBeFalse()->and($this->user->failed_sign_ins)->toBe(1);
});

it('lets a Technical Administrator unlock an account sooner', function () {
    foreach (range(1, 5) as $attempt) {
        ($this->signIn)('wrong');
    }

    $this->actingAs($this->admin)->get(route('admin.users.edit', $this->user))->assertOk()
        ->assertSee('Locked after 5 failed sign-ins')->assertSee('Unlock');
    $this->actingAs($this->admin)->get(route('admin.users.index'))->assertSee('Locked');
    $this->actingAs($this->admin)->post(route('admin.users.unlock', $this->user))->assertSessionHasNoErrors();

    expect($this->user->refresh()->isLocked())->toBeFalse()
        ->and(AuditEvent::query()->where('action', 'user.unlocked')->exists())->toBeTrue();
    Auth::logout();
    ($this->signIn)()->assertRedirect('/dashboard');
});

it('keeps someone signed in for 14 days only when they tick the box themselves', function () {
    $this->get(route('login'))->assertOk()
        ->assertSee('Keep me signed in on this device for 14 days')
        ->assertDontSee('name="remember" value="1" checked', false);

    // Not ticked: the page signs them out after 30 minutes without activity.
    ($this->signIn)();
    $this->get(route('dashboard'))->assertSee('x-data="idleSignOut(', false)->assertSee('Are you still there?');
    Auth::logout();

    // Ticked: kept signed in for 14 days, with no sign-out after inactivity on this computer.
    $response = $this->post(route('login.store'), ['email' => 'tendai.moyo@aaymca.test', 'password' => 'password', 'remember' => '1']);
    $cookie = collect($response->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));
    expect($cookie)->not->toBeNull()
        ->and(abs($cookie->getExpiresTime() - now()->addDays(14)->getTimestamp()))->toBeLessThan(120);
    $this->get(route('dashboard'))->assertDontSee('x-data="idleSignOut(', false);
});

it('keeps the session alive while active, and signs out after inactivity', function () {
    $this->actingAs($this->user)->get(route('session.keep-alive'))->assertNoContent();
    $this->actingAs($this->user)->post(route('session.idle-sign-out'))->assertNoContent();
    $this->assertGuest();

    // Back to the plain sign-in page, with no message about it (decided 29 Nov 2026).
    $this->get(route('login'))->assertOk()->assertDontSee('You were signed out');
    // The server keeps a session 5 minutes longer than the page's timer, so the timer acts first.
    expect(config('session.lifetime'))->toBe(35)->and(config('session.encrypt'))->toBeTrue();
});

it('ends a National General Secretary’s access after their last day, without anyone acting', function () {
    $movement = Movement::factory()->create();
    $ngs = User::factory()->generalSecretary($movement)->create(['email' => 'ngs@ymca.test']);

    // Set by a Technical Administrator: only for a movement's own users, never in the past.
    $this->actingAs($this->admin)->put(route('admin.users.access-end', $ngs), ['access_ends_on' => now('Africa/Nairobi')->subDay()->toDateString()])
        ->assertSessionHasErrors(['action' => 'Choose today or a later day. To end their access now, deactivate the account.']);
    $this->actingAs($this->admin)->put(route('admin.users.access-end', $this->user), ['access_ends_on' => now('Africa/Nairobi')->addMonth()->toDateString()])
        ->assertSessionHasErrors('action');
    $lastDay = now('Africa/Nairobi')->addDays(10);
    $this->actingAs($this->admin)->put(route('admin.users.access-end', $ngs), ['access_ends_on' => $lastDay->toDateString()])->assertSessionHasNoErrors();
    expect($ngs->refresh()->access_ends_on->toDateString())->toBe($lastDay->toDateString());
    $this->actingAs($this->admin)->get(route('admin.users.edit', $ngs))->assertSee('Last day of access')->assertSeeText('Their access ends after '.$lastDay->format('j M Y'));
    $this->actingAs($this->admin)->get(route('admin.users.edit', $this->user))->assertDontSee('Last day of access');

    // On their last day they still work; the day after, they are signed out at their next click.
    $this->travelTo($lastDay->copy()->setTime(18, 0));
    $this->actingAs($ngs)->get(route('dashboard'))->assertOk();
    $this->travelTo($lastDay->copy()->addDay()->setTime(8, 0));
    $this->actingAs($ngs)->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();

    // And the night's run deactivates them for good, signed out everywhere.
    DB::table('sessions')->insert(['id' => 'ngs-session', 'user_id' => $ngs->id, 'payload' => '', 'last_activity' => time()]);
    $this->artisan('oha:end-access')->expectsOutput('Access ended for 1 person.')->assertSuccessful();
    expect($ngs->refresh()->active)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $ngs->id)->exists())->toBeFalse()
        ->and(AuditEvent::query()->where('action', 'user.access_ended')->where('subject_id', $ngs->id)->exists())->toBeTrue();
    $this->post(route('login.store'), ['email' => 'ngs@ymca.test', 'password' => 'password'])->assertSessionHasErrors('email');

    // Brought back by an Administrator: the passed last day no longer applies.
    $this->actingAs($this->admin)->post(route('admin.users.reactivate', $ngs))->assertSessionHasNoErrors();
    expect($ngs->refresh()->active)->toBeTrue()->and($ngs->access_ends_on)->toBeNull();
});

it('sets a last day of access when inviting a Board Chairperson, never for AAYMCA staff', function () {
    $movement = Movement::factory()->create();
    $lastDay = now('Africa/Nairobi')->addMonths(3)->toDateString();

    $this->actingAs($this->admin)->post(route('admin.users.store'), [
        'name' => 'Ama Owusu', 'email' => 'ama@ymca.test', 'role' => 'board', 'board_movement_id' => $movement->id, 'access_ends_on' => $lastDay,
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.users.store'), [
        'name' => 'Kofi Staff', 'email' => 'kofi@aaymca.test', 'role' => 'staff', 'access_ends_on' => $lastDay,
    ])->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'ama@ymca.test')->first()->access_ends_on->toDateString())->toBe($lastDay)
        ->and(User::query()->where('email', 'kofi@aaymca.test')->first()->access_ends_on)->toBeNull();
});

it('signs out a deactivated account at its next click, even one kept signed in', function () {
    $this->actingAs($this->user)->get(route('dashboard'))->assertOk();
    $this->user->update(['active' => false]);

    $this->actingAs($this->user)->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('sends every visit over HTTPS on the live site, and tells browsers to keep to it', function () {
    config(['app.url' => 'https://oha.africaymca.org']);
    $this->app['env'] = 'production';

    $this->get('http://oha.africaymca.org/login?x=1')->assertRedirect('https://oha.africaymca.org/login?x=1')->assertStatus(301);
    $this->get('https://oha.africaymca.org/login')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    // Behind a proxy that already speaks HTTPS: no loop.
    $this->get('http://oha.africaymca.org/login', ['X-Forwarded-Proto' => 'https'])->assertOk();

    // On a developer's computer: plain HTTP as before.
    $this->app['env'] = 'local';
    $this->get('http://127.0.0.1:8000/login')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
});
