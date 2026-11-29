<?php

use App\Models\AuditEvent;
use App\Models\Movement;
use App\Models\User;
use App\Notifications\AccessReviewNotice;
use App\Notifications\WorkflowNotice;
use App\Support\KnownDevices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/*
 * The yearly access review (decided 29 Nov 2026): each National General Secretary and Board
 * Chairperson is confirmed by AAYMCA once a year; not confirmed within 30 days, with
 * warnings first, their sign-in is paused until a Technical Administrator confirms them.
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(now('Africa/Nairobi')->setDate(2026, 1, 15)->setTime(9, 0));
    $this->admin = User::factory()->admin()->create();
    $this->chair = User::factory()->chair(Movement::factory()->create(['name' => 'Ghana YMCA']))
        ->create(['name' => 'George Dela Coffie', 'email' => 'george@ymca.test', 'email_verified_at' => now()]);
    $this->staff = User::factory()->create();
    $this->dayOf = fn (int $days) => $this->travelTo(now('Africa/Nairobi')->setDate(2027, 1, 15)->addDays($days)->setTime(7, 0));
    $this->adminNotices = fn () => Notification::sent($this->admin, WorkflowNotice::class)->filter(fn ($n) => str_contains($n->subject, 'George Dela Coffie'));
});

it('falls due a year after they joined, never for AAYMCA staff', function () {
    expect($this->chair->accessReviewDueOn()->toDateString())->toBe('2027-01-15')
        ->and($this->staff->accessReviewDueOn())->toBeNull();

    $this->artisan('oha:access-review')->expectsOutput('0 reviews are due or overdue; 0 paused today.');
    Notification::assertNothingSent();
});

it('warns the administrators, then the person, then pauses sign-in after 30 days', function () {
    ($this->dayOf)(0);
    $this->artisan('oha:access-review')->expectsOutput('1 review is due or overdue; 0 paused today.');
    expect(($this->adminNotices)())->toHaveCount(1);
    $this->artisan('oha:access-review');
    expect(($this->adminNotices)())->toHaveCount(1);

    ($this->dayOf)(14);
    $this->artisan('oha:access-review');
    expect(($this->adminNotices)())->toHaveCount(2);

    ($this->dayOf)(23);
    $this->artisan('oha:access-review');
    Notification::assertSentTo($this->chair, AccessReviewNotice::class, fn (AccessReviewNotice $n) => $n->stage === 'warning' && $n->pauseOn->toDateString() === '2027-02-14');
    expect($this->chair->refresh()->isSuspended())->toBeFalse();

    // A session they have open now, ended when they are paused.
    DB::table('sessions')->insert(['id' => 'george-session', 'user_id' => $this->chair->id, 'payload' => '', 'last_activity' => time()]);
    ($this->dayOf)(30);
    $this->artisan('oha:access-review')->expectsOutput('1 review is due or overdue; 1 paused today.');
    expect($this->chair->refresh()->isSuspended())->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $this->chair->id)->exists())->toBeFalse()
        ->and(AuditEvent::query()->where('action', 'user.access_suspended')->where('subject_id', $this->chair->id)->exists())->toBeTrue();
    Notification::assertSentTo($this->chair, AccessReviewNotice::class, fn (AccessReviewNotice $n) => $n->stage === 'suspended');

    // Paused: refused at sign-in with the reason, and signed out at the next click.
    $this->withCookie(KnownDevices::COOKIE, knownDevice($this->chair));
    $this->post(route('login.store'), ['email' => 'george@ymca.test', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Your access is paused until AAYMCA completes its yearly review. If you are still in the role, ask your contact at AAYMCA to confirm you.']);
    $this->actingAs($this->chair)->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('sends only the latest step when days were missed, never several at once', function () {
    ($this->dayOf)(31);
    $this->artisan('oha:access-review');

    expect(($this->adminNotices)())->toHaveCount(1)
        ->and(($this->adminNotices)()->first()->subject)->toStartWith('Access paused')
        ->and($this->chair->refresh()->isSuspended())->toBeTrue();
    Notification::assertSentToTimes($this->chair, AccessReviewNotice::class, 1);
});

it('lets a Technical Administrator confirm them with one click, restoring a paused sign-in', function () {
    ($this->dayOf)(31);
    $this->artisan('oha:access-review');

    $this->actingAs($this->admin)->get(route('admin.users.index', ['show' => 'boards']))->assertOk()
        ->assertSee('1 person is due the yearly access review')->assertSee('Paused');
    $this->actingAs($this->admin)->get(route('admin.users.edit', $this->chair))->assertOk()
        ->assertSee('Yearly access review')->assertSee('Sign-in paused on')->assertSee('Still in role');
    $this->actingAs($this->admin)->get(route('admin.users.edit', $this->staff))->assertDontSee('Yearly access review');

    $this->actingAs($this->admin)->post(route('admin.users.access-review', $this->chair))->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'George Dela Coffie is confirmed, and can sign in again.');
    expect($this->chair->refresh()->isSuspended())->toBeFalse()
        ->and($this->chair->accessReviewDueOn()->toDateString())->toBe(now('Africa/Nairobi')->addYear()->toDateString())
        ->and(AuditEvent::query()->where('action', 'user.access_reviewed')->where('actor_id', $this->admin->id)->exists())->toBeTrue();

    $this->actingAs($this->admin)->post(route('admin.users.access-review', $this->staff))->assertNotFound();
});
