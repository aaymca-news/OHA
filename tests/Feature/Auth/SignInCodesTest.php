<?php

use App\Models\AuditEvent;
use App\Models\KnownDevice;
use App\Models\Movement;
use App\Models\SignInCode;
use App\Models\User;
use App\Notifications\NewDeviceSignInNotice;
use App\Notifications\SignInCodeNotice;
use App\Notifications\SignInCodeViewedNotice;
use App\Support\KnownDevices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/*
 * Email codes, phase 2 (decided 29 Nov 2026): a code to the person's own email the first time
 * they sign in on a computer or phone, and to choose a new password; "Sign out your other
 * devices?" after any password change; an email when a new device signs in; and the
 * "Sign-in codes" Technical Administrators use to help someone whose code did not arrive.
 */

beforeEach(function () {
    Notification::fake();
    $movement = Movement::factory()->create(['name' => 'Zambia YMCA']);
    $this->ngs = User::factory()->generalSecretary($movement)->create(['name' => 'Mwila Banda', 'email' => 'mwila@zambiaymca.org']);
    $this->admin = User::factory()->admin()->create(['name' => 'Gloria Anyika']);
    $this->signIn = fn (array $extra = []) => $this->post(route('login.store'), ['email' => 'mwila@zambiaymca.org', 'password' => 'password'] + $extra);
    $this->codeFor = fn (string $purpose = SignInCode::DEVICE) => SignInCode::query()->where('user_id', $this->ngs->id)->where('purpose', $purpose)->latest('id')->firstOrFail();
});

it('asks for an emailed code the first time on a computer, then never again there', function () {
    ($this->signIn)()->assertRedirect(route('sign-in.code'));
    $this->assertGuest();
    $code = ($this->codeFor)();
    Notification::assertSentTo($this->ngs, SignInCodeNotice::class, fn (SignInCodeNotice $n) => $n->digits === $code->code && $n->purpose === SignInCode::DEVICE);
    // Kept encrypted, never as the digits themselves.
    expect(DB::table('sign_in_codes')->where('id', $code->id)->value('code'))->not->toContain($code->code);

    $this->get(route('sign-in.code'))->assertOk()->assertSee('m•••@zambiaymca.org')->assertSee('Code from the email');
    $this->post(route('sign-in.code.verify'), ['code' => $code->code === '000000' ? '111111' : '000000'])
        ->assertSessionHasErrors(['code' => 'That code is not right. 4 tries left.']);
    $this->assertGuest();

    $response = $this->post(route('sign-in.code.verify'), ['code' => substr($code->code, 0, 3).' '.substr($code->code, 3)]);
    $response->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($this->ngs);
    expect(KnownDevice::query()->where('user_id', $this->ngs->id)->count())->toBe(1)
        ->and($code->refresh()->used_at)->not->toBeNull();
    Notification::assertSentTo($this->ngs, NewDeviceSignInNotice::class);

    // Next time on this computer: the password is enough.
    $token = $response->getCookie(KnownDevices::COOKIE)->getValue();
    auth()->logout();
    $this->withCookie(KnownDevices::COOKIE, $token);
    ($this->signIn)()->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($this->ngs);
    expect(SignInCode::query()->where('user_id', $this->ngs->id)->count())->toBe(1);
});

