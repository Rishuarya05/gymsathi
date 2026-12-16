<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Request;
use App\Core\Tenant;

/**
 * Who is in the gym, without anyone scanning anything.
 *
 * A small program on the front-desk computer looks at which phones are on the gym's Wi-Fi. A member connects
 * their phone once, from their own page. After that, walking in is enough: their visit is written down.
 * Phones that nobody connected are ignored, and a phone's real Wi-Fi address never leaves the gym:
 * the program sends a one-way code of it.
 */
final class Presence
{
    private const SAME_VISIT = 3 * 3600;  // seen again within 3 hours = still the same visit
    private const AWAY = 2 * 3600;        // a phone gone for 2 hours and back = a new visit
    private const IN_GYM = 75 * 60;       // someone let in at the desk counts as inside this long
    private const PHONE_GONE = 12 * 60;   // a phone not seen for this long has left

    /** The private key the helper program uses. Made on first use. */
    public static function secret(array $gym, bool $renew = false): string
    {
        $s = Settings::allFor((int) $gym['id'])['wifi_key'] ?? '';
        if (!is_string($s) || $s === '' || $renew) {
            $s = b64url_encode(random_bytes(18));
            Settings::setFor((int) $gym['id'], ['wifi_key' => $s, 'wifi_seen_at' => 0, 'wifi_ip' => '', 'wifi_desk' => '']);
        }
        return $s;
    }

    public static function gymForKey(string $gymId, string $key): ?array
    {
        $gym = ctype_digit($gymId) ? DB::fetch("SELECT * FROM gyms WHERE id = ? AND status <> 'suspended'", [(int) $gymId]) : null;
        $known = $gym ? (string) (Automation::settings($gym)['wifi_key'] ?? '') : '';
        return $known !== '' && hash_equals($known, $key) ? $gym : null;
    }

    /** Is the helper program running right now? */
    public static function running(array $gym): bool
    {
        return time() - (int) (Automation::settings($gym)['wifi_seen_at'] ?? 0) < 600;
    }

    /** This visitor is on the gym's own internet connection, so their phone can be connected now. */
    public static function visitorIsAtGym(array $gym): bool
    {
        $s = Automation::settings($gym);
        return self::running($gym) && !empty($s['wifi_desk']) && ($s['wifi_ip'] ?? '') === Request::ip();
    }

    /** A one-time note for the helper program that says which member this phone belongs to. */
    public static function ticket(array $gym, array $member): string
    {
        $body = $member['id'] . '.' . (time() + 600);
        return $body . '.' . substr(hash_hmac('sha256', 'wifi:' . $body, self::secret($gym)), 0, 32);
    }

    public static function readTicket(array $gym, string $ticket): ?int
    {
        if (!preg_match('/^(\d{1,10})\.(\d{10})\.([a-f0-9]{32})$/', $ticket, $m) || (int) $m[2] < time()) {
            return null;
        }
        $good = substr(hash_hmac('sha256', "wifi:{$m[1]}.{$m[2]}", self::secret($gym)), 0, 32);
        return hash_equals($good, $m[3]) ? (int) $m[1] : null;
    }

