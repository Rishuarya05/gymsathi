<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Tenant;
use App\Core\Validator;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Plan;
use App\Services\Billing;
use App\Services\MemberLink;
use App\Services\Reminders;
use App\Services\Watch;

/** Small changes to a member's running plan: put right, pause, extra days, due date, transfer, new link, notes. */
final class AdjustController
{
    /** Wrong plan picked: swap it for the right one, or cancel it. */
    public function correct(string $id): void
    {
        $ms = Membership::findOrFail($id);
        $member = MemberController::active((string) $ms['member_id']);
        $reason = $this->reason('Write what was wrong.');
        $new = null;
        if (Request::input('do') === 'change') {
            $plan = Plan::find((int) Request::input('plan_id', 0));
            $start = (string) Request::input('start_date', $ms['start_date']);
            if (!$plan) {
                $this->fail($member, 'Choose the right plan.');
            }
            $new = [
                'plan_id' => (int) $plan['id'], 'start_date' => self::date($start) ? $start : $ms['start_date'],
                'admission' => (float) $ms['admission_fee'] > 0 && (float) $plan['admission_fee'] > 0,
                'discount' => min((float) $ms['discount'], (float) $plan['price']), 'discount_reason' => $ms['discount_reason'] ?: 'Same as before',
            ];
        }
        try {
            $r = Billing::correct((int) $ms['id'], $reason, $new);
        } catch (\RuntimeException $e) {
            $this->fail($member, $e->getMessage());
        }
        Watch::tell($new ? 'Plan corrected' : 'Plan cancelled', $member['name'] . ', ' . $ms['plan_name'] . '. ' . $reason, 'members/' . $member['id']);
        flash('success', $new
            ? 'Plan corrected.' . ($r['moved'] > 0 ? ' ' . money($r['moved']) . ' moved to the new plan.' : '') . ($r['returned'] > 0 ? ' Give back ' . money($r['returned']) . ' to ' . first_name($member['name']) . '.' : '')
            : 'Plan cancelled.' . ($r['returned'] > 0 ? ' Give back ' . money($r['returned']) . ' to ' . first_name($member['name']) . '.' : ''));
        redirect('/members/' . $member['id']);
    }

    public function days(string $id): void
    {
        $member = MemberController::active($id);
        $days = (int) Request::input('days', 0);
        if ($days < 1 || $days > 180) {
            $this->fail($member, 'Give 1 to 180 days.');
        }
        $reason = $this->reason('Write why you are giving free days.');
        $this->run($member, static fn() => Billing::giveDays((int) $member['id'], $days, $reason), $days . ' ' . plural($days, 'day') . ' added. The plan now runs till %s.');
        Watch::tell($days . ' free days given', $member['name'] . '. ' . $reason, 'members/' . $member['id']);
        redirect('/members/' . $member['id']);
    }

    public function pause(string $id): void
    {
        $member = MemberController::active($id);
        $from = (string) Request::input('from', '');
        $to = (string) Request::input('to', '');
        if (!self::date($from) || !self::date($to)) {
            $this->fail($member, 'Choose both dates.');
        }
        $reason = trim((string) Request::input('reason', '')) ?: 'Away';
        $this->run($member, static fn() => Billing::pause((int) $member['id'], $from, $to, $reason), 'Paused from ' . fmt_date($from, 'j M') . ' to ' . fmt_date($to, 'j M') . '. The plan now runs till %s.');
        redirect('/members/' . $member['id']);
    }

    public function resume(string $id): void
    {
        $member = MemberController::active($id);
        $this->run($member, static fn() => Billing::resume((int) $member['id']), 'Plan running again, till %s.');
        redirect('/members/' . $member['id']);
    }

    public function transfer(string $id): void
    {
        $member = MemberController::active($id);
        $code = trim((string) Request::input('to', ''));
        $phone = normalize_phone($code);
        $found = Member::where('is_archived = 0 AND id <> ? AND (member_code = ? OR phone = ?)', [$member['id'], strtoupper($code), $phone ?? '-'], 'id', 2);
        if (count($found) !== 1) {
            $this->fail($member, $found ? 'Two members share this number. Type the member ID instead, like M-0012.' : 'No member found with this ID or mobile number.');
        }
        try {
            $days = Billing::transfer((int) $member['id'], (int) $found[0]['id']);
        } catch (\RuntimeException $e) {
            $this->fail($member, $e->getMessage());
        }
        Watch::tell('Plan transferred', $days . ' days from ' . $member['name'] . ' to ' . $found[0]['name'], 'members/' . $found[0]['id']);
        flash('success', $days . ' ' . plural($days, 'day') . ' moved to ' . named($found[0]['name']) . '.');
        redirect('/members/' . $found[0]['id']);
    }

    /** The date they will clear their dues. Reminders wait till then. */
    public function payBy(string $id): void
    {
        $member = MemberController::active($id);
        $date = (string) Request::input('pay_by', '');
        if ($date !== '' && (!self::date($date) || $date < today() || $date > add_days(today(), 120))) {
            $this->fail($member, 'Pick a date from today to 4 months ahead.');
        }
        Billing::setPayBy((int) $member['id'], $date ?: null);
        flash('success', $date ? first_name($member['name']) . ' has till ' . fmt_date($date) . ' to pay. No reminders go out before that.' : 'Payment date removed. Normal reminders go out again.');
        redirect('/members/' . $member['id']);
    }

    /** The private link was shared with someone: make a new one, the old one stops working. */
    public function newLink(string $id): void
    {
        $member = MemberController::active($id);
        DB::query('UPDATE members SET portal_token = NULL WHERE id = ? AND gym_id = ?', [$member['id'], Tenant::id()]);
        MemberLink::token(['portal_token' => null] + $member);
        audit('member.link_changed', 'member', (int) $member['id'], ['member' => $member['name']]);
        flash('success', 'New link made. The old one no longer opens. Send the new one to ' . first_name($member['name']) . '.');
        redirect('/members/' . $member['id']);
    }

    public function notes(string $id): void
    {
        $member = Member::findOrFail($id);
        Member::updateById($member['id'], ['notes' => mb_substr(trim((string) Request::input('notes', '')), 0, 500) ?: null]);
        flash('success', 'Note saved.');
        redirect('/members/' . $member['id']);
    }

    /** A "Remind" button was tapped somewhere outside the reminders page. */
    public function reminded(string $id): void
    {
        $kind = Reminders::sentByHand(Tenant::gym(), Member::findOrFail($id), Auth::id());
        json_response(['ok' => $kind !== null]);
    }

    private function run(array $member, callable $do, string $message): void
    {
        try {
            $till = $do();
        } catch (\RuntimeException $e) {
            $this->fail($member, $e->getMessage());
        }
        flash('success', sprintf($message, fmt_date($till)));
    }

    private function reason(string $ask): string
    {
        $r = mb_substr(trim((string) Request::input('reason', '')), 0, 160);
        if (mb_strlen($r) < 3) {
            flash('error', $ask);
            back();
        }
        return $r;
    }

    private function fail(array $member, string $why): never
    {
        flash('error', $why);
        redirect('/members/' . $member['id']);
    }

    public static function date(string $d): bool
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $d, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $m[1] >= 2000 && $m[1] <= 2100;
    }
}
