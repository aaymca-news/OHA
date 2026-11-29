<?php

namespace App\Console\Commands;

use App\Support\RestoreTest;
use App\Support\ServerBackup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * The restore test (App\Support\RestoreTest): run by hand, at least once and then every few
 * months, into an empty database made for it (in cPanel). The site itself is only read.
 */
#[Signature('oha:restore-test
    {database : An EMPTY database made for the test, which the site’s database user can use}
    {--keep : Keep the restored database and the unpacked files afterwards, to look at them}')]
#[Description('Prove a backup brings the site back: restore a fresh backup into an empty test database, compare every table and open every file')]
class TestRestore extends Command
{
    public function handle(): int
    {
        $database = (string) $this->argument('database');
        try {
            RestoreTest::open($database);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $problems = [];
        $differences = false;
        $restored = false;
        $folder = null;

        try {
            $this->line('1. Taking a fresh backup, as each night…');
            $backup = ServerBackup::run();
            $this->line('   '.basename($backup['database']).' and '.basename($backup['files']));

            $this->line("2. Restoring the database into “{$database}”…");
            // Emptied afterwards even if the restore stops halfway.
            $restored = true;
            RestoreTest::restore($backup['database']);
            $this->info('   Restored.');

            $this->line('3. Comparing every table with the site’s own…');
            $tables = RestoreTest::compareTables();
            $same = collect($tables)->where('same', true)->count();
            foreach ($tables as $t) {
                if ($t['restored'] === null) {
                    $problems[] = "Table {$t['table']} is missing from the restored copy.";
                } elseif (! $t['same'] && ! $t['changing']) {
                    $problems[] = "Table {$t['table']} differs: {$t['rows']} rows on the site, {$t['restored']} restored.";
                }
            }
            $this->line("   {$same} of ".count($tables).' tables identical, row for row.'
                .' (Not compared, as they change by themselves: '.implode(', ', RestoreTest::CHANGING).'.)');

            $this->line('4. Reading the movements back through the platform, from the restored copy:');
            foreach (RestoreTest::snapshot() as $line) {
                $this->line('   '.$line);
            }

            $this->line('5. Unpacking the files and opening each one with the site key…');
            $folder = RestoreTest::unpack($backup['files']);
            $files = RestoreTest::compareFiles($folder);
            $this->line("   {$files['files']} files: {$files['opened']} opened with the site key, {$files['plain']} never encrypted"
                .', '.($files['files'] - count($files['differ']) - count($files['only_backup'])).' identical to the site’s own.');
            $differences = $problems !== [] || $files['differ'] !== [] || $files['only_site'] !== [] || $files['only_backup'] !== [];
            foreach ($files['unopened'] as $path) {
                $problems[] = "File {$path} does not open with the site key.";
            }
            foreach ($files['differ'] as $path) {
                $problems[] = "File {$path} differs from the site’s own copy.";
            }
            foreach ($files['only_site'] as $path) {
                $problems[] = "File {$path} is on the site but not in the backup.";
            }
            foreach ($files['only_backup'] as $path) {
                $problems[] = "File {$path} is in the backup but no longer on the site.";
            }
        } catch (RuntimeException $e) {
            $problems[] = $e->getMessage();
        } finally {
            if (! $this->option('keep')) {
                if ($folder !== null) {
                    File::deleteDirectory($folder);
                }
                if ($restored) {
                    RestoreTest::emptyDatabase();
                }
            }
        }

        if ($this->option('keep')) {
            $this->warn("Kept: the restored database “{$database}”".($folder !== null ? " and the unpacked files in {$folder}" : '').'. They hold the real data: empty or delete them when done.');
        } else {
            $this->line("The test database “{$database}” was emptied again and the unpacked files deleted.");
        }

        if ($problems !== []) {
            $this->error('RESTORE TEST FAILED:');
            foreach ($problems as $problem) {
                $this->line('  - '.$problem);
            }
            if ($differences) {
                $this->line('If someone was using the site during the test, those differences may be their changes: run it again at a quiet time.');
            }

            return self::FAILURE;
        }
        $this->info('RESTORE TEST PASSED: the backup brings back every table and every file, and the site key opens the files.');

        return self::SUCCESS;
    }
}
