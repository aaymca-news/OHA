<?php

namespace App\Support\Files;

use League\Flysystem\Config;
use League\Flysystem\FileAttributes;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\PathPrefixer;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\UnixVisibility\VisibilityConverter;
use League\MimeTypeDetection\FinfoMimeTypeDetector;
use Throwable;

/**
 * The platform's file disk (config filesystems.disks.oha), locked at rest (decided
 * 29 Nov 2026): what is written is encrypted (FileCipher) before it reaches the disk, and
 * decrypted when read, so every upload, preview and download works as before. Sizes and
 * types are those of the real file, as downloads need. A file stored before locking began
 * is read as it is, until oha:encrypt-files locks it (lockInPlace).
 */
class EncryptedLocalAdapter extends LocalFilesystemAdapter
{
    private readonly PathPrefixer $files;

    private readonly FinfoMimeTypeDetector $types;

    public function __construct(string $location, ?VisibilityConverter $visibility = null, int $writeFlags = LOCK_EX, int $linkHandling = self::DISALLOW_LINKS)
    {
        parent::__construct($location, $visibility, $writeFlags, $linkHandling);
        $this->files = new PathPrefixer($location, DIRECTORY_SEPARATOR);
        $this->types = new FinfoMimeTypeDetector;
    }

    public function write(string $path, string $contents, Config $config): void
    {
        parent::write($path, FileCipher::encrypt($contents), $config);
    }

    /** @param  resource  $contents */
    public function writeStream(string $path, $contents, Config $config): void
    {
        $plain = stream_get_contents($contents);
        if ($plain === false) {
            throw UnableToWriteFile::atLocation($path, 'The file to store could not be read.');
        }
        $this->write($path, $plain, $config);
    }

    public function read(string $path): string
    {
        $raw = parent::read($path);
        if (! FileCipher::isEncrypted($raw)) {
            return $raw;
        }
        try {
            return FileCipher::decrypt($raw);
        } catch (Throwable $e) {
            throw UnableToReadFile::fromLocation($path, $e->getMessage(), $e);
        }
    }

    /** @return resource */
    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw UnableToReadFile::fromLocation($path, 'No room to unlock the file.');
        }
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function fileSize(string $path): FileAttributes
    {
        $head = $this->head($path);
        if (! FileCipher::isEncrypted($head)) {
            return parent::fileSize($path);
        }

        return new FileAttributes($path, FileCipher::plainLength($head));
    }

    public function mimeType(string $path): FileAttributes
    {
        if (! FileCipher::isEncrypted($this->head($path))) {
            return parent::mimeType($path);
        }
        $type = $this->types->detectMimeType($path, $this->read($path));
        if ($type === null) {
            throw UnableToRetrieveMetadata::mimeType($path, 'The type of the file could not be told.');
        }

        return new FileAttributes($path, null, null, null, $type);
    }

    public function checksum(string $path, Config $config): string
    {
        return hash((string) $config->get('checksum_algo', 'md5'), $this->read($path));
    }

    /** Whether the file is stored locked. */
    public function isLocked(string $path): bool
    {
        return FileCipher::isEncrypted($this->head($path));
    }

    /**
     * Locks a file stored before locking began, in place: written beside it, read back
     * and compared with the original, and only then put in its place. Returns false when it
     * was locked already.
     */
    public function lockInPlace(string $path): bool
    {
        $location = $this->files->prefixPath($path);
        $raw = file_get_contents($location);
        if ($raw === false) {
            throw UnableToReadFile::fromLocation($path, 'The file could not be read to lock it.');
        }
        if (FileCipher::isEncrypted($raw)) {
            return false;
        }

        $locked = FileCipher::encrypt($raw);
        if (! hash_equals(hash('sha256', $raw), hash('sha256', FileCipher::decrypt($locked)))) {
            throw UnableToWriteFile::atLocation($path, 'The locked copy did not read back the same, so the file was left as it was.');
        }
        $beside = $location.'.locking';
        if (file_put_contents($beside, $locked, LOCK_EX) !== strlen($locked) || ! rename($beside, $location)) {
            @unlink($beside);
            throw UnableToWriteFile::atLocation($path, 'The locked copy could not be put in place, so the file was left as it was.');
        }

        return true;
    }

    /** The first bytes of the file: enough to tell whether it is locked, and its real size. */
    private function head(string $path): string
    {
        $handle = @fopen($this->files->prefixPath($path), 'rb');
        if ($handle === false) {
            throw UnableToReadFile::fromLocation($path, 'The file could not be opened.');
        }
        $head = (string) fread($handle, FileCipher::HEADER_LENGTH);
        fclose($handle);

        return $head;
    }
}
