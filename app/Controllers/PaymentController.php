<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Core\Tenant;
use App\Core\Validator;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Plan;
use App\Services\Billing;
use App\Services\Offers;
use App\Services\Watch;

final class PaymentController
{
    private const RANGES = [
        'today'      => 'Today',
        'yesterday'  => 'Yesterday',
        'week'       => 'Last 7 days',
        'month'      => 'This month',
        'last_month' => 'Last month',
        'all'        => 'All time',
    ];

    public function renewForm(string $id): void
    {
        $member = MemberController::active($id);
        $plans = Plan::where('is_active = 1', [], 'sort_order, price');
        $current = (int) Request::query('plan', 0) ?: ($member['current_plan_id'] ? (int) $member['current_plan_id'] : null);
        view('payments/renew', [
            'title'           => 'Renew ' . named($member['name']),
            'member'          => $member,
            'plans'           => $plans,
            'gym'             => Tenant::gym(),
            'defaultStart'    => Billing::nextStartDate($member),
            'chargeAdmission' => Billing::owesAdmission(Tenant::id(), $member),
            'offers'          => Offers::live(),
            'limit'           => Billing::discountLimit(),
            'fill'            => self::fill(),
            'selectedPlan'    => $current && in_array($current, array_map('intval', array_column($plans, 'id')), true) ? $current : null,
            'scripts'         => ['js/billing.js'],
        ]);
    }

    /** Filled in already when it comes from a spoken line or a suggestion: ?amount=1500&method=cash */
    public static function fill(): array
    {
        $m = (string) Request::query('method', '');
        return ['amount' => max(0, (int) Request::query('amount', 0)) ?: '', 'method' => in_array($m, ['cash', 'upi', 'card', 'bank'], true) ? $m : 'cash'];
    }

    /**
     * The plan, offer, discount and payment boxes, shared by "Renew" and "Add member".
     * @return array{0:array,1:array,2:?array} [clean values, errors, plan]
     */
    public static function bill(float $dues): array
    {
        $v = Validator::make($_POST, [
            'plan_id'         => 'required|integer',
            'start_date'      => 'required|date',
            'offer_id'        => 'nullable|integer',
            'discount'        => 'nullable|numeric|min:0',
            'discount_reason' => 'nullable|max:120',
            'amount_paid'     => 'nullable|numeric|min:0',
            'paid_on'         => 'nullable|date|before_or_today',
            'method'          => 'required|in:cash,upi,card,bank,cheque',
        ], ['plan_id' => 'Plan', 'amount_paid' => 'Amount received', 'paid_on' => 'Payment date']);
        $errors = $v->errors();
        $in = $v->validated();
        $plan = $in['plan_id'] ? Plan::find($in['plan_id']) : null;
        if (!$plan && empty($errors['plan_id'])) {
            $errors['plan_id'] = 'Choose a plan.';
        }
        if ($plan && !$errors) {
            $in['admission'] = !empty($_POST['admission']);
            $in['full'] = (float) $plan['price'] + ($in['admission'] ? (float) $plan['admission_fee'] : 0);
            $offer = $in['offer_id'] ? Offers::usable((int) $in['offer_id'], (int) $plan['id']) : null;
            if ($in['offer_id'] && !$offer) {
                $errors['offer_id'] = 'This offer has ended or doesn’t cover this plan.';
            }
            $in['off'] = $offer ? Offers::discount($offer, (float) $plan['price']) : min((float) $in['discount'], $in['full']);
            if ($offer) {
                $in['discount_reason'] = $offer['name'];
            } elseif ($in['off'] > 0) {
                $limit = Billing::discountLimit();
                if (mb_strlen((string) $in['discount_reason']) < 3) {
                    $errors['discount_reason'] = 'Write why, so it’s clear later.';
                }
                if ($in['off'] > round($in['full'] * $limit / 100, 2) + 0.001) {
                    $errors['discount'] = "You can give up to {$limit}% off (" . money(floor($in['full'] * $limit / 100)) . '). Ask the owner for more.';
                }
            }
            $max = round($in['full'] - $in['off'] + $dues, 2);
            if ((float) $in['amount_paid'] > $max + 0.001) {
                $errors['amount_paid'] = 'That’s more than the total payable (' . money($max) . ').';
            }
        }
        return [$in, $errors, $plan];
    }

    public function renew(string $id): void
    {
        $member = MemberController::active($id);
        [$in, $errors, $plan] = self::bill((float) $member['due_amount']);
        if ($errors) {
            back_with_errors($errors);
        }

        try {
            $result = Billing::renew((int) $member['id'], $in);
        } catch (\RuntimeException $e) {
            back_with_errors(['amount_paid' => $e->getMessage()], $e->getMessage());
        }

        Watch::afterSale($member, (float) $in['off'], (float) $in['full'], $in['paid_on'], (float) $in['amount_paid'], (string) $in['discount_reason']);
        if ($result['payment_id']) {
            flash('success', 'Renewed. ' . first_name($member['name']) . ' is active till ' . fmt_date(Member::find($member['id'])['expires_on']) . '.');
            redirect('/payments/' . $result['payment_id'] . '/receipt?new=1' . (Request::input('then') === 'print' ? '&print=1' : ''));
        }
        flash('success', 'Plan added. The full amount is saved as dues.');
        redirect('/members/' . $member['id']);
    }

