<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Tenant;
use App\Services\Automation;
use App\Services\MemberLink;
use App\Services\Presence;
use App\Services\Settings;

/** Automatic attendance from the gym's Wi-Fi: the setup page, the helper program, and what it reports. */
final class PresenceController
{
    public function index(): void
    {
        $gym = Tenant::gym();
        Presence::secret($gym);
        $s = Settings::allFor((int) $gym['id']);
        view('settings/wifi', [
            'title'   => 'Automatic attendance',
            'gym'     => $gym,
            'running' => Presence::running(['settings' => json_encode($s)] + $gym),
            'seenAt'  => (int) ($s['wifi_seen_at'] ?? 0),
            'paired'  => (int) DB::value('SELECT COUNT(DISTINCT d.member_id) FROM devices d JOIN members m ON m.id = d.member_id AND m.is_archived = 0 WHERE d.gym_id = ?', [$gym['id']]),
            'active'  => (int) DB::value('SELECT COUNT(*) FROM members WHERE gym_id = ? AND is_archived = 0 AND expires_on >= ?', [$gym['id'], today()]),
            'week'    => (int) DB::value("SELECT COUNT(*) FROM attendance WHERE gym_id = ? AND method = 'wifi' AND checked_in_at >= ?", [$gym['id'], add_days(today(), -6) . ' 00:00:00']),
            'https'   => Request::isHttps(),
        ]);
    }

    public function renewKey(): void
    {
        Presence::secret(Tenant::gym(), true);
        flash('success', 'New key made. Download the program again and replace the old one on the computer.');
        redirect('/settings/wifi');
    }

    /** The helper program, ready to run, with this gym's address and key inside. */
    public function download(): void
    {
        $gym = Tenant::gym();
        $script = strtr((string) file_get_contents(APP_PATH . '/data/wifi-helper.ps1'), [
            '__URL__' => full_url('/hook/wifi/' . $gym['id'] . '/' . Presence::secret($gym)),
            '__NAME__' => preg_replace('/[^A-Za-z0-9 ]+/', '', $gym['name']),
        ]);
        // One file to double-click: a .cmd that carries the PowerShell program inside itself
        $cmd = "@echo off\r\ntitle GymSathi attendance\r\nset \"GSHELPER=%~f0\"\r\n"
            . "powershell -NoProfile -ExecutionPolicy Bypass -Command \"\$t=[IO.File]::ReadAllText(\$env:GSHELPER); \$i=\$t.LastIndexOf('#PROGRAM#'); Invoke-Expression \$t.Substring(\$i+9)\"\r\npause\r\nexit /b\r\n#PROGRAM#\r\n";
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="gym-attendance.cmd"');
        header('Cache-Control: no-store');
        echo $cmd . preg_replace('/\r?\n/', "\r\n", $script);
    }

    /** The helper reports which phones are on the Wi-Fi (as one-way codes), or that a member connected a phone. */
    public function report(string $gymId, string $key): void
    {
        session_write_close();
        $gym = Presence::gymForKey($gymId, $key) ?? throw new HttpException(404);
        $in = json_decode((string) file_get_contents('php://input', false, null, 0, 100000), true);
        if (!is_array($in)) {
            json_response(['ok' => false], 400);
        }
        $g = (int) $gym['id'];
        $desk = is_string($in['desk'] ?? null) && preg_match('/^(10|192\.168|172\.(1[6-9]|2\d|3[01]))(\.\d{1,3}){2,3}:\d{2,5}$/', $in['desk']) ? $in['desk'] : '';
        Settings::setFor($g, ['wifi_seen_at' => time(), 'wifi_ip' => Request::ip(), 'wifi_desk' => $desk]);

        if (isset($in['pair'])) {
            $memberId = is_string($in['pair']) ? Presence::readTicket($gym, $in['pair']) : null;
            $hash = is_string($in['device'] ?? null) && preg_match('/^[a-f0-9]{64}$/', $in['device']) ? $in['device'] : null;
            $member = $memberId && $hash ? DB::fetch('SELECT * FROM members WHERE id = ? AND gym_id = ? AND is_archived = 0', [$memberId, $g]) : null;
            if (!$member) {
                json_response(['ok' => false]);
            }
            DB::query('INSERT INTO devices (gym_id, member_id, device_hash, paired_at, last_seen_at) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE member_id = VALUES(member_id), paired_at = VALUES(paired_at), last_seen_at = VALUES(last_seen_at)',
                [$g, $member['id'], $hash, now(), now()]);
            // a person keeps their two newest phones
            foreach (array_slice(DB::fetchAll('SELECT id FROM devices WHERE gym_id = ? AND member_id = ? ORDER BY paired_at DESC, id DESC', [$g, $member['id']]), 2) as $old) {
                DB::query('DELETE FROM devices WHERE id = ?', [$old['id']]);
            }
            Presence::visit($gym, $member, 'wifi');
            json_response(['ok' => true, 'name' => first_name($member['name']), 'back' => full_url('/' . MemberLink::path($member)) . '?phone=ok']);
        }
        if (Tenant::access($gym) === 'readonly') {
            json_response(['ok' => true, 'new' => 0]);
        }
        json_response(['ok' => true, 'new' => Presence::seen($gym, is_array($in['devices'] ?? null) ? $in['devices'] : [])]);
    }

    /** Small live numbers for pages that stay open all day. */
    public function live(): void
    {
        session_write_close();
        $g = Tenant::id();
        $can = \App\Core\Auth::can('payments.collect');
        $last = DB::fetch("SELECT p.id, p.amount, p.method, p.received_by, p.created_at, m.name FROM payments p JOIN members m ON m.id = p.member_id WHERE p.gym_id = ? AND p.status = 'completed' ORDER BY p.id DESC LIMIT 1", [$g]);
        json_response([
            'in'       => Presence::insideCount($g),
            'visits'   => (int) DB::value('SELECT COUNT(*) FROM attendance WHERE gym_id = ? AND checked_in_at >= ?', [$g, today() . ' 00:00:00']),
            'requests' => (int) DB::value("SELECT COUNT(*) FROM join_requests WHERE gym_id = ? AND status = 'pending'", [$g]),
            'claims'   => (int) DB::value("SELECT COUNT(*) FROM payment_claims WHERE gym_id = ? AND status = 'pending'", [$g]),
            'pay'      => $can && $last ? ['id' => (int) $last['id'], 'auto' => $last['received_by'] === null, 'amount' => (float) $last['amount'], 'name' => first_name($last['name']), 'text' => \App\Services\Lang::line(money($last['amount']) . ' received from ' . named($last['name']))] : null,
        ]);
    }
}
