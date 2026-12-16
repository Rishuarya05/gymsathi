<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Tenant;
use App\Core\Validator;

/** Platform admin: all gyms, their subscriptions, and cash/UPI collections. */
final class GymController
{
    public function index(): void
    {
        $today = today();
        $gyms = DB::fetchAll(
            "SELECT g.*, sp.name AS plan_name, sp.price_monthly,
                (SELECT COUNT(*) FROM members m WHERE m.gym_id = g.id AND m.is_archived = 0) AS members,
                (SELECT MAX(p.paid_at) FROM payments p WHERE p.gym_id = g.id) AS last_payment
             FROM gyms g LEFT JOIN saas_plans sp ON sp.id = g.saas_plan_id
             ORDER BY g.created_at DESC"
        );
        foreach ($gyms as &$g) {
            $g['access'] = Tenant::access($g);
            $g['period_end'] = Tenant::periodEnd($g);
            $g['days_left'] = Tenant::daysLeft($g);
        }
        unset($g);

        $filter = (string) Request::query('filter', 'all');
        $filtered = array_values(array_filter($gyms, static fn($g) => match ($filter) {
            'trial'    => $g['status'] === 'trial' && $g['access'] === 'ok',
            'active'   => $g['status'] === 'active' && $g['access'] === 'ok',
            'due'      => $g['status'] !== 'suspended' && ($g['days_left'] ?? 99) <= 7,
            'suspended'=> $g['status'] === 'suspended',
            default    => true,
        }));

        $stats = [
            'total'    => count($gyms),
            'trial'    => count(array_filter($gyms, fn($g) => $g['status'] === 'trial' && $g['access'] === 'ok')),
            'paying'   => count(array_filter($gyms, fn($g) => $g['status'] === 'active' && in_array($g['access'], ['ok', 'grace'], true))),
            'due'      => count(array_filter($gyms, fn($g) => $g['status'] !== 'suspended' && ($g['days_left'] ?? 99) <= 7)),
            'mrr'      => array_sum(array_map(fn($g) => $g['status'] === 'active' && $g['access'] !== 'readonly' ? (float) $g['price_monthly'] : 0, $gyms)),
            'month'    => (float) DB::value('SELECT COALESCE(SUM(amount),0) FROM subscription_payments WHERE status = \'completed\' AND created_at >= ?', [date('Y-m-01 00:00:00')]),
            'members'  => array_sum(array_column($gyms, 'members')),
        ];

        view('admin/index', ['title' => 'All gyms', 'gyms' => $filtered, 'stats' => $stats, 'filter' => $filter, 'forgot' => \App\Services\PasswordReset::waitingOwners()], 'admin');
    }

    public function show(string $id): void
    {
        $gym = $this->gym($id);
        view('admin/show', [
            'title'    => $gym['name'],
            'gym'      => $gym,
            'owner'    => DB::fetch("SELECT * FROM users WHERE gym_id = ? AND role = 'owner' ORDER BY id LIMIT 1", [$gym['id']]),
            'plans'    => DB::fetchAll('SELECT * FROM saas_plans WHERE is_active = 1 ORDER BY sort_order'),
            'plan'     => $gym['saas_plan_id'] ? DB::fetch('SELECT * FROM saas_plans WHERE id = ?', [$gym['saas_plan_id']]) : null,
            'history'  => DB::fetchAll('SELECT sp.*, u.name AS recorder FROM subscription_payments sp LEFT JOIN users u ON u.id = sp.recorded_by WHERE sp.gym_id = ? ORDER BY sp.created_at DESC', [$gym['id']]),
            'counts'   => DB::fetch(
                "SELECT COUNT(*) AS members, SUM(expires_on >= ?) AS active,
                    (SELECT COALESCE(SUM(amount),0) FROM payments WHERE gym_id = ? AND status = 'completed' AND paid_at >= ?) AS month_collection
                 FROM members WHERE gym_id = ? AND is_archived = 0",
                [today(), $gym['id'], date('Y-m-01 00:00:00'), $gym['id']]
            ),
            'access'   => Tenant::access($gym),
            'end'      => Tenant::periodEnd($gym),
            'daysLeft' => Tenant::daysLeft($gym),
            'scripts'  => ['js/admin.js'],
        ], 'admin');
    }

