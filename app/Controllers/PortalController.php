<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Tenant;
use App\Core\Upload;
use App\Core\Validator;
use App\Services\BankAlerts;
use App\Services\Billing;
use App\Services\Insights;
use App\Services\Intents;
use App\Services\MemberLink;
use App\Services\Presence;
use App\Services\Reminders;

/**
 * The member's own page (/m/{token}), opened from WhatsApp or a notification.
 * No login: the long random token in the link is the key. Shows their plan,
 * lets them pay by UPI and tell the gym, and turn on free reminders.
 */
final class PortalController
{
    private const MAX_CLAIMS_PER_DAY = 5;

    public function show(string $token): void
    {
        [$member, $gym] = $this->load($token);
        $g = (int) $gym['id'];

        $current = DB::fetch(
            "SELECT * FROM memberships WHERE gym_id = ? AND member_id = ? AND status = 'active' ORDER BY valid_till DESC, id DESC LIMIT 1",
            [$g, $member['id']]
        );
        $plans = DB::fetchAll('SELECT * FROM membership_plans WHERE gym_id = ? AND is_active = 1 ORDER BY sort_order, price', [$g]);
        $payments = DB::fetchAll(
            "SELECT receipt_no, amount, method, paid_at FROM payments WHERE gym_id = ? AND member_id = ? AND status = 'completed'
             ORDER BY paid_at DESC LIMIT 5",
            [$g, $member['id']]
        );
        $visits = DB::fetch(
            'SELECT SUM(checked_in_at >= ?) AS month, MAX(checked_in_at) AS last FROM attendance WHERE gym_id = ? AND member_id = ?',
            [date('Y-m-01 00:00:00'), $g, $member['id']]
        );
        $claim = DB::fetch(
            "SELECT c.*, p.name AS plan_name FROM payment_claims c LEFT JOIN membership_plans p ON p.id = c.plan_id
              WHERE c.gym_id = ? AND c.member_id = ? AND c.status = 'pending' ORDER BY c.id DESC LIMIT 1",
            [$g, $member['id']]
        );
        // "Not received" in the last week, and nothing paid since: say so, or the member pays a second time
        $refused = $claim ? null : DB::fetch(
            "SELECT c.amount, c.created_at FROM payment_claims c
              WHERE c.gym_id = ? AND c.member_id = ? AND c.status = 'rejected' AND c.reviewed_at >= ?
                AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.gym_id = c.gym_id AND p.member_id = c.member_id AND p.status = 'completed' AND p.created_at >= c.created_at)
              ORDER BY c.id DESC LIMIT 1",
            [$g, $member['id'], date('Y-m-d H:i:s', time() - 7 * 86400)]
        );

