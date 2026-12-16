<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Tenant;
use App\Core\Validator;
use App\Models\CoachPlan;
use App\Models\Enquiry;
use App\Models\GymClass;
use App\Models\Locker;
use App\Models\Machine;
use App\Models\Member;
use App\Models\Offer;
use App\Models\Plan;
use App\Services\Holidays;
use App\Services\Quick;
use App\Services\Settings;
use App\Services\Watch;

/** The smaller tools of the front desk: enquiries, offers, holidays, classes, lockers, machines, workouts, voice entry. */
final class DeskController
{
    public const SOURCES = ['walkin' => 'Walked in', 'phone' => 'Phone call', 'website' => 'Website', 'whatsapp' => 'WhatsApp', 'friend' => 'Friend', 'other' => 'Other'];
    public const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    /** Every page of the app in one place, each with one plain line about what it does. */
    public function more(): void
    {
        view('desk/more', ['title' => 'Gym tools', 'gym' => Tenant::gym()]);
    }

    // ───────────── Enquiries ─────────────

    public function enquiries(): void
    {
        $show = Request::query('show') === 'closed' ? 'closed' : 'open';
        view('desk/enquiries', [
            'title'  => 'Enquiries',
            'show'   => $show,
            'rows'   => Enquiry::where($show === 'open' ? "status = 'open'" : "status <> 'open'", [], $show === 'open' ? 'follow_on IS NULL, follow_on, id DESC' : 'id DESC', 200),
            'counts' => DB::fetch("SELECT COALESCE(SUM(status = 'open'), 0) AS open, COALESCE(SUM(status = 'open' AND follow_on <= ?), 0) AS due, COALESCE(SUM(status = 'joined'), 0) AS joined, COUNT(*) AS total FROM enquiries WHERE gym_id = ?", [today(), Tenant::id()]),
            'gym'    => Tenant::gym(),
        ]);
    }

    public function saveEnquiry(): void
    {
        $v = Validator::make($_POST, ['name' => 'required|min:2|max:100', 'phone' => 'required|phone', 'source' => 'required|in:' . implode(',', array_keys(self::SOURCES)), 'follow_on' => 'nullable|date', 'note' => 'nullable|max:255']);
        if ($v->fails()) {
            back_with_errors($v->errors());
        }
        $in = $v->validated();
        $in['follow_on'] ??= add_days(today(), 2);
        $old = Enquiry::where("phone = ? AND status = 'open'", [$in['phone']], 'id DESC', 1)[0] ?? null;
        $old ? Enquiry::updateById($old['id'], $in + ['updated_at' => now()]) : Enquiry::create($in + ['created_by' => Auth::id(), 'created_at' => now()]);
        flash('success', ($old ? 'This number was already in the list, so it was updated.' : named($in['name']) . ' added.') . ' You’ll be asked to call on ' . fmt_date($in['follow_on'], 'j M') . '.');
        redirect('/enquiries');
    }

    public function updateEnquiry(string $id): void
    {
        $e = Enquiry::findOrFail($id);
        $do = (string) Request::input('do', '');
        if ($do === 'joined') {
            Enquiry::updateById($e['id'], ['status' => 'joined', 'updated_at' => now()]);
            redirect('/members/new?name=' . rawurlencode($e['name']) . '&phone=' . $e['phone']);
        }
        if ($do === 'lost' || $do === 'open') {
            Enquiry::updateById($e['id'], ['status' => $do, 'follow_on' => $do === 'open' ? today() : $e['follow_on'], 'updated_at' => now()]);
            flash('success', $do === 'lost' ? named($e['name']) . ' moved to closed.' : named($e['name']) . ' is open again.');
        } else {
            $in = max(1, min(60, (int) Request::input('later', 3)));
            Enquiry::updateById($e['id'], ['follow_on' => add_days(today(), $in), 'updated_at' => now()]);
            flash('success', 'Okay, ' . first_name($e['name']) . ' comes up again on ' . fmt_date(add_days(today(), $in), 'j M') . '.');
        }
        redirect('/enquiries');
    }

    // ───────────── Offers ─────────────

