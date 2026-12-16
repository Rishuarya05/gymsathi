<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Session;
use App\Services\MemberLink;
use App\Services\WebPush;

/**
 * Turning phone notifications on and off. The browser sends its push address
 * (a "subscription"); we keep it against whoever it is for.
 *
 *   staff   POST /push/{action}                → owner "u:<user id>"   (alerts, nudges)
 *   member  POST /m/{token}/push/{action}      → owner "m:<member id>" (reminders)
 *   joiner  POST /join/{code}/push/{action}    → owner "j:<request id>" (approval news)
 *
 * action: status | subscribe | unsubscribe
 */
final class PushController
{
    private const MAX_PER_OWNER = 5;

    public function staff(string $action): void
    {
        $user = Auth::user();
        $this->handle($action, (int) $user['gym_id'], 'u:' . $user['id'], ['user_id' => (int) $user['id']], [
            'title' => 'Alerts are on ✅',
            'body'  => 'You’ll get a nudge if reminders are waiting, and an alert when a member says they’ve paid.',
            'url'   => 'reminders',
            'tag'   => 'gs-hello',
        ]);
    }

    public function member(string $token, string $action): void
    {
        $member = MemberLink::find($token) ?? throw new HttpException(404);
        $gymName = (string) DB::value('SELECT name FROM gyms WHERE id = ?', [$member['gym_id']]);
        $this->handle($action, (int) $member['gym_id'], 'm:' . $member['id'], ['member_id' => (int) $member['id']], [
            'title' => $gymName,
            'body'  => 'Reminders are on ✅ We’ll let you know before your plan ends.',
            'url'   => 'm/' . $token,
            'tag'   => 'gs-hello',
        ]);
    }

    public function joiner(string $code, string $action): void
    {
        $gym = DB::fetch("SELECT id, name, join_code FROM gyms WHERE join_code = ? AND status <> 'suspended'", [strtoupper($code)]);
        $requestId = (int) Session::get('join_request_id', 0);
        $ok = $gym && $requestId && DB::value(
            "SELECT 1 FROM join_requests WHERE id = ? AND gym_id = ? AND status = 'pending'",
            [$requestId, $gym['id']]
        );
        if (!$ok) {
            json_response(['ok' => false, 'error' => 'Your request was already handled. Ask the gym for your member link.'], 409);
        }
        $this->handle($action, (int) $gym['id'], 'j:' . $requestId, ['join_request_id' => $requestId], [
            'title' => $gym['name'],
            'body'  => 'Done! We’ll tell you here as soon as the gym confirms your membership.',
            'url'   => 'join/' . $gym['join_code'] . '/done',
            'tag'   => 'gs-hello',
        ]);
    }

    private function handle(string $action, int $gymId, string $owner, array $columns, array $hello): never
    {
        $in = json_decode((string) file_get_contents('php://input'), true);
        $sub = WebPush::parseSubscription($in['subscription'] ?? null);
        if (!$sub) {
            json_response(['ok' => false, 'error' => 'This browser can’t receive notifications from us.'], 422);
        }
        [$endpoint, $p256dh, $auth] = $sub;
        $hash = hash('sha256', $endpoint);

        switch ($action) {
            case 'status':
                $on = (bool) DB::value('SELECT 1 FROM push_subscriptions WHERE endpoint_hash = ? AND owner = ?', [$hash, $owner]);
                json_response(['ok' => true, 'on' => $on]);

            case 'subscribe':
                DB::query(
                    'INSERT INTO push_subscriptions
                        (gym_id, owner, member_id, user_id, join_request_id, endpoint, endpoint_hash, p256dh, auth, user_agent, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE p256dh = VALUES(p256dh), auth = VALUES(auth), fail_count = 0, user_agent = VALUES(user_agent)',
                    [
                        $gymId, $owner, $columns['member_id'] ?? null, $columns['user_id'] ?? null, $columns['join_request_id'] ?? null,
                        $endpoint, $hash, $p256dh, $auth, mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 190), now(),
                    ]
                );
                // Keep only the newest few phones per person
                $ids = array_column(DB::fetchAll('SELECT id FROM push_subscriptions WHERE owner = ? AND gym_id = ? ORDER BY id DESC', [$owner, $gymId]), 'id');
                if (count($ids) > self::MAX_PER_OWNER) {
                    $old = array_slice($ids, self::MAX_PER_OWNER);
                    DB::query('DELETE FROM push_subscriptions WHERE id IN (' . implode(',', array_fill(0, count($old), '?')) . ')', $old);
                }
                $row = DB::fetch('SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE endpoint_hash = ? AND owner = ?', [$hash, $owner]);
                $delivered = WebPush::anyDelivered(WebPush::send([$row], $hello, ['urgency' => 'high', 'ttl' => 600]));
                // a push service can reject a dead address straight away, and then it's removed
                $on = (bool) DB::value('SELECT 1 FROM push_subscriptions WHERE id = ?', [$row['id']]);
                json_response(['ok' => $on, 'on' => $on, 'delivered' => $delivered]);

            case 'unsubscribe':
                DB::query('DELETE FROM push_subscriptions WHERE endpoint_hash = ? AND owner = ?', [$hash, $owner]);
                json_response(['ok' => true, 'on' => false]);
        }
        throw new HttpException(404);
    }
}
