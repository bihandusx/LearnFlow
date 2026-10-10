<?php
/**
 * Global helper functions available on every page.
 *
 * Kept deliberately small: escaping, URLs, redirects, formatting and logging.
 * Guarded with function_exists() so a page that still declares its own
 * helper of the same name does not cause a fatal "cannot redeclare" error.
 */

if (!function_exists('config')) {
    /** Read a value from config/app.php using dot notation, e.g. config('session.idle_timeout'). */
    function config(string $key, $default = null)
    {
        static $config = null;
        if ($config === null) {
            $config = require BASE_PATH . '/config/app.php';
        }

        $value = $config;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }
}

if (!function_exists('e')) {
    /** Escape any value for safe HTML output. */
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('base_url')) {
    /**
     * URL prefix of the project, e.g. "" when served from the web root or
     * "/LearnFlow" when the folder lives inside htdocs. Works even if the
     * folder is renamed.
     */
    function base_url(): string
    {
        static $base = null;
        if ($base !== null) {
            return $base;
        }

        $scriptFile = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $root       = str_replace('\\', '/', BASE_PATH);
        $scriptFile = str_replace('\\', '/', $scriptFile);

        if ($scriptFile !== '' && strpos($scriptFile, $root) === 0) {
            $relative = substr($scriptFile, strlen($root));
            $base = substr($scriptName, 0, max(0, strlen($scriptName) - strlen($relative)));
        } else {
            $base = '';
        }

        return $base = rtrim($base, '/');
    }
}

if (!function_exists('url')) {
    /** Absolute path to a page inside the project: url('admin/dashboard.php'). */
    function url(string $path = '', array $query = []): string
    {
        $url = base_url() . '/' . ltrim($path, '/');
        if ($query) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($query);
        }
        return $url;
    }
}

if (!function_exists('asset')) {
    /** URL for a file in /assets with a cache-busting version based on mtime. */
    function asset(string $path): string
    {
        $file = BASE_PATH . '/assets/' . ltrim($path, '/');
        $version = is_file($file) ? filemtime($file) : '1';
        return url('assets/' . ltrim($path, '/')) . '?v=' . $version;
    }
}

if (!function_exists('redirect')) {
    /** Send a redirect and stop the script. Accepts a project path or full URL. */
    function redirect(string $to): void
    {
        if (!preg_match('#^(https?:)?//#', $to) && strpos($to, '/') !== 0 && strpos($to, '.') !== 0) {
            $to = url($to);
        }
        header('Location: ' . $to);
        exit();
    }
}

if (!function_exists('back')) {
    /** Redirect back to the previous page on this site (falls back to $default). */
    function back(string $default = 'index.php'): void
    {
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($ref !== '' && parse_url($ref, PHP_URL_HOST) === $host) {
            header('Location: ' . $ref);
            exit();
        }
        redirect($default);
    }
}

if (!function_exists('is_post')) {
    function is_post(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }
}

if (!function_exists('input')) {
    /** Trimmed string from POST (or GET when not present in POST). */
    function input(string $key, string $default = ''): string
    {
        $value = $_POST[$key] ?? $_GET[$key] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }
}

if (!function_exists('input_int')) {
    function input_int(string $key, int $default = 0): int
    {
        $value = $_POST[$key] ?? $_GET[$key] ?? null;
        return filter_var($value, FILTER_VALIDATE_INT) !== false ? (int) $value : $default;
    }
}

if (!function_exists('old')) {
    /** Re-fill a form field after a failed POST. */
    function old(string $key, string $default = ''): string
    {
        return e($_POST[$key] ?? $default);
    }
}

if (!function_exists('money')) {
    /** Format an amount in the institute currency, e.g. "LKR 18,000.00". */
    function money($amount): string
    {
        return 'LKR ' . number_format((float) $amount, 2);
    }
}

if (!function_exists('amount')) {
    /** Number only (no currency prefix), for templates that print "LKR" separately. */
    function amount($value): string
    {
        return number_format((float) $value, 2);
    }
}

if (!function_exists('money_html')) {
    /**
     * Amount for stat cards: a small "LKR" prefix and a number that never
     * breaks inside, so large totals shrink to fit instead of overflowing.
     */
    function money_html($value): string
    {
        return '<span class="currency">' . e((string) config('currency', 'LKR')) . '</span>'
            . '<span class="money-amount">' . e(amount($value)) . '</span>';
    }
}

if (!function_exists('format_date')) {
    function format_date(?string $value, string $format = 'd M Y'): string
    {
        if (!$value || strpos($value, '0000-00-00') === 0) {
            return '-';
        }
        $ts = strtotime($value);
        return $ts ? date($format, $ts) : '-';
    }
}

