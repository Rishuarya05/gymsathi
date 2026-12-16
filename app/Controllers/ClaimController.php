<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Tenant;
use App\Models\Member;
use App\Services\Claims;
use App\Services\MemberLink;
use App\Services\Reminders;

/**
 * A member paid by UPI from their link and tapped "I've paid".
 * Staff check their UPI app, then confirm (records the payment) or reject.
 */
final class ClaimController
{
    public function confirm(string $id): void
    {
        $claim = $this->claim($id);
        try {
            $done = Claims::confirm($claim, Auth::id());
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage() . ' Record it from the member’s page instead.');
            redirect('/reminders');
        }
        $notified = Claims::tellMember(Tenant::gym(), $done, (float) $claim['amount']);
        flash('success', 'Payment confirmed — receipt #' . $done['receipt'] . '.' . ($notified ? ' ' . first_name($done['member']['name']) . ' got a notification.' : ''));
        redirect('/reminders');
    }

    public function reject(string $id): void
    {
        $claim = $this->claim($id);
        DB::update('payment_claims', [
            'status' => 'rejected', 'reviewed_by' => Auth::id(), 'reviewed_at' => now(),
        ], "id = ? AND gym_id = ? AND status = 'pending'", [$claim['id'], Tenant::id()]);
        audit('claim.rejected', 'member', (int) $claim['member_id'], ['claim' => (int) $claim['id'], 'amount' => $claim['amount']]);

        $member = Member::find($claim['member_id']);
        Reminders::notifyMember(Tenant::id(), (int) $claim['member_id'], [
            'title' => Tenant::gym()['name'],
            'body'  => 'We couldn’t find your payment of ' . money($claim['amount']) . '. Please check with the front desk.',
            'url'   => MemberLink::path($member),
            'tag'   => 'gs-paid',
        ]);
        flash('success', 'Marked as not received. ' . first_name($member['name']) . ' can try again from their link.');
        redirect('/reminders');
    }

    private function claim(string $id): array
    {
        $claim = DB::fetch('SELECT * FROM payment_claims WHERE id = ? AND gym_id = ?', [(int) $id, Tenant::id()]);
        if (!$claim) {
            throw new HttpException(404);
        }
        if ($claim['status'] !== 'pending') {
            flash('info', 'This payment was already handled.');
            redirect('/reminders');
        }
        return $claim;
    }
}
