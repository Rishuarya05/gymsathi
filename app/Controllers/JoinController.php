<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Tenant;
use App\Core\Upload;
use App\Core\Validator;
use App\Services\Automation;
use App\Services\Joining;
use App\Services\MemberLink;
use App\Services\Reminders;

/**
 * Public "Join this gym" form. No login. Reached from the gym's QR poster,
 * its WhatsApp greeting message, or a shared link: /join/{CODE}
 */
final class JoinController
{
    private const MAX_PER_IP_PER_HOUR = 20; // a gym's own wifi counts as one
    public const RULES = [
        'name'              => 'required|min:2|max:100',
        'phone'             => 'required|phone',
        'gender'            => 'nullable|in:male,female,other',
        'dob'               => 'nullable|date|before_or_today',
        'email'             => 'nullable|email|max:160',
        'address'           => 'nullable|max:255',
        'emergency_name'    => 'nullable|max:100',
        'emergency_phone'   => 'nullable|phone',
        'blood_group'       => 'nullable|in:A+,A-,B+,B-,O+,O-,AB+,AB-',
        'health_notes'      => 'nullable|max:500',
        'goal'              => 'nullable|in:Weight loss,Muscle gain,General fitness,Strength,Sports training,Rehab / other',
        'preferred_plan_id' => 'nullable|integer',
    ];

    public function show(string $code): void
    {
        $gym = $this->gym($code);
        view('join/form', [
            'title'   => 'Join ' . $gym['name'],
            'gym'     => $gym,
            'plans'   => $this->plans((int) $gym['id']),
            'friend'  => $this->friend((int) $gym['id'], (string) Request::query('ref', '')),
            'member'  => null,
            'action'  => '/join/' . $gym['join_code'],
            'scripts' => ['js/join.js'],
        ], 'bare');
    }

