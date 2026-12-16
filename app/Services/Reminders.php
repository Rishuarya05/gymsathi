<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Reminders that cost nothing to send.
 *
 * Every day the system lines up who should hear from the gym (plan ending, plan
 * ended, dues, birthday, welcome). Then:
 *   1. Members who turned on reminders on their phone get a notification
 *      automatically at the gym's chosen time. Nobody has to do anything.
 *   2. Everyone else waits in the "Reminders" list, one tap each on WhatsApp.
 *   3. If those are still waiting at the gym's chosen evening time, staff get
 *      a notification nudging them to send.
 *
 * Works without any gym session, so the scheduled job (cron/run.php) can use it.
 */
final class Reminders
{
    public const KINDS = [
        'renew_today' => ['label' => 'Plan ends today',  'icon' => 'alarm-clock', 'tone' => 'bad'],
        'renew_soon'  => ['label' => 'Plan ending soon', 'icon' => 'clock',       'tone' => 'warn'],
        'renew_after' => ['label' => 'Plan ended',       'icon' => 'rotate-ccw',  'tone' => 'bad'],
        'dues'        => ['label' => 'Dues pending',     'icon' => 'indian-rupee', 'tone' => 'warn'],
        'welcome'     => ['label' => 'Welcome',          'icon' => 'hand-heart',  'tone' => 'brand'],
        'birthday'    => ['label' => 'Birthday',         'icon' => 'cake',        'tone' => 'brand'],
    ];

    /** Most important first. A member never gets more than one reminder at a time. */
    private const PRIORITY = ['renew_today', 'renew_soon', 'renew_after', 'birthday', 'welcome', 'dues'];

    public const LANGS = ['en' => 'English', 'hinglish' => 'Hinglish', 'hi' => 'हिंदी'];

    /** No phone notifications after this time, even if the job runs late. */
    private const QUIET_FROM = '21:00';

    public const DEFAULTS = [
        'welcome'     => ['on' => true],
        'renew_soon'  => ['on' => true, 'days' => 3],
        'renew_today' => ['on' => true],
        'renew_after' => ['on' => true, 'days' => 2],
        'dues'        => ['on' => true, 'days' => 7],
        'birthday'    => ['on' => true],
        'send_at'     => '10:00',
        'nudge_at'    => '18:00',
        'lang'        => 'en',
        'templates'   => [],
    ];

    /** WhatsApp messages. {link} is the member's personal page with UPI payment and the 🔔 button. */
    public const TEMPLATES = [
        'en' => [
            'welcome'     => "Welcome to {gym}, {name}! 💪\nYour membership card, plan and payments are all here:\n{link}\nTap 🔔 on that page and we'll remind you before your plan ends.",
            'renew_soon'  => "Hi {name} 👋\nYour {plan} plan at {gym} ends {days} ({date}).\nRenew in a few seconds with UPI:\n{link}",
            'renew_today' => "Hi {name}, your {plan} plan at {gym} ends today.\nRenew now to keep training without a break 💪\n{link}",
            'renew_after' => "Hi {name}, we miss you at {gym}! Your plan ended on {date}.\nRenew here and get back on track:\n{link}",
            'dues'        => "Hi {name}, a gentle reminder from {gym}: {amount} is pending on your membership.\nPay with UPI here:\n{link}\nThank you 🙏",
            'birthday'    => "Happy birthday, {name}! 🎂\nWishing you a strong and healthy year ahead.\n— Team {gym}",
        ],
        'hinglish' => [
            'welcome'     => "{gym} mein aapka swagat hai, {name}! 💪\nAapka membership card, plan aur payments yahan hain:\n{link}\nUs page par 🔔 dabayein, plan khatam hone se pehle hum yaad dila denge.",
            'renew_soon'  => "Namaste {name} 🙏\n{gym} mein aapka {plan} plan {days} ({date}) khatam ho raha hai.\nUPI se kuch second mein renew karein:\n{link}",
            'renew_today' => "Namaste {name}, {gym} mein aapka {plan} plan aaj khatam ho raha hai.\nBina break ke training jaari rakhne ke liye abhi renew karein 💪\n{link}",
            'renew_after' => "{name}, {gym} mein aapki kami mehsoos ho rahi hai! Aapka plan {date} ko khatam ho gaya.\nYahan renew karein aur wapas track par aayein:\n{link}",
            'dues'        => "Namaste {name}, {gym} se ek yaad: aapki membership ka {amount} baaki hai.\nUPI se yahan pay karein:\n{link}\nDhanyavaad 🙏",
            'birthday'    => "Janamdin ki dher saari shubhkamnayein, {name}! 🎂\nAapka saal sehatmand aur strong rahe.\n— Team {gym}",
        ],
        'hi' => [
            'welcome'     => "{gym} में आपका स्वागत है, {name}! 💪\nआपका मेंबरशिप कार्ड, प्लान और पेमेंट यहाँ हैं:\n{link}\nउस पेज पर 🔔 दबाएँ, प्लान ख़त्म होने से पहले हम याद दिला देंगे।",
            'renew_soon'  => "नमस्ते {name} 🙏\n{gym} में आपका {plan} प्लान {days} ({date}) ख़त्म हो रहा है।\nUPI से कुछ सेकंड में रिन्यू करें:\n{link}",
            'renew_today' => "नमस्ते {name}, {gym} में आपका {plan} प्लान आज ख़त्म हो रहा है।\nबिना ब्रेक के ट्रेनिंग जारी रखने के लिए अभी रिन्यू करें 💪\n{link}",
            'renew_after' => "{name}, {gym} में आपकी कमी महसूस हो रही है! आपका प्लान {date} को ख़त्म हो गया।\nयहाँ रिन्यू करें और फिर से शुरू करें:\n{link}",
            'dues'        => "नमस्ते {name}, {gym} की ओर से याद दिलाना था: आपकी मेंबरशिप के {amount} बाकी हैं।\nUPI से यहाँ पेमेंट करें:\n{link}\nधन्यवाद 🙏",
            'birthday'    => "जन्मदिन की ढेर सारी शुभकामनाएँ, {name}! 🎂\nआपका यह साल सेहतमंद और दमदार रहे।\n— टीम {gym}",
        ],
    ];

