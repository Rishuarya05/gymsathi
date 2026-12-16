<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\Tenant;

/** The one list of pages: used by the side menu, the phone's bottom bar and the "All tools" page. */
final class Menu
{
    /** key => [label, icon, pages]; a page is [address, label, icon, permission, one plain line]. */
    private const SECTIONS = [
        'home'     => ['Home', 'layout-dashboard', [['/dashboard', 'Home', 'layout-dashboard', 'dashboard', 'What needs you today']]],
        'members'  => ['Members', 'users', [['/members', 'Members', 'users', 'members.view', 'Everyone in your gym']]],
        'new'      => ['New people', 'user-plus', [
            ['/requests', 'Want to join', 'user-plus', 'requests.manage', 'They filled the form and wait for your yes'],
            ['/enquiries', 'Only asked', 'phone', 'requests.manage', 'They asked about joining. Call them back'],
        ]],
        'fees'     => ['Fees', 'indian-rupee', [
            ['/payments', 'Fees received', 'receipt', 'payments.collect', 'Every payment, with its receipt'],
            ['/closing', 'Count the cash', 'banknote', 'payments.collect', 'Match the cash box at the end of the day'],
        ]],
        'messages' => ['Reminders', 'bell-ring', [
            ['/reminders', 'Send reminders', 'bell-ring', 'reminders.send', 'Who to remind today, message ready'],
            ['/posters', 'Posters', 'image', 'reminders.send', 'Posters for WhatsApp status and Instagram'],
            ['/settings/reminders', 'Reminder settings', 'sliders-horizontal', 'settings.manage', 'When they go out, and in which words'],
        ]],
        'business' => ['Reports', 'chart-column', [
            ['/overview', 'How it is going', 'trending-up', 'reports.view', 'Money, members and visits in simple charts'],
            ['/reports', 'Month by month', 'chart-column', 'reports.view', 'Income, costs and profit of one month'],
            ['/expenses', 'Expenses', 'arrow-down', 'expenses.manage', 'Rent, salaries, electricity and other costs'],
            ['/activity', 'Staff activity', 'history', 'reports.view', 'Who did what, and what to look at'],
            ['/backup', 'Excel download', 'download', 'settings.manage', 'Your full data as an Excel file'],
        ]],
        'more'     => ['Gym tools', 'layout-grid', [['/more', 'Gym tools', 'layout-grid', 'dashboard', 'Plans, offers, lockers, classes and more']]],
        'settings' => ['Settings', 'settings', [
            ['/settings', 'My gym', 'settings', 'settings.manage', 'Name, address, UPI ID and GST'],
            ['/staff', 'Staff logins', 'users-round', 'staff.manage', 'Give each person their own login'],
            ['/settings/automation', 'What runs by itself', 'zap', 'settings.manage', 'Turn each automatic thing on or off'],
            ['/billing', 'My subscription', 'badge-indian-rupee', 'settings.manage', 'Your plan with us'],
        ]],
    ];

    /** The tools under "More", in groups. */
    private const TOOLS = [
        'Prices' => [
            ['/plans', 'Plans and prices', 'tags', 'plans.manage', 'Monthly, quarterly, yearly: what you sell'],
            ['/offers', 'Offers', 'gift', 'plans.manage', 'Percent off, rupees off or free days'],
            ['/shop', 'Shop', 'shopping-bag', 'payments.collect', 'Sell water, protein, gloves'],
        ],
        'Getting new members' => [
            ['/settings/join', 'Joining form and poster', 'qr-code', 'settings.manage', 'New members fill the form on their own phone'],
            ['/website', 'Your gym’s website', 'globe', 'settings.manage', 'A free page with plans, timings and map'],
        ],
        'Inside the gym' => [
            ['/settings/wifi', 'Automatic attendance', 'wifi', 'settings.manage', 'Visits counted from phones on your Wi-Fi'],
            ['/classes', 'Classes', 'calendar-days', 'coach.manage', 'Zumba, yoga: members book a seat'],
            ['/coach', 'Workout and diet', 'dumbbell', 'coach.manage', 'Write a plan once, give it to any member'],
            ['/lockers', 'Lockers', 'key', 'members.manage', 'Who has which locker'],
            ['/machines', 'Machines', 'wrench', 'dashboard', 'Members scan a sticker to report a problem'],
            ['/holidays', 'Holidays', 'calendar-off', 'members.adjust', 'Gym closed? Everyone gets those days back'],
        ],
    ];

