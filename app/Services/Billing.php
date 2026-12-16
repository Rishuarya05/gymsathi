<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Tenant;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Plan;

/**
 * Memberships (bills) and payments for the signed-in gym.
 *
 * Rules:
 *  - A renewal creates a membership (a bill). It is active even if unpaid; the
 *    unpaid part shows as dues.
 *  - A payment clears the oldest unpaid bills first, and remembers exactly which
 *    bills it cleared, so it can be voided cleanly.
 *  - Payments are never deleted, only voided with a reason. A wrong plan is
 *    cancelled, and its money moves to the right one with new receipts.
 *  - Free days, holidays and pauses never edit a bill: they are rows in
 *    plan_days, and the bill's real last day is end_date + extra_days.
 */
final class Billing
{
    /** Default start for a renewal: today, or the day after the current plan ends. */
    public static function nextStartDate(array $member): string
    {
        $exp = $member['expires_on'] ?? null;
        return ($exp && $exp >= today()) ? add_days($exp, 1) : today();
    }

    /** The joining fee is charged once, with the very first plan. Imported members already paid it in the old register. */
    public static function owesAdmission(int $gymId, array $member): bool
    {
        return ($member['source'] ?? '') !== 'import' && !DB::value(
            "SELECT 1 FROM memberships WHERE gym_id = ? AND member_id = ? AND status = 'active' LIMIT 1",
            [$gymId, $member['id']]
        );
    }

    /** The biggest discount this person may give by hand, in percent. */
    public static function discountLimit(): int
    {
        return Auth::id() === null || Auth::can('discounts.any') ? 100 : max(0, min(100, (int) Tenant::setting('discount_limit', 10)));
    }

    /**
     * Create a membership and (optionally) take money for it in one step.
     * $in: plan_id, start_date, price, admission, offer_id, discount, discount_reason, notes,
     *      amount_paid, method, payment_note, source, paid_on
     * @return array{membership_id:int, payment_id:?int, total:float}
     */
    public static function renew(int $memberId, array $in): array
    {
        return DB::transaction(function () use ($memberId, $in) {
            $member = Member::findOrFail($memberId);
            $bill = self::bill($member, $in);
            $paying = round((float) ($in['amount_paid'] ?? 0), 2);
            $paymentId = $paying > 0
                ? self::collect($memberId, $paying, $in['method'] ?? 'cash', $in['payment_note'] ?? null, $in['source'] ?? 'counter', $in['paid_on'] ?? null)
                : null;
            if (!$paymentId) {
                self::sync($memberId);
            }
            self::thankReferrer($member, $paying);
            return ['membership_id' => $bill['id'], 'payment_id' => $paymentId, 'total' => $bill['total']];
        });
    }

    /** Someone's friend took their first paid plan: the one who brought them gets free days, once. */
    private static function thankReferrer(array $member, float $paid): void
    {
        $days = (int) Tenant::setting('referral_days', 0);
        if ($days < 1 || $paid <= 0 || !$member['referred_by']) {
            return;
        }
        $from = Member::find($member['referred_by']);
        $reason = 'Brought ' . $member['name'] . ' (' . $member['member_code'] . ')';
        if (!$from || $from['is_archived'] || !$from['expires_on'] || $from['expires_on'] < today()
            || DB::value("SELECT 1 FROM plan_days WHERE gym_id = ? AND member_id = ? AND kind = 'referral' AND reason = ? LIMIT 1", [Tenant::id(), $from['id'], $reason])) {
            return;
        }
        self::giveDays((int) $from['id'], $days, $reason, 'referral');
    }

