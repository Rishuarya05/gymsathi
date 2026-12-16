<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    private static ?string $base = null;

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }

    /** URL prefix the app lives under, e.g. "/gymownership" on XAMPP, "" on a real domain. */
    public static function basePath(): string
    {
        if (self::$base === null) {
            // PHP's own server (start.bat) puts the page address in SCRIPT_NAME for paths with a dot,
            // like /m/…/manifest.json; it always runs at the top of the address anyway
            $script = PHP_SAPI === 'cli-server' ? '/index.php' : ($_SERVER['SCRIPT_NAME'] ?? '/index.php');
            $dir = str_replace('\\', '/', dirname($script));
            $dir = preg_replace('#/public$#', '', $dir);
            self::$base = rtrim((string) $dir, '/');
        }
        return self::$base;
    }

    /** Path inside the app, always starting with "/" and without trailing slash. */
    public static function path(): string
    {
        $uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $base = self::basePath();
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        if (str_starts_with($uri, '/public/')) {
            $uri = substr($uri, 7);
        }
        return '/' . trim($uri, '/');
    }

    /** One form/URL value, trimmed. A list (name[]=…) where one value is expected counts as missing. */
    public static function input(string $key, mixed $default = null): mixed
    {
        $v = $_POST[$key] ?? $_GET[$key] ?? $default;
        return is_string($v) ? trim($v) : (is_array($v) ? $default : $v);
    }

    public static function query(string $key, mixed $default = null): mixed
    {
        $v = $_GET[$key] ?? $default;
        return is_string($v) ? trim($v) : (is_array($v) ? $default : $v);
    }

    /**
     * Run once per request, before anything reads input: makes every incoming text
     * valid UTF-8 and removes invisible control characters (keeps tabs and new lines),
     * so broken or hostile bytes can never reach the database or the pages.
     */
    public static function sanitizeInput(): void
    {
        $clean = static function (mixed $v) use (&$clean): mixed {
            if (is_array($v)) {
                return array_map($clean, $v);
            }
            if (!is_string($v)) {
                return $v;
            }
            $v = mb_scrub($v, 'UTF-8');
            return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
        };
        $_GET = $clean($_GET);
        $_POST = $clean($_POST);
    }

    /** All POST fields, trimmed. */
    public static function all(): array
    {
        return array_map(static fn($v) => is_string($v) ? trim($v) : $v, $_POST);
    }

    public static function file(string $key): ?array
    {
        $f = $_FILES[$key] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        return $f;
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }

    /** Absolute URL of the site root, e.g. https://gymsathi.in or http://localhost/gymownership */
    public static function origin(): string
    {
        $scheme = self::isHttps() ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . self::basePath();
    }

    public static function expectsJson(): bool
    {
        return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    }
}