    public function submit(string $code): void
    {
        $gym = $this->gym($code);
        if (trim((string) ($_POST['website'] ?? '')) !== '') { // hidden field only bots fill in
            redirect('/join/' . $gym['join_code'] . '/done');
        }
        $recent = (int) DB::value(
            'SELECT COUNT(*) FROM join_requests WHERE gym_id = ? AND ip = ? AND created_at > ?',
            [$gym['id'], Request::ip(), date('Y-m-d H:i:s', time() - 3600)]
        );
        if ($recent >= self::MAX_PER_IP_PER_HOUR) {
            flash('error', 'Too many forms sent from this phone. Please ask the front desk for help.');
            back();
        }

        $v = Validator::make($_POST, ['gender' => 'required|in:male,female,other'] + self::RULES, ['dob' => 'Date of birth', 'emergency_phone' => 'Emergency number']);
        $errors = $v->errors();
        $data = $v->validated();

        if (empty($_POST['consent'])) {
            $errors['consent'] = 'Please agree so the gym can store your details.';
        }
        if ($data['preferred_plan_id'] && !DB::value('SELECT 1 FROM membership_plans WHERE id = ? AND gym_id = ? AND is_active = 1', [$data['preferred_plan_id'], $gym['id']])) {
            $data['preferred_plan_id'] = null;
        }
        [$draft, $photoError] = Upload::draft();
        if (!$draft) {
            $errors['photo'] = $photoError ?? 'Please add a photo so the gym can recognise you.';
        }
        if ($errors) {
            back_with_errors($errors);
        }

        $data['referred_by'] = $this->friend((int) $gym['id'], (string) Request::input('ref', ''))['id'] ?? null;
        // Already a member, from the old register? Then this fills in their details instead of adding them twice
        if ($old = Joining::sameMember((int) $gym['id'], $data['phone'], $data['name'])) {
            $data = ['kind' => 'details', 'member_id' => $old['id'], 'referred_by' => null] + $data;
        }

        // One open request per phone number
        $existing = DB::value("SELECT id FROM join_requests WHERE gym_id = ? AND phone = ? AND status = 'pending'", [$gym['id'], $data['phone']]);
        if ($existing) {
            redirect('/join/' . $gym['join_code'] . '/done?again=1');
        }

        $photo = Upload::keep($draft, $gym['id'] . '/requests');

        try {
            $requestId = DB::insert('join_requests', [
                ...$data,
                'gym_id'     => $gym['id'],
                'photo_path' => $photo,
                'consent_at' => now(),
                'status'     => 'pending',
                'ip'         => Request::ip(),
                'created_at' => now(),
            ]);
        } catch (\PDOException $e) {
            Upload::delete($photo);
            if (DB::isDuplicate($e, 'uq_jr_pending')) { // the same form arrived twice at once
                redirect('/join/' . $gym['join_code'] . '/done?again=1');
            }
            throw $e;
        }
        \App\Core\Session::put('join_name', $data['name']);
        \App\Core\Session::put('join_request_id', $requestId); // lets this phone ask to be notified on approval

        // Straight in, unless the number already belongs to someone here (then a person should look)
        if (Automation::on($gym, 'approve') && Tenant::access($gym) !== 'readonly' && !Joining::needsALook((int) $gym['id'], $data['phone'])) {
            try {
                $request = DB::fetch('SELECT * FROM join_requests WHERE id = ?', [$requestId]);
                $member = Tenant::run($gym, static fn() => Joining::approve($request, null));
            } catch (\Throwable $e) {
                error_log("join request {$requestId} not approved by itself: " . $e->getMessage());
                $member = null; // waits for staff like any other
            }
            if ($member) {
                Reminders::notifyStaff((int) $gym['id'], [
                    'title' => $data['name'] . ' just joined',
                    'body'  => 'They’re choosing their plan now. Tap to see them.',
                    'url'   => 'members/' . $member['id'],
                    'tag'   => 'gs-join-' . $requestId,
                ], ['ttl' => 24 * 3600]);
                flash('success', 'Welcome to ' . named($gym['name']) . ', ' . first_name($data['name']) . '!');
                redirect('/' . MemberLink::path($member) . ($data['preferred_plan_id'] ? '?plan=' . (int) $data['preferred_plan_id'] : ''));
            }
        }

        // Tell the front desk straight away (free phone notification, if they turned alerts on)
        Reminders::notifyStaff((int) $gym['id'], [
            'title' => $old ? $data['name'] . ' filled in their details' : 'New joining request',
            'body'  => $old ? 'Tap to check and save them.' : $data['name'] . ' wants to join. Tap to see their details and approve.',
            'url'   => 'requests',
            'tag'   => 'gs-join-' . $requestId,
        ], ['urgency' => 'high', 'ttl' => 24 * 3600]);
        redirect('/join/' . $gym['join_code'] . '/done');
    }

    public function done(string $code): void
    {
        $gym = $this->gym($code);
        $requestId = (int) \App\Core\Session::get('join_request_id', 0);
        $pending = $requestId && DB::value(
            "SELECT 1 FROM join_requests WHERE id = ? AND gym_id = ? AND status = 'pending'",
            [$requestId, $gym['id']]
        );
        view('join/done', [
            'title'   => 'Request sent',
            'gym'     => $gym,
            'name'    => (string) \App\Core\Session::get('join_name', ''),
            'again'   => Request::query('again') === '1',
            'vapid'   => $pending ? ReminderController::vapidKey() : null,
            'scripts' => $pending ? ['js/push.js'] : [],
        ], 'bare');
    }

    /** The member whose link brought them here, from ?ref=M-0012. */
    private function friend(int $gymId, string $code): ?array
    {
        return preg_match('/^[A-Za-z0-9-]{2,20}$/', $code) ? DB::fetch('SELECT id, name, member_code FROM members WHERE gym_id = ? AND member_code = ? AND is_archived = 0', [$gymId, strtoupper($code)]) : null;
    }

    private function gym(string $code): array
    {
        $gym = DB::fetch("SELECT * FROM gyms WHERE join_code = ? AND status <> 'suspended'", [strtoupper($code)]);
        if (!$gym) {
            throw new HttpException(404, 'This joining link is not valid. Please ask the gym for a new one.');
        }
        return $gym;
    }

    private function plans(int $gymId): array
    {
        return DB::fetchAll('SELECT * FROM membership_plans WHERE gym_id = ? AND is_active = 1 ORDER BY sort_order, price', [$gymId]);
    }
}