    /** Phone notifications are short; tapping one opens the member's page. */
    private const PUSH = [
        'en' => [
            'welcome'     => 'Welcome to {gym}! Your membership card is ready.',
            'renew_soon'  => 'Your {plan} plan ends {days} ({date}). Tap to renew with UPI.',
            'renew_today' => 'Your {plan} plan ends today. Tap to renew with UPI.',
            'renew_after' => 'Your plan ended on {date}. Tap to renew and get back on track.',
            'dues'        => '{amount} is pending on your membership. Tap to pay with UPI.',
            'birthday'    => 'Happy birthday, {name}! 🎂 Have a strong year ahead.',
        ],
        'hinglish' => [
            'welcome'     => '{gym} mein swagat hai! Aapka membership card taiyaar hai.',
            'renew_soon'  => 'Aapka {plan} plan {days} ({date}) khatam ho raha hai. UPI se renew karne ke liye tap karein.',
            'renew_today' => 'Aapka {plan} plan aaj khatam ho raha hai. Renew karne ke liye tap karein.',
            'renew_after' => 'Aapka plan {date} ko khatam ho gaya. Renew karke wapas aayein.',
            'dues'        => 'Aapki membership ka {amount} baaki hai. UPI se pay karne ke liye tap karein.',
            'birthday'    => 'Janamdin mubarak ho, {name}! 🎂',
        ],
        'hi' => [
            'welcome'     => '{gym} में आपका स्वागत है! आपका मेंबरशिप कार्ड तैयार है।',
            'renew_soon'  => 'आपका {plan} प्लान {days} ({date}) ख़त्म हो रहा है। UPI से रिन्यू करने के लिए टैप करें।',
            'renew_today' => 'आपका {plan} प्लान आज ख़त्म हो रहा है। रिन्यू करने के लिए टैप करें।',
            'renew_after' => 'आपका प्लान {date} को ख़त्म हो गया। रिन्यू करके फिर से शुरू करें।',
            'dues'        => 'आपकी मेंबरशिप के {amount} बाकी हैं। UPI से पेमेंट के लिए टैप करें।',
            'birthday'    => 'जन्मदिन की शुभकामनाएँ, {name}! 🎂',
        ],
    ];

    // ───────────── Settings ─────────────

    /** The gym's reminder settings, with defaults filled in. */
    public static function config(array $gym): array
    {
        $saved = (json_decode((string) ($gym['settings'] ?? ''), true) ?: [])['reminders'] ?? [];
        $c = array_replace_recursive(self::DEFAULTS, is_array($saved) ? $saved : []);
        if (!isset(self::LANGS[$c['lang']])) {
            $c['lang'] = 'en';
        }
        return $c;
    }

    public static function defaultTemplate(string $kind, string $lang): string
    {
        return self::TEMPLATES[$lang][$kind] ?? self::TEMPLATES['en'][$kind];
    }

    public static function template(array $c, string $kind): string
    {
        $custom = trim((string) ($c['templates'][$kind] ?? ''));
        return $custom !== '' ? $custom : self::defaultTemplate($kind, $c['lang']);
    }

    // ───────────── Messages ─────────────