    private static ?array $now = null;

    /** The sections this person may open. @return array<string, array{label:string, icon:string, href:string, pages:list<array>, count:int, on:bool}> */
    public static function sections(): array
    {
        $counts = self::counts();
        $current = self::current();
        $out = [];
        foreach (self::SECTIONS as $key => [$label, $icon, $pages]) {
            $pages = self::allowed($pages);
            if (!$pages) {
                continue;
            }
            foreach ($pages as &$p) {
                $p = ['href' => $p[0], 'label' => $p[1], 'icon' => $p[2], 'line' => $p[4], 'count' => $counts[$p[0]] ?? 0, 'on' => $p[0] === $current[1]];
            }
            unset($p);
            $out[$key] = ['label' => $label, 'icon' => $icon, 'href' => $pages[0]['href'], 'pages' => $pages, 'count' => array_sum(array_column($pages, 'count')), 'on' => $key === $current[0]];
        }
        return $out;
    }

    /** Groups for the "All tools" page: the tools, then the pages of the other sections. */
    public static function tools(): array
    {
        $out = [];
        foreach (self::TOOLS as $name => $pages) {
            $out[$name] = self::allowed($pages);
        }
        return array_filter($out);
    }

    private static function allowed(array $pages): array
    {
        return array_values(array_filter($pages, static fn($p) => Auth::can($p[3])));
    }

    /** Which page this is: the longest address that fits. @return array{0:string, 1:string, 2:?string} section, address, tool group */
    private static function current(): array
    {
        if (self::$now) {
            return self::$now;
        }
        $path = Request::path();
        $best = ['', '', null];
        $try = static function (string $section, string $href, ?string $group) use ($path, &$best) {
            if (($path === $href || str_starts_with($path, $href . '/')) && strlen($href) > strlen($best[1])) {
                $best = [$section, $href, $group];
            }
        };
        foreach (self::SECTIONS as $key => [, , $pages]) {
            foreach ($pages as $p) {
                $try($key, $p[0], null);
            }
        }
        foreach (self::TOOLS as $group => $pages) {
            foreach ($pages as $p) {
                $try('more', $p[0], $group);
            }
        }
        return self::$now = $best;
    }

    /** The menu section this page belongs to: decides which 3D object stands beside its title. */
    public static function currentSection(): string
    {
        return self::current()[0] ?: 'settings';
    }

    /** True on a page that is opened from "Gym tools", so it can show the way back. */
    public static function inTool(): bool
    {
        return self::current()[2] !== null;
    }

    /** Things waiting on each page. */
    private static function counts(): array
    {
        static $c = null;
        if ($c === null) {
            $g = Tenant::id();
            $c = [];
            if (Auth::can('requests.manage')) {
                $c['/requests'] = (int) DB::value("SELECT COUNT(*) FROM join_requests WHERE gym_id = ? AND status = 'pending'", [$g]);
                $c['/enquiries'] = (int) DB::value("SELECT COUNT(*) FROM enquiries WHERE gym_id = ? AND status = 'open' AND follow_on <= ?", [$g, today()]);
            }
            if (Auth::can('reminders.send')) {
                $c['/reminders'] = Reminders::waiting($g) + (int) DB::value("SELECT COUNT(*) FROM payment_claims WHERE gym_id = ? AND status = 'pending'", [$g]);
            }
        }
        return $c;
    }
}