it('lets a code work once, for 10 minutes and 5 tries, and a new one only after a minute', function () {
    ($this->signIn)();
    $first = ($this->codeFor)();

    // A new code too soon is refused; after a minute it replaces the first.
    $this->post(route('sign-in.code.resend'))->assertSessionHasErrors('code');
    $this->travel(61)->seconds();
    $this->post(route('sign-in.code.resend'))->assertSessionHasNoErrors();
    $second = ($this->codeFor)();
    expect($second->id)->not->toBe($first->id)->and($first->refresh()->isUsable())->toBeFalse();
    $this->post(route('sign-in.code.verify'), ['code' => $first->code === $second->code ? '999999' : $first->code])->assertSessionHasErrors('code');

    // Five wrong tries, and it is spent.
    foreach (range(1, 4) as $try) {
        $this->post(route('sign-in.code.verify'), ['code' => $second->code === '123456' ? '654321' : '123456']);
    }
    $this->post(route('sign-in.code.verify'), ['code' => $second->code])
        ->assertSessionHasErrors(['code' => 'This code no longer works: it was used, it expired, or it was typed wrong too many times. Send a new code.']);

    // And after 10 minutes, a fresh one is no good either.
    $this->travel(61)->seconds();
    $this->post(route('sign-in.code.resend'));
    $third = ($this->codeFor)();
    $this->travel(11)->minutes();
    $this->post(route('sign-in.code.verify'), ['code' => $third->code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('says so when the email could not be sent, and shows it to the Technical Administrators', function () {
    Notification::shouldReceive('sendNow')->andThrow(new RuntimeException('Connection refused by the mail server'));

    ($this->signIn)()->assertRedirect(route('sign-in.code'));
    $code = ($this->codeFor)();
    expect($code->mail_status)->toBe('failed')->and($code->mail_error)->toContain('Connection refused');
    $this->get(route('sign-in.code'))->assertSee('We could not send the email just now');

    $this->actingAs($this->admin)->get(route('admin.users.index', ['show' => 'codes']))->assertOk()
        ->assertSee('Mwila Banda')->assertSee('Sign-in on a new device')->assertSee('Email failed')->assertSee('Connection refused');
});

it('resets a forgotten password with an emailed code, then offers to sign out the other devices', function () {
    $other = 'another-browser-session';
    DB::table('sessions')->insert(['id' => $other, 'user_id' => $this->ngs->id, 'payload' => '', 'last_activity' => time()]);
    KnownDevice::query()->create(['user_id' => $this->ngs->id, 'token_hash' => hash('sha256', 'their-phone'), 'label' => 'Safari on an iPhone']);

    $this->get(route('password.request'))->assertOk()->assertSee('Email me a code');
    // Whether an account exists is never said.
    $this->post(route('password.email'), ['email' => 'nobody@example.org'])->assertRedirect(route('password.reset'))
        ->assertSessionHas('status', 'If there is an account for nobody@example.org, a 6-digit code has been sent to it. It works for 10 minutes.');
    Notification::assertNothingSent();

    $this->post(route('password.email'), ['email' => 'Mwila@ZambiaYMCA.org'])->assertRedirect(route('password.reset'));
    $code = ($this->codeFor)(SignInCode::PASSWORD);
    Notification::assertSentTo($this->ngs, SignInCodeNotice::class, fn (SignInCodeNotice $n) => $n->purpose === SignInCode::PASSWORD);
    $this->get(route('password.reset'))->assertOk()->assertSee('mwila@zambiaymca.org')->assertSee('New password');

    // A refused password does not use the code up; a wrong code changes nothing.
    $this->post(route('password.update'), ['code' => $code->code, 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
    $this->post(route('password.update'), ['code' => $code->code === '000000' ? '111111' : '000000', 'password' => 'Lusaka-Road-2027', 'password_confirmation' => 'Lusaka-Road-2027'])
        ->assertSessionHasErrors('code');
    expect(Hash::check('password', $this->ngs->refresh()->password))->toBeTrue();

    $this->post(route('password.update'), ['code' => $code->code, 'password' => 'Lusaka-Road-2027', 'password_confirmation' => 'Lusaka-Road-2027'])
        ->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($this->ngs);
    expect(Hash::check('Lusaka-Road-2027', $this->ngs->refresh()->password))->toBeTrue()
        ->and(AuditEvent::query()->where('action', 'auth.password_reset')->where('subject_id', $this->ngs->id)->exists())->toBeTrue();

    // "Sign out your other devices?" Yes: the other sessions end, and every other device needs a code again.
    $this->get(route('dashboard'))->assertSee('Sign out your other devices?')->assertSee('Yes, sign them out');
    $this->post(route('security.after-password-change'))->assertSessionHasNoErrors();
    expect(DB::table('sessions')->where('id', $other)->exists())->toBeFalse()
        ->and(KnownDevice::query()->where('user_id', $this->ngs->id)->where('label', 'Safari on an iPhone')->exists())->toBeFalse();
    // Asked once only.
    $this->post(route('security.after-password-change'))->assertSessionHasErrors('action');
});

it('offers to sign out the other devices after a change of password on Security too', function () {
    $this->actingAs($this->ngs)->put(route('user-password.update'), [
        'current_password' => 'password', 'password' => 'Lusaka-Road-2027', 'password_confirmation' => 'Lusaka-Road-2027',
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->ngs)->get(route('security.show'))->assertSee('Sign out your other devices?');
    $this->actingAs($this->ngs)->get(route('security.show'))->assertDontSee('Sign out your other devices?');
});

it('lets a Technical Administrator show someone’s code, behind their own password, recorded and told', function () {
    ($this->signIn)();
    $code = ($this->codeFor)();
    auth()->logout();

    $this->actingAs($this->admin)->get(route('admin.users.index', ['show' => 'codes']))->assertOk()
        ->assertSee('Sign-in codes')->assertSee('Mwila Banda')->assertSee('Email sent')->assertSee('Show code')
        ->assertDontSee(substr($code->code, 0, 3).' '.substr($code->code, 3));
    $this->actingAs($this->admin)->get(route('admin.users.edit', $this->ngs))->assertSee('Sign-in code')->assertSee('Show code');

    // Their own password first.
    $this->actingAs($this->admin)->get(route('admin.users.codes.show', ['signInCode' => $code, 'from' => 'list']))
        ->assertRedirect(route('password.confirm'));

    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.users.codes.show', ['signInCode' => $code, 'from' => 'user']))->assertRedirect(route('admin.users.edit', $this->ngs));
    $this->actingAs($this->admin)->get(route('admin.users.edit', $this->ngs))->assertSee(substr($code->code, 0, 3).' '.substr($code->code, 3));

    expect(AuditEvent::query()->where('action', 'auth.code_viewed')->where('actor_id', $this->admin->id)->where('subject_id', $this->ngs->id)->exists())->toBeTrue();
    Notification::assertSentTo($this->ngs, SignInCodeViewedNotice::class, fn (SignInCodeViewedNotice $n) => $n->viewedBy === 'Gloria Anyika');

    // A used code shows no more.
    $code->forceFill(['used_at' => now()])->save();
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.users.codes.show', ['signInCode' => $code, 'from' => 'list']))->assertSessionHasErrors('action');
    $this->actingAs($this->admin)->get(route('admin.users.index', ['show' => 'codes']))->assertSee('No code is waiting right now');
});

it('keeps a Super Administrator’s codes from the Technical Administrators', function () {
    $super = User::factory()->superAdmin()->create(['email' => 'achieng@aaymca.test']);
    $this->post(route('login.store'), ['email' => 'achieng@aaymca.test', 'password' => 'password'])->assertRedirect(route('sign-in.code'));
    $code = SignInCode::query()->where('user_id', $super->id)->firstOrFail();

    $this->actingAs($this->admin)->get(route('admin.users.index', ['show' => 'codes']))->assertDontSee('Show code');
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.users.codes.show', ['signInCode' => $code]))->assertForbidden();
});

it('shows a code on the server when email fails, recorded and told, as the way in of last resort', function () {
    $this->artisan('oha:sign-in-code nobody@example.org')->expectsOutput('No account has the email nobody@example.org.')->assertFailed();
    $this->artisan('oha:sign-in-code mwila@zambiaymca.org')->expectsOutputToContain('No code is waiting for Mwila Banda')->assertFailed();

    ($this->signIn)();
    $code = ($this->codeFor)();
    $this->artisan('oha:sign-in-code MWILA@zambiaymca.org')
        ->expectsOutputToContain('Mwila Banda · Sign-in on a new device: '.substr($code->code, 0, 3).' '.substr($code->code, 3))
        ->assertSuccessful();

    expect(AuditEvent::query()->where('action', 'auth.code_viewed')->where('subject_id', $this->ngs->id)->whereNull('actor_id')->exists())->toBeTrue();
    Notification::assertSentTo($this->ngs, SignInCodeViewedNotice::class, fn (SignInCodeViewedNotice $n) => $n->viewedBy === 'Someone on the server');
});
