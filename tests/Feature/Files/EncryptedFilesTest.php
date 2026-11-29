<?php

use App\Support\Files\FileCipher;
use App\Support\FileVault;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * Stored files encrypted on the disk (decided 29 Nov 2026): what reaches the disk is
 * unreadable without the site key, while uploads, previews and downloads work as before;
 * files stored before are read as they are until oha:encrypt-files locks them, once.
 */

beforeEach(function () {
    $this->root = storage_path('framework/testing/encrypted-'.uniqid());
    File::ensureDirectoryExists($this->root);
    config(['filesystems.disks.oha.root' => $this->root]);
    Storage::forgetDisk('oha');
    $this->disk = Storage::disk('oha');
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('keeps stored files unreadable on the disk, and gives them back whole', function () {
    $content = '%PDF-1.4 Safeguarding Policy of Zambia YMCA '.str_repeat('confidential ', 500);
    $source = tempnam(sys_get_temp_dir(), 'ev');
    file_put_contents($source, $content);
    $stored = FileVault::store($source, 'evidence/1', 'pdf');

    $raw = file_get_contents($this->root.'/'.$stored['path']);
    expect($raw)->toStartWith(FileCipher::MAGIC)->not->toContain('Safeguarding')->not->toContain('confidential')
        // Named by what it holds, as before; and read back exactly.
        ->and($stored['sha256'])->toBe(hash('sha256', $content))
        ->and($this->disk->get($stored['path']))->toBe($content)
        ->and(stream_get_contents($this->disk->readStream($stored['path'])))->toBe($content)
        ->and($this->disk->size($stored['path']))->toBe(strlen($content))
        ->and($this->disk->mimeType($stored['path']))->toBe('application/pdf');

    // A download sends the real file, with its real size.
    $download = TestResponse::fromBaseResponse($this->disk->download($stored['path'], 'Safeguarding Policy.pdf'));
    expect($download->streamedContent())->toBe($content)
        ->and((int) $download->headers->get('Content-Length'))->toBe(strlen($content));

    // Locked with a fresh nonce each time: the same file never looks the same twice.
    expect(FileCipher::encrypt($content))->not->toBe(FileCipher::encrypt($content));
});

it('reads a file stored before as it is, and encrypts it once, after checking it reads back the same', function () {
    File::ensureDirectoryExists($this->root.'/forms/1');
    file_put_contents($this->root.'/forms/1/old.xlsx', 'PK old workbook bytes');
    expect($this->disk->get('forms/1/old.xlsx'))->toBe('PK old workbook bytes');

    $this->artisan('oha:encrypt-files --check')->expectsOutput('1 files: 0 encrypted, 1 not encrypted yet.')->assertSuccessful();
    expect(file_get_contents($this->root.'/forms/1/old.xlsx'))->toBe('PK old workbook bytes');

    $this->artisan('oha:encrypt-files')->expectsOutput('Encrypted 1 file, 0 already encrypted.')->assertSuccessful();
    expect(file_get_contents($this->root.'/forms/1/old.xlsx'))->toStartWith(FileCipher::MAGIC)
        ->and($this->disk->get('forms/1/old.xlsx'))->toBe('PK old workbook bytes')
        ->and(File::exists($this->root.'/forms/1/old.xlsx.locking'))->toBeFalse();

    // Once only: run again, nothing more.
    $this->artisan('oha:encrypt-files')->expectsOutput('Encrypted 0 files, 1 already encrypted.')->assertSuccessful();
    $this->artisan('oha:encrypt-files --check')->expectsOutput('1 files: 1 encrypted (each opens correctly), 0 not encrypted yet.')->assertSuccessful();
});

it('refuses a file changed on the disk, or opened with another key, and still opens one locked with an older key', function () {
    $this->disk->put('documents/1/report.docx', 'The report');
    $location = $this->root.'/documents/1/report.docx';

    // An older site key, kept in APP_PREVIOUS_KEYS, still opens what it locked.
    $oldKey = config('app.key');
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => [$oldKey]]);
    expect($this->disk->get('documents/1/report.docx'))->toBe('The report');

    // Without it, the file cannot be opened.
    config(['app.previous_keys' => []]);
    expect(fn () => $this->disk->get('documents/1/report.docx'))->toThrow(Exception::class);
    config(['app.key' => $oldKey]);

    // A changed byte is caught, never returned damaged.
    $raw = file_get_contents($location);
    $raw[strlen($raw) - 1] = $raw[strlen($raw) - 1] === 'x' ? 'y' : 'x';
    file_put_contents($location, $raw);
    expect(fn () => $this->disk->get('documents/1/report.docx'))->toThrow(Exception::class);
    $this->artisan('oha:encrypt-files --check')->assertFailed();
});
