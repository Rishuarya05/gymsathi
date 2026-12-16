<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Tenant;
use App\Services\Automation;
use App\Services\BankAlerts;
use App\Services\Mailer;
use App\Services\Reminders;
use App\Services\Settings;

/** One page with everything that runs by itself, and the door the bank alerts come in through. */
final class AutomationController
{
    public function index(): void
    {
        $gym = Tenant::gym();
        $g = (int) $gym['id'];
        $alertUrl = Automation::alertUrl($gym);
        $settings = Settings::allFor($g);
        $since = date('Y-m-d H:i:s', time() - 30 * 86400);
        view('settings/automation', [
            'title'    => 'Automation',
            'gym'      => $gym,
            'auto'     => Automation::config($gym),
            'alertUrl' => $alertUrl,
            'seenAt'   => (int) ($settings['hook_seen_at'] ?? 0),
            'tickAt'   => (int) ($settings['rem_tick_at'] ?? 0),
            'alerts'   => DB::fetchAll('SELECT * FROM bank_alerts WHERE gym_id = ? ORDER BY id DESC LIMIT 8', [$g]),
            'mail'     => Mailer::enabled(),
            'wifi'     => \App\Services\Presence::running(['settings' => json_encode($settings)] + $gym),
            'backup'   => \App\Services\Backup::files($g)[0] ?? null,
            'summary'  => Reminders::summary($g),
            'done'     => [
                'joined'   => (int) DB::value("SELECT COUNT(*) FROM join_requests WHERE gym_id = ? AND status = 'approved' AND reviewed_by IS NULL AND reviewed_at >= ?", [$g, $since]),
                'paid'     => (int) DB::value("SELECT COUNT(*) FROM bank_alerts WHERE gym_id = ? AND status = 'matched' AND received_at >= ?", [$g, $since]),
                'checkins' => (int) DB::value("SELECT COUNT(*) FROM attendance WHERE gym_id = ? AND method = 'wifi' AND checked_in_at >= ?", [$g, $since]),
                'sent'     => (int) DB::value("SELECT COUNT(*) FROM reminders WHERE gym_id = ? AND status = 'sent' AND channel IN ('push','email') AND sent_at >= ?", [$g, $since]),
            ],
        ]);
    }

    public function update(): void
    {
        $auto = [];
        foreach (array_keys(Automation::DEFAULTS) as $k) {
            $auto[$k] = !empty($_POST[$k]);
        }
        Settings::set('auto', $auto);
        audit('automation.updated', 'gym', Tenant::id(), $auto);
        flash('success', 'Saved.');
        redirect('/settings/automation');
    }

    /** A new private address, if the old one was shared by mistake. */
    public function renewAlertUrl(): void
    {
        Automation::alertUrl(Tenant::gym(), true);
        audit('automation.alert_address_changed', 'gym', Tenant::id());
        flash('success', 'New address made. Put it in the app on your phone; the old one no longer works.');
        redirect('/settings/automation');
    }

    /** The gym's phone calls this with each bank alert. The secret in the address is the key. */
    public function bankAlert(string $gymId, string $secret): void
    {
        $gym = Automation::gymForAlert($gymId, $secret) ?? throw new HttpException(404);
        $in = $_POST;
        if (!$in) {
            $raw = (string) file_get_contents('php://input', false, null, 0, 20000);
            $json = json_decode($raw, true);
            if (is_array($json)) {
                $in = $json;
            } else {
                parse_str($raw, $in);
            }
        }
        $pick = static function (array $names) use ($in): string {
            foreach ($in as $k => $v) {
                if (is_scalar($v) && in_array(strtolower((string) $k), $names, true) && trim((string) $v) !== '') {
                    return trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', mb_scrub((string) $v, 'UTF-8')));
                }
            }
            return '';
        };
        $text = trim($pick(['title', 'subject']) . ' ' . $pick(['text', 'message', 'msg', 'body', 'sms', 'content']));
        $from = $pick(['from', 'sender', 'app', 'address', 'number']);
        if ($text === '') {
            json_response(['ok' => false, 'error' => 'No message text received. Send "from" and "text".'], 422);
        }
        if (!BankAlerts::trustedSender($from)) {
            // Someone could text "Rs 800 credited" from their own phone, so only bank and payment-app names count
            json_response(['ok' => false, 'error' => 'Ignored: the sender is not a bank or payment app.', 'from' => mb_substr($from, 0, 60)], 422);
        }
        json_response(['ok' => true, 'result' => BankAlerts::receive($gym, $from, $text)]);
    }
}
