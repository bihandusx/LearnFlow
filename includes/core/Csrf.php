<?php
/**
 * Cross-Site Request Forgery protection.
 *
 * One random token per session (stored as $_SESSION['csrf_token'], the same
 * key the original student pages already use, so they keep working).
 * Every POST request is verified centrally in includes/core/bootstrap.php,
 * so a form only needs to print Csrf::field().
 */
final class Csrf
{
    public const FIELD = 'csrf_token';

    public static function token(): string
    {
        if (empty($_SESSION[self::FIELD]) || !is_string($_SESSION[self::FIELD])) {
            $_SESSION[self::FIELD] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::FIELD];
    }

    /** Hidden input to place inside every <form method="post">. */
    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD . '" value="' . e(self::token()) . '">';
    }

    public static function isValid(?string $submitted): bool
    {
        return is_string($submitted)
            && $submitted !== ''
            && !empty($_SESSION[self::FIELD])
            && hash_equals($_SESSION[self::FIELD], $submitted);
    }

    /** Verify the current POST request or stop with "419 Page expired". */
    public static function verifyRequest(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }

        $submitted = $_POST[self::FIELD] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

        if (!self::isValid($submitted)) {
            app_log('warning', 'CSRF validation failed for ' . ($_SERVER['REQUEST_URI'] ?? '') . ' from ' . client_ip());
            abort(419);
        }
    }
}