    public function recordPayment(string $id): void
    {
        $gym = $this->gym($id);
        $v = Validator::make($_POST, [
            'saas_plan_id' => 'required|integer',
            'months'       => 'required|integer|min:1|max:24',
            'amount'       => 'required|numeric|min:0|max:10000000',
            'method'       => 'required|in:cash,upi,bank',
            'reference'    => 'nullable|max:100',
            'notes'        => 'nullable|max:255',
        ]);
        $in = $v->validated();
        $errors = $v->errors();
        if (!$errors && !DB::value('SELECT 1 FROM saas_plans WHERE id = ?', [$in['saas_plan_id']])) {
            $errors['saas_plan_id'] = 'Choose a plan.';
        }
        if ($errors) {
            back_with_errors($errors);
        }

        $currentEnd = Tenant::periodEnd($gym);
        $start = ($currentEnd && $currentEnd >= today()) ? add_days($currentEnd, 1) : today();
        $end = plan_end_date($start, (int) $in['months'], 'month');

        DB::transaction(function () use ($gym, $in, $start, $end) {
            DB::insert('subscription_payments', [
                'gym_id'       => $gym['id'],
                'saas_plan_id' => $in['saas_plan_id'],
                'amount'       => $in['amount'],
                'method'       => $in['method'],
                'months'       => $in['months'],
                'period_start' => $start,
                'period_end'   => $end,
                'reference'    => $in['reference'],
                'notes'        => $in['notes'],
                'recorded_by'  => Auth::id(),
                'created_at'   => now(),
            ]);
            DB::update('gyms', [
                'status' => 'active', 'subscription_ends_at' => $end, 'saas_plan_id' => $in['saas_plan_id'],
            ], 'id = ?', [$gym['id']]);
            audit('subscription.paid', 'gym', (int) $gym['id'], ['amount' => $in['amount'], 'months' => $in['months'], 'until' => $end], (int) $gym['id']);
        });

        flash('success', money($in['amount']) . ' recorded. ' . $gym['name'] . ' is active till ' . fmt_date($end) . '.');
        redirect('/admin/gyms/' . $gym['id']);
    }

    /** Recorded by mistake: it stays in the list, crossed out, and the gym's last day goes back. */
    public function voidPayment(string $id): void
    {
        $p = DB::fetch('SELECT * FROM subscription_payments WHERE id = ?', [(int) $id]) ?? throw new HttpException(404);
        $gym = $this->gym((string) $p['gym_id']);
        $reason = mb_substr(trim((string) Request::input('reason', '')), 0, 160);
        if ($p['status'] !== 'completed' || mb_strlen($reason) < 3) {
            flash('error', $p['status'] !== 'completed' ? 'This payment was already cancelled.' : 'Write why it is being cancelled.');
            redirect('/admin/gyms/' . $gym['id']);
        }
        DB::transaction(static function () use ($p, $gym, $reason) {
            DB::update('subscription_payments', ['status' => 'void', 'void_reason' => $reason, 'voided_by' => Auth::id(), 'voided_at' => now()], 'id = ?', [$p['id']]);
            $end = DB::value("SELECT MAX(period_end) FROM subscription_payments WHERE gym_id = ? AND status = 'completed'", [$gym['id']]);
            DB::update('gyms', ['subscription_ends_at' => $end, 'status' => $gym['status'] === 'suspended' ? 'suspended' : ($end ? 'active' : 'trial')], 'id = ?', [$gym['id']]);
            audit('subscription.voided', 'gym', (int) $gym['id'], ['amount' => $p['amount'], 'reason' => $reason], (int) $gym['id']);
        });
        flash('success', money($p['amount']) . ' cancelled. The gym’s last day was set back.');
        redirect('/admin/gyms/' . $gym['id']);
    }

    /** Opens WhatsApp with a one-time link for the owner to choose a new password. */
    public function loginLink(string $id): void
    {
        $gym = $this->gym($id);
        $owner = DB::fetch("SELECT * FROM users WHERE gym_id = ? AND role = 'owner' AND status = 'active' ORDER BY id LIMIT 1", [$gym['id']]) ?? throw new HttpException(404);
        audit('owner.login_link', 'user', (int) $owner['id'], [], (int) $gym['id']);
        $link = \App\Services\PasswordReset::link((int) $owner['id'], 24);
        redirect(wa_link((string) $owner['phone'], 'Hi ' . first_name($owner['name']) . ', open this link to choose a new password for ' . config('app_name') . ". It works once, for 24 hours:\n" . $link));
    }

    public function updateStatus(string $id): void
    {
        $gym = $this->gym($id);
        $action = (string) Request::input('action');
        switch ($action) {
            case 'suspend':
                DB::update('gyms', ['status' => 'suspended'], 'id = ?', [$gym['id']]);
                flash('success', $gym['name'] . ' suspended. Their staff can’t sign in.');
                break;
            case 'activate':
                DB::update('gyms', ['status' => $gym['subscription_ends_at'] ? 'active' : 'trial'], 'id = ?', [$gym['id']]);
                flash('success', $gym['name'] . ' re-activated.');
                break;
            case 'extend_trial':
                $from = max(today(), $gym['trial_ends_at']);
                DB::update('gyms', ['trial_ends_at' => add_days($from, 7), 'status' => $gym['status'] === 'suspended' ? 'trial' : $gym['status']], 'id = ?', [$gym['id']]);
                flash('success', 'Trial extended by 7 days, to ' . fmt_date(add_days($from, 7)) . '.');
                break;
            default:
                throw new HttpException(400);
        }
        audit('gym.' . $action, 'gym', (int) $gym['id'], [], (int) $gym['id']);
        redirect('/admin/gyms/' . $gym['id']);
    }

    private function gym(string $id): array
    {
        return DB::fetch('SELECT * FROM gyms WHERE id = ?', [(int) $id]) ?? throw new HttpException(404);
    }
}
