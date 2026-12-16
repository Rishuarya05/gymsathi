<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Tenant;

/** The gym owner's view of their own subscription to the platform. */
final class BillingController
{
    public function index(): void
    {
        $gym = Tenant::gym();
        view('billing/index', [
            'title'    => 'Subscription',
            'gym'      => $gym,
            'plan'     => $gym['saas_plan_id'] ? DB::fetch('SELECT * FROM saas_plans WHERE id = ?', [$gym['saas_plan_id']]) : null,
            'plans'    => DB::fetchAll('SELECT * FROM saas_plans WHERE is_active = 1 ORDER BY sort_order'),
            'history'  => DB::fetchAll('SELECT * FROM subscription_payments WHERE gym_id = ? ORDER BY created_at DESC', [$gym['id']]),
            'members'  => (int) DB::value('SELECT COUNT(*) FROM members WHERE gym_id = ? AND is_archived = 0', [$gym['id']]),
            'daysLeft' => Tenant::daysLeft(),
            'access'   => Tenant::access(),
            'end'      => Tenant::periodEnd(),
        ]);
    }
}
