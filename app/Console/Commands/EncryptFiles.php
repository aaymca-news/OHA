<?php

namespace App\Console\Commands;

use App\Support\Files\EncryptedLocalAdapter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Locks the files stored before files were encrypted on the disk (decided 29 Nov 2026),
 * once, after a backup: each is encrypted beside itself, read back and compared with the
 * original, and only then put in its place, so a file is never left half-done. Files
 * already locked are left alone; running it again does nothing more. With --check it
 * changes nothing: it counts the files locked and not, and opens every locked one to
 * prove the site key still unlocks it.
 */
#[Signature('oha:encrypt-files {--check : Change nothing: count the files and open every locked one}')]
#[Description('Encrypt the stored files not yet encrypted (once, after a backup), or check them')]
class EncryptFiles extends Command
{
    public function handle(): int
    {
        $disk = Storage::disk((string) config('oha.disk'));
        $adapter = $disk->getAdapter();
        if (! $adapter instanceof EncryptedLocalAdapter) {
            $this->error('The file disk is not the encrypted one (config filesystems.disks.oha.driver should be encrypted-local).');

            return self::FAILURE;
        }

        $files = array_values(array_filter($disk->allFiles(), fn (string $path) => ! str_starts_with(basename($path), '.') && ! str_ends_with($path, '.locking')));
        $locked = $plain = $done = $failed = 0;

        foreach ($files as $path) {
            try {
                if ($adapter->isLocked($path)) {
                    $locked++;
                    if ($this->option('check')) {
                        $adapter->read($path);
                    }

                    continue;
                }
                if ($this->option('check')) {
                    $plain++;

                    continue;
                }
                $adapter->lockInPlace($path);
                $done++;
            } catch (Throwable $e) {
                $failed++;
                $this->error("{$path}: {$e->getMessage()}");
            }
        }

        if ($this->option('check')) {
            $this->info(count($files)." files: {$locked} encrypted".($locked > 0 && $failed === 0 ? ' (each opens correctly)' : '').", {$plain} not encrypted yet".($failed > 0 ? ", {$failed} could NOT be opened" : '').'.');
        } else {
            $this->info("Encrypted {$done} ".($done === 1 ? 'file' : 'files').", {$locked} already encrypted".($failed > 0 ? ", {$failed} FAILED and left as they were" : '').'.');
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
