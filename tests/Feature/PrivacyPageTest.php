<?php

use App\Models\User;

/*
 * Privacy and data protection (decided 29 Nov 2026): one page open to everyone, signed in or
 * not, linked from the foot of every page. Until AAYMCA approves its policies, it says they
 * are under review.
 */

it('opens the privacy page to everyone, saying the policies are under review', function () {
    $this->get(route('privacy'))->assertOk()
        ->assertSee('Privacy and data protection')->assertSee('Policies under review');

    $this->actingAs(User::factory()->generalSecretary()->create())->get(route('privacy'))->assertOk()
        ->assertSee('Policies under review');
});

it('links to it from the foot of every page: the front page, sign-in, and inside the platform', function () {
    $this->get(route('home'))->assertOk()->assertSee(route('privacy'), false);
    $this->get(route('login'))->assertOk()->assertSee(route('privacy'), false);
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.users.index'))->assertOk()
        ->assertSee(route('privacy'), false)->assertSee('Privacy and data protection');
});
