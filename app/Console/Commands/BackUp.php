<?php

namespace App\Console\Commands;

use App\Support\ServerBackup;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * The nightly backup on the server (App\Support\ServerBackup): run each night by the
 * schedule where OHA_BACKUPS=true, or by hand. With --check it takes none: it lists the
 * automatic backups kept and checks the newest one reads back.
 */
#[Signature('oha:backup {--check : Take no backup: list those kept and check the newest}')]
#[Description('Back up the database and the stored files on the server (kept 7 days), or check the backups')]
class BackUp extends Command
{
    public function handle(): int
    {
        if ($this->option('check')) {
            return $this->check();
        }

        try {
            $result = ServerBackup::run();
        } catch (RuntimeException $e) {
            $this->error('Backup FAILED: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Backup saved and checked:');
        $this->line('  '.$result['database'].' ('.self::size($result['database_bytes']).')');
        $this->line('  '.$result['files'].' ('.self::size($result['files_bytes']).')');
        if ($result['deleted'] > 0) {
            $this->line("  {$result['deleted']} older than ".config('oha.backups.keep_days').' days deleted.');
        }

        return self::SUCCESS;
    }

    private function check(): int
    {
        $kept = ServerBackup::list();
        if ($kept === []) {
            $this->warn('No automatic backup yet in '.config('oha.backups.dir').'.');

            return self::FAILURE;
        }
        foreach ($kept as $path) {
            $this->line('  '.basename($path).' ('.self::size((int) filesize($path)).', '.Carbon::createFromTimestamp((int) filemtime($path), (string) config('oha.timezone'))->format('j M Y H:i').')');
        }

        $database = collect($kept)->first(fn (string $p) => str_ends_with($p, '.sql'));
        $files = collect($kept)->first(fn (string $p) => str_ends_with($p, '.tar.gz'));
        try {
            if ($database === null || $files === null) {
                throw new RuntimeException('The newest backup is missing its database or its files.');
            }
            ServerBackup::verify($database, $files);
        } catch (RuntimeException $e) {
            $this->error('The newest backup does NOT read back: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info('The newest backup reads back: the database dump is complete and the files archive opens.');

        return self::SUCCESS;
    }

    private static function size(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : round($bytes / 1024).' KB';
    }
}