    public function offers(): void
    {
        view('desk/offers', [
            'title'  => 'Offers',
            'offers' => DB::fetchAll('SELECT o.*, p.name AS plan_name, (SELECT COUNT(*) FROM memberships s WHERE s.gym_id = o.gym_id AND s.offer_id = o.id AND s.status = \'active\') AS used
                                        FROM offers o LEFT JOIN membership_plans p ON p.id = o.plan_id AND p.gym_id = o.gym_id WHERE o.gym_id = ? ORDER BY o.is_active DESC, o.id DESC', [Tenant::id()]),
            'plans'  => Plan::where('is_active = 1', [], 'sort_order, price'),
            'limit'  => (int) Tenant::setting('discount_limit', 10),
            'referral' => (int) Tenant::setting('referral_days', 0),
        ]);
    }

    public function saveOffer(): void
    {
        $v = Validator::make($_POST, ['name' => 'required|max:80', 'kind' => 'required|in:percent,flat,days', 'value' => 'required|numeric|min:1|max:100000', 'plan_id' => 'nullable|integer', 'starts_on' => 'nullable|date', 'ends_on' => 'nullable|date'], ['value' => 'How much']);
        $in = $v->validated();
        $errors = $v->errors();
        if (!$errors && (($in['kind'] === 'percent' && $in['value'] > 100) || ($in['kind'] === 'days' && $in['value'] > 365))) {
            $errors['value'] = $in['kind'] === 'percent' ? 'Percent can’t be more than 100.' : 'Give at most 365 days.';
        }
        if (!$errors && $in['starts_on'] && $in['ends_on'] && $in['ends_on'] < $in['starts_on']) {
            $errors['ends_on'] = 'The last day is before the first day.';
        }
        if ($errors) {
            back_with_errors($errors);
        }
        $in['plan_id'] = $in['plan_id'] && Plan::find($in['plan_id']) ? (int) $in['plan_id'] : null;
        $id = Offer::create($in + ['created_by' => Auth::id(), 'created_at' => now()]);
        audit('offer.added', 'offer', $id, ['name' => $in['name']]);
        flash('success', 'Offer ready. Pick it while taking a renewal, and it applies by itself.');
        redirect('/offers');
    }

    public function toggleOffer(string $id): void
    {
        $o = Offer::findOrFail($id);
        Offer::updateById($o['id'], ['is_active' => $o['is_active'] ? 0 : 1]);
        flash('success', $o['is_active'] ? '“' . named($o['name']) . '” is off.' : '“' . named($o['name']) . '” is on again.');
        redirect('/offers');
    }

    public function offerRules(): void
    {
        Settings::set('discount_limit', max(0, min(100, (int) Request::input('discount_limit', 10))));
        Settings::set('referral_days', max(0, min(90, (int) Request::input('referral_days', 0))));
        flash('success', 'Saved.');
        redirect('/offers');
    }

    // ───────────── Holidays ─────────────

    public function holidays(): void
    {
        view('desk/holidays', ['title' => 'Holidays', 'rows' => DB::fetchAll('SELECT h.*, u.name AS by_name FROM holidays h LEFT JOIN users u ON u.id = h.created_by WHERE h.gym_id = ? ORDER BY h.from_date DESC, h.id DESC LIMIT 50', [Tenant::id()]), 'now' => Holidays::count(today(), today())]);
    }

    public function saveHoliday(): void
    {
        $name = mb_substr(trim((string) Request::input('name', '')), 0, 80) ?: 'Gym closed';
        $from = (string) Request::input('from', '');
        $to = (string) Request::input('to', '') ?: $from;
        if (!AdjustController::date($from) || !AdjustController::date($to) || $to < $from || $from < add_days(today(), -60) || $from > add_days(today(), 90)) {
            flash('error', 'Choose the days the gym is closed (not more than 60 days back).');
            redirect('/holidays');
        }
        try {
            $n = Holidays::add($name, $from, $to);
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
            redirect('/holidays');
        }
        $d = days_between($from, $to) + 1;
        flash('success', $n . ' running ' . plural($n, 'plan') . ' got ' . $d . ' extra ' . plural($d, 'day') . '.');
        redirect('/holidays');
    }

    public function undoHoliday(string $id): void
    {
        try {
            Holidays::undo((int) $id);
            flash('success', 'Taken back. Every plan has its old last day again.');
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/holidays');
    }

    // ───────────── Classes and lockers ─────────────

    public function classes(): void
    {
        $rows = GymClass::where('is_active = 1', [], 'starts_at, name');
        $booked = [];
        foreach (DB::fetchAll('SELECT b.class_id, b.day, m.name, m.id FROM class_bookings b JOIN members m ON m.id = b.member_id WHERE b.gym_id = ? AND b.day BETWEEN ? AND ? ORDER BY b.id', [Tenant::id(), today(), add_days(today(), 6)]) as $b) {
            $booked[$b['class_id']][$b['day']][] = $b;
        }
        view('desk/classes', ['title' => 'Classes', 'rows' => $rows, 'booked' => $booked]);
    }

    public function saveClass(): void
    {
        $v = Validator::make($_POST, ['name' => 'required|max:80', 'trainer' => 'nullable|max:80', 'starts_at' => 'required|max:8', 'minutes' => 'required|integer|min:10|max:300', 'seats' => 'required|integer|min:1|max:500']);
        $in = $v->validated();
        $errors = $v->errors();
        $days = array_values(array_intersect(array_map('intval', (array) ($_POST['days'] ?? [])), range(1, 7)));
        sort($days);
        if (!$days) {
            $errors['days'] = 'Choose at least one day.';
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $in['starts_at'])) {
            $errors['starts_at'] = 'Choose the time.';
        }
        if ($errors) {
            back_with_errors($errors);
        }
        GymClass::create($in + ['days' => implode(',', $days), 'created_at' => now()]);
        flash('success', named($in['name']) . ' added. Members can book a seat from their own page.');
        redirect('/classes');
    }

    public function removeClass(string $id): void
    {
        $c = GymClass::findOrFail($id);
        GymClass::updateById($c['id'], ['is_active' => 0]);
        flash('success', named($c['name']) . ' removed.');
        redirect('/classes');
    }

    public function lockers(): void
    {
        view('desk/lockers', ['title' => 'Lockers', 'rows' => DB::fetchAll('SELECT l.*, m.name, m.phone, m.member_code FROM lockers l LEFT JOIN members m ON m.id = l.member_id AND m.gym_id = l.gym_id WHERE l.gym_id = ? ORDER BY LENGTH(l.number), l.number', [Tenant::id()])]);
    }

    public function saveLockers(): void
    {
        $g = Tenant::id();
        if (Request::input('do') === 'make') {
            $n = max(1, min(200, (int) Request::input('count', 0)));
            $have = Locker::count();
            for ($i = $have + 1; $i <= $have + $n && $i <= 500; $i++) {
                DB::query('INSERT IGNORE INTO lockers (gym_id, number) VALUES (?, ?)', [$g, (string) $i]);
            }
            flash('success', 'Lockers added.');
            redirect('/lockers');
        }
        $l = Locker::findOrFail((int) Request::input('id', 0));
        if (Request::input('do') === 'free') {
            Locker::updateById($l['id'], ['member_id' => null, 'till' => null]);
            flash('success', 'Locker ' . $l['number'] . ' is free.');
            redirect('/lockers');
        }
        $who = trim((string) Request::input('who', ''));
        $m = Member::where('is_archived = 0 AND (member_code = ? OR phone = ?)', [strtoupper($who), normalize_phone($who) ?? '-'], 'id', 2);
        if (count($m) !== 1) {
            flash('error', $m ? 'Two members share this number. Type the member ID, like M-0012.' : 'No member found with this ID or mobile number.');
            redirect('/lockers');
        }
        $till = (string) Request::input('till', '');
        Locker::updateById($l['id'], ['member_id' => $m[0]['id'], 'till' => AdjustController::date($till) && $till >= today() ? $till : ($m[0]['expires_on'] && $m[0]['expires_on'] >= today() ? $m[0]['expires_on'] : null)]);
        flash('success', 'Locker ' . $l['number'] . ' given to ' . named($m[0]['name']) . '.');
        redirect('/lockers');
    }

    // ───────────── Machines ─────────────

    public function machines(): void
    {
        view('desk/machines', [
            'title'  => 'Machines',
            'rows'   => DB::fetchAll('SELECT m.*, (SELECT COUNT(*) FROM machine_faults f WHERE f.gym_id = m.gym_id AND f.machine_id = m.id AND f.fixed_at IS NULL) AS faults FROM machines m WHERE m.gym_id = ? AND m.is_active = 1 ORDER BY m.name', [Tenant::id()]),
            'faults' => DB::fetchAll('SELECT f.*, m.name FROM machine_faults f JOIN machines m ON m.id = f.machine_id WHERE f.gym_id = ? AND f.fixed_at IS NULL ORDER BY f.reported_at', [Tenant::id()]),
        ]);
    }

    public function saveMachine(): void
    {
        $do = (string) Request::input('do', 'add');
        if ($do === 'fixed') {
            DB::query('UPDATE machine_faults SET fixed_at = ?, fixed_by = ? WHERE id = ? AND gym_id = ? AND fixed_at IS NULL', [now(), Auth::id(), (int) Request::input('id', 0), Tenant::id()]);
            flash('success', 'Marked as fixed.');
            redirect('/machines');
        }
        if ($do === 'add') {
            $added = 0;
            foreach (array_slice(preg_split('/[\r\n,]+/', (string) ($_POST['names'] ?? '')) ?: [], 0, 60) as $name) {
                $name = mb_substr(trim($name), 0, 80);
                if ($name !== '') {
                    Machine::create(['name' => $name, 'code' => substr(b64url_encode(random_bytes(9)), 0, 12), 'created_at' => now()]);
                    $added++;
                }
            }
            flash($added ? 'success' : 'error', $added ? $added . ' ' . plural($added, 'machine') . ' added. Print the stickers and put one on each.' : 'Type at least one machine.');
            redirect('/machines');
        }
        $m = Machine::findOrFail((int) Request::input('id', 0));
        $date = (string) Request::input('service_on', '');
        Machine::updateById($m['id'], $do === 'remove' ? ['is_active' => 0] : ['service_on' => AdjustController::date($date) ? $date : null]);
        flash('success', $do === 'remove' ? named($m['name']) . ' removed.' : 'Service date saved.');
        redirect('/machines');
    }

    public function stickers(): void
    {
        view('desk/stickers', ['title' => 'Machine stickers', 'rows' => Machine::where('is_active = 1', [], 'name'), 'gym' => Tenant::gym(), 'bodyClass' => 'print-page', 'forceTheme' => 'light'], 'bare');
    }

    // ───────────── Workout and diet plans ─────────────

    public function coach(): void
    {
        view('desk/coach', [
            'title' => 'Workout & diet',
            'rows'  => DB::fetchAll('SELECT c.*, (SELECT COUNT(*) FROM member_coach_plans x WHERE x.gym_id = c.gym_id AND x.coach_plan_id = c.id) AS used FROM coach_plans c WHERE c.gym_id = ? ORDER BY c.kind DESC, c.title', [Tenant::id()]),
            'edit'  => ($id = (int) Request::query('edit', 0)) ? CoachPlan::find($id) : null,
        ]);
    }

    public function saveCoach(): void
    {
        if (Request::input('do') === 'samples') {
            foreach (require APP_PATH . '/data/coach_samples.php' as [$kind, $title, $body]) {
                if (!CoachPlan::count('kind = ? AND title = ?', [$kind, $title])) {
                    CoachPlan::create(['kind' => $kind, 'title' => $title, 'body' => $body, 'created_by' => Auth::id(), 'created_at' => now()]);
                }
            }
            flash('success', 'Ready-made plans added. Change them as you like.');
            redirect('/coach');
        }
        $v = Validator::make($_POST, ['kind' => 'required|in:workout,diet', 'title' => 'required|max:80', 'body' => 'required|max:6000'], ['body' => 'The plan']);
        if ($v->fails()) {
            back_with_errors($v->errors());
        }
        $in = $v->validated();
        $id = (int) Request::input('id', 0);
        if ($id) {
            CoachPlan::findOrFail($id);
            CoachPlan::updateById($id, $in + ['updated_at' => now()]);
        } else {
            CoachPlan::create($in + ['created_by' => Auth::id(), 'created_at' => now()]);
        }
        flash('success', '“' . named($in['title']) . '” saved.');
        redirect('/coach');
    }

    /** Give (or take away) a workout or diet plan. The member sees it on their own page at once. */
    public function giveCoach(string $id): void
    {
        $member = MemberController::active($id);
        foreach (['workout', 'diet'] as $kind) {
            if (!isset($_POST[$kind])) {
                continue;
            }
            $p = CoachPlan::find((int) $_POST[$kind]);
            DB::query('DELETE FROM member_coach_plans WHERE gym_id = ? AND member_id = ? AND kind = ?', [Tenant::id(), $member['id'], $kind]);
            if ($p && $p['kind'] === $kind) {
                DB::insert('member_coach_plans', ['gym_id' => Tenant::id(), 'member_id' => $member['id'], 'kind' => $kind, 'coach_plan_id' => $p['id'], 'given_by' => Auth::id(), 'given_at' => now()]);
            }
        }
        flash('success', 'Saved. ' . first_name($member['name']) . ' can see it on their own page now.');
        redirect('/members/' . $member['id']);
    }

    // ───────────── Voice / quick entry ─────────────

    public function quick(): void
    {
        $line = mb_substr((string) Request::input('line', ''), 0, 200);
        if (mb_strlen($line) < 2) {
            json_response(['ok' => false, 'error' => 'Say it again, please.'], 422);
        }
        $r = Quick::read($line);
        if ($r['type'] === 'expense') {
            json_response(Auth::can('expenses.manage')
                ? ['ok' => true, 'say' => $r['category'] . ' expense' . ($r['amount'] ? ' of ' . money($r['amount']) : ''), 'options' => [['title' => 'Add ' . $r['category'] . ' expense', 'sub' => $r['amount'] ? money($r['amount']) . ' · ' . payment_method_label($r['method']) : 'Fill the amount', 'url' => url('/expenses', ['category' => $r['category'], 'amount' => $r['amount'], 'method' => $r['method']]) . '#add']]]
                : ['ok' => false, 'error' => 'Only the owner or manager can add expenses.']);
        }
        $options = [];
        foreach ($r['members'] ?? [] as $m) {
            $due = (float) $m['due_amount'];
            $collect = $r['type'] === 'payment' && Auth::can('payments.collect');
            $dues = $collect && $due > 0 && (!$r['amount'] || $r['amount'] <= $due);
            $options[] = [
                'title' => $m['name'],
                'sub'   => $m['member_code'] . ' · ' . (!$collect ? fmt_phone($m['phone']) : ($dues ? 'Clear dues' : 'Renew plan') . ($r['amount'] ? ' · ' . money($r['amount']) : '') . ($r['method'] ? ' · ' . payment_method_label($r['method']) : '')),
                'photo' => member_photo_url($m), 'initials' => initials($m['name']), 'tone' => avatar_tone($m['name']),
                'url'   => !$collect ? url('/members/' . $m['id'])
                    : ($dues ? url('/members/' . $m['id'], ['collect' => $r['amount'] ?: $due, 'method' => $r['method']]) : url('/members/' . $m['id'] . '/renew', ['amount' => $r['amount'], 'method' => $r['method']])),
            ];
        }
        json_response($options
            ? ['ok' => true, 'say' => trim(($r['amount'] ? money($r['amount']) . ' ' : '') . ($r['method'] ? payment_method_label($r['method']) : '')), 'options' => $options]
            : ['ok' => false, 'error' => 'No member found for “' . $line . '”. Try the name again.']);
    }

    // ───────────── What staff did ─────────────

    public function activity(): void
    {
        $only = Request::query('show') === 'check';
        $user = (int) Request::query('user', 0);
        [$offset, $per, $page] = page_params(50);
        $feed = Watch::feed(['sensitive' => $only, 'user' => $user], $per, $offset);
        view('desk/activity', [
            'title' => 'Activity', 'rows' => $feed['rows'], 'total' => $feed['total'], 'page' => $page, 'per' => $per, 'only' => $only, 'user' => $user,
            'staff' => DB::fetchAll('SELECT id, name FROM users WHERE gym_id = ? ORDER BY name', [Tenant::id()]),
        ]);
    }

    public function posters(): void
    {
        view('desk/posters', ['title' => 'Posters', 'gym' => Tenant::gym(), 'birthdays' => \App\Services\Insights::birthdays(7), 'offers' => \App\Services\Offers::live(), 'scripts' => ['js/posters.js']]);
    }
}
