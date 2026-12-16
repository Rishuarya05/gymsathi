<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Session + one-request "flash" data (success messages, validation errors, old input).
 */
final class Session
{
    private const LIFETIME = 60 * 60 * 24 * 7; // stay signed in for 7 days on the front-desk device

    /** Flash data that arrived from the previous request. */
    private static array $flash = [];

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) self::LIFETIME);
        session_save_path(STORAGE_PATH . '/sessions');
        session_name('gs_session');
        session_set_cookie_params([
            'lifetime' => self::LIFETIME,
            'path'     => (Request::basePath() ?: '') . '/',
            'httponly' => true,
            'secure'   => Request::isHttps(),
            'samesite' => 'Lax',
        ]);
        session_start();

        // A message waits for the page a person is looking at. Photos, live checks and pages fetched
        // ahead of a click run in the background and must not use it up.
        $for = $_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document';
        $ahead = str_contains($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? '', 'prefetch');
        if ($for !== 'document' || $ahead || Request::expectsJson()) {
            return;
        }
        self::$flash = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** Store a value for the NEXT request only. */
    public static function flash(string $key, mixed $value): void
    {
        $_SESSION['_flash'][$key] = $value;
        if ($key === 'toast' || $key === 'errors') {
            $_SESSION['_flash']['names'] = \App\Services\Lang::names();
        }
    }

    /** Read a value flashed by the previous request. */
    public static function getFlash(string $key, mixed $default = null): mixed
    {
        return self::$flash[$key] ?? $default;
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }
}
