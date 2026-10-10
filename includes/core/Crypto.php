<?php
/**
 * Encryption of sensitive personal data at rest (AES-256-GCM).
 *
 * Used for values that must be readable later but should not sit in the
 * database as plain text, e.g. a student's medical conditions or allergies.
 * Passwords are NOT encrypted - they are one-way hashed with password_hash().
 *
 * Stored format: "enc:v1:" + base64(iv[12] . tag[16] . ciphertext)
 * decrypt() returns non-prefixed values unchanged, so older plain-text rows
 * keep working and are encrypted the next time they are saved.
 */
final class Crypto
{
    private const PREFIX = 'enc:v1:';
    private const CIPHER = 'aes-256-gcm';

    private static function key(): string
    {
        return hash('sha256', (string) config('key'), true);
    }

    public static function encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '') {
            return $plain;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed.');
        }
        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(?string $stored): ?string
    {
        if ($stored === null || $stored === '' || strpos($stored, self::PREFIX) !== 0) {
            return $stored;
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }

    public static function isEncrypted(?string $value): bool
    {
        return is_string($value) && strpos($value, self::PREFIX) === 0;
    }

    /** Deterministic keyed hash, for lookups/uniqueness on encrypted columns. */
    public static function blindIndex(string $value): string
    {
        return hash_hmac('sha256', strtoupper(trim($value)), self::key());
    }
}