    /**
     * Fill in a template for one member.
     * $member: id, name, portal_token, expires_on, due_amount, plan_name
     */
    public static function render(string $template, array $gym, array $member, string $lang, bool $withLink = true): string
    {
        $plan = trim((string) ($member['plan_name'] ?? ''));
        $text = strtr($template, [
            '{name}'   => first_name((string) $member['name']),
            '{gym}'    => $gym['name'],
            '{plan}'   => $plan !== '' ? $plan : ($lang === 'hi' ? 'मेंबरशिप' : 'membership'),
            '{date}'   => !empty($member['expires_on']) ? date('j M', strtotime($member['expires_on'])) : '',
            '{days}'   => self::daysPhrase($member['expires_on'] ?? null, $lang),
            '{amount}' => money($member['due_amount'] ?? 0),
            '{upi}'    => (string) ($gym['upi_id'] ?? ''),
            '{link}'   => $withLink ? member_link($member) : '',
        ]);
        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /** The WhatsApp message for one reminder. */
    public static function message(array $gym, array $c, string $kind, array $member): string
    {
        return self::render(self::template($c, $kind), $gym, $member, $c['lang']);
    }

    public static function pushText(array $gym, array $c, string $kind, array $member): string
    {
        return self::render(self::PUSH[$c['lang']][$kind], $gym, $member, $c['lang'], false);
    }

    private static function daysPhrase(?string $date, string $lang): string
    {
        if (!$date) {
            return '';
        }
        $d = days_between(today(), $date);
        return match ($lang) {
            'hi'       => $d === 0 ? 'आज' : ($d === 1 ? 'कल' : ($d > 1 ? "{$d} दिन में" : abs($d) . ' दिन पहले')),
            'hinglish' => $d === 0 ? 'aaj' : ($d === 1 ? 'kal' : ($d > 1 ? "{$d} din mein" : abs($d) . ' din pehle')),
            default    => $d === 0 ? 'today' : ($d === 1 ? 'tomorrow' : ($d > 1 ? "in {$d} days" : abs($d) . ' days ago')),
        };
    }

    // ───────────── Lining up the day's reminders ─────────────

    /**
     * Create today's reminders for a gym. Safe to run any number of times a day:
     * the same reminder is never created twice. Returns how many were added.
     */
    public static function generate(array $gym, ?string $today = null): int
    {
        $today ??= today();
        $g = (int) $gym['id'];
        $c = self::config($gym);

        self::resolve($g, $c, $today);

        $sentToday = array_flip(array_map('intval', array_column(DB::fetchAll(
            "SELECT DISTINCT member_id FROM reminders WHERE gym_id = ? AND status = 'sent' AND sent_at >= ?",
            [$g, $today . ' 00:00:00']
        ), 'member_id')));
        $pending = [];
        foreach (DB::fetchAll("SELECT id, member_id, kind FROM reminders WHERE gym_id = ? AND status = 'pending'", [$g]) as $p) {
            $pending[(int) $p['member_id']] = $p;
        }
        $rank = array_flip(self::PRIORITY);

        $added = 0;
        foreach (self::PRIORITY as $kind) {
            if (empty($c[$kind]['on'])) {
                continue;
            }
            foreach (self::candidates($kind, $g, $c, $today) as $row) {
                $memberId = (int) $row['id'];
                if (isset($sentToday[$memberId])) {
                    continue; // already heard from the gym today
                }
                $existing = $pending[$memberId] ?? null;
                if ($existing && $rank[$kind] >= $rank[$existing['kind']]) {
                    continue; // something as important is already waiting
                }
                $key = [$g, $memberId, $kind, (string) $row['ref']];
                $inserted = DB::query(
                    "INSERT IGNORE INTO reminders (gym_id, member_id, kind, ref, due_on, status, created_at)
                     VALUES (?, ?, ?, ?, ?, 'pending', ?)",
                    [...$key, $today, now()]
                )->rowCount() > 0
                    // Put back one that was only dropped because the rule was off or the member archived
                    || DB::query(
                        "UPDATE reminders SET status = 'pending', cancel_reason = NULL, due_on = ?, created_at = ?
                          WHERE gym_id = ? AND member_id = ? AND kind = ? AND ref = ?
                            AND status = 'cancelled' AND cancel_reason IN ('turned_off', 'archived')",
                        [$today, now(), ...$key]
                    )->rowCount() > 0;
                if (!$inserted) {
                    continue;
                }
                $added++;
                if ($existing) { // the newer, more important reminder replaces the older one
                    DB::query(
                        "UPDATE reminders SET status = 'cancelled', cancel_reason = 'superseded' WHERE id = ? AND status = 'pending'",
                        [$existing['id']]
                    );
                }
                $pending[$memberId] = ['id' => (int) DB::pdo()->lastInsertId(), 'member_id' => $memberId, 'kind' => $kind];
            }
        }
        return $added;
    }

    /** Members who should get a reminder of this kind today. Each row: id, ref */
    private static function candidates(string $kind, int $g, array $c, string $today): array
    {
        $base = 'FROM members m WHERE m.gym_id = ? AND m.is_archived = 0';
        switch ($kind) {
            case 'renew_today':
                return DB::fetchAll("SELECT m.id, m.expires_on AS ref {$base} AND m.expires_on = ?", [$g, $today]);

            case 'renew_soon':
                $days = max(1, min(30, (int) $c['renew_soon']['days']));
                return DB::fetchAll(
                    "SELECT m.id, m.expires_on AS ref {$base} AND m.expires_on > ? AND m.expires_on <= ?",
                    [$g, $today, add_days($today, $days)]
                );

            case 'renew_after':
                // N days after the plan ended. A 2-day window catches days the job didn't run.
                $days = max(1, min(60, (int) $c['renew_after']['days']));
                return DB::fetchAll(
                    "SELECT m.id, m.expires_on AS ref {$base} AND m.expires_on >= ? AND m.expires_on <= ?",
                    [$g, add_days($today, -$days - 2), add_days($today, -$days)]
                );

            case 'dues':
                // Every N days while money is owed, but not right after a bill or a payment
                $every = max(1, min(60, (int) $c['dues']['days']));
                return DB::fetchAll(
                    "SELECT m.id, ? AS ref {$base} AND m.due_amount > 0
                       AND (m.pay_by IS NULL OR m.pay_by <= ?)
                       AND (m.expires_on IS NULL OR m.expires_on >= ?)
                       AND NOT EXISTS (SELECT 1 FROM reminders r WHERE r.gym_id = m.gym_id AND r.member_id = m.id
                                       AND r.kind = 'dues' AND r.status = 'sent' AND r.sent_at >= ?)
                       AND NOT EXISTS (SELECT 1 FROM reminders k WHERE k.gym_id = m.gym_id AND k.member_id = m.id
                                       AND k.kind = 'dues' AND k.status = 'cancelled' AND k.cancel_reason = 'skipped' AND k.due_on >= ?)
                       AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.gym_id = m.gym_id AND p.member_id = m.id
                                       AND p.status = 'completed' AND p.paid_at >= ?)
                       AND NOT EXISTS (SELECT 1 FROM memberships ms WHERE ms.gym_id = m.gym_id AND ms.member_id = m.id
                                       AND ms.status = 'active' AND ms.created_at >= ?)",
                    [$today, $g, $today, add_days($today, -90), add_days($today, -($every - 1)) . ' 00:00:00', add_days($today, -($every - 1)),
                     add_days($today, -2) . ' 00:00:00', add_days($today, -2) . ' 00:00:00']
                );

            case 'birthday':
                $days = [date('m-d', strtotime($today))];
                if ($days[0] === '02-28' && !date('L', strtotime($today))) {
                    $days[] = '02-29'; // leap-day birthdays get wished on 28 Feb
                }
                $in = implode(',', array_fill(0, count($days), '?'));
                return DB::fetchAll(
                    "SELECT m.id, ? AS ref {$base} AND m.dob IS NOT NULL AND DATE_FORMAT(m.dob, '%m-%d') IN ({$in})
                       AND (m.expires_on >= ? OR m.joined_on >= ?)",
                    [date('Y', strtotime($today)), $g, ...$days, add_days($today, -60), add_days($today, -60)]
                );

            case 'welcome':
                return DB::fetchAll(
                    "SELECT m.id, 'joined' AS ref {$base} AND m.source <> 'import' AND m.created_at >= ?",
                    [$g, add_days($today, -2) . ' 00:00:00']
                );
        }
        return [];
    }

