<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Tenant;

/** Numbers and the to-do list for the gym's front page. Every query is limited to the current gym. */
final class Dashboard
{
    private const ACTIVE = 'expires_on >= ? AND (starts_on IS NULL OR starts_on <= ?)';

    public static function stats(): array
    {
        $g = Tenant::id();
        $today = today();
        $soon = add_days($today, (int) config('expiring_days', 7));
        $monthStart = date('Y-m-01');
        $lastStart = date('Y-m-01', strtotime('first day of last month'));
        // same number of days into last month, for a fair comparison
        $lastSame = min(add_days($lastStart, (int) date('j') - 1), date('Y-m-t', strtotime($lastStart)));

        $m = DB::fetch(
            'SELECT COALESCE(SUM(' . self::ACTIVE . '), 0)        AS active,
                    COALESCE(SUM(expires_on BETWEEN ? AND ?), 0)  AS expiring,
                    COALESCE(SUM(expires_on < ? AND expires_on >= ?), 0) AS lapsed,
                    COALESCE(SUM(due_amount > 0), 0)              AS with_dues,
                    COALESCE(SUM(due_amount), 0)                  AS dues,
                    COALESCE(SUM(joined_on >= ?), 0)              AS joined,
                    COUNT(*)                                      AS total
               FROM members WHERE gym_id = ? AND is_archived = 0',
            [$today, $today, $today, $soon, $today, add_days($today, -30), $monthStart, $g]
        );
        $worth = (float) DB::value(
            'SELECT COALESCE(SUM(p.price), 0) FROM members m JOIN membership_plans p ON p.id = m.current_plan_id AND p.gym_id = m.gym_id
              WHERE m.gym_id = ? AND m.is_archived = 0 AND m.expires_on BETWEEN ? AND ?',
            [$g, $today, $soon]
        );
        $month = Money::totals($monthStart, $today);
        $day = Money::totals($today, $today);
        return [
            'active' => (int) $m['active'], 'expiring' => (int) $m['expiring'], 'lapsed' => (int) $m['lapsed'], 'with_dues' => (int) $m['with_dues'],
            'dues' => (float) $m['dues'], 'joined' => (int) $m['joined'], 'total' => (int) $m['total'], 'worth' => $worth,
            'today' => $day['in'], 'today_n' => $day['payments'],
            'month' => $month['in'], 'month_out' => $month['out'], 'month_profit' => $month['profit'],
            'last_same' => Money::totals($lastStart, $lastSame)['in'],
            'mine' => (float) DB::value("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE gym_id = ? AND status = 'completed' AND received_by = ? AND paid_at >= ?", [$g, Auth::id(), $today . ' 00:00:00']),
            'inside' => Presence::insideCount($g),
            'visits' => (int) DB::value('SELECT COUNT(*) FROM attendance WHERE gym_id = ? AND checked_in_at >= ?', [$g, $today . ' 00:00:00']),
        ];
    }

    /** Visits on each of the last $days days, also the empty ones. @return list<array{day:string, total:int}> */
    public static function visitsDaily(int $days): array
    {
        $from = add_days(today(), 1 - $days);
        $rows = array_column(DB::fetchAll('SELECT DATE(checked_in_at) AS d, COUNT(*) AS n FROM attendance WHERE gym_id = ? AND checked_in_at >= ? GROUP BY d', [Tenant::id(), $from . ' 00:00:00']), 'n', 'd');
        $out = [];
        for ($d = $from; $d <= today(); $d = add_days($d, 1)) {
            $out[] = ['day' => $d, 'total' => (int) ($rows[$d] ?? 0)];
        }
        return $out;
    }