    /** @return array{id:int, total:float} */
    private static function bill(array $member, array $in): array
    {
        $plan = Plan::findOrFail($in['plan_id']);
        $start = !empty($in['start_date']) ? $in['start_date'] : self::nextStartDate($member);
        // Whole paise first, so the bill always adds up exactly (the database checks it)
        $price = round((float) ($in['price'] ?? $plan['price']), 2);
        if ($price < 0) {
            throw new \RuntimeException('The price can’t be negative.');
        }
        $admission = !empty($in['admission']) ? round((float) $plan['admission_fee'], 2) : 0.0;

        $offer = !empty($in['offer_id']) ? Offers::usable((int) $in['offer_id'], (int) $plan['id']) : null;
        if (!empty($in['offer_id']) && !$offer) {
            throw new \RuntimeException('This offer has ended or doesn’t cover this plan.');
        }
        $reason = trim((string) ($in['discount_reason'] ?? ''));
        if ($offer) {
            $discount = Offers::discount($offer, $price);
            $reason = $offer['name'];
        } else {
            $discount = round(max(0.0, min((float) ($in['discount'] ?? 0), $price + $admission)), 2);
            if ($discount > 0 && mb_strlen($reason) < 3) {
                throw new \RuntimeException('Write why you are giving this discount.');
            }
            $limit = self::discountLimit();
            if ($discount > 0 && $discount > round(($price + $admission) * $limit / 100, 2) + 0.001) {
                throw new \RuntimeException("You can give up to {$limit}% off. Ask the owner for more.");
            }
        }
        $total = round($price + $admission - $discount, 2);

        $id = Membership::create([
            'member_id'       => $member['id'],
            'plan_id'         => $plan['id'],
            'plan_name'       => $plan['name'],
            'start_date'      => $start,
            'end_date'        => plan_end_date($start, (int) $plan['duration_value'], $plan['duration_unit']),
            'price'           => $price,
            'admission_fee'   => $admission,
            'discount'        => $discount,
            'discount_reason' => $discount > 0 ? mb_substr($reason, 0, 120) : null,
            'offer_id'        => $offer['id'] ?? null,
            'total_amount'    => $total,
            'amount_paid'     => 0,
            'notes'           => $in['notes'] ?? null,
            'created_by'      => Auth::id(),
            'created_at'      => now(),
        ]);
        audit('membership.created', 'member', (int) $member['id'], [
            'member' => $member['name'], 'plan' => $plan['name'], 'total' => $total, 'discount' => $discount, 'reason' => $reason,
        ]);
        if ($offer && $offer['kind'] === 'days') {
            self::days((int) $member['id'], $id, 'offer', (int) $offer['value'], $offer['name']);
        }
        return ['id' => $id, 'total' => $total];
    }

    /**
     * Take a payment from a member against their unpaid bills (oldest first).
     * Must run inside a transaction (renew() and the controller both do).
     * $paidOn: the day the money was really received, if not today.
     */
    public static function collect(int $memberId, float $amount, string $method, ?string $note = null, string $source = 'counter', ?string $paidOn = null): int
    {
        $today = today();
        if ($paidOn && $paidOn > $today) {
            throw new \RuntimeException('The payment date can’t be in the future.');
        }
        $late = $paidOn && $paidOn < $today;
        $id = self::record($memberId, $amount, $method, $note, $source, $late ? $paidOn . ' 12:00:00' : now(), Auth::id());
        if ($method === 'upi' && !$late) {
            BankAlerts::use(Tenant::id(), round($amount, 2), $id);
        }
        self::sync($memberId);
        audit('payment.collected', 'payment', $id, ['amount' => round($amount, 2), 'method' => $method, 'member_id' => $memberId]
            + ($late ? ['dated' => $paidOn] : []));
        return $id;
    }

