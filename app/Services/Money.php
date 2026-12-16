<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Tenant;

/** Money in, money out, what each person should have in the cash box, and what is likely to come next. */
final class Money
{
    public const CATEGORIES = ['Rent', 'Salary', 'Electricity', 'Water', 'Cleaning', 'Repairs', 'Equipment', 'Marketing', 'Supplements stock', 'Internet & phone', 'Other'];

    private static function span(string $from, string $to): array
    {
        return [Tenant::id(), $from . ' 00:00:00', add_days($to, 1) . ' 00:00:00'];
    }

    /** @return array{fees:float, sales:float, in:float, out:float, profit:float, payments:int} */
    public static function totals(string $from, string $to): array
    {
        $p = DB::fetch("SELECT COALESCE(SUM(amount), 0) AS t, COUNT(*) AS n FROM payments WHERE gym_id = ? AND status = 'completed' AND paid_at >= ? AND paid_at < ?", self::span($from, $to));
        $s = (float) DB::value('SELECT COALESCE(SUM(amount), 0) FROM sales WHERE gym_id = ? AND voided_at IS NULL AND sold_at >= ? AND sold_at < ?', self::span($from, $to));
        $out = (float) DB::value('SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE gym_id = ? AND voided_at IS NULL AND spent_on >= ? AND spent_on <= ?', [Tenant::id(), $from, $to]);
        $fees = (float) $p['t'];
        return ['fees' => $fees, 'sales' => $s, 'in' => $fees + $s, 'out' => $out, 'profit' => $fees + $s - $out, 'payments' => (int) $p['n']];
    }

