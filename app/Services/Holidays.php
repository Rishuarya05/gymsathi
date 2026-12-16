<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Tenant;

/** The gym was closed: every running plan gets those days back, in one go. */
final class Holidays
{
    /** Members whose plan covers the closed days and who aren't already paused through them. */
    private const WHO = 'm.gym_id = ? AND m.is_archived = 0 AND m.expires_on >= ? AND m.starts_on <= ?
        AND NOT (m.paused_from IS NOT NULL AND m.paused_from <= ? AND m.paused_till >= ?)';

    public static function count(string $from, string $to): int
    {
        return (int) DB::value('SELECT COUNT(*) FROM members m WHERE ' . self::WHO, [Tenant::id(), $from, $to, $from, $to]);
    }

    /** @return int how many plans were extended */
    public static function add(string $name, string $from, string $to): int
    {
        return DB::transaction(function () use ($name, $from, $to) {
            $g = Tenant::id();
            $days = days_between($from, $to) + 1;
            if ($days < 1 || $days > 60) {
                throw new \RuntimeException('A holiday can be 1 to 60 days long.');
            }
            if (DB::value('SELECT 1 FROM holidays WHERE gym_id = ? AND undone_at IS NULL AND from_date <= ? AND to_date >= ?', [$g, $to, $from])) {
                throw new \RuntimeException('These dates are already covered by another holiday.');
            }
            $id = DB::insert('holidays', ['gym_id' => $g, 'name' => $name, 'from_date' => $from, 'to_date' => $to, 'created_by' => Auth::id(), 'created_at' => now()]);
            $n = DB::query(
                "INSERT INTO plan_days (gym_id, member_id, membership_id, kind, days, from_date, to_date, holiday_id, reason, created_by, created_at)
                 SELECT m.gym_id, m.id, (SELECT ms.id FROM memberships ms WHERE ms.gym_id = m.gym_id AND ms.member_id = m.id AND ms.status = 'active'
                                          ORDER BY ms.valid_till DESC, ms.id DESC LIMIT 1), 'holiday', ?, ?, ?, ?, ?, ?, ?
                   FROM members m WHERE " . self::WHO,
                [$days, $from, $to, $id, $name, Auth::id(), now(), $g, $from, $to, $from, $to]
            )->rowCount();
            DB::update('holidays', ['members' => $n], 'id = ?', [$id]);
            self::refresh($g, $id);
            audit('holiday.added', 'holiday', $id, ['name' => $name, 'days' => $days, 'members' => $n]);
            return $n;
        });
    }

    public static function undo(int $id): void
    {
        DB::transaction(function () use ($id) {
            $g = Tenant::id();
            $h = DB::fetch('SELECT * FROM holidays WHERE id = ? AND gym_id = ? AND undone_at IS NULL FOR UPDATE', [$id, $g]);
            if (!$h) {
                throw new \RuntimeException('This holiday was already taken back.');
            }
            DB::query('UPDATE plan_days SET undone_at = ?, undone_by = ? WHERE gym_id = ? AND holiday_id = ? AND undone_at IS NULL', [now(), Auth::id(), $g, $id]);
            DB::update('holidays', ['undone_at' => now()], 'id = ?', [$id]);
            self::refresh($g, $id);
            audit('holiday.undone', 'holiday', $id, ['name' => $h['name']]);
        });
    }

    private static function refresh(int $g, int $holidayId): void
    {
        DB::query(
            'UPDATE memberships ms JOIN plan_days h ON h.membership_id = ms.id AND h.gym_id = ms.gym_id AND h.holiday_id = ?
                SET ms.extra_days = (SELECT COALESCE(SUM(d.days), 0) FROM plan_days d WHERE d.gym_id = ms.gym_id AND d.membership_id = ms.id AND d.undone_at IS NULL)
              WHERE ms.gym_id = ?',
            [$holidayId, $g]
        );
        Billing::syncAll($g);
    }
}
