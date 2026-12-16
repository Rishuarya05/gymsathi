<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Tenant;

/** Things worth knowing that nobody has to look for: who is slipping away, whose birthday it is, how the gym is doing. */
final class Insights
{
    private const AWAY_DAYS = 8; // a regular who hasn't come for this long

    /**
     * Members with a running plan who used to come and have stopped. They are the ones who won't renew,
     * so a message now is worth more than a reminder later.
     */
    public static function slipping(int $limit = 8): array
    {
        $since = date('Y-m-d H:i:s', strtotime('-' . self::AWAY_DAYS . ' days'));
        $rows = DB::fetchAll(
            "SELECT m.*, p.name AS plan_name, v.last_visit, v.visits FROM members m
               JOIN (SELECT member_id, MAX(checked_in_at) AS last_visit, COUNT(*) AS visits FROM attendance
                      WHERE gym_id = ? AND checked_in_at >= ? GROUP BY member_id HAVING visits >= 4 AND last_visit < ?) v ON v.member_id = m.id
               LEFT JOIN membership_plans p ON p.id = m.current_plan_id AND p.gym_id = m.gym_id
              WHERE m.gym_id = ? AND m.is_archived = 0 AND m.expires_on >= ? AND (m.paused_from IS NULL OR m.paused_from > ?)
              ORDER BY v.visits DESC, v.last_visit LIMIT " . $limit,
            [Tenant::id(), add_days(today(), -60) . ' 00:00:00', $since, Tenant::id(), today(), today()]
        );
        foreach ($rows as &$r) {
            $r['away'] = days_between($r['last_visit'], today());
        }
        return $rows;
    }

    public static function slippingText(array $gym, array $m): string
    {
        return 'Hi ' . first_name($m['name']) . ' 👋' . "\n" . 'We haven’t seen you at ' . $gym['name'] . ' for ' . (int) $m['away'] . ' days. Everything okay?'
            . "\n" . 'Your plan is running till ' . fmt_date($m['expires_on'], 'j M') . ', so come in whenever you can. See you soon 💪';
    }

    /** Birthdays in the next $days days. */
    public static function birthdays(int $days = 7): array
    {
        $want = [];
        for ($i = 0; $i < $days; $i++) {
            $want[date('m-d', strtotime("+{$i} days"))] = $i;
        }
        $rows = DB::fetchAll(
            "SELECT * FROM members WHERE gym_id = ? AND is_archived = 0 AND dob IS NOT NULL AND expires_on >= ? AND DATE_FORMAT(dob, '%m-%d') IN (" . implode(',', array_fill(0, count($want), '?')) . ')',
            [Tenant::id(), add_days(today(), -60), ...array_keys($want)]
        );
        foreach ($rows as &$r) {
            $r['in_days'] = $want[substr($r['dob'], 5)];
            $r['turns'] = (int) date('Y', strtotime('+' . $r['in_days'] . ' days')) - (int) substr($r['dob'], 0, 4);
        }
        unset($r);
        usort($rows, static fn($a, $b) => $a['in_days'] <=> $b['in_days']);
        return $rows;
    }

    /** Running members on each plan, biggest first. */
    public static function planMix(): array
    {
        return DB::fetchAll(
            'SELECT COALESCE(p.name, \'Other\') AS name, COUNT(*) AS n FROM members m LEFT JOIN membership_plans p ON p.id = m.current_plan_id AND p.gym_id = m.gym_id
              WHERE m.gym_id = ? AND m.is_archived = 0 AND m.expires_on >= ? AND (m.starts_on IS NULL OR m.starts_on <= ?) GROUP BY p.id, p.name ORDER BY n DESC LIMIT 6',
            [Tenant::id(), today(), today()]
        );
    }

    /** Members at the end of each of the last $n months, for the small line on the dashboard. @return list<int> */
    public static function activeTrend(int $n = 8): array
    {
        $days = [];
        for ($i = $n - 1; $i >= 1; $i--) {
            $days[] = date('Y-m-t', strtotime("first day of -{$i} months"));
        }
        $days[] = today();
        $sql = implode(', ', array_map(static fn($i) => "COUNT(DISTINCT CASE WHEN s.start_date <= ? AND s.valid_till >= ? THEN s.member_id END) AS d{$i}", array_keys($days)));
        $row = DB::fetch("SELECT {$sql} FROM memberships s WHERE s.gym_id = ? AND s.status = 'active'", [...array_merge(...array_map(static fn($d) => [$d, $d], $days)), Tenant::id()]);
        return array_map('intval', array_values($row));
    }

    /** Dues someone promised to clear today or earlier. */
    public static function promised(int $limit = 8): array
    {
        return DB::fetchAll('SELECT * FROM members WHERE gym_id = ? AND is_archived = 0 AND due_amount > 0 AND pay_by IS NOT NULL AND pay_by <= ? ORDER BY pay_by LIMIT ' . $limit, [Tenant::id(), today()]);
    }

    /** This member's month, for their own page. */
    public static function report(int $g, int $memberId): array
    {
        $from = add_days(today(), -119) . ' 00:00:00';
        $days = array_column(DB::fetchAll('SELECT DISTINCT DATE(checked_in_at) AS d FROM attendance WHERE gym_id = ? AND member_id = ? AND checked_in_at >= ? ORDER BY d DESC', [$g, $memberId, $from]), 'd');
        $month = date('Y-m');
        $last = date('Y-m', strtotime('first day of last month'));
        $in = static fn(string $ym): int => count(array_filter($days, static fn($d) => str_starts_with($d, $ym)));
        // weeks in a row with at least 3 visits, counting back from this week
        $weeks = [];
        foreach ($days as $d) {
            $weeks[date('o-W', strtotime($d))] = ($weeks[date('o-W', strtotime($d))] ?? 0) + 1;
        }
        $streak = 0;
        for ($i = 0; $i < 17; $i++) {
            $n = $weeks[date('o-W', strtotime("-{$i} weeks"))] ?? 0;
            if ($n >= 3) {
                $streak++;
            } elseif ($i > 0) {
                break;
            }
        }
        return ['days' => $days, 'this' => $in($month), 'last' => $in($last), 'streak' => $streak];
    }
}
