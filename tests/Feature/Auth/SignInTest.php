<?php

use App\Models\AuditEvent;
use App\Models\User;
use App\Support\KnownDevices;

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'tendai.moyo@aaymca.test']);
    // A computer Tendai has signed in on before: the password is enough (SignInCodesTest has the rest).
    $this->withCookie(KnownDevices::COOKIE, knownDevice($this->user));
});

it('signs a user in and sends them to the dashboard', function () {
    $this->post(route('login.store'), ['email' => 'tendai.moyo@aaymca.test', 'password' => 'password'])
        ->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($this->user);
    expect(AuditEvent::query()->where('action', 'auth.signed_in')->where('subject_id', $this->user->id)->exists())->toBeTrue();
});

it('accepts the email in any letter case', function () {
    $this->post(route('login.store'), ['email' => 'Tendai.Moyo@AAYMCA.test', 'password' => 'password']);

    $this->assertAuthenticatedAs($this->user);
});

it('refuses a wrong password and records the attempt', function () {
    $this->post(route('login.store'), ['email' => 'tendai.moyo@aaymca.test', 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(AuditEvent::query()->where('action', 'auth.sign_in_failed')->where('subject_id', $this->user->id)->exists())->toBeTrue();
});

it('refuses a deactivated account, even with the right password', function () {
    $this->user->update(['active' => false]);

    $this->post(route('login.store'), ['email' => 'tendai.moyo@aaymca.test', 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('locks sign-in after five failed attempts', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), ['email' => 'tendai.moyo@aaymca.test', 'password' => 'wrong']);
    }

    // Locked for 15 minutes (decided 29 Nov 2026): even the right password is refused, and the page says why.
    $this->post(route('login.store'), ['email' => 'tendai.moyo@aaymca.test', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'This account is locked after 5 failed sign-ins. Try again in 15 minutes, or ask a Technical Administrator to unlock it.']);

    $this->assertGuest();
});

it('records signing out', function () {
    $this->actingAs($this->user)->post(route('logout'))->assertRedirect('/');

    $this->assertGuest();
    expect(AuditEvent::query()->where('action', 'auth.signed_out')->exists())->toBeTrue();
});

it('has no public sign-up', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['name' => 'X', 'email' => 'x@example.org', 'password' => 'Password12345'])->assertNotFound();
});

it('asks for no authenticator app: the second step is a code by email, on a new computer only', function () {
    $admin = User::factory()->superAdmin()->create(['email' => 'achieng@aaymca.test']);

    // A computer Achieng has not used before: a code by email first (29 Nov 2026).
    $this->withCookie(KnownDevices::COOKIE, 'a-browser-nobody-signed-in-on');
    $this->post(route('login.store'), ['email' => 'achieng@aaymca.test', 'password' => 'password'])
        ->assertRedirect(route('sign-in.code'));
    $this->assertGuest();

    $this->post('/user/two-factor-authentication')->assertNotFound();
    $this->get('/two-factor-challenge')->assertNotFound();
    $this->actingAs($admin)->get(route('security.show'))->assertOk()->assertDontSee('Two-step verification');
});
