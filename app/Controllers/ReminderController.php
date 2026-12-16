<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Tenant;
use App\Services\Reminders;
use App\Services\WebPush;

/** Today's reminders: what went out automatically, and what needs one tap on WhatsApp. */
final class ReminderController
{
    public function index(): void
    {
        $gym = Tenant::gym();
        $readOnly = Tenant::isReadOnly();
        if (!$readOnly) {
            Reminders::generate($gym);
        }
        $queue = Reminders::queue($gym);
        $claims = DB::fetchAll(
            "SELECT c.*, m.name, m.phone, m.photo_path, m.member_code, p.name AS plan_name
               FROM payment_claims c JOIN members m ON m.id = c.member_id
               LEFT JOIN membership_plans p ON p.id = c.plan_id AND p.gym_id = c.gym_id
              WHERE c.gym_id = ? AND c.status = 'pending' ORDER BY c.created_at",
            [$gym['id']]
        );

        view('reminders/index', [
            'title'    => 'Reminders',
            'gym'      => $gym,
            'config'   => Reminders::config($gym),
            'manual'   => array_values(array_filter($queue, static fn($r) => !$r['auto'])),
            'auto'     => array_values(array_filter($queue, static fn($r) => $r['auto'])),
            'claims'   => $claims,
            'summary'  => Reminders::summary((int) $gym['id']),
            'history'  => Reminders::history((int) $gym['id']),
            'readOnly' => $readOnly,
            'vapid'    => self::vapidKey(),
            'scripts'  => ['js/push.js', 'js/reminders.js'],
        ]);
    }

    /** Staff opened WhatsApp for this reminder. */
    public function sent(string $id): void
    {
        $ok = Reminders::markSent(Tenant::gym(), (int) $id, Auth::id());
        json_response(['ok' => $ok, 'summary' => Reminders::summary(Tenant::id())]);
    }

    public function skip(string $id): void
    {
        $ok = Reminders::skip(Tenant::id(), (int) $id);
        if (Request::expectsJson()) {
            json_response(['ok' => $ok, 'summary' => Reminders::summary(Tenant::id())]);
        }
        flash('success', 'Reminder skipped.');
        redirect('/reminders');
    }

    /**
     * Called in the background by the app every few minutes while staff use it, so
     * reminders keep going out even on hosting without a scheduled job.
     */
    public function tick(): void
    {
        session_write_close(); // don't make the staff's next page wait for this
        $gym = Tenant::gym();
        if (Tenant::isReadOnly()) {
            json_response(['ok' => false, 'reason' => 'read-only']);
        }
        $last = (int) Tenant::setting('rem_tick_at', 0);
        if (time() - $last < 5 * 60) {
            json_response(['ok' => true, 'skipped' => 'recent']);
        }
        @set_time_limit(120);
        ignore_user_abort(true);
        json_response(['ok' => true] + Reminders::tick($gym));
    }

    /**
     * Keeps every gym's reminders moving with no scheduled job: any visitor's page (a member's page, the
     * join form) calls this quietly, and a free uptime monitor can too. Safe for anyone to call: it only
     * does work that is due, for gyms not looked at in the last 10 minutes.
     */
    public function pulse(): void
    {
        session_write_close();
        $last = (int) DB::value("SELECT value FROM app_settings WHERE name = 'pulse_at'");
        if (time() - $last < 60) {
            json_response(['ok' => true, 'skipped' => 'recent']);
        }
        DB::query("INSERT INTO app_settings (name, value, updated_at) VALUES ('pulse_at', ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)", [(string) time(), now()]);
        @set_time_limit(60);
        ignore_user_abort(true);
        $gyms = DB::fetchAll(
            "SELECT * FROM gyms WHERE status <> 'suspended' AND COALESCE(JSON_EXTRACT(settings, '$.rem_tick_at'), 0) < ?
              ORDER BY COALESCE(JSON_EXTRACT(settings, '$.rem_tick_at'), 0) LIMIT 5",
            [time() - 600]
        );
        foreach ($gyms as $gym) {
            try {
                Tenant::access($gym) === 'readonly' ? \App\Services\Settings::setFor((int) $gym['id'], ['rem_tick_at' => time()]) : Reminders::tick($gym);
            } catch (\Throwable $e) {
                error_log("pulse: gym {$gym['id']} failed: " . $e->getMessage());
            }
        }
        json_response(['ok' => true]);
    }

    /** Public key phones need to subscribe; null if this server can't do notifications. */
    public static function vapidKey(): ?string
    {
        try {
            return WebPush::publicKey();
        } catch (\Throwable $e) {
            error_log('Notifications unavailable: ' . $e->getMessage());
            return null;
        }
    }
}
