<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Each member gets a private link (/m/{token}) to see their plan, pay by UPI and
 * turn on reminders. The token is random and long enough that it can't be guessed.
 */
final class MemberLink
{
    public static function token(array $member): string
    {
        if (!empty($member['portal_token'])) {
            return $member['portal_token'];
        }
        // Another request may have just created one: only fill it if still empty, then read it back.
        DB::query(
            'UPDATE members SET portal_token = ? WHERE id = ? AND portal_token IS NULL',
            [b64url_encode(random_bytes(12)), $member['id']]
        );
        return (string) DB::value('SELECT portal_token FROM members WHERE id = ?', [$member['id']]);
    }

    /** Path for notifications, relative to the site root ("m/abc…"). */
    public static function path(array $member): string
    {
        return 'm/' . self::token($member);
    }

    public static function find(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{16,24}$/', $token)) {
            return null;
        }
        return DB::fetch('SELECT * FROM members WHERE portal_token = ? AND is_archived = 0', [$token]);
    }
}
