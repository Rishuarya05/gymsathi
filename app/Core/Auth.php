<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    private const MAX_ATTEMPTS = 5;      // per login + IP
    private const LOCK_MINUTES = 15;
    private const MAX_PER_IP = 25;       // wrong passwords from one connection, whichever accounts they try
    private const MAX_PER_LOGIN = 20;    // wrong passwords for one account, from anywhere

    /** What each role may do. The owner can do everything. */
    private const PERMISSIONS = [
        'owner'        => ['*'],
        'manager'      => ['dashboard', 'members.view', 'members.manage', 'members.remove', 'payments.collect', 'payments.void',
                           'plans.manage', 'requests.manage', 'reports.view', 'reminders.send', 'members.adjust', 'discounts.any',
                           'expenses.manage', 'coach.manage'],
        'receptionist' => ['dashboard', 'members.view', 'members.manage', 'payments.collect', 'requests.manage', 'reminders.send'],
        'trainer'      => ['dashboard', 'members.view', 'coach.manage'],
    ];

    public const ROLE_LABELS = [
        'super_admin'  => 'Platform admin',
        'owner'        => 'Owner',
        'manager'      => 'Manager',
        'receptionist' => 'Receptionist',
        'trainer'      => 'Trainer',
    ];

    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = $_SESSION['uid'] ?? null;
            if ($id) {
                self::$user = DB::fetch("SELECT * FROM users WHERE id = ? AND status = 'active'", [$id]);
                if (self::$user && isset($_SESSION['pw']) && !hash_equals($_SESSION['pw'], self::fingerprint(self::$user))) {
                    self::$user = null; // the password was changed somewhere else: sign out here
                }
                if (!self::$user) {
                    unset($_SESSION['uid']);
                }
            }
        }
        return self::$user;
    }

    /** Command-line tools only (tests, maintenance): act as this user without a browser session. */
    public static function actAs(?array $user): void
    {
        if (PHP_SAPI !== 'cli') {
            throw new \LogicException('actAs() is only for command-line tools.');
        }
        self::$user = $user;
        self::$loaded = true;
        Tenant::refresh();
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        return self::user() ? (int) self::user()['id'] : null;
    }

    public static function gymId(): ?int
    {
        $u = self::user();
        return $u && $u['gym_id'] !== null ? (int) $u['gym_id'] : null;
    }

    public static function role(): ?string
    {
        return self::user()['role'] ?? null;
    }

    public static function isSuperAdmin(): bool
    {
        return self::role() === 'super_admin';
    }

    public static function can(string $permission): bool
    {
        $role = self::role();
        if ($role === null || $role === 'super_admin') {
            return false; // the platform admin does not act inside a gym
        }
        $allowed = self::PERMISSIONS[$role] ?? [];
        return in_array('*', $allowed, true) || in_array($permission, $allowed, true);
    }

    /**
     * Try to sign in with email or 10-digit mobile. Returns null on success,
     * or a message explaining why not.
     */
    public static function attempt(string $login, string $password): ?string
    {
        $login = mb_substr(mb_strtolower(trim($login)), 0, 160); // fits login_attempts.identifier
        $ip = Request::ip();

        $recent = (int) DB::value(
            'SELECT COUNT(*) FROM login_attempts WHERE identifier = ? AND ip = ? AND attempted_at > ?',
            [$login, $ip, date('Y-m-d H:i:s', time() - self::LOCK_MINUTES * 60)]
        );
        if ($recent >= self::MAX_ATTEMPTS || self::tooMany('ip', $ip, self::MAX_PER_IP) || self::tooMany('identifier', $login, self::MAX_PER_LOGIN)) {
            return 'Too many wrong attempts. Please wait ' . self::LOCK_MINUTES . ' minutes and try again.';
        }

        if (str_contains($login, '@')) {
            $user = DB::fetch('SELECT * FROM users WHERE email = ?', [$login]);
        } else {
            $phone = normalize_phone($login);
            $user = $phone ? DB::fetch('SELECT * FROM users WHERE phone = ?', [$phone]) : null;
        }

        if (!$user || !password_verify($password, $user['password_hash'])) {
            DB::insert('login_attempts', ['identifier' => $login, 'ip' => $ip, 'attempted_at' => now()]);
            return 'That email/mobile and password don’t match.';
        }
        if ($user['status'] !== 'active') {
            return 'This account has been disabled. Please contact your gym owner.';
        }
        if ($user['gym_id'] !== null) {
            $gymStatus = DB::value('SELECT status FROM gyms WHERE id = ?', [$user['gym_id']]);
            if ($gymStatus === 'suspended') {
                return 'This gym account is suspended. Please contact ' . config('support_name') . '.';
            }
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
        }
        DB::query('DELETE FROM login_attempts WHERE identifier = ? AND ip = ?', [$login, $ip]);
        self::login($user);
        return null;
    }

    /** @param 'ip'|'identifier' $by */
    private static function tooMany(string $by, string $value, int $max): bool
    {
        return (int) DB::value("SELECT COUNT(*) FROM login_attempts WHERE {$by} = ? AND identifier NOT IN ('signup', 'enquiry') AND attempted_at > ?",
            [$value, date('Y-m-d H:i:s', time() - self::LOCK_MINUTES * 60)]) >= $max;
    }

    /** Public forms that make things (sign-up, enquiries): how many one connection may send in a day. */
    public static function allowed(string $what, int $perDay): bool
    {
        $n = (int) DB::value('SELECT COUNT(*) FROM login_attempts WHERE identifier = ? AND ip = ? AND attempted_at > ?', [$what, Request::ip(), date('Y-m-d H:i:s', time() - 86400)]);
        if ($n >= $perDay) {
            return false;
        }
        DB::insert('login_attempts', ['identifier' => $what, 'ip' => Request::ip(), 'attempted_at' => now()]);
        return true;
    }

    public static function login(array $user): void
    {
        Session::regenerate(); // prevents session fixation
        $_SESSION['uid'] = (int) $user['id'];
        $_SESSION['pw'] = self::fingerprint(DB::fetch('SELECT password_hash FROM users WHERE id = ?', [$user['id']]));
        DB::update('users', ['last_login_at' => now()], 'id = ?', [$user['id']]);
        self::$user = null;
        self::$loaded = false;
    }

    /** Changes when the password does, so old sign-ins stop working after a reset. */
    private static function fingerprint(array $user): string
    {
        return substr(hash('sha256', (string) $user['password_hash']), 0, 24);
    }

    public static function setPassword(int $userId, string $password): void
    {
        DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$userId]);
        if (($_SESSION['uid'] ?? null) === $userId) { // stay signed in here, sign out everywhere else
            $_SESSION['pw'] = self::fingerprint(DB::fetch('SELECT password_hash FROM users WHERE id = ?', [$userId]));
        }
    }

    public static function logout(): void
    {
        Session::destroy();
        self::$user = null;
        self::$loaded = true;
    }
}
