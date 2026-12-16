<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;

/** Public marketing page — the pitch to gym owners. */
final class HomeController
{
    public function index(): void
    {
        view('home/index', [
            'plans'    => DB::fetchAll('SELECT * FROM saas_plans WHERE is_active = 1 ORDER BY sort_order'),
            'signedIn' => Auth::check(),
            'home'     => Auth::isSuperAdmin() ? '/admin' : '/dashboard',
            'title'    => 'Gym management for Indian gyms',
            'desc'     => 'Members, renewals, dues, UPI payments and attendance in one place. Reminders, receipts and visits happen by themselves. Free for ' . (int) config('trial_days', 14) . ' days.',
            'index'    => true,
            'bodyClass' => 'site-body',
            'styles'   => ['css/landing.css'],
            'scripts'  => ['js/landing.js'],
        ], 'bare');
    }
}
