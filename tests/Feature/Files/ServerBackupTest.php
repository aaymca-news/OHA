<?php

use App\Support\ServerBackup;
use App\Support\SystemHealth;
use Illuminate\Support\Facades\File;

/*
 * The nightly backup on the server (decided 29 Nov 2026): the database and the stored files,
 * checked once written, kept 7 days; the backups taken by hand are never touched; and the
 * Administrators are warned when it fails or has not run.
 */

beforeEach(function () {
    $this->dir = storage_path('framework/testing/backups-'.uniqid());
    // A small folder of files to archive, as the stored files.
    $this->files = 'storage/framework/testing/backup-files-'.uniqid();
    File::ensureDirectoryExists(base_path($this->files.'/oha/forms'));
    file_put_contents(base_path($this->files.'/oha/forms/form.xlsx'), 'stored file');
    config(['oha.backups' => ['enabled' => true, 'dir' => $this->dir, 'name' => 'oha', 'keep_days' => 7, 'files' => $this->files, 'pg_dump' => findPgDump()]]);
});

afterEach(function () {
    File::deleteDirectory($this->dir);
    File::deleteDirectory(base_path($this->files));
});

/** PostgreSQL's own dump tool: on the PATH on the server; on a developer's Windows computer, where PostgreSQL put it. */
function findPgDump(): string
{
    $found = glob('C:/Program Files/PostgreSQL/*/bin/pg_dump.exe') ?: [];
    rsort($found, SORT_NATURAL);

    return $found[0] ?? 'pg_dump';
}

it('backs up the database and the files, checks them, and keeps only 7 days of its own', function () {
    // A backup taken by hand before an update, and an automatic one from 8 days ago.
    File::ensureDirectoryExists($this->dir);
    file_put_contents($this->dir.'/oha-2026-11-01-0900.sql', 'by hand');
    file_put_contents($this->dir.'/oha-auto-2026-11-01-0200.sql', 'old');
    touch($this->dir.'/oha-auto-2026-11-01-0200.sql', now()->subDays(8)->getTimestamp());
    touch($this->dir.'/oha-2026-11-01-0900.sql', now()->subDays(30)->getTimestamp());

    $this->artisan('oha:backup')->expectsOutputToContain('Backup saved and checked:')->assertSuccessful();

    $kept = ServerBackup::list();
    expect($kept)->toHaveCount(2)
        ->and(File::exists($this->dir.'/oha-auto-2026-11-01-0200.sql'))->toBeFalse()
        ->and(File::exists($this->dir.'/oha-2026-11-01-0900.sql'))->toBeTrue()
        ->and(ServerBackup::status()['ok'])->toBeTrue()
        ->and(SystemHealth::check()['problems'])->not->toContain(fn ($p) => str_contains($p, 'backup'));

    $this->artisan('oha:backup --check')->expectsOutputToContain('The newest backup reads back')->assertSuccessful();
})->skip(fn () => findPgDump() === 'pg_dump' && PHP_OS_FAMILY === 'Windows', 'PostgreSQL’s pg_dump is not installed here.');

it('records a failed backup and warns the Administrators', function () {
    config(['oha.backups.pg_dump' => 'no-such-pg_dump']);

    $this->artisan('oha:backup')->expectsOutputToContain('Backup FAILED')->assertFailed();

    expect(ServerBackup::status()['ok'])->toBeFalse()
        ->and(implode(' ', SystemHealth::check()['problems']))->toContain('The last nightly backup FAILED');
});

it('warns when no backup has been taken yet, only where backups are on', function () {
    expect(implode(' ', SystemHealth::check()['problems']))->toContain('No nightly backup has been taken yet');

    config(['oha.backups.enabled' => false]);
    expect(implode(' ', SystemHealth::check()['problems']))->not->toContain('backup');
});
