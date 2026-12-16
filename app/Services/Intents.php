<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * "Someone is about to pay this amount." Written down when a member opens the pay box on their own page,
 * so a bank message can be matched to them even if they forget to tap "I've paid".
 */
final class Intents
{
    private const SAME_TIME = 2 * 3600;  // two members paying the same amount within this time are told apart by 1 rupee
    private const FORGOT = 30 * 60;      // a bank message this soon after opening the pay box belongs to that member

    /** What this member would pay. Null if there is nothing to pay or the plan is gone. */
    public static function quote(int $g, array $member, string $kind, int $planId): ?array
    {
        $dues = round((float) $member['due_amount'], 2);
        if ($kind !== 'renew') {
            return $dues > 0 ? ['kind' => 'dues', 'plan_id' => null, 'admission' => 0, 'dues_included' => 0.0, 'amount' => $dues, 'what' => 'dues'] : null;
        }
        $plan = DB::fetch('SELECT * FROM membership_plans WHERE id = ? AND gym_id = ? AND is_active = 1', [$planId, $g]);
        if (!$plan) {
            return null;
        }
        $fee = Billing::owesAdmission($g, $member) ? (float) $plan['admission_fee'] : 0.0;
        $amount = round((float) $plan['price'] + $fee + $dues, 2);
        return $amount > 0 ? ['kind' => 'renew', 'plan_id' => (int) $plan['id'], 'admission' => $fee > 0 ? 1 : 0, 'dues_included' => $dues, 'amount' => $amount, 'what' => $plan['name'] . ' renewal'] : null;
    }

    /** The member opened the pay box. Returns the amount to ask for. */
    public static function open(array $gym, array $member, array $q): float
    {
        $g = (int) $gym['id'];
        $old = self::fresh($g, (int) $member['id'], $q);
        if ($old) {
            DB::query('UPDATE pay_intents SET created_at = ? WHERE id = ?', [now(), $old['id']]);
            return (float) $old['amount'];
        }
        $amount = $q['amount'];
        if ($q['kind'] === 'renew' && self::taken($g, (int) $member['id'], $amount) && $amount > 50 && !self::taken($g, (int) $member['id'], $amount - 1)) {
            $amount -= 1; // 1 rupee less, so the bank message says whose it is
        }
        DB::query(
            'INSERT INTO pay_intents (gym_id, member_id, kind, plan_id, admission, dues_included, full_amount, amount, created_at, used_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)
             ON DUPLICATE KEY UPDATE kind = VALUES(kind), plan_id = VALUES(plan_id), admission = VALUES(admission), dues_included = VALUES(dues_included),
                full_amount = VALUES(full_amount), amount = VALUES(amount), created_at = VALUES(created_at), used_at = NULL',
            [$g, $member['id'], $q['kind'], $q['plan_id'], $q['admission'], $q['dues_included'], $q['amount'], $amount, now()]
        );
        return $amount;
    }

    /** The amount this member was shown for the same thing in the last day, if any. */
    public static function fresh(int $g, int $memberId, array $q): ?array
    {
        $i = DB::fetch('SELECT * FROM pay_intents WHERE gym_id = ? AND member_id = ? AND used_at IS NULL AND created_at > ?', [$g, $memberId, date('Y-m-d H:i:s', time() - 86400)]);
        return $i && $i['kind'] === $q['kind'] && (int) $i['plan_id'] === (int) $q['plan_id'] && abs((float) $i['full_amount'] - $q['amount']) < 0.005 ? $i : null;
    }

    public static function used(int $g, int $memberId): void
    {
        DB::query('UPDATE pay_intents SET used_at = ? WHERE gym_id = ? AND member_id = ? AND used_at IS NULL', [now(), $g, $memberId]);
    }

    /** Is another member paying exactly this much right now? */
    private static function taken(int $g, int $memberId, float $amount): bool
    {
        $since = date('Y-m-d H:i:s', time() - self::SAME_TIME);
        return (bool) DB::value('SELECT 1 FROM pay_intents WHERE gym_id = ? AND member_id <> ? AND amount = ? AND used_at IS NULL AND created_at > ? LIMIT 1', [$g, $memberId, $amount, $since])
            || (bool) DB::value("SELECT 1 FROM payment_claims WHERE gym_id = ? AND member_id <> ? AND amount = ? AND status = 'pending' LIMIT 1", [$g, $memberId, $amount]);
    }

    /** Money came in and nobody tapped "I've paid": members who had the pay box open for exactly this amount. */
    public static function waitingFor(int $g, float $amount): array
    {
        return DB::fetchAll(
            "SELECT i.*, m.name FROM pay_intents i JOIN members m ON m.id = i.member_id AND m.is_archived = 0
              WHERE i.gym_id = ? AND i.amount = ? AND i.used_at IS NULL AND i.created_at > ?
                AND NOT EXISTS (SELECT 1 FROM payment_claims c WHERE c.gym_id = i.gym_id AND c.member_id = i.member_id AND c.status = 'pending')",
            [$g, $amount, date('Y-m-d H:i:s', time() - self::FORGOT)]
        );
    }

    /** Turn it into the same thing "I've paid" makes. */
    public static function toClaim(array $i): array
    {
        $id = DB::insert('payment_claims', [
            'gym_id' => $i['gym_id'], 'member_id' => $i['member_id'], 'kind' => $i['kind'], 'plan_id' => $i['plan_id'], 'admission' => $i['admission'],
            'dues_included' => $i['dues_included'], 'amount' => $i['amount'], 'status' => 'pending', 'created_at' => now(),
        ]);
        return DB::fetch('SELECT * FROM payment_claims WHERE id = ?', [$id]);
    }
}
