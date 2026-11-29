<?php

use App\Support\ServerBackup;

/*
 * The restore test (oha:restore-test, decided 29 Nov 2026) only ever restores into an empty
 * database made for it: never into the site's own, never into one it cannot open, and in
 * both cases before any backup is taken. (A full restore was tried by hand on 29 Nov 2026:
 * 48 of 48 tables identical, 1514 files opened.)
 */

beforeEach(function () {
    config(['oha.backups.dir' => storage_path('framework/testing/restore-'.uniqid())]);
});

it('refuses to restore into the site’s own database', function () {
    $this->artisan('oha:restore-test', ['database' => config('database.connections.'.config('database.default').'.database')])
        ->expectsOutputToContain('is the site’s own database')
        ->assertFailed();

    expect(ServerBackup::status())->toBeNull();
});

it('refuses a database it cannot open', function () {
    $this->artisan('oha:restore-test', ['database' => 'oha_no_such_database_'.uniqid()])
        ->expectsOutputToContain('could not be opened')
        ->assertFailed();

    expect(ServerBackup::status())->toBeNull();
});
