<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * The nightly backup on the server (decided 29 Nov 2026), the first of three layers (an
 * off-site copy comes later): the database (pg_dump) and the stored files (a .tar.gz of
 * storage/app/private, already encrypted file by file), side by side in a folder outside the
 * site's own (config oha.backups). Each is checked once written; those older than 7 days are
 * deleted. Named "<site>-auto-…", so the backups taken by hand before an update ("oha-…") are
 * never touched. Each run's result goes in a status file the Administrators' banner reads.
 *
 * Restoring needs the site key (APP_KEY) too: the files in the archive are encrypted with it.
 */
final class ServerBackup
{
    /**
     * Takes one backup.
     *
     * @return array{database: string, files: string, database_bytes: int, files_bytes: int, deleted: int}
     */
    public static function run(): array
    {
        $settings = config('oha.backups');
        $dir = rtrim((string) $settings['dir'], '/\\');
        File::ensureDirectoryExists($dir, 0700);
        @chmod($dir, 0700);

        $stamp = now((string) config('oha.timezone'))->format('Y-m-d-Hi');
        $database = $dir.DIRECTORY_SEPARATOR.$settings['name'].'-auto-'.$stamp.'.sql';
        $files = $dir.DIRECTORY_SEPARATOR.$settings['name'].'-auto-files-'.$stamp.'.tar.gz';

        try {
            self::dumpDatabase($database);
            self::archiveFiles($files);
            foreach ([$database, $files] as $path) {
                @chmod($path, 0600);
            }
            $result = [
                'database' => $database, 'files' => $files,
                'database_bytes' => (int) filesize($database), 'files_bytes' => (int) filesize($files),
                'deleted' => self::deleteOld($dir, (string) $settings['name'], (int) $settings['keep_days']),
            ];
            self::writeStatus(['ok' => true, 'at' => now()->toIso8601String()] + $result);

            return $result;
        } catch (RuntimeException $e) {
            self::writeStatus(['ok' => false, 'at' => now()->toIso8601String(), 'error' => $e->getMessage()]);

            throw $e;
        }
    }

    /**
     * The last run's result, or null before the first.
     *
     * @return array{ok: bool, at: string, error?: string}|null
     */
    public static function status(): ?array
    {
        $file = self::statusFile();
        $status = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($status) && isset($status['ok'], $status['at']) ? $status : null;
    }

    /** When the last good backup was, if it was too long ago (or never), for the banner. */
    public static function overdue(): bool
    {
        if (! config('oha.backups.enabled')) {
            return false;
        }
        $status = self::status();

        return $status === null || ! $status['ok'] || now()->diffInHours($status['at'], true) > 36;
    }

    /**
     * The automatic backups on disk, newest first.
     *
     * @return list<string>
     */
    public static function list(): array
    {
        $settings = config('oha.backups');
        $found = glob(rtrim((string) $settings['dir'], '/\\').DIRECTORY_SEPARATOR.$settings['name'].'-auto-*') ?: [];
        usort($found, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));

        return $found;
    }

    /** Checks a backup can be read back: the dump is complete, the archive opens. */
    public static function verify(string $database, string $files): void
    {
        $tail = (string) file_get_contents($database, false, null, max(0, (int) filesize($database) - 400));
        if (! str_contains($tail, 'PostgreSQL database dump complete')) {
            throw new RuntimeException("The database backup is incomplete: {$database}");
        }
        $list = Process::path(dirname(base_path()))->timeout(600)->run(['tar', '-tzf', self::relative($files)]);
        if (! $list->successful() || trim($list->output()) === '') {
            throw new RuntimeException("The files backup cannot be opened: {$files} ".trim($list->errorOutput()));
        }
    }

    private static function dumpDatabase(string $path): void
    {
        $db = config('database.connections.'.config('database.default'));
        $dump = Process::env(['PGPASSWORD' => (string) $db['password']])->timeout(1800)->run([
            (string) config('oha.backups.pg_dump'),
            '-h', (string) $db['host'], '-p', (string) $db['port'], '-U', (string) $db['username'],
            '-d', (string) $db['database'], '--no-owner', '-f', $path,
        ]);
        if (! $dump->successful() || ! is_file($path) || filesize($path) === 0) {
            throw new RuntimeException('The database could not be backed up: '.trim($dump->errorOutput() ?: $dump->output()));
        }
    }

    private static function archiveFiles(string $path): void
    {
        // Run from the folder above the site, with relative paths, so any tar reads them
        // the same (a Windows "D:\…" would look like a remote host to GNU tar).
        $tar = Process::path(dirname(base_path()))->timeout(1800)->run([
            'tar', '-czf', self::relative($path), basename(base_path()).'/'.trim((string) config('oha.backups.files'), '/\\'),
        ]);
        if (! $tar->successful() || ! is_file($path)) {
            throw new RuntimeException('The files could not be backed up: '.trim($tar->errorOutput() ?: $tar->output()));
        }
        self::verify(self::latestSqlBeside($path), $path);
    }

    /** The database dump taken in the same run, named as the archive. */
    private static function latestSqlBeside(string $files): string
    {
        return str_replace(['-auto-files-', '.tar.gz'], ['-auto-', '.sql'], $files);
    }

    private static function deleteOld(string $dir, string $name, int $keepDays): int
    {
        $deleted = 0;
        foreach (glob($dir.DIRECTORY_SEPARATOR.$name.'-auto-*') ?: [] as $old) {
            if (filemtime($old) < now()->subDays($keepDays)->getTimestamp() && @unlink($old)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /** @param  array<string, mixed>  $status */
    private static function writeStatus(array $status): void
    {
        File::ensureDirectoryExists(dirname(self::statusFile()), 0700);
        file_put_contents(self::statusFile(), json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        @chmod(self::statusFile(), 0600);
    }

    private static function statusFile(): string
    {
        return rtrim((string) config('oha.backups.dir'), '/\\').DIRECTORY_SEPARATOR.'.'.config('oha.backups.name').'-backup-status.json';
    }

    /** The path from the folder above the site, where it lies inside it; otherwise as given. */
    private static function relative(string $path): string
    {
        $parent = rtrim(dirname(base_path()), '/\\').DIRECTORY_SEPARATOR;
        $normal = str_replace('\\', '/', $path);

        return str_starts_with($normal, str_replace('\\', '/', $parent)) ? substr($normal, strlen($parent)) : $path;
    }
}