    /** Money received in each of the last $months months, oldest first. */
    public static function monthlyCollections(int $months = 12): array
    {
        $from = date('Y-m-01', strtotime('first day of -' . ($months - 1) . ' months'));
        $rows = array_column(DB::fetchAll(
            "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS ym, SUM(amount) AS total FROM payments WHERE gym_id = ? AND status = 'completed' AND paid_at >= ? GROUP BY ym",
            [Tenant::id(), $from . ' 00:00:00']
        ), 'total', 'ym');
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $ts = strtotime('first day of -' . $i . ' months');
            $out[] = ['day' => date('Y-m-01', $ts), 'total' => (float) ($rows[date('Y-m', $ts)] ?? 0)];
        }
        return $out;
    }

    /**
     * What needs a person today, as a few plain sentences: "3 people want to join" with one button each.
     * @return list<array{icon:string, tone:string, title:string, text:string, go:array{0:string,1:string}}>
     */
    public static function jobs(array $gym, array $s): array
    {
        $g = (int) $gym['id'];
        $t = today();
        $out = [];
        $add = static function (string $icon, string $tone, string $title, string $text, string $label, string $url) use (&$out) {
            $out[] = ['icon' => $icon, 'tone' => $tone, 'title' => $title, 'text' => $text, 'go' => [$label, $url]];
        };
        $say = static fn(int $n, string $one, string $many): string => $n . ' ' . ($n === 1 ? $one : $many);
        $collect = Auth::can('payments.collect');
        if ($collect && $n = (int) DB::value("SELECT COUNT(*) FROM payment_claims WHERE gym_id = ? AND status = 'pending'", [$g])) {
            $add('indian-rupee', 'green', $say($n, 'member says they have paid', 'members say they have paid'), 'Check your UPI app, then confirm it.', 'Check', '/reminders#claims');
        }
        if (Auth::can('requests.manage')) {
            if ($n = (int) DB::value("SELECT COUNT(*) FROM join_requests WHERE gym_id = ? AND status = 'pending'", [$g])) {
                $add('user-plus', 'blue', $say($n, 'person is waiting to join', 'people are waiting to join'), 'They filled the form. Look at it and say yes.', 'See forms', '/requests');
            }
            if ($n = (int) DB::value("SELECT COUNT(*) FROM enquiries WHERE gym_id = ? AND status = 'open' AND follow_on <= ?", [$g, $t])) {
                $add('phone', 'blue', $say($n, 'person to call back', 'people to call back'), 'They asked about joining. Today is the day to call.', 'See who', '/enquiries');
            }
        }
        if ($s['expiring'] > 0) {
            $remind = Auth::can('reminders.send') && Reminders::waiting($g) > 0;
            $add('calendar-days', 'yellow', $say($s['expiring'], 'plan ends this week', 'plans end this week'), $remind ? 'Remind them now, so they renew on time.' : 'Talk to them when they come in.', $remind ? 'Remind' : 'See who', $remind ? '/reminders' : '/members?filter=expiring');
        }
        if ($collect && $s['with_dues'] > 0) {
            $p = (int) DB::value('SELECT COUNT(*) FROM members WHERE gym_id = ? AND is_archived = 0 AND due_amount > 0 AND pay_by <= ?', [$g, $t]);
            $add('wallet', 'red', $say($s['with_dues'], 'member still has to pay ', 'members still have to pay ') . money($s['dues']), $p ? $p . ' of them promised to pay by today.' : 'Part of their fee is left.', 'See who', '/members?filter=dues');
        }
        if ($collect && $s['lapsed'] > 0) {
            $add('rotate-ccw', 'red', $say($s['lapsed'], 'member has not renewed', 'members have not renewed'), $s['lapsed'] === 1 ? 'Their plan ended in the last 30 days.' : 'Their plans ended in the last 30 days.', 'See who', '/members?filter=expired');
        }
        if (Auth::can('reminders.send') && $n = count(Insights::slipping(50))) {
            $add('message-circle', 'yellow', $say($n, 'regular has stopped coming', 'regulars have stopped coming'), 'Their plan is running. A friendly message brings people back.', 'See who', '/members?filter=away');
        }
        if ($n = (int) DB::value('SELECT COUNT(*) FROM machine_faults f JOIN machines m ON m.id = f.machine_id WHERE f.gym_id = ? AND f.fixed_at IS NULL', [$g])) {
            $add('wrench', 'steel', $say($n, 'machine has a problem', 'machine problems'), 'Reported by a member.', 'Look', '/machines');
        }
        $b = array_filter(Insights::birthdays(1), static fn($m) => $m['in_days'] === 0);
        if ($b && Auth::can('reminders.send')) {
            $m = reset($b);
            $add('gift', 'green', count($b) === 1 ? $m['name'] . '’s birthday is today' : count($b) . ' birthdays today', 'Send a wish with one tap.', 'Wish', '/members/' . $m['id']);
        }
        return $out;
    }
}