    public function collect(string $id): void
    {
        $member = MemberController::active($id);
        $v = Validator::make($_POST, [
            'amount'  => 'required|numeric|min:1',
            'method'  => 'required|in:cash,upi,card,bank,cheque',
            'paid_on' => 'nullable|date|before_or_today',
        ], ['paid_on' => 'Payment date']);
        if ($v->fails()) {
            $errs = $v->errors();
            back_with_errors($errs, (string) reset($errs));
        }
        $in = $v->validated();
        try {
            $paymentId = DB::transaction(fn() => Billing::collect((int) $member['id'], (float) $in['amount'], $in['method'], null, 'counter', $in['paid_on']));
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
            back();
        }
        Watch::afterSale($member, 0, 0, $in['paid_on'], (float) $in['amount'], '');
        flash('success', money($in['amount']) . ' received from ' . first_name($member['name']) . '.');
        redirect('/payments/' . $paymentId . '/receipt?new=1');
    }

    public function index(): void
    {
        $range = array_key_exists((string) Request::query('range'), self::RANGES) ? (string) Request::query('range') : 'month';
        $method = in_array(Request::query('method'), ['cash', 'upi', 'card', 'bank', 'cheque'], true) ? (string) Request::query('method') : null;
        [$from, $to] = self::rangeDates($range);

        $where = 'p.gym_id = ?';
        $params = [Tenant::id()];
        if ($from) {
            $where .= ' AND p.paid_at >= ? AND p.paid_at < ?';
            array_push($params, $from . ' 00:00:00', add_days($to, 1) . ' 00:00:00');
        }

        $byMethod = DB::fetchAll(
            "SELECT p.method, SUM(p.amount) AS total, COUNT(*) AS n FROM payments p
             WHERE {$where} AND p.status = 'completed' GROUP BY p.method ORDER BY total DESC",
            $params
        );
        $voided = DB::fetch("SELECT COUNT(*) AS n, COALESCE(SUM(p.amount),0) AS total FROM payments p WHERE {$where} AND p.status = 'void'", $params);

        $listWhere = $where;
        $listParams = $params;
        if ($method) {
            $listWhere .= ' AND p.method = ?';
            $listParams[] = $method;
        }
        [$offset, $perPage, $page] = page_params(30);
        $total = (int) DB::value("SELECT COUNT(*) FROM payments p WHERE {$listWhere}", $listParams);
        $payments = DB::fetchAll(
            "SELECT p.*, m.name AS member_name, m.member_code, m.photo_path, u.name AS received_by_name
             FROM payments p
             JOIN members m ON m.id = p.member_id AND m.gym_id = p.gym_id
             LEFT JOIN users u ON u.id = p.received_by
             WHERE {$listWhere} ORDER BY p.paid_at DESC, p.id DESC LIMIT {$perPage} OFFSET {$offset}",
            $listParams
        );

        view('payments/index', [
            'title'    => 'Payments',
            'ranges'   => self::RANGES,
            'range'    => $range,
            'method'   => $method,
            'from'     => $from,
            'to'       => $to,
            'byMethod' => $byMethod,
            'voided'   => $voided,
            'payments' => $payments,
            'total'    => $total,
            'page'     => $page,
            'perPage'  => $perPage,
        ]);
    }

    public function receipt(string $id): void
    {
        $payment = Payment::findOrFail($id);
        $member = Member::findOrFail($payment['member_id']);
        $items = DB::fetchAll(
            'SELECT a.amount AS applied, ms.* FROM payment_allocations a
             JOIN memberships ms ON ms.id = a.membership_id AND ms.gym_id = ?
             WHERE a.payment_id = ? ORDER BY ms.start_date',
            [Tenant::id(), $payment['id']]
        );
        view('payments/receipt', [
            'title'     => 'Receipt #' . $payment['receipt_no'],
            'payment'   => $payment,
            'member'    => $member,
            'items'     => $items,
            'gym'       => Tenant::gym(),
            'collector' => $payment['received_by'] ? DB::value('SELECT name FROM users WHERE id = ?', [$payment['received_by']]) : null,
            'voider'    => $payment['voided_by'] ? DB::value('SELECT name FROM users WHERE id = ?', [$payment['voided_by']]) : null,
            'isNew'     => Request::query('new') === '1',
            'print'     => Request::query('print') === '1',
            'voice'     => \App\Services\Automation::on(Tenant::gym(), 'voice'),
        ]);
    }

    public function void(string $id): void
    {
        $payment = Payment::findOrFail($id);
        $reason = trim((string) Request::input('reason', ''));
        if (mb_strlen($reason) < 3) {
            flash('error', 'Please write why this payment is being cancelled.');
            back();
        }
        try {
            Billing::void((int) $payment['id'], mb_substr($reason, 0, 255));
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
            back();
        }
        Watch::tell('Receipt cancelled: ' . money($payment['amount']), 'Receipt #' . $payment['receipt_no'] . '. ' . $reason, 'payments/' . $payment['id'] . '/receipt');
        flash('success', 'Receipt #' . $payment['receipt_no'] . ' cancelled. It stays in the records, marked void.');
        back();
    }

    /** @return array{0:?string,1:?string} */
    private static function rangeDates(string $range): array
    {
        $t = today();
        return match ($range) {
            'today'      => [$t, $t],
            'yesterday'  => [add_days($t, -1), add_days($t, -1)],
            'week'       => [add_days($t, -6), $t],
            'month'      => [date('Y-m-01'), $t],
            'last_month' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
            default      => [null, null],
        };
    }
}