    /** Fees and shop sales together. @return array<string,float> method => amount */
    public static function byMethod(string $from, string $to): array
    {
        $out = [];
        foreach (DB::fetchAll(
            "SELECT method, SUM(amount) AS t FROM (
                SELECT method, amount FROM payments WHERE gym_id = ? AND status = 'completed' AND paid_at >= ? AND paid_at < ?
                UNION ALL SELECT method, amount FROM sales WHERE gym_id = ? AND voided_at IS NULL AND sold_at >= ? AND sold_at < ?) x
             GROUP BY method ORDER BY t DESC",
            [...self::span($from, $to), ...self::span($from, $to)]
        ) as $r) {
            $out[$r['method']] = (float) $r['t'];
        }
        return $out;
    }

    /** Every day in the span, also the empty ones. @return list<array{day:string, total:float}> */
    public static function daily(string $from, string $to): array
    {
        $rows = array_column(DB::fetchAll(
            "SELECT DATE(paid_at) AS d, SUM(amount) AS t FROM payments WHERE gym_id = ? AND status = 'completed' AND paid_at >= ? AND paid_at < ? GROUP BY d",
            self::span($from, $to)
        ), 't', 'd');
        $out = [];
        for ($d = $from; $d <= $to; $d = add_days($d, 1)) {
            $out[] = ['day' => $d, 'total' => (float) ($rows[$d] ?? 0)];
        }
        return $out;
    }

    // ───────────── Cash box ─────────────

    /** Cash each person took and paid out on a day, with the count if it was done. */
    public static function cashBoxes(string $day): array
    {
        $g = Tenant::id();
        [$a, $b] = [$day . ' 00:00:00', add_days($day, 1) . ' 00:00:00'];
        return DB::fetchAll(
            "SELECT u.id, u.name, u.role, x.taken, x.spent, GREATEST(x.taken - x.spent, 0) AS expected, c.counted, c.expected AS closed_expected, c.note, c.created_at AS closed_at, b.name AS closed_by
               FROM users u
               JOIN (SELECT uid, SUM(t) AS taken, SUM(s) AS spent FROM (
                        SELECT received_by AS uid, amount AS t, 0 AS s FROM payments WHERE gym_id = ? AND status = 'completed' AND method = 'cash' AND paid_at >= ? AND paid_at < ?
                        UNION ALL SELECT sold_by, amount, 0 FROM sales WHERE gym_id = ? AND voided_at IS NULL AND method = 'cash' AND sold_at >= ? AND sold_at < ?
                        UNION ALL SELECT created_by, 0, amount FROM expenses WHERE gym_id = ? AND voided_at IS NULL AND method = 'cash' AND spent_on = ?) y
                      WHERE uid IS NOT NULL GROUP BY uid) x ON x.uid = u.id
               LEFT JOIN cash_closings c ON c.gym_id = u.gym_id AND c.user_id = u.id AND c.day = ?
               LEFT JOIN users b ON b.id = c.closed_by
              WHERE u.gym_id = ? ORDER BY u.name",
            [$g, $a, $b, $g, $a, $b, $g, $day, $day, $g]
        );
    }

    public static function closings(int $limit = 20): array
    {
        return DB::fetchAll(
            'SELECT c.*, u.name, b.name AS by_name FROM cash_closings c JOIN users u ON u.id = c.user_id LEFT JOIN users b ON b.id = c.closed_by
              WHERE c.gym_id = ? ORDER BY c.day DESC, c.id DESC LIMIT ' . $limit,
            [Tenant::id()]
        );
    }

    // ───────────── What comes next ─────────────

    /**
     * The next 30 days: plans that end, what they are worth, and how many usually renew here.
     * @return array{plans:int, worth:float, rate:?int, likely:float, dues:float}
     */
    public static function forecast(): array
    {
        $g = Tenant::id();
        $t = today();
        $next = DB::fetch(
            "SELECT COUNT(*) AS n, COALESCE(SUM(p.price), 0) AS worth FROM members m JOIN membership_plans p ON p.id = m.current_plan_id AND p.gym_id = m.gym_id
              WHERE m.gym_id = ? AND m.is_archived = 0 AND m.expires_on BETWEEN ? AND ?",
            [$g, $t, add_days($t, 30)]
        );
        // Of the plans that ended 15 to 180 days ago, how many were followed by another one within 15 days?
        $past = DB::fetch(
            "SELECT COUNT(*) AS n, COALESCE(SUM(EXISTS(SELECT 1 FROM memberships x WHERE x.gym_id = s.gym_id AND x.member_id = s.member_id AND x.status = 'active'
                                              AND x.id <> s.id AND x.start_date > s.start_date AND x.start_date <= s.valid_till + INTERVAL 15 DAY)), 0) AS kept
               FROM memberships s WHERE s.gym_id = ? AND s.status = 'active' AND s.valid_till BETWEEN ? AND ?",
            [$g, add_days($t, -180), add_days($t, -15)]
        );
        $rate = (int) $past['n'] >= 8 ? (int) round((int) $past['kept'] / (int) $past['n'] * 100) : null;
        return [
            'plans'  => (int) $next['n'],
            'worth'  => (float) $next['worth'],
            'rate'   => $rate,
            'likely' => round((float) $next['worth'] * ($rate ?? 100) / 100, -1),
            'dues'   => (float) DB::value('SELECT COALESCE(SUM(due_amount), 0) FROM members WHERE gym_id = ? AND is_archived = 0', [$g]),
        ];
    }

    // ───────────── The month on one page ─────────────

    public static function month(string $ym): array
    {
        $g = Tenant::id();
        $from = $ym . '-01';
        $to = date('Y-m-t', strtotime($from));
        $span = [$g, $from . ' 00:00:00', add_days($to, 1) . ' 00:00:00'];
        $t = self::totals($from, $to);
        $prev = date('Y-m', strtotime($from . ' -1 month'));
        $tax = null;
        if (Tenant::gym()['gst_enabled']) { // prices include 18% GST: half central, half state
            $taxable = round($t['in'] / 1.18, 2);
            $tax = ['taxable' => $taxable, 'cgst' => round(($t['in'] - $taxable) / 2, 2), 'sgst' => round(($t['in'] - $taxable) / 2, 2)];
        }
        return [
            'from' => $from, 'to' => $to, 'totals' => $t, 'prev' => self::totals($prev . '-01', date('Y-m-t', strtotime($prev . '-01'))),
            'methods'  => self::byMethod($from, $to),
            'tax'      => $tax,
            'staff'    => DB::fetchAll("SELECT COALESCE(u.name, 'Paid online') AS name, COUNT(*) AS n, SUM(p.amount) AS total FROM payments p LEFT JOIN users u ON u.id = p.received_by
                             WHERE p.gym_id = ? AND p.status = 'completed' AND p.paid_at >= ? AND p.paid_at < ? GROUP BY p.received_by, u.name ORDER BY total DESC", $span),
            'plans'    => DB::fetchAll("SELECT plan_name, COUNT(*) AS n, SUM(total_amount) AS total, SUM(discount) AS off FROM memberships
                             WHERE gym_id = ? AND status = 'active' AND total_amount > 0 AND created_at >= ? AND created_at < ? GROUP BY plan_name ORDER BY total DESC", $span),
            'expenses' => DB::fetchAll('SELECT category, COUNT(*) AS n, SUM(amount) AS total FROM expenses WHERE gym_id = ? AND voided_at IS NULL AND spent_on >= ? AND spent_on <= ? GROUP BY category ORDER BY total DESC', [$g, $from, $to]),
            'joined'   => (int) DB::value('SELECT COUNT(*) FROM members WHERE gym_id = ? AND is_archived = 0 AND joined_on BETWEEN ? AND ?', [$g, $from, $to]),
            'left'     => (int) DB::value('SELECT COUNT(*) FROM members WHERE gym_id = ? AND is_archived = 0 AND expires_on BETWEEN ? AND ? AND expires_on < ?', [$g, $from, $to, today()]),
            'renewed'  => (int) DB::value("SELECT COUNT(*) FROM memberships s WHERE s.gym_id = ? AND s.status = 'active' AND s.created_at >= ? AND s.created_at < ?
                             AND EXISTS(SELECT 1 FROM memberships x WHERE x.gym_id = s.gym_id AND x.member_id = s.member_id AND x.status = 'active' AND x.start_date < s.start_date)", $span),
            'visits'   => (int) DB::value('SELECT COUNT(*) FROM attendance WHERE gym_id = ? AND checked_in_at >= ? AND checked_in_at < ?', $span),
            'voided'   => DB::fetch("SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total FROM payments WHERE gym_id = ? AND status = 'void' AND voided_at >= ? AND voided_at < ?", $span),
        ];
    }

    /** Rent, salaries and other costs marked "every month" are added again by themselves on the same day. */
    public static function addRepeating(int $g): void
    {
        $t = today();
        foreach (DB::fetchAll('SELECT * FROM expenses WHERE gym_id = ? AND repeats = 1 AND voided_at IS NULL AND repeat_of IS NULL AND spent_on < ?', [$g, $t]) as $e) {
            $day = min((int) substr($e['spent_on'], 8, 2), (int) date('t'));
            $due = date('Y-m-') . sprintf('%02d', $day);
            if ($due > $t || substr($e['spent_on'], 0, 7) === substr($due, 0, 7)) {
                continue;
            }
            DB::query(
                'INSERT IGNORE INTO expenses (gym_id, spent_on, category, amount, method, note, repeat_of, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$g, $due, $e['category'], $e['amount'], $e['method'], $e['note'], $e['id'], $e['created_by'], now()]
            );
        }
    }
}
