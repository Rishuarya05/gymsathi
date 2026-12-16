<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Tenant;
use App\Models\Member;
use App\Services\Dashboard;
use App\Services\Insights;
use App\Services\Money;
use App\Services\Presence;
use App\Services\Reminders;

final class DashboardController
{
    public function index(): void
    {
        $gym = Tenant::gym();
        $g = (int) $gym['id'];
        $money = Auth::can('reports.view'); // the gym's income is for the owner and manager only

        $setup = [];
        if (Auth::can('settings.manage')) {
            $setup = [
                ['Add your UPI ID', 'Members can then pay by scanning', '/settings#payments', !empty($gym['upi_id'])],
                ['Check plans and prices', 'Common plans are already there', '/plans', (bool) Tenant::setting('plans_reviewed')],
                ['Bring in your members', 'From Excel, or one by one', '/members/import', Member::count() > 0],
                ['Print the join poster', 'New members fill the form themselves', '/settings/join', (bool) Tenant::setting('join_viewed')],
            ];
            if (!in_array(false, array_column($setup, 3), true)) {
                $setup = []; // all done: the list goes away
            }
        }

        if (Auth::can('reminders.send') && !Tenant::isReadOnly()) {
            Reminders::generate($gym); // so today's numbers are right on the first visit of the day
        }

        $s = Dashboard::stats();
        view('dashboard/index', [
            'title' => 'Home',
            'gym'   => $gym,
            's'     => $s,
            'jobs'  => Dashboard::jobs($gym, $s),
            'money' => $money,
            'setup' => $setup,
        ]);
    }

    /** How the gym is going, one subject at a time. */
    public function overview(): void
    {
        $g = Tenant::id();
        $t = today();
        $show = in_array(Request::query('show'), ['members', 'visits', 'next'], true) ? (string) Request::query('show') : 'money';
        $data = match ($show) {
            'money'   => ['daily' => Money::daily(add_days($t, -29), $t), 'monthly' => Dashboard::monthlyCollections(12), 'methods' => Money::byMethod(date('Y-m-01'), $t)],
            'members' => ['trend' => Insights::activeTrend(12), 'mix' => Insights::planMix(), 'slipping' => Insights::slipping(8)],
            'visits'  => ['visits' => Dashboard::visitsDaily(30), 'hours' => Presence::usualHours($g), 'here' => Presence::today($g, 10)],
            'next'    => ['forecast' => Money::forecast(), 'birthdays' => Insights::birthdays(7)],
        };
        view('dashboard/overview', ['title' => 'How it is going', 'gym' => Tenant::gym(), 'show' => $show, 's' => Dashboard::stats()] + $data);
    }
}
