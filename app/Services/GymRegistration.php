<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Creates a brand-new gym account: gym, main branch, owner login, starter plans. */
final class GymRegistration
{
    /** Typical Bhagalpur prices — the owner edits them on day one. */
    public const STARTER_PLANS = [
        ['Monthly',     1,  'month', 800,  500],
        ['Quarterly',   3,  'month', 2100, 500],
        ['Half-yearly', 6,  'month', 3900, 0],
        ['Yearly',      12, 'month', 7000, 0],
    ];

    /**
     * @param array{gym_name:string, owner_name:string, phone:string, email:?string, city:?string, password:string} $in
     * @return int owner user id
     */
    public static function register(array $in): int
    {
        return DB::transaction(function () use ($in) {
            $proPlanId = DB::value("SELECT id FROM saas_plans WHERE name = 'Pro' LIMIT 1");

            $gymId = DB::insert('gyms', [
                'name'          => $in['gym_name'],
                'slug'          => self::uniqueSlug($in['gym_name']),
                'join_code'     => self::uniqueJoinCode(),
                'owner_name'    => $in['owner_name'],
                'phone'         => $in['phone'],
                'email'         => $in['email'] ?: null,
                'city'          => $in['city'] ?: null,
                'state'         => 'Bihar',
                'saas_plan_id'  => $proPlanId ?: null, // full features during trial
                'status'        => 'trial',
                'trial_ends_at' => add_days(today(), (int) config('trial_days', 14)),
                'settings'      => json_encode(['reminder_days' => [7, 3, 0]]),
                'created_at'    => now(),
            ]);

            DB::insert('branches', [
                'gym_id' => $gymId, 'name' => 'Main branch', 'phone' => $in['phone'], 'is_main' => 1, 'created_at' => now(),
            ]);

            $userId = DB::insert('users', [
                'gym_id'        => $gymId,
                'name'          => $in['owner_name'],
                'email'         => $in['email'] ?: null,
                'phone'         => $in['phone'],
                'password_hash' => password_hash($in['password'], PASSWORD_DEFAULT),
                'role'          => 'owner',
                'created_at'    => now(),
            ]);

            foreach (self::STARTER_PLANS as $i => [$name, $value, $unit, $price, $admission]) {
                DB::insert('membership_plans', [
                    'gym_id' => $gymId, 'name' => $name, 'duration_value' => $value, 'duration_unit' => $unit,
                    'price' => $price, 'admission_fee' => $admission, 'sort_order' => $i, 'created_at' => now(),
                ]);
            }

            audit('gym.registered', 'gym', $gymId, ['name' => $in['gym_name']], $gymId);
            return $userId;
        });
    }

    public static function uniqueSlug(string $name): string
    {
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-') ?: 'gym';
        $base = substr($base, 0, 120);
        $slug = $base;
        for ($i = 2; DB::value('SELECT 1 FROM gyms WHERE slug = ?', [$slug]); $i++) {
            $slug = $base . '-' . $i;
        }
        return $slug;
    }

    /** 6-character code without look-alike characters (no 0/O, 1/I/L). */
    public static function uniqueJoinCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (DB::value('SELECT 1 FROM gyms WHERE join_code = ?', [$code]));
        return $code;
    }
}
