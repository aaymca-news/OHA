<?php

namespace App\Support\Files;

use RuntimeException;

/**
 * Locks and unlocks the platform's stored files (decided 29 Nov 2026): forms, reports, ODPs,
 * evidence, signatures and photos are kept encrypted on the server's disk, so a copy of the
 * disk or of a backup is unreadable without the site key (APP_KEY).
 *
 * AES-256-GCM, with a key derived from APP_KEY for this one use. A locked file is:
 *   "OHAENC01" · its real length (8 bytes) · a fresh random nonce (12) · the tag (16) · the
 *   encrypted bytes. The tag also covers the first two, so a file changed on disk, or
 *   unlocked with the wrong key, is refused rather than returned damaged.
 * A file without the marker is one stored before files were locked (oha:encrypt-files
 * locks them): it is read as it is. A key replaced later is still tried, if it is listed in
 * APP_PREVIOUS_KEYS.
 *
 * LOSING APP_KEY MEANS LOSING EVERY STORED FILE: keep a copy of it safely off the server.
 */
final class FileCipher
{
    public const MAGIC = 'OHAENC01';

    /** The marker, the real length, the nonce and the tag. */
    public const HEADER_LENGTH = 8 + 8 + 12 + 16;

    private const CIPHER = 'aes-256-gcm';

    public static function encrypt(string $plain): string
    {
        $prefix = self::MAGIC.pack('J', strlen($plain));
        $nonce = random_bytes(12);
        $tag = '';
        $encrypted = openssl_encrypt($plain, self::CIPHER, self::keys()[0], OPENSSL_RAW_DATA, $nonce, $tag, $prefix, 16);
        if ($encrypted === false) {
            throw new RuntimeException('A file could not be locked: '.openssl_error_string());
        }

        return $prefix.$nonce.$tag.$encrypted;
    }

    public static function decrypt(string $locked): string
    {
        if (! self::isEncrypted($locked) || strlen($locked) < self::HEADER_LENGTH) {
            throw new RuntimeException('This is not a locked file.');
        }
        $prefix = substr($locked, 0, 16);
        $nonce = substr($locked, 16, 12);
        $tag = substr($locked, 28, 16);
        $encrypted = substr($locked, self::HEADER_LENGTH);

        foreach (self::keys() as $key) {
            $plain = openssl_decrypt($encrypted, self::CIPHER, $key, OPENSSL_RAW_DATA, $nonce, $tag, $prefix);
            if ($plain !== false) {
                return $plain;
            }
        }

        throw new RuntimeException('A stored file could not be unlocked: it was changed on disk, or the site key (APP_KEY) is not the one it was locked with.');
    }

    /** Whether these bytes (the whole file, or at least its first 8) are a locked file. */
    public static function isEncrypted(string $bytes): bool
    {
        return str_starts_with($bytes, self::MAGIC);
    }

    /** A locked file's real length, from its first 16 bytes. */
    public static function plainLength(string $head): int
    {
        $unpacked = unpack('J', substr($head, 8, 8));

        return (int) ($unpacked[1] ?? 0);
    }

    /**
     * The keys, the current one first: each derived from a site key for this one use.
     *
     * @return non-empty-list<string>
     */
    private static function keys(): array
    {
        $siteKeys = array_filter([config('app.key'), ...(array) config('app.previous_keys', [])]);
        if ($siteKeys === []) {
            throw new RuntimeException('The site has no APP_KEY, so files cannot be locked or unlocked.');
        }

        return array_values(array_map(function (string $siteKey): string {
            $raw = str_starts_with($siteKey, 'base64:') ? (string) base64_decode(substr($siteKey, 7), true) : $siteKey;

            return hash_hkdf('sha256', $raw, 32, 'oha stored files v1');
        }, $siteKeys));
    }
}
