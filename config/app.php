<?php
/**
 * Application configuration.
 *
 * The defaults below work on XAMPP/MAMP as they are. Every value can also be
 * overridden with an environment variable (the optional Docker setup does this
 * in docker-compose.yml). Database settings are in config/database.php.
 */

$env = static function (string $key, $default = null) {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
};

return [
    'name'     => 'LearnFlow',
    'tagline'  => 'Institute Management System',
    'env'      => $env('APP_ENV', 'local'),

    // When true, exception details are shown in the browser. Keep false for demos.
    'debug'    => filter_var($env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),

    'timezone' => $env('APP_TIMEZONE', 'Asia/Colombo'),
    'currency' => 'LKR',

    // Used by Crypto (AES-256-GCM) for encrypting sensitive personal data at rest.
    // Change it in production via APP_KEY. Changing it later makes existing
    // encrypted values unreadable, so set it once before real data is entered.
    'key'      => $env('APP_KEY', 'learnflow-dev-key-change-me-in-production-2026'),

    'session'  => [
        'name'             => 'LEARNFLOW_SESSID',
        'idle_timeout'     => (int) $env('SESSION_IDLE_TIMEOUT', 1800),   // 30 minutes without activity
        'absolute_timeout' => (int) $env('SESSION_ABSOLUTE_TIMEOUT', 28800), // 8 hours max per login
        'regenerate_every' => 900,                                         // rotate session id every 15 minutes
    ],

    'login'    => [
        'max_attempts'    => 5,   // failed attempts allowed per account ...
        'max_ip_attempts' => 20,  // ... and per IP address (labs share one IP) ...
        'decay_minutes'   => 15,  // ... within this window before it is locked
    ],

    'password' => [
        'min_length' => 8,
    ],

    // Payments are demonstrated with a simulated checkout (no real gateway).
    'demo_payment' => true,
];
