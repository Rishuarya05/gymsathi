<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Tenant;
use App\Core\Upload;
use App\Core\Validator;
use App\Models\CoachPlan;
use App\Models\Member;
use App\Models\Plan;
use App\Services\Billing;
use App\Services\Counter;
use App\Services\Offers;
use App\Services\Presence;
use App\Services\Reminders;
use App\Services\Watch;

final class MemberController
{
    public const GOALS = ['Weight loss', 'Muscle gain', 'General fitness', 'Strength', 'Sports training', 'Rehab / other'];
    public const BLOOD = ['A+', 'A-', 'B+', 'B-', 'O+', 'O-', 'AB+', 'AB-'];

    private const FILTERS = [
        'all'      => ['All', '1=1'],
        'active'   => ['Active', 'm.expires_on >= :today AND (m.starts_on IS NULL OR m.starts_on <= :today)'],
        'expiring' => ['Ending soon', 'm.expires_on BETWEEN :today AND :soon AND (m.starts_on IS NULL OR m.starts_on <= :today)'],
        'expired'  => ['Expired', 'm.expires_on < :today'],
        'dues'     => ['With dues', 'm.due_amount > 0'],
        'away'     => ['Not coming', 'm.expires_on >= :today AND (m.paused_till IS NULL OR m.paused_till < :today)
                        AND (SELECT MAX(a.checked_in_at) FROM attendance a WHERE a.gym_id = m.gym_id AND a.member_id = m.id) < :away'],
        'paused'   => ['Paused', 'm.paused_from <= :today AND m.paused_till >= :today'],
        'upcoming' => ['Not started', 'm.expires_on >= :today AND m.starts_on > :today'],
        'new'      => ['No plan', 'm.expires_on IS NULL'],
    ];
    private const REMOVED = ['removed' => ['Removed', '1=1']];

    /** Turns :today, :soon and :away into values. @return array{0:string, 1:list<string>} */
    private static function filterSql(string $cond): array
    {
        $values = [':today' => today(), ':soon' => add_days(today(), (int) config('expiring_days', 7)), ':away' => add_days(today(), -8) . ' 00:00:00'];
        preg_match_all('/:(?:today|soon|away)/', $cond, $m);
        return [preg_replace('/:(?:today|soon|away)/', '?', $cond), array_map(static fn($k) => $values[$k], $m[0])];
    }

    public function index(): void
    {
        $filter = array_key_exists((string) Request::query('filter'), self::FILTERS + self::REMOVED) ? (string) Request::query('filter') : 'all';
        $q = trim((string) Request::query('q', ''));
        $g = Tenant::id();

        // counts for every tab in one query
        $sums = $sumParams = [];
        foreach (self::FILTERS as $key => [, $cond]) {
            [$sql, $values] = self::filterSql($cond);
            $sums[] = "COALESCE(SUM({$sql}), 0) AS `{$key}`";
            array_push($sumParams, ...$values);
        }
        $counts = array_map('intval', DB::fetch('SELECT ' . implode(', ', $sums) . ' FROM members m WHERE m.gym_id = ? AND m.is_archived = 0', [...$sumParams, $g]));
        $counts['removed'] = Member::count('is_archived = 1');

        [$cond, $values] = self::filterSql((self::FILTERS + self::REMOVED)[$filter][1]);
        $where = ['m.gym_id = ?', 'm.is_archived = ' . ($filter === 'removed' ? 1 : 0), '(' . $cond . ')'];
        $params = [$g, ...$values];
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_') . '%';
            $digits = preg_replace('/\D/', '', $q);
            $where[] = '(m.name LIKE ? OR m.member_code LIKE ?' . ($digits !== '' ? ' OR m.phone LIKE ?' : '') . ')';
            array_push($params, $like, $like);
            if ($digits !== '') {
                $params[] = '%' . $digits . '%';
            }
        }
        $order = match ($filter) {
            'expiring' => 'm.expires_on ASC, m.name',
            'expired'  => 'm.expires_on DESC',
            'dues'     => 'm.due_amount DESC',
            'away'     => 'last_visit ASC',
            default    => 'm.id DESC',
        };

        [$offset, $perPage, $page] = page_params(25);
        $whereSql = implode(' AND ', $where);
        $total = (int) DB::value("SELECT COUNT(*) FROM members m WHERE {$whereSql}", $params);
        $members = DB::fetchAll(
            "SELECT m.*, p.name AS plan_name,
                    (SELECT MAX(a.checked_in_at) FROM attendance a WHERE a.gym_id = m.gym_id AND a.member_id = m.id) AS last_visit
               FROM members m LEFT JOIN membership_plans p ON p.id = m.current_plan_id AND p.gym_id = m.gym_id
             WHERE {$whereSql} ORDER BY {$order} LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        view('members/index', [
            'title'   => 'Members',
            'members' => $members,
            // the four everyone needs, and the rest only when somebody is in them
            'filters' => array_filter(self::FILTERS + self::REMOVED, static fn($k) => in_array($k, ['all', 'active', 'expiring', 'expired', 'dues', $filter], true) || $counts[$k] > 0, ARRAY_FILTER_USE_KEY),
            'filter'  => $filter,
            'counts'  => $counts,
            'q'       => $q,
            'total'   => $total,
            'page'    => $page,
            'perPage' => $perPage,
            'gym'     => Tenant::gym(),
            'remind'  => $canRemind = Auth::can('reminders.send') ? Reminders::config(Tenant::gym()) : null,
            'reminded' => $canRemind ? Reminders::remindedToday($g) : [],
            'room'    => Auth::can('members.manage') ? Tenant::memberRoom() : null,
        ]);
    }

    /** JSON for the Ctrl+K search box. */
    public function search(): void
    {
        $q = trim((string) Request::query('q', ''));
        if (mb_strlen($q) < 2) {
            json_response(['results' => []]);
        }
        $like = '%' . addcslashes($q, '%_') . '%';
        $digits = preg_replace('/\D/', '', $q);
        $rows = DB::fetchAll(
            'SELECT * FROM members WHERE gym_id = ? AND is_archived = 0
               AND (name LIKE ? OR member_code LIKE ? OR (? <> \'\' AND phone LIKE ?))
             ORDER BY (name LIKE ?) DESC, name LIMIT 8',
            [Tenant::id(), $like, $like, $digits, '%' . $digits . '%', addcslashes($q, '%_') . '%']
        );
        json_response(['results' => array_map(static function ($m) {
            $s = member_status($m);
            return [
                'id' => (int) $m['id'], 'name' => $m['name'], 'code' => $m['member_code'],
                'pay' => $m['due_amount'] > 0 ? url('/members/' . $m['id'], ['collect' => (float) $m['due_amount']]) : url('/members/' . $m['id'] . '/renew'), 'due' => $m['due_amount'] > 0 ? money($m['due_amount']) : '', 'phone' => fmt_phone($m['phone']),
                'url' => url('/members/' . $m['id']), 'photo' => member_photo_url($m),
                'initials' => initials($m['name']), 'tone' => avatar_tone($m['name']),
                'status' => $s['key'], 'status_label' => $s['label'],
            ];
        }, $rows)]);
    }

    public function create(): void
    {
        view('members/form', [
            'title'   => 'Add member',
            'member'  => null,
            'plans'   => Plan::where('is_active = 1', [], 'sort_order, price'),
            'gym'     => Tenant::gym(),
            'room'    => Tenant::memberRoom(),
            'offers'  => Offers::live(),
            'limit'   => Billing::discountLimit(),
            'fill'    => PaymentController::fill() + ['name' => mb_substr((string) Request::query('name', ''), 0, 100), 'phone' => (string) normalize_phone((string) Request::query('phone', ''))],
            'scripts' => ['js/billing.js'],
        ]);
    }

    public function store(): void
    {
        [$data, $errors] = $this->validateMember();
        [$draft, $photoError] = Upload::draft();
        if ($photoError) {
            $errors['photo'] = $photoError;
        }

        $billing = null;
        if ((int) ($_POST['plan_id'] ?? 0) > 0) {
            [$billing, $billErrors] = PaymentController::bill(0.0);
            $errors += $billErrors;
        }
        $friend = trim((string) Request::input('friend', ''));
        if ($friend !== '') {
            $found = Member::where('is_archived = 0 AND (member_code = ? OR phone = ?)', [strtoupper($friend), normalize_phone($friend) ?? '-'], 'id', 2);
            count($found) === 1 ? $data['referred_by'] = (int) $found[0]['id'] : $errors['friend'] = 'No single member found with this ID or number.';
        }
        if (!$errors && Tenant::memberRoom() === 0) {
            $errors['name'] = Tenant::FULL;
        }
        if ($errors) {
            back_with_errors($errors);
        }

        $photo = Upload::keep($draft, Tenant::id() . '/members');
        try {
            $result = DB::transaction(function () use ($data, $photo, $billing) {
                $gymId = Tenant::id();
                $id = Member::create([
                    ...$data,
                    'member_code' => Counter::memberCode($gymId),
                    'photo_path'  => $photo,
                    'joined_on'   => $data['joined_on'] ?? today(),
                    'source'      => 'counter',
                    'created_by'  => Auth::id(),
                    'created_at'  => now(),
                ]);
                audit('member.created', 'member', $id, ['name' => $data['name']]);
                $bill = $billing ? Billing::renew($id, $billing) : null;
                return [$id, $bill];
            });
        } catch (\Throwable $e) {
            Upload::delete($photo);
            throw $e;
        }

        [$id, $bill] = $result;
        DB::query("UPDATE enquiries SET status = 'joined', member_id = ?, updated_at = ? WHERE gym_id = ? AND phone = ? AND member_id IS NULL AND status <> 'lost'", [$id, now(), Tenant::id(), $data['phone']]);
        if ($billing) {
            Watch::afterSale(['id' => $id, 'name' => $data['name']], (float) $billing['off'], (float) $billing['full'], $billing['paid_on'], (float) $billing['amount_paid'], (string) $billing['discount_reason']);
        }
        $dupes = Member::count('phone = ? AND id <> ?', [$data['phone'], $id]);
        if ($bill && $bill['payment_id']) {
            flash('success', named($data['name']) . ' added and payment recorded.');
            redirect('/payments/' . $bill['payment_id'] . '/receipt?new=1' . (Request::input('then') === 'print' ? '&print=1' : ''));
        }
        flash($dupes ? 'info' : 'success', named($data['name']) . ' added.' . ($dupes ? ' Note: another member uses the same phone number.' : ''));
        redirect('/members/' . $id);
    }

    public function show(string $id): void
    {
        $member = Member::findOrFail($id);
        $g = Tenant::id();
        $memberships = DB::fetchAll(
            "SELECT * FROM memberships WHERE gym_id = ? AND member_id = ? ORDER BY start_date DESC, id DESC",
            [$g, $member['id']]
        );
        $payments = DB::fetchAll(
            "SELECT p.*, u.name AS received_by_name FROM payments p LEFT JOIN users u ON u.id = p.received_by
             WHERE p.gym_id = ? AND p.member_id = ? ORDER BY p.paid_at DESC, p.id DESC",
            [$g, $member['id']]
        );
        $visits = DB::fetch(
            "SELECT COUNT(*) AS total, SUM(checked_in_at >= ?) AS month, MAX(checked_in_at) AS last
             FROM attendance WHERE gym_id = ? AND member_id = ?",
            [date('Y-m-01 00:00:00'), $g, $member['id']]
        );
        $days = DB::fetchAll('SELECT d.*, u.name AS by_name FROM plan_days d LEFT JOIN users u ON u.id = d.created_by WHERE d.gym_id = ? AND d.member_id = ? AND d.undone_at IS NULL ORDER BY d.id DESC', [$g, $member['id']]);
        $coach = array_column(DB::fetchAll('SELECT x.kind, c.id, c.title FROM member_coach_plans x JOIN coach_plans c ON c.id = x.coach_plan_id AND c.gym_id = x.gym_id WHERE x.gym_id = ? AND x.member_id = ?', [$g, $member['id']]), null, 'kind');
        $gym = Tenant::gym();
        $totalPaid = array_sum(array_map(static fn($p) => $p['status'] === 'completed' ? (float) $p['amount'] : 0, $payments));

        view('members/show', [
            'title'       => $member['name'],
            'member'      => $member,
            'memberships' => $memberships,
            'payments'    => $payments,
            'visits'      => $visits,
            'totalPaid'   => $totalPaid,
            'plan'        => $member['current_plan_id'] ? Plan::find($member['current_plan_id']) : null,
            'gym'         => $gym,
            'link'        => member_link($member),
            'current'     => Billing::lastPlan((int) $member['id']),
            'days'        => $days,
            'coach'       => $coach,
            'coachPlans'  => Auth::can('coach.manage') ? CoachPlan::where('1=1', [], 'title') : [],
            'report'      => \App\Services\Insights::report($g, (int) $member['id']),
            'phones'      => (int) DB::value('SELECT COUNT(*) FROM devices WHERE gym_id = ? AND member_id = ?', [$g, $member['id']]),
            'wifi'        => Presence::running($gym),
            'friend'      => $member['referred_by'] ? Member::find($member['referred_by']) : null,
            'locker'      => DB::fetch('SELECT * FROM lockers WHERE gym_id = ? AND member_id = ?', [$g, $member['id']]),
            'remindText'  => Auth::can('reminders.send') ? Reminders::textFor($gym, Reminders::config($gym), $member) : null,
            'reminded'    => isset(Reminders::remindedToday($g)[(int) $member['id']]),
            'plans'       => Auth::can('payments.void') ? Plan::where('is_active = 1', [], 'sort_order, price') : [],
            'log'         => Auth::can('reports.view') ? Watch::feed(['member' => $member['id']], 12)['rows'] : [],
            'collect'     => (int) Request::query('collect', 0),
            'fill'        => PaymentController::fill(),
            'hasPush'     => (bool) DB::value('SELECT 1 FROM push_subscriptions WHERE gym_id = ? AND member_id = ? LIMIT 1', [$g, $member['id']]),
        ]);
    }

    public function edit(string $id): void
    {
        view('members/form', [
            'title'  => 'Edit ' . named(($m = Member::findOrFail($id))['name']),
            'member' => $m,
            'plans'  => [],
            'gym'    => Tenant::gym(),
        ]);
    }

    public function update(string $id): void
    {
        $member = Member::findOrFail($id);
        [$data, $errors] = $this->validateMember();
        [$draft, $photoError] = Upload::draft();
        if ($photoError) {
            $errors['photo'] = $photoError;
        }
        if ($errors) {
            back_with_errors($errors);
        }
        $photo = Upload::keep($draft, Tenant::id() . '/members');
        if ($photo) {
            $data['photo_path'] = $photo;
        } elseif (!empty($_POST['remove_photo'])) {
            $data['photo_path'] = null;
        }
        Member::updateById($member['id'], $data);
        if (array_key_exists('photo_path', $data)) {
            Upload::delete($member['photo_path']);
        }
        audit('member.updated', 'member', (int) $member['id']);
        flash('success', 'Changes saved.');
        redirect('/members/' . $member['id']);
    }

    /** Left the gym, or added by mistake. Hidden everywhere, but payments stay on record and it can be undone. */
    public function remove(string $id): void
    {
        $member = Member::findOrFail($id);
        DB::transaction(function () use ($member) {
            Member::updateById($member['id'], ['is_archived' => 1]);
            DB::query(
                "UPDATE payment_claims SET status = 'rejected', reviewed_by = ?, reviewed_at = ? WHERE gym_id = ? AND member_id = ? AND status = 'pending'",
                [Auth::id(), now(), Tenant::id(), $member['id']]
            );
            DB::query("UPDATE reminders SET status = 'cancelled', cancel_reason = 'archived' WHERE gym_id = ? AND member_id = ? AND status = 'pending'", [Tenant::id(), $member['id']]);
            audit('member.removed', 'member', (int) $member['id'], ['name' => $member['name'], 'dues' => (float) $member['due_amount']]);
        });
        Watch::tell('Member removed', $member['name'] . ($member['due_amount'] > 0 ? ', who owed ' . money($member['due_amount']) : ''), 'members/' . $member['id']);
        flash('success', named($member['name']) . ' removed. You can bring them back from Members → Removed.');
        redirect('/members');
    }

    public function restore(string $id): void
    {
        $member = Member::findOrFail($id);
        if (Tenant::memberRoom() === 0) {
            flash('error', Tenant::FULL);
            redirect('/members/' . $member['id']);
        }
        Member::updateById($member['id'], ['is_archived' => 0]);
        audit('member.restored', 'member', (int) $member['id'], ['name' => $member['name']]);
        flash('success', named($member['name']) . ' is back.');
        redirect('/members/' . $member['id']);
    }

    /** A member who is still here; removed ones must be restored before anything is done for them. */
    public static function active(string $id): array
    {
        $member = Member::findOrFail($id);
        if ($member['is_archived']) {
            flash('info', 'This member was removed. Bring them back first.');
            redirect('/members/' . $member['id']);
        }
        return $member;
    }

    public function checkin(string $id): void
    {
        $member = self::active($id);
        $first = first_name($member['name']);
        if (!Presence::visit(Tenant::gym(), $member, 'manual', Auth::id())) {
            flash('info', $first . ' is already marked as here.');
            back();
        }
        $s = member_status($member);
        match ($s['key']) {
            'expired' => flash('error', $first . ' is in, but their plan ended ' . relative_day($member['expires_on']) . '. Please renew it.'),
            'new'     => flash('error', $first . ' is in, but has no plan yet. Please start one.'),
            'paused'  => flash('info', $first . ' is in. Their plan is paused; restart it so no day is lost.'),
            default   => flash('success', $first . ' is in. ' . ($s['days'] ? $s['days'] . ' ' . plural($s['days'], 'day') . ' left on their plan.' : 'Their plan ends today.')),
        };
        back();
    }

    public function photo(string $id): void
    {
        Upload::serve(Member::findOrFail($id)['photo_path']);
    }

    /** @return array{0: array, 1: array} [clean data, errors] */
    private function validateMember(): array
    {
        $v = Validator::make($_POST, [
            'name'            => 'required|min:2|max:100',
            'phone'           => 'required|phone',
            'email'           => 'nullable|email|max:160',
            'gender'          => 'nullable|in:male,female,other',
            'dob'             => 'nullable|date|before_or_today',
            'address'         => 'nullable|max:255',
            'blood_group'     => 'nullable|in:' . implode(',', self::BLOOD),
            'emergency_name'  => 'nullable|max:100',
            'emergency_phone' => 'nullable|phone',
            'health_notes'    => 'nullable|max:500',
            'goal'            => 'nullable|in:' . implode(',', self::GOALS),
            'joined_on'       => 'nullable|date|before_or_today',
            'notes'           => 'nullable|max:500',
        ], ['dob' => 'Date of birth', 'joined_on' => 'Joining date']);
        $data = $v->validated();
        if ($data['joined_on'] === null) {
            unset($data['joined_on']);
        }
        return [$data, $v->errors()];
    }
}