    /** Cancel reminders that no longer make sense: renewed, paid, turned off, or too old. */
    public static function resolve(int $g, array $c, ?string $today = null): void
    {
        $today ??= today();
        DB::query(
            "UPDATE reminders r JOIN members m ON m.id = r.member_id
                SET r.status = 'cancelled', r.cancel_reason = 'renewed'
              WHERE r.gym_id = ? AND r.status = 'pending' AND r.kind IN ('renew_soon','renew_today','renew_after')
                AND (m.expires_on IS NULL OR m.expires_on <> r.ref)",
            [$g]
        );
        DB::query(
            "UPDATE reminders r JOIN members m ON m.id = r.member_id
                SET r.status = 'cancelled', r.cancel_reason = 'paid'
              WHERE r.gym_id = ? AND r.status = 'pending' AND r.kind = 'dues' AND m.due_amount <= 0",
            [$g]
        );
        DB::query( // they got more time to pay
            "UPDATE reminders r JOIN members m ON m.id = r.member_id
                SET r.status = 'cancelled', r.cancel_reason = 'pay_later'
              WHERE r.gym_id = ? AND r.status = 'pending' AND r.kind = 'dues' AND m.pay_by > ?",
            [$g, $today]
        );
        DB::query(
            "UPDATE reminders r JOIN members m ON m.id = r.member_id
                SET r.status = 'cancelled', r.cancel_reason = 'archived'
              WHERE r.gym_id = ? AND r.status = 'pending' AND m.is_archived = 1",
            [$g]
        );
        $off = array_values(array_filter(array_keys(self::KINDS), static fn($k) => empty($c[$k]['on'])));
        if ($off) {
            DB::query(
                "UPDATE reminders SET status = 'cancelled', cancel_reason = 'turned_off'
                  WHERE gym_id = ? AND status = 'pending' AND kind IN (" . implode(',', array_fill(0, count($off), '?')) . ')',
                [$g, ...$off]
            );
        }
        // Not sent in time: a birthday wish or "ends today" is only right on the day
        DB::query(
            "UPDATE reminders SET status = 'missed'
              WHERE gym_id = ? AND status = 'pending'
                AND (due_on < ? OR (kind IN ('birthday','renew_today') AND due_on < ?))",
            [$g, add_days($today, -2), $today]
        );
    }

    // ───────────── The list staff see ─────────────

    /**
     * SQL: is this reminder (r) for this member (m) sent without anyone tapping? Yes if their phone gets
     * notifications, or if email is set up and they have an address. (channel is set to 'whatsapp' on a
     * waiting reminder when an email to them failed, so it goes to the tap list instead.)
     */
    public static function autoSql(): string
    {
        return '(EXISTS(SELECT 1 FROM push_subscriptions ps WHERE ps.gym_id = r.gym_id AND ps.member_id = r.member_id)'
            . (Mailer::enabled() ? ' OR (m.email IS NOT NULL AND r.channel IS NULL)' : '') . ')';
    }

    /** Reminders that need a tap on WhatsApp. */
    public static function waiting(int $gymId): int
    {
        return (int) DB::value(
            "SELECT COUNT(*) FROM reminders r JOIN members m ON m.id = r.member_id
              WHERE r.gym_id = ? AND r.status = 'pending' AND r.due_on <= ? AND NOT " . self::autoSql(),
            [$gymId, today()]
        );
    }

    private const ROW_SQL = "SELECT r.*, m.name, m.phone, m.email, m.photo_path, m.member_code, m.expires_on, m.due_amount, m.portal_token,
               (SELECT ms.plan_name FROM memberships ms WHERE ms.member_id = m.id AND ms.gym_id = m.gym_id AND ms.status = 'active'
                 ORDER BY ms.valid_till DESC, ms.id DESC LIMIT 1) AS plan_name,
               EXISTS(SELECT 1 FROM push_subscriptions ps WHERE ps.gym_id = r.gym_id AND ps.member_id = r.member_id) AS has_push
          FROM reminders r JOIN members m ON m.id = r.member_id";

    /** Reminders waiting to go out today, with the message ready. */
    public static function queue(array $gym): array
    {
        $c = self::config($gym);
        $auto = array_flip(array_map('intval', array_column(DB::fetchAll(
            "SELECT r.id FROM reminders r JOIN members m ON m.id = r.member_id WHERE r.gym_id = ? AND r.status = 'pending' AND " . self::autoSql(),
            [$gym['id']]
        ), 'id')));
        $rows = DB::fetchAll(
            self::ROW_SQL . " WHERE r.gym_id = ? AND r.status = 'pending' AND r.due_on <= ?
             ORDER BY FIELD(r.kind, 'renew_today','renew_soon','renew_after','dues','welcome','birthday'), m.name",
            [$gym['id'], today()]
        );
        foreach ($rows as &$r) {
            $r['text'] = self::message($gym, $c, $r['kind'], self::memberOf($r));
            $r['auto'] = isset($auto[(int) $r['id']]);
        }
        return $rows;
    }

    public static function history(int $gymId, int $days = 7): array
    {
        return DB::fetchAll(
            "SELECT r.*, m.name, m.photo_path, m.member_code, u.name AS sent_by_name
               FROM reminders r JOIN members m ON m.id = r.member_id LEFT JOIN users u ON u.id = r.sent_by
              WHERE r.gym_id = ? AND r.status = 'sent' AND r.sent_at >= ?
              ORDER BY r.sent_at DESC LIMIT 200",
            [$gymId, add_days(today(), -($days - 1)) . ' 00:00:00']
        );
    }

    /** Numbers for the dashboard and the Reminders page. */
    public static function summary(int $gymId): array
    {
        $today = today();
        $auto = self::autoSql();
        $r = DB::fetch(
            "SELECT
                COALESCE(SUM(r.status = 'sent' AND r.channel IN ('push','email') AND r.sent_at >= ?), 0) AS auto_today,
                COALESCE(SUM(r.status = 'sent' AND r.channel = 'whatsapp' AND r.sent_at >= ?), 0) AS wa_today,
                COALESCE(SUM(r.status = 'pending' AND r.due_on <= ? AND NOT {$auto}), 0) AS waiting,
                COALESCE(SUM(r.status = 'pending' AND r.due_on <= ? AND {$auto}), 0) AS auto_waiting
             FROM reminders r
             JOIN members m ON m.id = r.member_id
             WHERE r.gym_id = ? AND (r.status = 'pending' OR r.sent_at >= ?)",
            [$today . ' 00:00:00', $today . ' 00:00:00', $today, $today, $gymId, $today . ' 00:00:00']
        );
        return array_map('intval', $r) + [
            'claims'     => (int) DB::value("SELECT COUNT(*) FROM payment_claims WHERE gym_id = ? AND status = 'pending'", [$gymId]),
            'subscribed' => (int) DB::value(
                'SELECT COUNT(*) FROM members m WHERE m.gym_id = ? AND m.is_archived = 0 AND m.expires_on >= ? AND (EXISTS(SELECT 1 FROM push_subscriptions ps WHERE ps.gym_id = m.gym_id AND ps.member_id = m.id)'
                . (Mailer::enabled() ? ' OR m.email IS NOT NULL' : '') . ')',
                [$gymId, add_days($today, -30)]
            ),
            'members'    => (int) DB::value("SELECT COUNT(*) FROM members WHERE gym_id = ? AND is_archived = 0 AND expires_on >= ?", [$gymId, add_days($today, -30)]),
        ];
    }

    /** Staff sent it on WhatsApp. Returns false if it was already handled. */
    public static function markSent(array $gym, int $id, ?int $userId): bool
    {
        $r = DB::fetch(self::ROW_SQL . " WHERE r.id = ? AND r.gym_id = ? AND r.status = 'pending'", [$id, $gym['id']]);
        if (!$r) {
            return false;
        }
        $text = self::message($gym, self::config($gym), $r['kind'], self::memberOf($r));
        return DB::query(
            "UPDATE reminders SET status = 'sent', channel = 'whatsapp', message = ?, sent_at = ?, sent_by = ?
              WHERE id = ? AND gym_id = ? AND status = 'pending'",
            [$text, now(), $userId, $id, $gym['id']]
        )->rowCount() > 0;
    }

    public static function skip(int $gymId, int $id): bool
    {
        return DB::query(
            "UPDATE reminders SET status = 'cancelled', cancel_reason = 'skipped' WHERE id = ? AND gym_id = ? AND status = 'pending'",
            [$id, $gymId]
        )->rowCount() > 0;
    }

    /**
     * Staff tapped a "Remind" button outside the Reminders page: write it down, so the same person isn't
     * reminded again today. Returns the message kind, or null if there is nothing to remind them about.
     */
    public static function sentByHand(array $gym, array $member, ?int $userId): ?string
    {
        $s = member_status($member);
        $kind = match (true) {
            $s['key'] === 'expiring' => $s['days'] === 0 ? 'renew_today' : 'renew_soon',
            $s['key'] === 'expired'  => 'renew_after',
            (float) $member['due_amount'] > 0 => 'dues',
            default => null,
        };
        if ($kind === null) {
            return null;
        }
        $g = (int) $gym['id'];
        $text = self::message($gym, self::config($gym), $kind, $member + ['plan_name' => (string) DB::value('SELECT name FROM membership_plans WHERE id = ? AND gym_id = ?', [$member['current_plan_id'], $g])]);
        self::recordSent($g, (int) $member['id'], $kind, $kind === 'dues' ? today() : (string) $member['expires_on'], 'whatsapp', $text, $userId);
        DB::query("UPDATE reminders SET status = 'cancelled', cancel_reason = 'superseded' WHERE gym_id = ? AND member_id = ? AND status = 'pending' AND kind IN ('renew_soon','renew_today','renew_after','dues')", [$g, $member['id']]);
        return $kind;
    }

    /** The message for a "Remind" button next to a member, in the gym's own words and language. */
    public static function textFor(array $gym, array $c, array $member): ?string
    {
        $s = member_status($member);
        $kind = match (true) {
            $s['key'] === 'expiring' => $s['days'] === 0 ? 'renew_today' : 'renew_soon',
            $s['key'] === 'expired'  => 'renew_after',
            (float) $member['due_amount'] > 0 => 'dues',
            default => null,
        };
        return $kind ? self::message($gym, $c, $kind, $member) : null;
    }

    /** Members reminded today. @return array<int,true> */
    public static function remindedToday(int $gymId): array
    {
        return array_fill_keys(array_map('intval', array_column(DB::fetchAll(
            "SELECT DISTINCT member_id FROM reminders WHERE gym_id = ? AND status = 'sent' AND sent_at >= ?", [$gymId, today() . ' 00:00:00']
        ), 'member_id')), true);
    }

    /** Record a reminder that went out some other way (e.g. the "You're in!" notification on approval). */
    public static function recordSent(int $gymId, int $memberId, string $kind, string $ref, string $channel, string $message, ?int $userId = null): void
    {
        DB::query(
            "INSERT INTO reminders (gym_id, member_id, kind, ref, due_on, status, channel, message, sent_at, sent_by, created_at)
             VALUES (?, ?, ?, ?, ?, 'sent', ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = 'sent', channel = VALUES(channel), message = VALUES(message),
                                     sent_at = VALUES(sent_at), sent_by = VALUES(sent_by)",
            [$gymId, $memberId, $kind, $ref, today(), $channel, $message, now(), $userId, now()]
        );
    }

    // ───────────── Sending automatically ─────────────

    /**
     * The regular job: line up reminders, send phone notifications that are due,
     * and nudge staff. Run by cron/run.php, and also in the background while staff
     * use the app (so it works even where cron isn't set up).
     */
    public static function tick(array $gym): array
    {
        $g = (int) $gym['id'];
        // Lock names are server-wide: include the database, so a staging copy on the
        // same server never makes the live site skip its run.
        $lock = 'gs_tick:' . substr((string) config('db.name'), 0, 40) . ':' . $g;
        if ((int) DB::value('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return ['skipped' => 'already running'];
        }
        try {
            $gym = DB::fetch('SELECT * FROM gyms WHERE id = ?', [$g]) ?? $gym; // fresh settings
            Daily::run($gym);
            $c = self::config($gym);
            $added = self::generate($gym);
            $pushed = self::sendDue($gym, $c) + self::sendEmails($gym, $c);
            $staff = self::nudgeStaff($gym, $c) + self::eveningSummary($gym);
            Settings::setFor($g, ['rem_tick_at' => time()]);
            return ['added' => $added, 'pushed' => $pushed, 'staff' => $staff];
        } finally {
            DB::value('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** Is it a time when phone notifications may go out? */
    public static function inSendingHours(array $c, ?string $time = null): bool
    {
        $time ??= date('H:i');
        return $time >= $c['send_at'] && $time < self::QUIET_FROM;
    }

    /** Send today's reminders as phone notifications to members who turned them on. */
    public static function sendDue(array $gym, array $c): int
    {
        if (!self::inSendingHours($c)) {
            return 0;
        }
        $rows = DB::fetchAll(
            self::ROW_SQL . " WHERE r.gym_id = ? AND r.status = 'pending' AND r.due_on <= ?
               AND EXISTS(SELECT 1 FROM push_subscriptions ps WHERE ps.gym_id = r.gym_id AND ps.member_id = r.member_id)
             LIMIT 1000",
            [$gym['id'], today()]
        );
        if (!$rows) {
            return 0;
        }

        $subs = [];
        foreach (DB::fetchAll(
            'SELECT id, member_id, endpoint, p256dh, auth FROM push_subscriptions WHERE gym_id = ? AND member_id IN ('
            . implode(',', array_fill(0, count($rows), '?')) . ')',
            [$gym['id'], ...array_column($rows, 'member_id')]
        ) as $s) {
            $subs[(int) $s['member_id']][] = $s;
        }

        $jobs = [];
        $jobReminder = [];
        $texts = [];
        foreach ($rows as $r) {
            $member = self::memberOf($r);
            $texts[$r['id']] = self::pushText($gym, $c, $r['kind'], $member);
            foreach ($subs[(int) $r['member_id']] ?? [] as $s) {
                $jobs[] = [
                    'sub'     => $s,
                    'payload' => ['title' => $gym['name'], 'body' => $texts[$r['id']], 'url' => MemberLink::path($member), 'tag' => 'gs-' . $r['kind']],
                    'opt'     => ['ttl' => 12 * 3600, 'urgency' => in_array($r['kind'], ['renew_today', 'dues'], true) ? 'high' : 'normal'],
                ];
                $jobReminder[] = (int) $r['id'];
            }
        }

        $delivered = [];
        foreach (WebPush::sendJobs($jobs) as $i => $code) {
            if ($code >= 200 && $code < 300) {
                $delivered[$jobReminder[$i]] = true;
            }
        }
        $sent = 0;
        foreach (array_keys($delivered) as $id) {
            $sent += DB::query(
                "UPDATE reminders SET status = 'sent', channel = 'push', message = ?, sent_at = ?, sent_by = NULL
                  WHERE id = ? AND status = 'pending'",
                [$texts[$id], now(), $id]
            )->rowCount();
        }
        return $sent;
    }

    /** Members without notifications but with an email address get it there. A few per run, so nothing waits long. */
    private static function sendEmails(array $gym, array $c): int
    {
        $room = min(25, Mailer::leftToday());
        if ($room <= 0 || !self::inSendingHours($c)) {
            return 0;
        }
        $rows = DB::fetchAll(
            self::ROW_SQL . " WHERE r.gym_id = ? AND r.status = 'pending' AND r.due_on <= ? AND r.channel IS NULL AND m.email IS NOT NULL
               AND NOT EXISTS(SELECT 1 FROM push_subscriptions ps WHERE ps.gym_id = r.gym_id AND ps.member_id = r.member_id)
             LIMIT {$room}",
            [$gym['id'], today()]
        );
        $sent = 0;
        foreach ($rows as $r) {
            $member = self::memberOf($r);
            $text = self::message($gym, $c, $r['kind'], $member);
            if (Mailer::send($r['email'], self::pushText($gym, $c, $r['kind'], $member), $text, $gym['name'])) {
                $sent += DB::query(
                    "UPDATE reminders SET status = 'sent', channel = 'email', message = ?, sent_at = ?, sent_by = NULL WHERE id = ? AND status = 'pending'",
                    [$text, now(), $r['id']]
                )->rowCount();
            } else {
                DB::query("UPDATE reminders SET channel = 'whatsapp' WHERE id = ? AND status = 'pending'", [$r['id']]); // to the tap list
            }
        }
        return $sent;
    }

    /** After 8:30 PM: the day's numbers on the owner's phone, once. */
    private static function eveningSummary(array $gym): int
    {
        $g = (int) $gym['id'];
        $today = today();
        $now = date('H:i');
        if ($now < '20:30' || $now >= '22:00' || !Automation::on($gym, 'summary') || (Settings::allFor($g)['day_summary_on'] ?? '') === $today) {
            return 0;
        }
        Settings::setFor($g, ['day_summary_on' => $today]);
        $from = $today . ' 00:00:00';
        $pay = DB::fetch("SELECT COALESCE(SUM(amount), 0) AS total, COUNT(*) AS n FROM payments WHERE gym_id = ? AND status = 'completed' AND paid_at >= ?", [$g, $from]);
        $visits = (int) DB::value('SELECT COUNT(*) FROM attendance WHERE gym_id = ? AND checked_in_at >= ?', [$g, $from]);
        $joined = (int) DB::value('SELECT COUNT(*) FROM members WHERE gym_id = ? AND is_archived = 0 AND created_at >= ?', [$g, $from]);
        $ending = (int) DB::value('SELECT COUNT(*) FROM members WHERE gym_id = ? AND is_archived = 0 AND expires_on = ?', [$g, add_days($today, 1)]);
        return (int) self::notifyOwner($g, [
            'title' => 'Today: ' . money($pay['total']) . ' collected',
            'body'  => "{$pay['n']} " . plural((int) $pay['n'], 'payment') . " · {$visits} " . plural($visits, 'visit') . " · {$joined} new · {$ending} " . plural($ending, 'plan') . ' ending tomorrow',
            'url'   => 'dashboard',
            'tag'   => 'gs-day',
        ], ['topic' => 'day-summary', 'ttl' => 6 * 3600]);
    }

    /** Notification to the owner only. */
    public static function notifyOwner(int $gymId, array $payload, array $opt = []): bool
    {
        $subs = DB::fetchAll(
            "SELECT ps.id, ps.endpoint, ps.p256dh, ps.auth FROM push_subscriptions ps
               JOIN users u ON u.id = ps.user_id AND u.gym_id = ps.gym_id
              WHERE ps.gym_id = ? AND u.status = 'active' AND u.role = 'owner'",
            [$gymId]
        );
        return WebPush::anyDelivered(WebPush::send($subs, $payload, $opt));
    }

    /**
     * Morning: tell staff what's waiting. Evening: if WhatsApp reminders are
     * still unsent, nudge them. Each at most once a day.
     */
    public static function nudgeStaff(array $gym, array $c): int
    {
        $now = date('H:i');
        $today = today();
        if ($now >= self::QUIET_FROM) {
            return 0;
        }
        $state = json_decode((string) ($gym['settings'] ?? ''), true) ?: [];
        $sent = 0;

        $morningDue = $now >= $c['send_at'] && ($state['rem_summary_on'] ?? '') !== $today;
        $eveningDue = $now >= $c['nudge_at'] && ($state['rem_nudge_on'] ?? '') !== $today;
        if (!$morningDue && !$eveningDue) {
            return 0;
        }
        $s = self::summary((int) $gym['id']);

        if ($eveningDue) {
            Settings::setFor((int) $gym['id'], ['rem_nudge_on' => $today, 'rem_summary_on' => $today]);
            if ($s['waiting'] > 0) {
                $sent += (int) self::notifyStaff((int) $gym['id'], [
                    'title' => $s['waiting'] . ' ' . plural($s['waiting'], 'member') . ' not reminded yet today',
                    'body'  => 'It takes about a minute. Tap to send them on WhatsApp.'
                        . ($s['claims'] > 0 ? ' Also ' . $s['claims'] . ' ' . plural($s['claims'], 'payment') . ' to confirm.' : ''),
                    'url'   => 'reminders',
                    'tag'   => 'gs-staff-nudge',
                ], ['urgency' => 'high', 'topic' => 'staff-nudge', 'ttl' => 3 * 3600]);
            }
        } elseif ($morningDue) {
            Settings::setFor((int) $gym['id'], ['rem_summary_on' => $today]);
            if ($s['waiting'] > 0 || $s['claims'] > 0) {
                $parts = [];
                if ($s['auto_today'] > 0) {
                    $parts[] = $s['auto_today'] . ' sent automatically';
                }
                if ($s['waiting'] > 0) {
                    $parts[] = $s['waiting'] . ' need one tap on WhatsApp';
                }
                if ($s['claims'] > 0) {
                    $parts[] = $s['claims'] . ' ' . plural($s['claims'], 'payment') . ' to confirm';
                }
                $sent += (int) self::notifyStaff((int) $gym['id'], [
                    'title' => "Today's reminders",
                    'body'  => ucfirst(implode(' · ', $parts)) . '.',
                    'url'   => 'reminders',
                    'tag'   => 'gs-staff-digest',
                ], ['topic' => 'staff-digest', 'ttl' => 6 * 3600]);
            }
        }
        return $sent;
    }

    /** Notification to the gym's staff phones (owner, managers, front desk). */
    public static function notifyStaff(int $gymId, array $payload, array $opt = []): bool
    {
        $subs = DB::fetchAll(
            "SELECT ps.id, ps.endpoint, ps.p256dh, ps.auth FROM push_subscriptions ps
               JOIN users u ON u.id = ps.user_id AND u.gym_id = ps.gym_id
              WHERE ps.gym_id = ? AND u.status = 'active' AND u.role IN ('owner','manager','receptionist')",
            [$gymId]
        );
        return WebPush::anyDelivered(WebPush::send($subs, $payload, $opt));
    }

    /** Notification to one member's phone(s). */
    public static function notifyMember(int $gymId, int $memberId, array $payload, array $opt = []): bool
    {
        $subs = DB::fetchAll('SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE gym_id = ? AND member_id = ?', [$gymId, $memberId]);
        return WebPush::anyDelivered(WebPush::send($subs, $payload, $opt));
    }

    /** The member fields a message needs, from a reminder row. */
    private static function memberOf(array $r): array
    {
        return [
            'id'           => (int) $r['member_id'],
            'name'         => $r['name'],
            'portal_token' => $r['portal_token'],
            'expires_on'   => $r['expires_on'],
            'due_amount'   => $r['due_amount'],
            'plan_name'    => $r['plan_name'],
        ];
    }
}
