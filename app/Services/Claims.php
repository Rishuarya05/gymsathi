<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Tenant;
use App\Models\Member;
use App\Models\Plan;

/** "I've paid" from a member's page: records the payment, whether staff or a bank alert confirms it. */
final class Claims
{
    /**
     * Runs inside the gym (see Tenant::run). $by is the staff member, or null when a bank alert confirmed it.
     * @return array{payment_id:int, receipt:int, notified:bool, member:array}
     */
    public static function confirm(array $claim, ?int $by): array
    {
        $member = Member::findOrFail($claim['member_id']);
        $amount = (float) $claim['amount'];
        $note = $by === null ? 'Paid from member link, confirmed by bank alert' : 'Paid from member link';

        $paymentId = DB::transaction(function () use ($claim, $member, $amount, $by, $note) {
            if (DB::value('SELECT status FROM payment_claims WHERE id = ? AND gym_id = ? FOR UPDATE', [$claim['id'], Tenant::id()]) !== 'pending') {
                throw new \RuntimeException('Someone else already handled this payment.');
            }
            if ($claim['kind'] === 'renew' && $claim['plan_id']) {
                $plan = Plan::findOrFail($claim['plan_id']);
                $admission = $claim['admission'] ? (float) $plan['admission_fee'] : 0.0;
                // the bill is exactly what the member was asked to pay, even if the price changed since
                $price = round($amount - $admission - (float) $claim['dues_included'], 2);
                if ($price < 0) {
                    throw new \RuntimeException('The amount doesn’t match this plan any more.');
                }
                $paymentId = Billing::renew((int) $member['id'], [
                    'plan_id'      => (int) $plan['id'],
                    'start_date'   => null,
                    'price'        => $price,
                    'admission'    => (bool) $claim['admission'],
                    'discount'     => 0,
                    'amount_paid'  => $amount,
                    'method'       => 'upi',
                    'payment_note' => $note,
                    'source'       => 'member_link',
                ])['payment_id'];
            } else {
                $paymentId = Billing::collect((int) $member['id'], $amount, 'upi', $note, 'member_link');
            }
            DB::update('payment_claims', [
                'status' => 'confirmed', 'payment_id' => $paymentId, 'reviewed_by' => $by, 'reviewed_at' => now(),
            ], 'id = ? AND gym_id = ?', [$claim['id'], Tenant::id()]);
            audit('claim.confirmed', 'payment', (int) $paymentId, ['claim' => (int) $claim['id'], 'amount' => $amount, 'automatic' => $by === null]);
            return (int) $paymentId;
        });

        $gym = Tenant::gym();
        Intents::used((int) $gym['id'], (int) $claim['member_id']);
        Reminders::resolve((int) $gym['id'], Reminders::config($gym)); // their renewal/dues reminders are no longer needed
        $member = Member::find($member['id']);
        return [
            'payment_id' => $paymentId,
            'receipt'    => (int) DB::value('SELECT receipt_no FROM payments WHERE id = ?', [$paymentId]),
            'member'     => $member,
        ];
    }

    /** Tell the member. Call after everything is saved, so nobody is told about a payment that didn't stick. */
    public static function tellMember(array $gym, array $done, float $amount): bool
    {
        $member = $done['member'];
        return Reminders::notifyMember((int) $gym['id'], (int) $member['id'], [
            'title' => 'Payment received ✅',
            'body'  => money($amount) . ' received by ' . $gym['name'] . '. Receipt #' . $done['receipt']
                     . ($member['expires_on'] ? '. Your plan is valid till ' . fmt_date($member['expires_on']) . '.' : '.'),
            'url'   => MemberLink::path($member),
            'tag'   => 'gs-paid',
        ], ['urgency' => 'high']);
    }
}