    /** Write the payment and spread it over unpaid bills. */
    private static function record(int $memberId, float $amount, string $method, ?string $note, string $source, string $paidAt, ?int $by): int
    {
        $gymId = Tenant::id();
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new \RuntimeException('Enter an amount greater than zero.');
        }
        $bills = self::unpaid($memberId, true);
        $owed = round(array_sum(array_column($bills, 'due')), 2);
        if ($amount > $owed + 0.001) {
            throw new \RuntimeException('That’s more than this member owes (' . money($owed) . ').');
        }
        $paymentId = Payment::create([
            'member_id'   => $memberId,
            'receipt_no'  => Counter::next($gymId, 'receipt'),
            'amount'      => $amount,
            'method'      => $method,
            'status'      => 'completed',
            'source'      => $source,
            'paid_at'     => $paidAt,
            'received_by' => $by,
            'notes'       => $note !== null ? mb_substr($note, 0, 255) : null,
            'created_at'  => now(),
        ]);
        $left = $amount;
        foreach ($bills as $bill) {
            if ($left <= 0.001) {
                break;
            }
            $take = round(min($left, (float) $bill['due']), 2);
            DB::insert('payment_allocations', ['gym_id' => $gymId, 'payment_id' => $paymentId, 'membership_id' => $bill['id'], 'amount' => $take]);
            DB::query('UPDATE memberships SET amount_paid = amount_paid + ? WHERE id = ? AND gym_id = ?', [$take, $bill['id'], $gymId]);
            $left = round($left - $take, 2);
        }
        return $paymentId;
    }

    private static function unpaid(int $memberId, bool $lock = false): array
    {
        return DB::fetchAll(
            "SELECT id, total_amount - amount_paid AS due FROM memberships
             WHERE gym_id = ? AND member_id = ? AND status = 'active' AND total_amount > amount_paid
             ORDER BY start_date, id" . ($lock ? ' FOR UPDATE' : ''),
            [Tenant::id(), $memberId]
        );
    }

    /** Void a payment: it stays on record, marked void, and the bills it paid become unpaid again. */
    public static function void(int $paymentId, string $reason): void
    {
        DB::transaction(function () use ($paymentId, $reason) {
            $p = self::undoPayment($paymentId, $reason);
            self::sync((int) $p['member_id']);
            audit('payment.voided', 'payment', $paymentId, ['amount' => $p['amount'], 'reason' => $reason, 'receipt_no' => $p['receipt_no']]);
        });
    }

    private static function undoPayment(int $paymentId, string $reason): array
    {
        $gymId = Tenant::id();
        $p = DB::fetch('SELECT * FROM payments WHERE id = ? AND gym_id = ? FOR UPDATE', [$paymentId, $gymId]);
        if (!$p) {
            throw new \RuntimeException('Payment not found.');
        }
        if ($p['status'] !== 'completed') {
            throw new \RuntimeException('This payment is already void.');
        }
        foreach (DB::fetchAll('SELECT * FROM payment_allocations WHERE gym_id = ? AND payment_id = ?', [$gymId, $paymentId]) as $a) {
            DB::query('UPDATE memberships SET amount_paid = GREATEST(0, amount_paid - ?) WHERE id = ? AND gym_id = ?', [$a['amount'], $a['membership_id'], $gymId]);
        }
        Payment::updateById($paymentId, [
            'status' => 'void', 'void_reason' => $reason, 'voided_by' => Auth::id(), 'voided_at' => now(),
        ]);
        return $p;
    }

    /**
     * Put a wrong plan right. With $new (same fields as renew), the member gets that plan instead and the money
     * already paid moves to it, keeping its date, method and who took it. Without $new, the plan is cancelled
     * and the money is taken as returned to the member.
     * @return array{moved:float, returned:float}
     */
    public static function correct(int $membershipId, string $reason, ?array $new = null): array
    {
        return DB::transaction(function () use ($membershipId, $reason, $new) {
            $g = Tenant::id();
            $ms = DB::fetch('SELECT * FROM memberships WHERE id = ? AND gym_id = ? FOR UPDATE', [$membershipId, $g]);
            if (!$ms || $ms['status'] !== 'active') {
                throw new \RuntimeException('This plan was already cancelled.');
            }
            $memberId = (int) $ms['member_id'];
            $member = Member::findOrFail($memberId);
            $paid = DB::fetchAll(
                "SELECT p.*, a.amount AS here FROM payment_allocations a JOIN payments p ON p.id = a.payment_id
                  WHERE a.gym_id = ? AND a.membership_id = ? AND p.status = 'completed' ORDER BY p.id",
                [$g, $membershipId]
            );
            $why = ($new ? 'Plan corrected: ' : 'Plan cancelled: ') . $reason;
            foreach ($paid as $p) {
                self::undoPayment((int) $p['id'], mb_substr($why, 0, 255));
            }
            if (!$new) {
                DB::query('UPDATE plan_days SET undone_at = ?, undone_by = ? WHERE gym_id = ? AND membership_id = ? AND undone_at IS NULL', [now(), Auth::id(), $g, $membershipId]);
            }
            Membership::updateById($membershipId, [
                'status' => 'cancelled', 'cancel_reason' => mb_substr($reason, 0, 255), 'cancelled_by' => Auth::id(), 'cancelled_at' => now(),
            ]);
            if ($new) {
                $new['start_date'] = !empty($new['start_date']) ? $new['start_date'] : $ms['start_date'];
                $bill = self::bill($member, $new);
                // free days, pauses and holidays belong to the member, so they move to the right plan
                DB::query('UPDATE plan_days SET membership_id = ? WHERE gym_id = ? AND membership_id = ? AND undone_at IS NULL', [$bill['id'], $g, $membershipId]);
            }
            $moved = $returned = 0.0;
            foreach ($paid as $p) {
                // what this payment did for other bills always stays; its share of this bill only moves to a new plan
                $keep = round((float) $p['amount'] - ($new ? 0.0 : (float) $p['here']), 2);
                $owed = round(array_sum(array_column(self::unpaid($memberId), 'due')), 2);
                $take = min($keep, $owed);
                if ($take > 0) {
                    self::record($memberId, $take, $p['method'], 'Moved from receipt #' . $p['receipt_no'], $p['source'] === 'gateway' ? 'counter' : $p['source'],
                        $p['paid_at'], $p['received_by'] !== null ? (int) $p['received_by'] : null);
                    $moved += $take;
                }
                $returned += (float) $p['amount'] - $take;
            }
            self::sync($memberId);
            audit($new ? 'membership.corrected' : 'membership.cancelled', 'member', $memberId, [
                'member' => $member['name'], 'plan' => $ms['plan_name'], 'reason' => $reason, 'moved' => round($moved, 2), 'returned' => round($returned, 2),
            ]);
            return ['moved' => round($moved, 2), 'returned' => round($returned, 2)];
        });
    }

    // ───────────── Extra days, pauses, transfers, due dates ─────────────

    /** The plan that decides when the member's cover ends. */
    public static function lastPlan(int $memberId): ?array
    {
        return DB::fetch(
            "SELECT * FROM memberships WHERE gym_id = ? AND member_id = ? AND status = 'active' ORDER BY valid_till DESC, id DESC LIMIT 1",
            [Tenant::id(), $memberId]
        );
    }

    private static function runningPlan(int $memberId): array
    {
        $ms = self::lastPlan($memberId);
        if (!$ms || $ms['valid_till'] < today()) {
            throw new \RuntimeException('Their plan has ended. Renew it first.');
        }
        return $ms;
    }

    private static function days(int $memberId, int $membershipId, string $kind, int $days, ?string $reason, ?string $from = null, ?string $to = null): void
    {
        DB::insert('plan_days', [
            'gym_id' => Tenant::id(), 'member_id' => $memberId, 'membership_id' => $membershipId, 'kind' => $kind, 'days' => $days,
            'from_date' => $from, 'to_date' => $to, 'reason' => $reason ? mb_substr($reason, 0, 160) : null, 'created_by' => Auth::id(), 'created_at' => now(),
        ]);
        self::sync($memberId);
    }

    /** Free days on the running plan. Returns the new last day. */
    public static function giveDays(int $memberId, int $days, string $reason, string $kind = 'gift'): string
    {
        return DB::transaction(function () use ($memberId, $days, $reason, $kind) {
            $ms = self::runningPlan($memberId);
            self::days($memberId, (int) $ms['id'], $kind, $days, $reason);
            $till = (string) DB::value('SELECT expires_on FROM members WHERE id = ?', [$memberId]);
            audit('member.days_given', 'member', $memberId, ['days' => $days, 'reason' => $reason, 'till' => $till]);
            return $till;
        });
    }

    /** Away for a while: the plan stops between two dates and ends that much later. */
    public static function pause(int $memberId, string $from, string $to, string $reason): string
    {
        return DB::transaction(function () use ($memberId, $from, $to, $reason) {
            $ms = self::runningPlan($memberId);
            $m = Member::findOrFail($memberId);
            $days = days_between($from, $to) + 1;
            if ($days < 1 || $days > 180) {
                throw new \RuntimeException('A pause can be 1 to 180 days long.');
            }
            if ($m['paused_till'] && $m['paused_till'] >= today()) {
                throw new \RuntimeException('This plan is already paused till ' . fmt_date($m['paused_till']) . '.');
            }
            if ($from < add_days(today(), -30) || $from > $m['expires_on'] || ($m['starts_on'] && $from < $m['starts_on'])) {
                throw new \RuntimeException('Pick a start date inside the running plan, at most 30 days back.');
            }
            self::days($memberId, (int) $ms['id'], 'pause', $days, $reason, $from, $to);
            $till = (string) DB::value('SELECT expires_on FROM members WHERE id = ?', [$memberId]);
            audit('member.paused', 'member', $memberId, ['from' => $from, 'to' => $to, 'days' => $days, 'reason' => $reason, 'till' => $till]);
            return $till;
        });
    }

    /** Back early: only the days really missed are added. */
    public static function resume(int $memberId): string
    {
        return DB::transaction(function () use ($memberId) {
            $p = DB::fetch(
                "SELECT * FROM plan_days WHERE gym_id = ? AND member_id = ? AND kind = 'pause' AND undone_at IS NULL AND to_date >= ? ORDER BY id DESC LIMIT 1 FOR UPDATE",
                [Tenant::id(), $memberId, today()]
            );
            if (!$p) {
                throw new \RuntimeException('This plan isn’t paused.');
            }
            $last = add_days(today(), -1);
            $used = days_between($p['from_date'], $last) + 1;
            $used > 0
                ? DB::update('plan_days', ['to_date' => $last, 'days' => $used], 'id = ?', [$p['id']])
                : DB::update('plan_days', ['undone_at' => now(), 'undone_by' => Auth::id()], 'id = ?', [$p['id']]);
            self::sync($memberId);
            audit('member.resumed', 'member', $memberId, ['days' => max(0, $used)]);
            return (string) DB::value('SELECT expires_on FROM members WHERE id = ?', [$memberId]);
        });
    }

    /** Give the days that are left to someone else (a friend or family member). Returns how many. */
    public static function transfer(int $fromId, int $toId): int
    {
        return DB::transaction(function () use ($fromId, $toId) {
            if ($fromId === $toId) {
                throw new \RuntimeException('Choose someone else.');
            }
            $from = Member::findOrFail($fromId);
            $to = Member::findOrFail($toId);
            $ms = self::runningPlan($fromId);
            if ((float) $from['due_amount'] > 0) {
                throw new \RuntimeException('Clear ' . first_name($from['name']) . '’s dues first.');
            }
            if ($ms['start_date'] > today()) {
                throw new \RuntimeException('This plan hasn’t started yet. Cancel it and start one for the other member instead.');
            }
            $days = days_between(today(), $ms['valid_till']);
            if ($days < 1) {
                throw new \RuntimeException('No days are left to give.');
            }
            self::days($fromId, (int) $ms['id'], 'transfer', -$days, 'Given to ' . $to['name']);
            $start = self::nextStartDate($to);
            Membership::create([
                'member_id' => $toId, 'plan_id' => $ms['plan_id'], 'plan_name' => $ms['plan_name'], 'start_date' => $start,
                'end_date' => add_days($start, $days - 1), 'price' => 0, 'total_amount' => 0,
                'notes' => 'Transferred from ' . $from['name'] . ' (' . $from['member_code'] . ')', 'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            self::sync($toId);
            audit('member.transferred', 'member', $fromId, ['member' => $from['name'], 'to' => $to['name'], 'days' => $days]);
            return $days;
        });
    }

    /** The day a member promised to pay by. Reminders about dues wait for it. */
    public static function setPayBy(int $memberId, ?string $date): void
    {
        Member::updateById($memberId, ['pay_by' => $date]);
        audit('member.pay_by', 'member', $memberId, ['date' => $date]);
    }

    /** Needs today's date three times. Used for one member, and for everyone at once after a holiday and every morning. */
    private const SYNC_SQL = "
        pay_by = IF((SELECT COALESCE(SUM(ms.total_amount - ms.amount_paid), 0) FROM memberships ms
                      WHERE ms.member_id = m.id AND ms.gym_id = m.gym_id AND ms.status = 'active') > 0, m.pay_by, NULL),
        due_amount = (SELECT COALESCE(SUM(ms.total_amount - ms.amount_paid), 0) FROM memberships ms
                      WHERE ms.member_id = m.id AND ms.gym_id = m.gym_id AND ms.status = 'active'),
        expires_on = (SELECT MAX(ms.valid_till) FROM memberships ms
                      WHERE ms.member_id = m.id AND ms.gym_id = m.gym_id AND ms.status = 'active'),
        starts_on = (SELECT MIN(ms.start_date) FROM memberships ms
                      WHERE ms.member_id = m.id AND ms.gym_id = m.gym_id AND ms.status = 'active' AND ms.valid_till >= ?),
        paused_from = (SELECT d.from_date FROM plan_days d WHERE d.member_id = m.id AND d.gym_id = m.gym_id AND d.kind = 'pause'
                      AND d.undone_at IS NULL AND d.to_date >= ? ORDER BY d.from_date LIMIT 1),
        paused_till = (SELECT d.to_date FROM plan_days d WHERE d.member_id = m.id AND d.gym_id = m.gym_id AND d.kind = 'pause'
                      AND d.undone_at IS NULL AND d.to_date >= ? ORDER BY d.from_date LIMIT 1),
        current_plan_id = (SELECT ms.plan_id FROM memberships ms
                      WHERE ms.member_id = m.id AND ms.gym_id = m.gym_id AND ms.status = 'active'
                      ORDER BY ms.valid_till DESC, ms.id DESC LIMIT 1)";

    /** Recalculate the member's dates, current plan and dues from their bills. */
    public static function sync(int $memberId): void
    {
        $g = Tenant::id();
        DB::query(
            'UPDATE memberships ms SET extra_days = (SELECT COALESCE(SUM(d.days), 0) FROM plan_days d
                WHERE d.gym_id = ms.gym_id AND d.membership_id = ms.id AND d.undone_at IS NULL)
              WHERE ms.gym_id = ? AND ms.member_id = ?',
            [$g, $memberId]
        );
        DB::query('UPDATE members m SET ' . self::SYNC_SQL . ' WHERE m.id = ? AND m.gym_id = ?', [today(), today(), today(), $memberId, $g]);
    }

    /** Everyone in a gym. */
    public static function syncAll(int $gymId): void
    {
        DB::query('UPDATE members m SET ' . self::SYNC_SQL . ' WHERE m.gym_id = ?', [today(), today(), today(), $gymId]);
    }
}
