<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Tenant;

/**
 * The owner's eyes when they aren't there: everything staff did, in plain words, with the money-sensitive
 * things marked and sent to the owner's phone at once.
 */
final class Watch
{
    /** Actions the owner should look at. */
    public const SENSITIVE = ['payment.voided', 'membership.cancelled', 'membership.corrected', 'discount.big', 'payment.backdated', 'cash.short', 'sale.voided', 'expense.voided',
        'member.removed', 'member.transferred', 'member.days_given', 'staff.role_changed'];

    /** Tell the owner's phone, unless the owner did it. Call after everything is saved. */
    public static function tell(string $title, string $body, string $url): void
    {
        if (Auth::role() === 'owner' || Auth::id() === null) {
            return;
        }
        try {
            Reminders::notifyOwner(Tenant::id(), ['title' => $title, 'body' => first_name((string) (Auth::user()['name'] ?? '')) . ': ' . $body, 'url' => $url, 'tag' => 'gs-watch-' . substr(md5($title . $body), 0, 8)],
                ['urgency' => 'high', 'ttl' => 12 * 3600]);
        } catch (\Throwable $e) {
            error_log('watch: ' . $e->getMessage());
        }
    }

    /** A discount of a quarter of the bill or more, or a payment entered for an earlier day. */
    public static function afterSale(array $member, float $discount, float $full, ?string $paidOn, float $paid, string $reason): void
    {
        $id = (int) $member['id'];
        if ($discount > 0 && $full > 0 && $discount / $full >= 0.25) {
            audit('discount.big', 'member', $id, ['member' => $member['name'], 'discount' => $discount, 'full' => $full, 'reason' => $reason]);
            self::tell('Big discount: ' . money($discount) . ' off', $member['name'] . ', bill of ' . money($full) . '. Reason: ' . $reason, 'members/' . $id);
        }
        if ($paid > 0 && $paidOn && days_between($paidOn, today()) >= 2) {
            audit('payment.backdated', 'member', $id, ['member' => $member['name'], 'amount' => $paid, 'dated' => $paidOn]);
            self::tell('Old date on a payment', money($paid) . ' from ' . $member['name'] . ', entered today for ' . fmt_date($paidOn, 'j M') . '.', 'members/' . $id);
        }
    }

    /** @return array{rows:list<array>, total:int} */
    public static function feed(array $filter = [], int $limit = 50, int $offset = 0): array
    {
        $where = 'l.gym_id = ?';
        $params = [Tenant::id()];
        if (!empty($filter['sensitive'])) {
            $where .= ' AND l.action IN (' . implode(',', array_fill(0, count(self::SENSITIVE), '?')) . ')';
            array_push($params, ...self::SENSITIVE);
        }
        if (!empty($filter['user'])) {
            $where .= ' AND l.user_id = ?';
            $params[] = (int) $filter['user'];
        }
        if (!empty($filter['member'])) {
            $where .= " AND l.entity_type = 'member' AND l.entity_id = ?";
            $params[] = (int) $filter['member'];
        }
        if (!empty($filter['since'])) {
            $where .= ' AND l.created_at >= ?';
            $params[] = $filter['since'];
        }
        $hidden = " AND l.action NOT IN ('claim.created', 'staff.link_sent')";
        $rows = DB::fetchAll(
            "SELECT l.*, u.name AS who, m.name AS member_name, pm.name AS payer, p.member_id AS payer_id
               FROM activity_log l LEFT JOIN users u ON u.id = l.user_id
               LEFT JOIN members m ON l.entity_type = 'member' AND m.id = l.entity_id AND m.gym_id = l.gym_id
               LEFT JOIN payments p ON l.entity_type = 'payment' AND p.id = l.entity_id AND p.gym_id = l.gym_id
               LEFT JOIN members pm ON pm.id = p.member_id AND pm.gym_id = l.gym_id
              WHERE {$where}{$hidden} ORDER BY l.id DESC LIMIT {$limit} OFFSET {$offset}",
            $params
        );
        return ['rows' => array_map([self::class, 'say'], $rows), 'total' => (int) DB::value("SELECT COUNT(*) FROM activity_log l WHERE {$where}{$hidden}", $params)];
    }

