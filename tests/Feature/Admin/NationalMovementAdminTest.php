<?php

use App\Enums\Role;
use App\Models\User;

/*
 * The National General Secretary role is now called National Movement Admin (decided 14 Dec
 * 2026): the same role and access under its new name. Those who held it keep their accounts;
 * a job title that repeated the old name is renamed with it, any other title is kept.
 */

it('names the role National Movement Admin everywhere it is shown', function () {
    expect(Role::Ngs->label())->toBe('National Movement Admin');

    $admin = User::factory()->generalSecretary()->create(['name' => 'Amina Test']);
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.users.index', ['show' => 'boards']))->assertOk()
        ->assertSee('Amina Test')->assertSee('National Movement Admin')->assertDontSee('National General Secretary');

    $this->actingAs($admin)->get(route('profile.show'))->assertOk()->assertSee('National Movement Admin');
});

it('keeps everyone who held the role, renaming only titles that repeated the old name', function () {
    $old = User::factory()->generalSecretary()->create(['title' => 'National General Secretary']);
    $short = User::factory()->generalSecretary()->create(['title' => ' general secretary ']);
    $own = User::factory()->generalSecretary()->create(['title' => 'Chief Executive Officer']);
    $chair = User::factory()->chair()->create(['title' => 'General Secretary']);

    (require database_path('migrations/2026_12_14_123530_rename_national_general_secretary_titles.php'))->up();

    expect($old->fresh()->title)->toBe('National Movement Admin')
        ->and($old->fresh()->role)->toBe(Role::Ngs)
        ->and($short->fresh()->title)->toBe('National Movement Admin')
        ->and($own->fresh()->title)->toBe('Chief Executive Officer')
        ->and($chair->fresh()->title)->toBe('General Secretary');
});