if (!function_exists('format_datetime')) {
    function format_datetime(?string $value): string
    {
        return format_date($value, 'd M Y, h:i A');
    }
}

if (!function_exists('time_ago')) {
    function time_ago(?string $value): string
    {
        $ts = $value ? strtotime($value) : false;
        if (!$ts) {
            return '';
        }
        $diff = time() - $ts;
        if ($diff < 60)      return 'just now';
        if ($diff < 3600)    return floor($diff / 60) . ' min ago';
        if ($diff < 86400)   return floor($diff / 3600) . ' h ago';
        if ($diff < 604800)  return floor($diff / 86400) . ' d ago';
        return date('d M Y', $ts);
    }
}

if (!function_exists('initials')) {
    function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $letters = '';
        foreach ($parts as $part) {
            if ($part !== '' && ctype_alpha($part[0])) {
                $letters .= strtoupper($part[0]);
            }
            if (strlen($letters) === 2) {
                break;
            }
        }
        return $letters !== '' ? $letters : 'U';
    }
}

if (!function_exists('role_label')) {
    function role_label(?string $role): string
    {
        $labels = [
            'Student'             => 'Student',
            'Teacher'             => 'Teacher',
            'Parent'              => 'Parent',
            'Admin'               => 'Administrator',
            'AcademicCoordinator' => 'Academic Coordinator',
        ];
        return $labels[$role] ?? (string) $role;
    }
}

if (!function_exists('status_badge')) {
    /**
     * Consistent coloured badge for any status value. Maps common words to
     * the five semantic colours so every portal shows statuses the same way.
     */
    function status_badge(?string $status, ?string $label = null): string
    {
        $value = strtolower((string) $status);
        $map = [
            'success' => ['active', 'paid', 'approved', 'completed', 'confirmed', 'present', 'published', 'graded', 'open', 'submitted'],
            'warning' => ['pending', 'planned', 'draft', 'late', 'in_progress', 'scheduled', 'proposed', 'not_started'],
            'danger'  => ['suspended', 'failed', 'rejected', 'declined', 'cancelled', 'absent', 'overdue', 'withdrawn', 'expired', 'closed', 'refunded'],
            'info'    => ['inactive', 'archived', 'excused', 'ongoing'],
        ];
        // A tone name can also be passed directly: status_badge('danger', 'Overdue').
        $tone = in_array($value, ['success', 'warning', 'danger', 'info', 'neutral'], true) ? $value : 'neutral';
        foreach ($map as $color => $words) {
            if (in_array($value, $words, true)) {
                $tone = $color;
                break;
            }
        }
        $text = $label ?? ucwords(str_replace('_', ' ', (string) $status));
        return '<span class="badge badge-' . $tone . '">' . e($text) . '</span>';
    }
}

if (!function_exists('app_log')) {
    /** Append a line to storage/logs/app.log (never shown to users). */
    function app_log(string $level, string $message): void
    {
        $dir = BASE_PATH . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = sprintf("[%s] %s: %s\n", date('Y-m-d H:i:s'), strtoupper($level), $message);
        @file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('inline_safe_mime')) {
    /**
     * Can an uploaded file of this MIME type be shown inside the browser?
     * HTML, SVG and scripts must always be downloaded instead, otherwise an
     * uploaded file could run JavaScript on the LearnFlow origin.
     */
    function inline_safe_mime(string $mime): bool
    {
        return preg_match('~^(application/pdf|image/(png|jpe?g|gif|webp)|video/|audio/|text/plain)~', $mime) === 1;
    }
}

if (!function_exists('client_ip')) {
    function client_ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }
}

if (!function_exists('abort')) {
    /**
     * Stop with an error page (403, 404, 419, 500).
     * 419 "Page expired" (CSRF failure) is not a standard HTTP status; Apache
     * would turn it into 500, so it is sent as 403.
     */
    function abort(int $code, string $message = ''): void
    {
        http_response_code($code === 419 ? 403 : $code);
        $titles = [
            403 => 'Access denied',
            404 => 'Page not found',
            419 => 'Page expired',
            500 => 'Something went wrong',
        ];
        $title = $titles[$code] ?? 'Error';
        if ($message === '') {
            $messages = [
                403 => 'You do not have permission to view this page.',
                404 => 'The page or record you are looking for does not exist.',
                419 => 'Your form session expired. Please go back, refresh the page and try again.',
                500 => 'An unexpected error occurred. The problem has been logged.',
            ];
            $message = $messages[$code] ?? '';
        }
        require BASE_PATH . '/includes/partials/error_page.php';
        exit();
    }
}