    /** One log line in plain words: icon, tone, text, link. */
    private static function say(array $l): array
    {
        $d = json_decode((string) $l['details'], true) ?: [];
        $name = $l['member_name'] ?? $d['member'] ?? $d['name'] ?? $l['payer'] ?? 'a member';
        $m = static fn(string $k): string => money((float) ($d[$k] ?? 0));
        $day = static fn(string $k): string => fmt_date($d[$k] ?? null, 'j M');
        $why = !empty($d['reason']) ? ' Reason: ' . $d['reason'] : '';
        foreach ([$name, $l['payer'] ?? '', $d['name'] ?? '', $d['plan'] ?? '', $d['item'] ?? '', $d['to'] ?? '', $d['reason'] ?? '', $d['category'] ?? ''] as $word) {
            if (is_string($word) && !preg_match('/^\d{4}-\d\d-\d\d/', $word)) {
                Lang::name($word); // the gym's own words: they stay as they are in Hindi and Hinglish
            }
        }
        [$icon, $tone, $text] = match ($l['action']) {
            'payment.collected'     => ['indian-rupee', 'good', "took {$m('amount')} from " . ($l['payer'] ?? 'a member') . ' by ' . payment_method_label((string) ($d['method'] ?? '')) . (isset($d['dated']) ? ", dated {$day('dated')}" : '')],
            'payment.voided'        => ['ban', 'bad', "cancelled receipt #" . ($d['receipt_no'] ?? '') . " of {$m('amount')}." . $why],
            'payment.backdated'     => ['calendar', 'warn', "entered {$m('amount')} from {$name} with an old date, {$day('dated')}"],
            'discount.big'          => ['tags', 'warn', "gave {$name} {$m('discount')} off a bill of {$m('full')}." . $why],
            'membership.created'    => ['calendar-plus', '', "started {$name} on " . ($d['plan'] ?? 'a plan') . " for {$m('total')}" . ((float) ($d['discount'] ?? 0) > 0 ? ", {$m('discount')} off" : '')],
            'membership.corrected'  => ['rotate-ccw', 'warn', "corrected {$name}’s plan (it was " . ($d['plan'] ?? '') . ").{$why}"],
            'membership.cancelled'  => ['ban', 'bad', "cancelled {$name}’s " . ($d['plan'] ?? '') . ' plan' . ((float) ($d['returned'] ?? 0) > 0 ? ", {$m('returned')} returned" : '') . ".{$why}"],
            'member.created'        => ['user-plus', '', "added {$name}"],
            'member.updated'        => ['pencil', '', "edited {$name}’s details"],
            'member.removed'        => ['user-x', 'warn', "removed {$name}" . ((float) ($d['dues'] ?? 0) > 0 ? ", who owed {$m('dues')}" : '')],
            'member.restored'       => ['rotate-ccw', '', "brought {$name} back"],
            'member.days_given'     => ['gift', 'warn', 'gave ' . $name . ' ' . (int) ($d['days'] ?? 0) . ' free days.' . $why],
            'member.paused'         => ['circle-pause', '', "paused {$name}’s plan, {$day('from')} to {$day('to')}"],
            'member.resumed'        => ['play', '', "restarted {$name}’s plan"],
            'member.transferred'    => ['users', 'warn', "gave {$name}’s " . (int) ($d['days'] ?? 0) . ' remaining days to ' . ($d['to'] ?? 'another member')],
            'member.pay_by'         => ['calendar', '', empty($d['date']) ? "cleared {$name}’s payment date" : "gave {$name} till {$day('date')} to pay"],
            'member.link_changed'   => ['link', '', "made a new private link for {$name}"],
            'members.imported'      => ['import', '', 'imported ' . (int) ($d['count'] ?? $d['added'] ?? 0) . ' members'],
            'join_request.approved' => ['user-check', 'good', "accepted {$name}"],
            'join_request.rejected' => ['user-x', '', 'declined ' . ($d['name'] ?? 'a request')],
            'claim.confirmed'       => ['circle-check', 'good', (!empty($d['automatic']) ? 'Bank message confirmed ' : 'confirmed ') . "{$m('amount')} from " . ($l['payer'] ?? 'a member')],
            'claim.rejected'        => ['ban', '', 'marked a UPI payment as not received'],
            'holiday.added'         => ['calendar', '', 'added a holiday, ' . ($d['name'] ?? '') . ': ' . (int) ($d['members'] ?? 0) . ' plans got ' . (int) ($d['days'] ?? 0) . ' extra ' . plural((int) ($d['days'] ?? 0), 'day')],
            'holiday.undone'        => ['rotate-ccw', '', 'took back the holiday ' . ($d['name'] ?? '')],
            'cash.closed'           => ['wallet', 'good', 'counted ' . ($d['name'] ?? 'the') . "’s cash: {$m('counted')}" . ((float) ($d['counted'] ?? 0) - (float) ($d['expected'] ?? 0) >= 1 ? " instead of {$m('expected')}, so there is extra" : ', correct')],
            'cash.short'            => ['wallet', 'bad', 'counted ' . ($d['name'] ?? 'the') . "’s cash: {$m('counted')} instead of {$m('expected')}"],
            'expense.added'         => ['arrow-down', '', "added an expense, " . ($d['category'] ?? '') . " {$m('amount')}"],
            'expense.voided'        => ['ban', 'warn', "cancelled an expense of {$m('amount')}." . $why],
            'sale.added'            => ['shopping-bag', 'good', 'sold ' . ($d['item'] ?? '') . " for {$m('amount')}"],
            'sale.voided'           => ['ban', 'warn', "cancelled a sale of {$m('amount')}." . $why],
            'plan.created'          => ['tags', '', 'made a new plan, ' . ($d['name'] ?? '')],
            'plan.updated'          => ['tags', '', "changed a plan’s price from {$m('from')} to {$m('to')}"],
            'offer.added'           => ['tags', '', 'made an offer, ' . ($d['name'] ?? '')],
            'staff.added'           => ['user-plus', '', 'added ' . ($d['name'] ?? 'someone') . ' as ' . strtolower(Auth::ROLE_LABELS[$d['role'] ?? ''] ?? 'staff')],
            'staff.role_changed'    => ['users-round', 'warn', 'changed a staff role to ' . strtolower(Auth::ROLE_LABELS[$d['to'] ?? ''] ?? '')],
            'staff.enabled'         => ['user-check', '', 'turned a staff login on'],
            'staff.disabled'        => ['user-x', '', 'turned a staff login off'],
            'gym.settings_updated'  => ['settings', '', 'changed the gym’s settings'],
            'password.changed'      => ['key', '', 'changed their password'],
            'subscription.paid'     => ['badge-indian-rupee', 'good', 'Subscription payment recorded'],
            'subscription.voided'   => ['ban', 'warn', 'Subscription payment cancelled'],
            'gym.activate'          => ['circle-check', 'good', 'Account turned on'],
            'gym.suspend'           => ['circle-pause', 'warn', 'Account stopped'],
            'gym.extend_trial'      => ['calendar-plus', 'good', 'Free trial made longer'],
            'owner.login_link'      => ['key', 'warn', 'New login link made for the owner'],
            'password.reset'        => ['key', '', 'set a new password'],
            'automation.updated'    => ['settings', '', 'changed the automatic work settings'],
            'automation.alert_address_changed' => ['link', 'warn', 'made a new address for bank alerts'],
            'reminders.settings_updated' => ['settings', '', 'changed the reminder settings'],
            'backup.downloaded'     => ['download', 'warn', 'downloaded the backup'],
            'gym.registered'        => ['sparkles', '', 'opened this account'],
            default                 => ['circle-dot', '', str_replace(['.', '_'], ' ', $l['action'])],
        };
        $link = $l['entity_type'] === 'member' ? '/members/' . $l['entity_id'] : ($l['entity_type'] === 'payment' ? '/payments/' . $l['entity_id'] . '/receipt' : null);
        $auto = $l['who'] === null;
        return ['icon' => $icon, 'tone' => $tone, 'who' => $l['who'], 'text' => $auto ? ucfirst($text) : $text, 'link' => $link, 'at' => $l['created_at'], 'sensitive' => in_array($l['action'], self::SENSITIVE, true)];
    }
}
