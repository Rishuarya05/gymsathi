<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Tenant;
use App\Core\Validator;
use App\Services\Reminders;
use App\Services\Settings;

final class SettingsController
{
    public function index(): void
    {
        view('settings/index', ['title' => 'Settings', 'gym' => Tenant::gym()]);
    }

    public function update(): void
    {
        $v = Validator::make($_POST, [
            'name'       => 'required|min:3|max:120',
            'owner_name' => 'required|max:100',
            'phone'      => 'required|phone',
            'email'      => 'nullable|email|max:160',
            'address'    => 'nullable|max:255',
            'city'       => 'nullable|max:80',
            'state'      => 'nullable|max:80',
            'pincode'    => 'nullable|pincode',
            'upi_id'     => 'nullable|upi',
            'upi_name'   => 'nullable|max:120',
            'gstin'      => 'nullable|gstin',
        ], ['name' => 'Gym name', 'upi_id' => 'UPI ID', 'gstin' => 'GSTIN']);
        $data = $v->validated();
        $errors = $v->errors();
        $data['gst_enabled'] = !empty($_POST['gst_enabled']) ? 1 : 0;
        if ($data['gst_enabled'] && !$data['gstin'] && empty($errors['gstin'])) {
            $errors['gstin'] = 'Enter your GSTIN to show it on receipts.';
        }
        if ($errors) {
            back_with_errors($errors);
        }
        DB::update('gyms', $data, 'id = ?', [Tenant::id()]);
        audit('gym.settings_updated', 'gym', Tenant::id(), ['upi_id' => $data['upi_id']]);
        flash('success', 'Settings saved.');
        redirect('/settings');
    }

    public function join(): void
    {
        Settings::set('join_viewed', true);
        $gym = Tenant::gym();
        $joinUrl = full_url('/join/' . $gym['join_code']);
        view('settings/join', [
            'title'    => 'Join link & poster',
            'gym'      => $gym,
            'joinUrl'  => $joinUrl,
            'auto'     => \App\Services\Automation::on($gym, 'approve'),
            'greeting' => "Welcome to {$gym['name']}! 💪\nTo become a member, fill this 2-minute form with a selfie:\n{$joinUrl}\n\nWe’ll confirm your membership on WhatsApp.",
        ]);
    }

    public function reminders(): void
    {
        $gym = Tenant::gym();
        view('settings/reminders', [
            'title'   => 'Reminder settings',
            'gym'     => $gym,
            'config'  => Reminders::config($gym),
            'scripts' => ['js/reminders.js'],
        ]);
    }

    public function saveReminders(): void
    {
        $in = $_POST;
        $time = static fn($v, $fallback) => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : $fallback;
        $days = static fn($v, int $min, int $max, int $fallback) => is_numeric($v) ? max($min, min($max, (int) $v)) : $fallback;
        $lang = isset(Reminders::LANGS[$in['lang'] ?? '']) ? $in['lang'] : 'en';

        $c = [
            'welcome'     => ['on' => !empty($in['welcome_on'])],
            'renew_soon'  => ['on' => !empty($in['renew_soon_on']), 'days' => $days($in['renew_soon_days'] ?? null, 1, 30, 3)],
            'renew_today' => ['on' => !empty($in['renew_today_on'])],
            'renew_after' => ['on' => !empty($in['renew_after_on']), 'days' => $days($in['renew_after_days'] ?? null, 1, 60, 2)],
            'dues'        => ['on' => !empty($in['dues_on']), 'days' => $days($in['dues_days'] ?? null, 1, 60, 7)],
            'birthday'    => ['on' => !empty($in['birthday_on'])],
            'send_at'     => $time($in['send_at'] ?? null, '10:00'),
            'nudge_at'    => $time($in['nudge_at'] ?? null, '18:00'),
            'lang'        => $lang,
            'templates'   => [],
        ];
        if ($c['nudge_at'] <= $c['send_at']) {
            back_with_errors(['nudge_at' => 'Pick a time later in the day than ' . date('g:i A', strtotime($c['send_at'])) . '.']);
        }
        $errors = [];
        foreach (array_keys(Reminders::KINDS) as $kind) {
            $text = str_replace("\r\n", "\n", trim((string) ($in['tpl_' . $kind] ?? '')));
            if ($text === '' || $text === Reminders::defaultTemplate($kind, $lang)) {
                continue; // default wording: don't store, so it follows the language setting
            }
            if (mb_strlen($text) > 700) {
                $errors['tpl_' . $kind] = 'Keep it under 700 characters.';
            } elseif ($kind !== 'birthday' && !str_contains($text, '{link}')) {
                $errors['tpl_' . $kind] = 'Keep {link} in the message — it’s how members pay and turn on reminders.';
            }
            $c['templates'][$kind] = $text;
        }
        if ($errors) {
            back_with_errors($errors);
        }

        Settings::set('reminders', $c);
        Reminders::resolve(Tenant::id(), $c); // reminders that were turned off leave the list
        audit('reminders.settings_updated', 'gym', Tenant::id(), ['lang' => $lang]);
        flash('success', 'Reminder settings saved.');
        redirect('/settings/reminders');
    }

    public function poster(): void
    {
        $gym = Tenant::gym();
        view('settings/poster', [
            'title'   => 'Join poster',
            'gym'     => $gym,
            'joinUrl' => full_url('/join/' . $gym['join_code']),
            'bodyClass' => 'print-page', 'forceTheme' => 'light',
        ], 'bare');
    }
}