    /** @param list<string> $hashes phones on the Wi-Fi now. Returns how many members just walked in. */
    public static function seen(array $gym, array $hashes): int
    {
        $g = (int) $gym['id'];
        $hashes = array_slice(array_values(array_unique(array_filter($hashes, static fn($h) => is_string($h) && preg_match('/^[a-f0-9]{64}$/', $h)))), 0, 500);
        if (!$hashes) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($hashes), '?'));
        $rows = DB::fetchAll("SELECT d.last_seen_at AS seen_before, m.* FROM devices d JOIN members m ON m.id = d.member_id WHERE d.gym_id = ? AND m.is_archived = 0 AND d.device_hash IN ({$in})", [$g, ...$hashes]);
        if (!$rows) {
            return 0;
        }
        DB::query("UPDATE devices SET last_seen_at = ? WHERE gym_id = ? AND device_hash IN ({$in})", [now(), $g, ...$hashes]);
        $new = 0;
        $still = []; // seen a little while ago: they never left
        foreach ($rows as $r) {
            $still[$r['id']] = ($still[$r['id']] ?? false) || ($r['seen_before'] && strtotime($r['seen_before']) > time() - self::AWAY);
        }
        foreach (array_column($rows, null, 'id') as $member) {
            $new += !$still[$member['id']] && self::visit($gym, $member, 'wifi') ? 1 : 0;
        }
        return $new;
    }

    /** Write down a visit, once per visit. Returns false if they are already in. */
    public static function visit(array $gym, array $member, string $method, ?int $by = null): bool
    {
        $g = (int) $gym['id'];
        $recent = DB::value('SELECT 1 FROM attendance WHERE gym_id = ? AND member_id = ? AND checked_in_at > ? LIMIT 1', [$g, $member['id'], date('Y-m-d H:i:s', time() - self::SAME_VISIT)]);
        if ($recent) {
            return false;
        }
        $s = member_status($member);
        $ended = in_array($s['key'], ['expired', 'new'], true);
        DB::insert('attendance', ['gym_id' => $g, 'member_id' => $member['id'], 'checked_in_at' => now(), 'method' => $method, 'was_expired' => $ended ? 1 : 0, 'created_by' => $by]);
        if ($ended && $method === 'wifi') {
            Reminders::notifyStaff($g, [
                'title' => $member['name'] . ' came in without a running plan',
                'body'  => $s['key'] === 'new' ? 'They have no plan yet. Tap to start one.' : 'Their plan ended ' . relative_day($member['expires_on']) . '. Tap to renew.',
                'url'   => 'members/' . $member['id'] . '/renew',
                'tag'   => 'gs-door-' . $member['id'],
            ], ['urgency' => 'high', 'ttl' => 2 * 3600]);
        }
        return true;
    }

    private const INSIDE_SQL = "FROM members m WHERE m.gym_id = ? AND m.is_archived = 0 AND (
            EXISTS (SELECT 1 FROM devices d WHERE d.gym_id = m.gym_id AND d.member_id = m.id AND d.last_seen_at > ?)
         OR EXISTS (SELECT 1 FROM attendance a WHERE a.gym_id = m.gym_id AND a.member_id = m.id AND a.checked_in_at > ? AND a.method <> 'wifi'))";

    private static function insideParams(int $g): array
    {
        return [$g, date('Y-m-d H:i:s', time() - self::PHONE_GONE), date('Y-m-d H:i:s', time() - self::IN_GYM)];
    }

    public static function insideCount(int $g): int
    {
        return (int) DB::value('SELECT COUNT(*) ' . self::INSIDE_SQL, self::insideParams($g));
    }

    /** Today's visits, newest first. */
    public static function today(int $g, int $limit = 12): array
    {
        return DB::fetchAll(
            'SELECT a.checked_in_at, a.method, a.was_expired, m.id, m.id AS member_id, m.name, m.photo_path, m.expires_on, m.starts_on, m.due_amount
               FROM attendance a JOIN members m ON m.id = a.member_id WHERE a.gym_id = ? AND a.checked_in_at >= ? ORDER BY a.checked_in_at DESC LIMIT ' . $limit,
            [$g, today() . ' 00:00:00']
        );
    }

    /** Usual number of visits in each hour of the day, from the last 4 weeks. @return array<int,float> hour => visits */
    public static function usualHours(int $g): array
    {
        $rows = DB::fetchAll(
            'SELECT HOUR(checked_in_at) AS h, COUNT(*) AS n, COUNT(DISTINCT DATE(checked_in_at)) AS d FROM attendance
              WHERE gym_id = ? AND checked_in_at >= ? AND checked_in_at < ? GROUP BY h',
            [$g, add_days(today(), -28) . ' 00:00:00', today() . ' 00:00:00']
        );
        $days = (int) DB::value('SELECT COUNT(DISTINCT DATE(checked_in_at)) FROM attendance WHERE gym_id = ? AND checked_in_at >= ? AND checked_in_at < ?',
            [$g, add_days(today(), -28) . ' 00:00:00', today() . ' 00:00:00']);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['h']] = $days ? round((int) $r['n'] / $days, 1) : 0.0;
        }
        ksort($out);
        return $out;
    }

    /** "Quiet", "Busy" or "Very busy" compared with this gym's own usual peak; null while there is too little data. */
    public static function crowd(int $g): ?array
    {
        $peak = max(self::usualHours($g) ?: [0]);
        if ($peak < 3) {
            return null;
        }
        $n = self::insideCount($g);
        $share = $n / max(1, $peak * 1.25);
        return ['n' => $n, 'share' => min(1.0, $share), 'label' => $share < 0.35 ? 'Quiet right now' : ($share < 0.8 ? 'Busy right now' : 'Very busy right now')];
    }
}
