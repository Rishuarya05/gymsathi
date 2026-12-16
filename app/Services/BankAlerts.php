<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Tenant;

/**
 * Confirms UPI payments without anyone checking.
 *
 * A free app on the gym's phone forwards "money received" alerts from the bank here. When a member
 * has tapped "I've paid" and an alert for exactly that amount arrived, the payment is recorded and
 * the receipt made. If there is any doubt (two members, same amount), it is left for staff.
 */
final class BankAlerts
{
    private const CLAIM_HOURS = 72;   // an alert can settle a claim made this recently
    private const EARLY_MINUTES = 30; // the alert may come a little before they tap "I've paid"

    /**
     * Read one alert. Returns null unless it clearly says money came in.
     * @return ?array{amount:float, ref:?string, payer:?string}
     */
    public static function parse(string $text): ?array
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', $text));
        $low = mb_strtolower($t);
        if (!preg_match('/\b(credited|received|deposited|paid you|sent you)\b/u', $low)
            || preg_match('/\b(debited|withdrawn|spent|request(ed)?|will be|otp|failed|declined|reversed|refund(ed)?|cashback|reward|loan|you paid|you sent|paid to|sent to)\b/u', $low)) {
            return null;
        }
        // "Avl Bal Rs 10,000" is not the payment
        $t = (string) preg_replace('/\b(?:(?:avl|avbl|avail\w*|total|clear|closing)\.?\s*)?bal(?:ance)?\b[^\d₹]{0,20}(?:rs\.?|inr|₹)?\s*[\d,]+(?:\.\d+)?/iu', ' ', $t);
        if (!preg_match('/(?:\brs\.?|\binr\.?|₹)\s*([\d,]*\d(?:\.\d{1,2})?)/iu', $t, $m)) {
            return null;
        }
        $amount = round((float) str_replace(',', '', $m[1]), 2);
        if ($amount <= 0 || $amount > 1000000) {
            return null;
        }
        $ref = preg_match('/(?<!\d)(\d{12})(?!\d)/', $t, $r) ? $r[1] : null; // UPI references have 12 digits
        $payer = null;
        if (preg_match('/\b(?:from|by)\s+([a-z][a-z .]{2,60}?)(?=\s+(?:via|on|to|through|thru|using|in|ref|upi|is)\b|[-,;:(\/@]|\.(?:\s|$)|\s\d|$)/iu', $t, $p)
            || preg_match('/^([a-z][a-z .]{2,40}?)\s+(?:has\s+)?(?:paid|sent) you\b/iu', $t, $p)) {
            $payer = trim((string) preg_replace('/^(?:vpa|google pay|gpay|phonepe(?: business)?|paytm(?: for business)?|bharatpe|bhim)\b\s*/i', '', trim($p[1], ' .')), ' .') ?: null;
        }
        return ['amount' => $amount, 'ref' => $ref, 'payer' => $payer];
    }

    /** Only banks and payment apps may confirm money; a person's SMS or chat message may not. */
    public static function trustedSender(string $from): bool
    {
        $from = trim($from);
        return preg_match('/[a-z]{3,}/i', $from) === 1 // bank SMS come from names like VM-HDFCBK, never from a phone number
            && !preg_match('/\d{7,}/', $from)
            && !preg_match('/whats\s*app|telegram|messenger|messages?$|instagram|facebook|signal|snapchat|mail|truecaller|[%{}\[\]]/i', $from);
    }

    /** @return string what happened: ignored | duplicate | waiting | confirmed */
    public static function receive(array $gym, string $from, string $text): string
    {
        $g = (int) $gym['id'];
        $alert = self::parse($text);
        Settings::setFor($g, ['hook_seen_at' => time()]);
        if (!$alert) {
            return 'ignored';
        }
        // The same payment can arrive twice (bank SMS and app notification): count it once
        $twin = DB::value(
            "SELECT 1 FROM bank_alerts WHERE gym_id = ? AND amount = ? AND status <> 'duplicate' AND received_at >= ? AND (ref IS NULL OR ? IS NULL) LIMIT 1",
            [$g, $alert['amount'], date('Y-m-d H:i:s', time() - 180), $alert['ref']]
        );
        $dedupe = hash('sha256', $alert['ref'] !== null ? 'ref:' . $alert['ref'] : 'msg:' . $text . '|' . date('Y-m-d H'));
        $added = DB::query(
            'INSERT IGNORE INTO bank_alerts (gym_id, dedupe, ref, amount, payer, sender, message, status, received_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$g, $dedupe, $alert['ref'], $alert['amount'], $alert['payer'] ? mb_substr($alert['payer'], 0, 100) : null,
             mb_substr($from, 0, 60), mb_substr($text, 0, 500), $twin ? 'duplicate' : 'waiting', now()]
        )->rowCount();
        if (!$added || $twin) {
            return 'duplicate';
        }
        $row = DB::fetch('SELECT * FROM bank_alerts WHERE gym_id = ? AND dedupe = ?', [$g, $dedupe]);
        if (!Automation::on($gym, 'pay') || Tenant::access($gym) === 'readonly') {
            return 'waiting';
        }
        $claims = DB::fetchAll(
            "SELECT c.*, m.name FROM payment_claims c JOIN members m ON m.id = c.member_id
              WHERE c.gym_id = ? AND c.status = 'pending' AND c.amount = ? AND c.created_at >= ?",
            [$g, $alert['amount'], date('Y-m-d H:i:s', time() - self::CLAIM_HOURS * 3600)]
        );
        if (count($claims) > 1 && $alert['payer']) { // two members, same amount: the payer's name can decide
            $claims = array_values(array_filter($claims, static fn($c) => self::sameName($c['name'], $alert['payer'])));
        }
        if (!$claims) {
            return self::forOpenPayBox($gym, $alert, $row) ? 'confirmed' : 'waiting';
        }
        return count($claims) === 1 && self::settle($gym, $claims[0], $row) ? 'confirmed' : 'waiting';
    }

    /** They paid but never tapped "I've paid". If exactly one member had the pay box open for this amount, it's theirs. */
    private static function forOpenPayBox(array $gym, array $alert, array $row): bool
    {
        $open = Intents::waitingFor((int) $gym['id'], (float) $alert['amount']);
        if ($alert['payer']) { // a name that doesn't fit means someone else paid; that waits for "I've paid"
            $open = array_values(array_filter($open, static fn($i) => self::sameName($i['name'], $alert['payer'])));
        }
        if (count($open) !== 1) {
            return false;
        }
        try {
            $claim = Intents::toClaim($open[0]);
        } catch (\PDOException $e) { // they tapped "I've paid" at this very moment
            return false;
        }
        return self::settle($gym, $claim, $row) !== null;
    }

    /** The member just tapped "I've paid": did the money already arrive? Returns the finished payment, or null. */
    public static function forClaim(array $gym, int $claimId): ?array
    {
        $g = (int) $gym['id'];
        $claim = DB::fetch("SELECT * FROM payment_claims WHERE id = ? AND gym_id = ? AND status = 'pending'", [$claimId, $g]);
        if (!$claim || !Automation::on($gym, 'pay')) {
            return null;
        }
        $rivals = (int) DB::value("SELECT COUNT(*) FROM payment_claims WHERE gym_id = ? AND status = 'pending' AND amount = ?", [$g, $claim['amount']]);
        $alerts = DB::fetchAll(
            "SELECT * FROM bank_alerts WHERE gym_id = ? AND status = 'waiting' AND amount = ? AND received_at >= ?",
            [$g, $claim['amount'], date('Y-m-d H:i:s', time() - self::EARLY_MINUTES * 60)]
        );
        return $rivals === 1 && count($alerts) === 1 ? self::settle($gym, $claim, $alerts[0]) : null;
    }

    /** A UPI payment was just recorded: the alert for it is spent, so it can never confirm a second one. */
    public static function use(int $gymId, float $amount, int $paymentId): void
    {
        DB::query(
            "UPDATE bank_alerts SET status = 'matched', payment_id = ?
              WHERE gym_id = ? AND status = 'waiting' AND amount = ? AND received_at >= ? ORDER BY id DESC LIMIT 1",
            [$paymentId, $gymId, $amount, date('Y-m-d H:i:s', time() - 86400)]
        );
    }

    private static function settle(array $gym, array $claim, array $alert): ?array
    {
        try {
            $done = Tenant::run($gym, static fn() => DB::transaction(static function () use ($claim, $alert, $gym) {
                if (DB::value('SELECT status FROM bank_alerts WHERE id = ? FOR UPDATE', [$alert['id']]) !== 'waiting') {
                    return null;
                }
                $r = Claims::confirm($claim, null);
                return $r;
            }));
        } catch (\RuntimeException $e) {
            error_log("bank alert {$alert['id']} not applied: " . $e->getMessage());
            return null; // stays in the list for staff
        }
        if ($done) {
            Claims::tellMember($gym, $done, (float) $claim['amount']);
            Reminders::notifyStaff((int) $gym['id'], [
                'title' => money($claim['amount']) . ' received from ' . $done['member']['name'],
                'body'  => 'Confirmed by your bank alert' . ($alert['payer'] ? ' (' . $alert['payer'] . ')' : '') . '. Receipt #' . $done['receipt'] . ' is done.',
                'url'   => 'payments/' . $done['payment_id'] . '/receipt',
                'tag'   => 'gs-claim-' . $claim['id'],
            ]);
        }
        return $done;
    }

    private static function sameName(string $member, string $payer): bool
    {
        $words = static fn(string $s) => array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($s)) ?: [], static fn($w) => mb_strlen($w) >= 3);
        if (array_intersect($words($member), $words($payer))) {
            return true;
        }
        // a UPI ID is often the name run together: sunitadevi@ybl is Sunita Devi
        $joined = (string) preg_replace('/[^\p{L}]+/u', '', mb_strtolower($payer));
        foreach ($words($member) as $w) {
            if (mb_strlen($w) >= 4 && str_contains($joined, $w)) {
                return true;
            }
        }
        return false;
    }
}
