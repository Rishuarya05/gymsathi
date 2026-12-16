<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Everything a gym owns, as one Excel file: on demand, and by itself every day.
 * The last 7 daily files are kept (a 500-member gym needs well under 1 MB each). Photos are not included.
 */
final class Backup
{
    private const KEEP = 7;

    /** @return array<string, list<list<mixed>>> */
    public static function sheets(int $g, ?string $only = null): array
    {
        $all = [
            'Members' => static fn() => self::table(
                ['Member ID', 'Name', 'Phone', 'Plan', 'Valid till', 'Dues', 'Pay by', 'Joined on', 'Gender', 'Date of birth', 'Email', 'Address', 'Blood group',
                 'Emergency name', 'Emergency phone', 'Health notes', 'Goal', 'Notes', 'Removed'],
                'SELECT m.member_code, m.name, m.phone, p.name, m.expires_on, m.due_amount + 0e0, m.pay_by, m.joined_on, m.gender, m.dob, m.email, m.address, m.blood_group,
                        m.emergency_name, m.emergency_phone, m.health_notes, m.goal, m.notes, IF(m.is_archived, \'Yes\', \'\')
                   FROM members m LEFT JOIN membership_plans p ON p.id = m.current_plan_id AND p.gym_id = m.gym_id WHERE m.gym_id = ? ORDER BY m.id',
                $g
            ),
            'Payments' => static fn() => self::table(
                ['Receipt', 'Date', 'Time', 'Member ID', 'Member', 'Amount', 'Paid by', 'Collected by', 'Status', 'Reason if cancelled', 'Notes'],
                "SELECT p.receipt_no, DATE(p.paid_at), TIME_FORMAT(p.paid_at, '%H:%i'), m.member_code, m.name, p.amount + 0e0, p.method, u.name, IF(p.status = 'void', 'Cancelled', 'OK'), p.void_reason, p.notes
                   FROM payments p JOIN members m ON m.id = p.member_id LEFT JOIN users u ON u.id = p.received_by WHERE p.gym_id = ? ORDER BY p.id",
                $g
            ),
            'Plans sold' => static fn() => self::table(
                ['Member ID', 'Member', 'Plan', 'Starts', 'Ends', 'Price', 'Joining fee', 'Discount', 'Discount reason', 'Total', 'Paid', 'Status', 'Reason if cancelled'],
                "SELECT m.member_code, m.name, s.plan_name, s.start_date, s.valid_till, s.price + 0e0, s.admission_fee + 0e0, s.discount + 0e0, s.discount_reason, s.total_amount + 0e0, s.amount_paid + 0e0,
                        IF(s.status = 'cancelled', 'Cancelled', 'OK'), s.cancel_reason
                   FROM memberships s JOIN members m ON m.id = s.member_id WHERE s.gym_id = ? ORDER BY s.id",
                $g
            ),
            'Expenses' => static fn() => self::table(
                ['Date', 'What for', 'Amount', 'Paid by', 'Note', 'Added by', 'Cancelled'],
                "SELECT e.spent_on, e.category, e.amount + 0e0, e.method, e.note, u.name, IF(e.voided_at IS NULL, '', e.void_reason) FROM expenses e LEFT JOIN users u ON u.id = e.created_by WHERE e.gym_id = ? ORDER BY e.spent_on, e.id",
                $g
            ),
            'Shop sales' => static fn() => self::table(
                ['Date', 'Item', 'Quantity', 'Amount', 'Paid by', 'Sold by', 'Cancelled'],
                "SELECT DATE(s.sold_at), s.item, s.qty, s.amount + 0e0, s.method, u.name, IF(s.voided_at IS NULL, '', s.void_reason) FROM sales s LEFT JOIN users u ON u.id = s.sold_by WHERE s.gym_id = ? ORDER BY s.id",
                $g
            ),
            'Visits' => static fn() => self::table(
                ['Date', 'Time', 'Member ID', 'Member', 'How'],
                "SELECT DATE(a.checked_in_at), TIME_FORMAT(a.checked_in_at, '%H:%i'), m.member_code, m.name, IF(a.method = 'wifi', 'Gym Wi-Fi', 'Front desk')
                   FROM attendance a JOIN members m ON m.id = a.member_id WHERE a.gym_id = ? ORDER BY a.id",
                $g
            ),
            'Enquiries' => static fn() => self::table(
                ['Date', 'Name', 'Phone', 'From', 'Status', 'Follow up on', 'Note'],
                'SELECT DATE(created_at), name, phone, source, status, follow_on, note FROM enquiries WHERE gym_id = ? ORDER BY id',
                $g
            ),
        ];
        return array_map(static fn($make) => $make(), $only !== null ? array_intersect_key($all, [$only => 1]) : $all);
    }

    private static function table(array $head, string $sql, int $g): array
    {
        $st = DB::query($sql, [$g]);
        $rows = [$head];
        while ($r = $st->fetch(\PDO::FETCH_NUM)) {
            $rows[] = $r;
        }
        return $rows;
    }

    /** Once a day, by itself (see Daily). */
    public static function daily(int $g): void
    {
        $dir = self::dir($g);
        $file = $dir . '/' . today() . '.xlsx';
        if (is_file($file)) {
            return;
        }
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            error_log("backup: can't create {$dir}");
            return;
        }
        file_put_contents($file . '.tmp', Sheet::xlsx(self::sheets($g)));
        rename($file . '.tmp', $file);
        foreach (array_slice(self::files($g), self::KEEP) as $old) {
            @unlink($dir . '/' . $old['day'] . '.xlsx');
        }
    }

    /** @return list<array{day:string, size:int}> newest first */
    public static function files(int $g): array
    {
        $out = [];
        foreach (glob(self::dir($g) . '/????-??-??.xlsx') ?: [] as $f) {
            $out[] = ['day' => basename($f, '.xlsx'), 'size' => (int) filesize($f)];
        }
        rsort($out);
        return $out;
    }

    public static function path(int $g, string $day): ?string
    {
        $f = self::dir($g) . '/' . $day . '.xlsx';
        return preg_match('/^\d{4}-\d\d-\d\d$/', $day) && is_file($f) ? $f : null;
    }

    private static function dir(int $g): string
    {
        return STORAGE_PATH . '/backups/gyms/' . $g;
    }
}
