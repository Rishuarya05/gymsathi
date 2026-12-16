<?php
declare(strict_types=1);

namespace App\Core;

/**
 * The gym the signed-in user belongs to, and the state of its subscription.
 *
 * Access states:
 *   ok        – trial or paid period running
 *   grace     – period ended, a few grace days left (full access + red banner)
 *   readonly  – grace over: data visible, nothing can be changed
 *   suspended – blocked by the platform admin
 */
final class Tenant
{
    private static ?array $gym = null;
    private static ?int $acting = null;

    /**
     * Do some work for a gym with nobody signed in: a join form that approves itself,
     * a bank alert that confirms a payment, a door check-in. Everything inside is limited to that gym.
     */
    public static function run(array $gym, callable $work): mixed
    {
        $before = [self::$acting, self::$gym];
        self::$acting = (int) $gym['id'];
        self::$gym = $gym;
        try {
            return $work();
        } finally {
            [self::$acting, self::$gym] = $before;
        }
    }

    /** The gym being worked on, or null outside any gym. */
    public static function currentId(): ?int
    {
        return self::$acting ?? Auth::gymId();
    }

    public static function gym(): ?array
    {
        if (self::$gym === null && self::currentId() !== null) {
            self::$gym = DB::fetch('SELECT * FROM gyms WHERE id = ?', [self::currentId()]);
        }
        return self::$gym;
    }

    public static function id(): int
    {
        $id = self::currentId();
        if ($id === null) {
            throw new \RuntimeException('No gym in the current session.');
        }
        return $id;
    }

    public static function refresh(): void
    {
        self::$gym = null;
    }

    /** Last day the gym has paid (or trial) access. */
    public static function periodEnd(?array $gym = null): ?string
    {
        $gym ??= self::gym();
        if (!$gym) {
            return null;
        }
        return $gym['status'] === 'trial' ? $gym['trial_ends_at'] : ($gym['subscription_ends_at'] ?: $gym['trial_ends_at']);
    }

    /** Days left in the current period (negative once it has ended). */
    public static function daysLeft(?array $gym = null): ?int
    {
        $end = self::periodEnd($gym);
        return $end === null ? null : days_between(today(), $end);
    }

    public static function access(?array $gym = null): string
    {
        $gym ??= self::gym();
        if (!$gym) {
            return 'ok';
        }
        if ($gym['status'] === 'suspended') {
            return 'suspended';
        }
        $left = self::daysLeft($gym);
        if ($left === null || $left >= 0) {
            return 'ok';
        }
        return -$left <= (int) config('grace_days', 5) ? 'grace' : 'readonly';
    }

    public static function isReadOnly(): bool
    {
        return in_array(self::access(), ['readonly', 'suspended'], true);
    }

    /** How many more members the gym's plan has room for; null = no limit. */
    public static function memberRoom(): ?int
    {
        $max = DB::value('SELECT max_members FROM saas_plans WHERE id = ?', [self::gym()['saas_plan_id']]);
        return $max === null || $max === false ? null : max(0, (int) $max - (int) DB::value('SELECT COUNT(*) FROM members WHERE gym_id = ? AND is_archived = 0', [self::id()]));
    }

    public const FULL = 'Your plan is full. Remove members who have left, or move to a bigger plan in Subscription.';

    /** A gym-level setting from the JSON settings column. */
    public static function setting(string $key, mixed $default = null): mixed
    {
        $settings = json_decode((string) (self::gym()['settings'] ?? ''), true) ?: [];
        return $settings[$key] ?? $default;
    }
}
