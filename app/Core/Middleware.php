<?php
declare(strict_types=1);

namespace App\Core;

final class Middleware
{
    public static function handle(string $name): void
    {
        [$name, $arg] = array_pad(explode(':', $name, 2), 2, null);

        match ($name) {
            'nocsrf' => null, // see Router: called by a machine that proves itself with a secret
            'guest' => self::guest(),
            'auth'  => self::auth(),
            'gym'   => self::gym(),
            'admin' => self::admin(),
            'can'   => self::can((string) $arg),
            default => throw new \LogicException("Unknown middleware {$name}"),
        };
    }

    private static function guest(): void
    {
        if (Auth::check()) {
            redirect(Auth::isSuperAdmin() ? '/admin' : '/dashboard');
        }
    }

    private static function auth(): void
    {
        if (!Auth::check()) {
            // Only remember real pages: not form posts, photos or background requests
            $path = Request::path();
            if (!Request::isPost() && !Request::expectsJson() && !str_starts_with($path, '/media/') && $path !== '/reminders/tick') {
                Session::put('intended', $path);
            }
            redirect('/login');
        }
    }

    /** Signed in as a gym user, and the gym is allowed in. Blocks changes when read-only. */
    private static function gym(): void
    {
        self::auth();
        if (Auth::isSuperAdmin()) {
            redirect('/admin');
        }
        $gym = Tenant::gym();
        if (!$gym || $gym['status'] === 'suspended') {
            Auth::logout();
            Session::start();
            flash('error', 'This gym account is suspended. Please contact ' . config('support_name') . '.');
            redirect('/login');
        }
        if (Request::isPost() && Tenant::isReadOnly()) {
            $message = 'Your subscription has ended, so changes are paused. Your data is safe — renew to continue.';
            if (Request::expectsJson()) {
                json_response(['ok' => false, 'error' => $message], 403);
            }
            flash('error', $message);
            back();
        }
    }

    private static function admin(): void
    {
        self::auth();
        if (!Auth::isSuperAdmin()) {
            throw new HttpException(403);
        }
    }

    private static function can(string $permission): void
    {
        if (!Auth::can($permission)) {
            throw new HttpException(403, 'You don’t have permission to do that. Ask the gym owner.');
        }
    }
}
