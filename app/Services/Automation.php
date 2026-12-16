<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** What the gym lets the system do by itself. The owner can switch each one off. */
final class Automation
{
    public const DEFAULTS = [
        'approve' => false, // people who fill the join form become members without anyone accepting them
        'pay'     => true,  // a bank alert with the same amount confirms the payment
        'voice'   => true,  // the computer says each payment out loud
        'summary' => true,  // the day's numbers on the owner's phone every evening
    ];

    /** @return array{approve:bool,pay:bool,voice:bool,summary:bool} */
    public static function config(array $gym): array
    {
        $saved = self::settings($gym)['auto'] ?? [];
        return array_map('boolval', array_replace(self::DEFAULTS, array_intersect_key(is_array($saved) ? $saved : [], self::DEFAULTS)));
    }

    public static function on(array $gym, string $what): bool
    {
        return self::config($gym)[$what];
    }

    public static function settings(array $gym): array
    {
        return json_decode((string) ($gym['settings'] ?? ''), true) ?: [];
    }

    /** The private address the gym's phone sends bank alerts to. Made on first use. */
    public static function alertUrl(array $gym, bool $renew = false): string
    {
        $secret = self::settings($gym)['hook'] ?? '';
        if (!is_string($secret) || $secret === '' || $renew) {
            $secret = b64url_encode(random_bytes(18));
            Settings::setFor((int) $gym['id'], ['hook' => $secret]);
        }
        return full_url('/hook/pay/' . $gym['id'] . '/' . $secret);
    }

    public static function gymForAlert(string $gymId, string $secret): ?array
    {
        $gym = ctype_digit($gymId) ? DB::fetch("SELECT * FROM gyms WHERE id = ? AND status <> 'suspended'", [(int) $gymId]) : null;
        $known = $gym ? (string) (self::settings($gym)['hook'] ?? '') : '';
        return $known !== '' && hash_equals($known, $secret) ? $gym : null;
    }
}
