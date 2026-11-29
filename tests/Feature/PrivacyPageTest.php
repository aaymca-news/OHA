<?php

use App\Models\User;

/*
 * Privacy (decided 29 Nov 2026): AAYMCA's Privacy Notice, word for word, on one page open to
 * everyone, signed in or not, linked from the foot of every page. A cookie notice on every page
 * says the site uses only essential cookies and links to the notice's Cookies section.
 */

it('shows AAYMCA’s Privacy Notice to everyone, signed in or not', function () {
    foreach ([null, User::factory()->generalSecretary()->create()] as $user) {
        if ($user !== null) {
            $this->actingAs($user);
        }
        $this->get(route('privacy'))->assertOk()
            ->assertSee('Privacy Notice')
            ->assertSeeText('in line with the Kenya Data Protection Act, 2019.')
            ->assertSeeText('We do not sell your personal information.')
            ->assertSee('id="cookies"', false)
            ->assertSee('mailto:news@africaymca.org', false)
            ->assertSeeText('The latest version will always be on this page.')
            ->assertDontSee('Policies under review');
    }
});

it('links to it from the foot of every page: the front page, sign-in, and inside the platform', function () {
    $this->get(route('home'))->assertOk()->assertSee(route('privacy'), false);
    $this->get(route('login'))->assertOk()->assertSee(route('privacy'), false);
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.users.index'))->assertOk()
        ->assertSee(route('privacy'), false)->assertSee('Privacy and data protection');
});

it('shows the cookie notice on every page, linking to the notice’s Cookies section', function () {
    $pages = [route('home'), route('login'), route('privacy')];
    foreach ($pages as $page) {
        $this->get($page)->assertOk()
            ->assertSee('id="cookie-notice"', false)
            ->assertSeeText('This site uses only essential cookies')
            ->assertSee(route('privacy').'#cookies', false);
    }

    $this->actingAs(User::factory()->superAdmin()->create())->get(route('dashboard'))->assertOk()
        ->assertSee('id="cookie-notice"', false);
});
