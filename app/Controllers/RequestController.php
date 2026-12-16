<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Tenant;
use App\Core\Upload;
use App\Models\JoinRequest;
use App\Services\Joining;
use App\Services\MemberLink;
use App\Services\Reminders;
use App\Services\WebPush;

/** People who filled the public join form, waiting for the gym to approve them. */
final class RequestController
{
    public function index(): void
    {
        $g = Tenant::id();
        $pending = DB::fetchAll(
            "SELECT r.*, p.name AS plan_name, p.price AS plan_price,
                    (SELECT COUNT(*) FROM members m WHERE m.gym_id = r.gym_id AND m.phone = r.phone) AS phone_matches
                    , f.name AS friend_name
             FROM join_requests r LEFT JOIN membership_plans p ON p.id = r.preferred_plan_id AND p.gym_id = r.gym_id
                  LEFT JOIN members f ON f.id = r.referred_by AND f.gym_id = r.gym_id
             WHERE r.gym_id = ? AND r.status = 'pending' ORDER BY r.created_at",
            [$g]
        );
        foreach ($pending as &$p) {
            $p['old'] = $p['kind'] === 'details' && $p['member_id'] ? \App\Models\Member::find($p['member_id']) : null;
        }
        unset($p);
        $recent = DB::fetchAll(
            "SELECT r.*, u.name AS reviewer FROM join_requests r LEFT JOIN users u ON u.id = r.reviewed_by
             WHERE r.gym_id = ? AND r.status <> 'pending' ORDER BY r.reviewed_at DESC LIMIT 10",
            [$g]
        );
        view('requests/index', [
            'title'   => 'Join requests',
            'pending' => $pending,
            'recent'  => $recent,
            'gym'     => Tenant::gym(),
            'joinUrl' => full_url('/join/' . Tenant::gym()['join_code']),
        ]);
    }

    public function approve(string $id): void
    {
        $req = JoinRequest::findOrFail($id);
        if ($req['status'] !== 'pending') {
            flash('info', 'This request was already handled.');
            redirect('/requests');
        }
        try {
            $member = Joining::approve($req, Auth::id());
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
            redirect('/requests');
        }
        $memberId = (int) $member['id'];
        if ($req['kind'] === 'details') {
            flash('success', first_name($member['name']) . '’s details are saved.');
            redirect('/requests');
        }

        // Tell them right away on their phone (free), with their personal link
        $gymName = Tenant::gym()['name'];
        $body = 'You’re in! Welcome to ' . $gymName . '. Tap to see your membership card.';
        if (Reminders::notifyMember(Tenant::id(), $memberId, ['title' => $gymName, 'body' => $body, 'url' => MemberLink::path($member), 'tag' => 'gs-welcome'], ['urgency' => 'high'])) {
            Reminders::recordSent(Tenant::id(), $memberId, 'welcome', 'joined', 'push', $body);
        }

        flash('success', first_name($req['name']) . ' is now a member. Pick their plan and take the first payment.');
        redirect('/members/' . $memberId . '/renew' . ($req['preferred_plan_id'] ? '?plan=' . (int) $req['preferred_plan_id'] : ''));
    }

    public function reject(string $id): void
    {
        $req = JoinRequest::findOrFail($id);
        if ($req['status'] !== 'pending') {
            redirect('/requests');
        }
        JoinRequest::updateById($req['id'], [
            'status'        => 'rejected',
            'reviewed_by'   => Auth::id(),
            'reviewed_at'   => now(),
            'reject_reason' => mb_substr(trim((string) Request::input('reason', '')), 0, 255) ?: null,
            'photo_path'    => null,
        ]);
        Upload::delete($req['photo_path']); // don't keep photos of people who didn't join
        audit('join_request.rejected', 'join_request', (int) $req['id'], ['name' => $req['name']]);

        $subs = $req['kind'] === 'details' ? [] : DB::fetchAll('SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE gym_id = ? AND join_request_id = ?', [Tenant::id(), $req['id']]);
        if ($subs) {
            WebPush::send($subs, [
                'title' => Tenant::gym()['name'],
                'body'  => 'Sorry, we couldn’t confirm your joining request right now. Please contact the front desk.',
                'url'   => 'join/' . Tenant::gym()['join_code'],
                'tag'   => 'gs-welcome',
            ]);
            DB::query('DELETE FROM push_subscriptions WHERE gym_id = ? AND join_request_id = ?', [Tenant::id(), $req['id']]);
        }
        flash('success', 'Request from ' . first_name($req['name']) . ' declined.');
        redirect('/requests');
    }

    public function photo(string $id): void
    {
        Upload::serve(JoinRequest::findOrFail($id)['photo_path']);
    }
}