        if (Request::query('phone') === 'ok') {
            flash('success', 'Your phone is connected. From now on your visits are counted by themselves.');
            redirect('/m/' . $token);
        }
        $atGym = Presence::visitorIsAtGym($gym);
        $week = add_days(today(), 6);
        $booked = [];
        foreach (DB::fetchAll('SELECT class_id, day, COUNT(*) AS n, SUM(member_id = ?) AS mine FROM class_bookings WHERE gym_id = ? AND day BETWEEN ? AND ? GROUP BY class_id, day', [$member['id'], $g, today(), $week]) as $b) {
            $booked[$b['class_id'] . ' ' . $b['day']] = [(int) $b['n'], (bool) $b['mine']];
        }

        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        view('portal/member', [
            'title'         => $member['name'] . ' · ' . $gym['name'],
            'member'        => $member,
            'gym'           => $gym,
            'token'         => $token,
            'current'       => $current,
            'plans'         => $plans,
            'owesAdmission' => Billing::owesAdmission($g, $member),
            'payments'      => $payments,
            'visits'        => $visits,
            'report'        => Insights::report($g, (int) $member['id']),
            'crowd'         => Presence::crowd($g),
            'phones'        => (int) DB::value('SELECT COUNT(*) FROM devices WHERE gym_id = ? AND member_id = ?', [$g, $member['id']]),
            'wifi'          => Presence::running($gym),
            'connect'       => $atGym ? 'http://' . \App\Services\Automation::settings($gym)['wifi_desk'] . '/pair?t=' . rawurlencode(Presence::ticket($gym, $member)) : null,
            'coach'         => DB::fetchAll('SELECT c.kind, c.title, c.body FROM member_coach_plans x JOIN coach_plans c ON c.id = x.coach_plan_id AND c.gym_id = x.gym_id WHERE x.gym_id = ? AND x.member_id = ? ORDER BY c.kind DESC', [$g, $member['id']]),
            'classes'       => DB::fetchAll('SELECT * FROM gym_classes WHERE gym_id = ? AND is_active = 1 ORDER BY starts_at', [$g]),
            'booked'        => $booked,
            'referDays'     => (int) (\App\Services\Automation::settings($gym)['referral_days'] ?? 0),
            'referUrl'      => full_url('/join/' . $gym['join_code'] . '?ref=' . rawurlencode($member['member_code'])),
            'detailsWait'   => (bool) DB::value("SELECT 1 FROM join_requests WHERE gym_id = ? AND member_id = ? AND kind = 'details' AND status = 'pending' LIMIT 1", [$g, $member['id']]),
            'lastPayment'   => (int) DB::value("SELECT MAX(id) FROM payments WHERE gym_id = ? AND member_id = ? AND status = 'completed'", [$g, $member['id']]),
            'claim'         => $claim,
            'refused'       => $refused,
            'wanted'        => (int) Request::query('plan', 0),
            'canPay'        => Tenant::access($gym) !== 'readonly',
            'vapid'         => ReminderController::vapidKey(),
            'bodyClass'     => 'portal-body',
            'scripts'       => ['js/push.js', 'js/portal.js'],
            'manifest'      => url('/m/' . $token . '/manifest.json'),
        ], 'bare');
    }

    public function photo(string $token): void
    {
        [$member] = $this->load($token);
        if (empty($member['photo_path'])) {
            throw new HttpException(404);
        }
        Upload::serve($member['photo_path']);
    }

    /** The member opened the pay box: the exact amount and QR for them. */
    public function amount(string $token): void
    {
        [$member, $gym] = $this->load($token);
        session_write_close();
        $q = empty($gym['upi_id']) || Tenant::access($gym) === 'readonly' ? null : Intents::quote((int) $gym['id'], $member, (string) Request::input('kind', 'dues'), (int) Request::input('plan_id', 0));
        if (!$q) {
            json_response(['ok' => false]);
        }
        $amount = Intents::open($gym, $member, $q);
        $note = ($q['kind'] === 'renew' ? 'Renew ' : 'Dues ') . $member['member_code'];
        json_response(['ok' => true, 'amount' => money($amount), 'full' => money($q['amount']), 'less' => $amount < $q['amount'], 'upi' => upi_link($gym['upi_id'], $gym['upi_name'] ?: $gym['name'], $amount, $note)]);
    }

    /** "I've paid": tell the gym, who confirm it in one tap. */
    public function claim(string $token): void
    {
        [$member, $gym] = $this->load($token);
        $g = (int) $gym['id'];
        $back = '/m/' . $token;

        if (Tenant::access($gym) === 'readonly') {
            flash('error', 'Online payments are paused at this gym. Please pay at the front desk.');
            redirect($back);
        }
        if (DB::value("SELECT 1 FROM payment_claims WHERE gym_id = ? AND member_id = ? AND status = 'pending'", [$g, $member['id']])) {
            flash('info', 'The gym already knows about your payment. They’ll confirm it soon.');
            redirect($back);
        }
        $today = (int) DB::value('SELECT COUNT(*) FROM payment_claims WHERE gym_id = ? AND member_id = ? AND created_at >= ?', [$g, $member['id'], today() . ' 00:00:00']);
        if ($today >= self::MAX_CLAIMS_PER_DAY) {
            flash('error', 'Please talk to the front desk about this payment.');
            redirect($back);
        }

        $q = Intents::quote($g, $member, (string) Request::input('kind', 'dues'), (int) Request::input('plan_id', 0));
        if (!$q) {
            flash('info', Request::input('kind') === 'renew' ? 'Please choose a plan.' : 'Nothing to pay right now, you’re all clear.');
            redirect($back);
        }
        $shown = Intents::fresh($g, (int) $member['id'], $q); // what the QR on their screen asked for
        $what = $q['what'];
        $claim = ['amount' => $shown ? (float) $shown['amount'] : $q['amount']] + array_diff_key($q, ['what' => 1]);

        try {
            $id = DB::insert('payment_claims', $claim + [
                'gym_id' => $g, 'member_id' => $member['id'], 'status' => 'pending', 'ip' => Request::ip(), 'created_at' => now(),
            ]);
        } catch (\PDOException $e) {
            if (DB::isDuplicate($e, 'uq_claim_pending')) { // "I've paid" tapped twice at once
                flash('info', 'The gym already knows about your payment. They’ll confirm it soon.');
                redirect($back);
            }
            throw $e;
        }
        audit('claim.created', 'member', (int) $member['id'], ['claim' => $id, 'amount' => $claim['amount']], $g);

        // The bank alert may already be here: then it's done, and nobody at the gym has to check
        if ($done = BankAlerts::forClaim($gym, $id)) {
            flash('success', 'Payment received. Your receipt is #' . $done['receipt'] . '. Thank you!');
            redirect($back);
        }

        Reminders::notifyStaff($g, [
            'title' => $member['name'] . ' says they paid ' . money($claim['amount']),
            'body'  => ucfirst($what) . ' by UPI. Check your UPI app, then tap to confirm.',
            'url'   => 'reminders#claims',
            'tag'   => 'gs-claim-' . $id,
        ], ['urgency' => 'high', 'ttl' => 24 * 3600]);

        flash('success', 'Thank you! ' . named($gym['name']) . ' will confirm your payment shortly.');
        redirect($back);
    }

    /** The waiting page asks this every few seconds, and reloads once the payment is confirmed. */
    public function status(string $token): void
    {
        [$member, $gym] = $this->load($token);
        session_write_close();
        json_response([
            'waiting' => (bool) DB::value("SELECT 1 FROM payment_claims WHERE gym_id = ? AND member_id = ? AND status = 'pending'", [$gym['id'], $member['id']]),
            'last'    => (int) DB::value("SELECT MAX(id) FROM payments WHERE gym_id = ? AND member_id = ? AND status = 'completed'", [$gym['id'], $member['id']]),
        ]);
    }

    // ───────────── Their own details ─────────────

    public function detailsForm(string $token): void
    {
        [$member, $gym] = $this->load($token);
        header('X-Robots-Tag: noindex, nofollow');
        view('join/form', [
            'title' => 'Your details', 'gym' => $gym, 'plans' => [], 'friend' => null, 'member' => $member,
            'action' => '/m/' . $token . '/details', 'bodyClass' => 'portal-body', 'scripts' => ['js/join.js'],
        ], 'bare');
    }

    /** Saved as a request: the gym looks at it before anything changes. */
    public function saveDetails(string $token): void
    {
        [$member, $gym] = $this->load($token);
        $g = (int) $gym['id'];
        $v = Validator::make($_POST, JoinController::RULES, ['dob' => 'Date of birth', 'emergency_phone' => 'Emergency number']);
        $errors = $v->errors();
        $data = $v->validated();
        unset($data['preferred_plan_id']);
        [$draft, $photoError] = Upload::draft();
        if ($photoError) {
            $errors['photo'] = $photoError;
        }
        if ($errors) {
            back_with_errors($errors);
        }
        if ((int) DB::value('SELECT COUNT(*) FROM join_requests WHERE gym_id = ? AND member_id = ? AND created_at >= ?', [$g, $member['id'], today() . ' 00:00:00']) >= 5) {
            flash('error', 'You sent this many times today. Please talk to the front desk.');
            redirect('/m/' . $token);
        }
        $photo = Upload::keep($draft, $g . '/requests');
        $old = DB::fetch("SELECT * FROM join_requests WHERE gym_id = ? AND phone = ? AND status = 'pending'", [$g, $data['phone']]);
        $row = $data + ['kind' => 'details', 'member_id' => $member['id'], 'consent_at' => now(), 'ip' => Request::ip()];
        if ($old && (int) $old['member_id'] === (int) $member['id']) { // sent again before the gym looked
            DB::update('join_requests', $row + ($photo ? ['photo_path' => $photo] : []), 'id = ?', [$old['id']]);
            $photo && Upload::delete($old['photo_path']);
        } elseif ($old) {
            Upload::delete($photo);
            flash('info', 'The gym already has a form from this number. Please talk to the front desk.');
            redirect('/m/' . $token);
        } else {
            DB::insert('join_requests', $row + ['gym_id' => $g, 'photo_path' => $photo, 'status' => 'pending', 'created_at' => now()]);
        }
        Reminders::notifyStaff($g, ['title' => $member['name'] . ' filled in their details', 'body' => 'Tap to check and save them.', 'url' => 'requests', 'tag' => 'gs-details-' . $member['id']], ['ttl' => 24 * 3600]);
        flash('success', 'Sent. ' . named($gym['name']) . ' will check and save your details.');
        redirect('/m/' . $token);
    }

    // ───────────── Classes ─────────────

    public function book(string $token): void
    {
        [$member, $gym] = $this->load($token);
        $g = (int) $gym['id'];
        $back = '/m/' . $token . '#classes';
        $day = (string) Request::input('day', '');
        $class = DB::fetch('SELECT * FROM gym_classes WHERE id = ? AND gym_id = ? AND is_active = 1', [(int) Request::input('class_id', 0), $g]);
        if (!$class || !AdjustController::date($day) || $day < today() || $day > add_days(today(), 6) || !in_array(date('N', strtotime($day)), explode(',', $class['days']), true)) {
            redirect($back);
        }
        if (Request::input('do') === 'cancel') {
            DB::query('DELETE FROM class_bookings WHERE gym_id = ? AND class_id = ? AND member_id = ? AND day = ?', [$g, $class['id'], $member['id'], $day]);
            flash('success', 'Seat given back.');
            redirect($back);
        }
        if (in_array(member_status($member)['key'], ['expired', 'new'], true)) {
            flash('error', 'Renew your plan first, then book your seat.');
            redirect($back);
        }
        $ok = DB::transaction(static function () use ($g, $class, $member, $day) {
            DB::value('SELECT id FROM gym_classes WHERE id = ? FOR UPDATE', [$class['id']]); // two people never get the last seat
            if ((int) DB::value('SELECT COUNT(*) FROM class_bookings WHERE gym_id = ? AND class_id = ? AND day = ?', [$g, $class['id'], $day]) >= (int) $class['seats']) {
                return false;
            }
            DB::query('INSERT IGNORE INTO class_bookings (gym_id, class_id, member_id, day, created_at) VALUES (?, ?, ?, ?, ?)', [$g, $class['id'], $member['id'], $day, now()]);
            return true;
        });
        flash($ok ? 'success' : 'error', $ok ? 'Seat booked: ' . named($class['name']) . ', ' . fmt_date($day, 'D j M') . ' at ' . date('g:i A', strtotime($class['starts_at'])) . '.' : 'This class is full.');
        redirect($back);
    }

    /** Lets iPhone users add the page to their home screen (needed for notifications on iPhone). */
    public function manifest(string $token): void
    {
        [$member, $gym] = $this->load($token);
        header('Content-Type: application/manifest+json; charset=utf-8');
        echo json_encode([
            'name'             => $gym['name'],
            'short_name'       => mb_substr($gym['name'], 0, 12),
            'start_url'        => url('/m/' . $token),
            'scope'            => url('/m/' . $token),
            'display'          => 'standalone',
            'background_color' => '#ffffff',
            'theme_color'      => '#ffffff',
            'icons'            => [
                ['src' => asset('img/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => asset('img/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{0:array,1:array} member, gym */
    private function load(string $token): array
    {
        $member = MemberLink::find($token);
        $gym = $member ? DB::fetch("SELECT * FROM gyms WHERE id = ? AND status <> 'suspended'", [$member['gym_id']]) : null;
        if (!$member || !$gym) {
            throw new HttpException(404, 'This link doesn’t work any more. Please ask your gym for a new one.');
        }
        return [$member, $gym];
    }
}
