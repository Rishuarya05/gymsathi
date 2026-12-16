<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Tenant;
use App\Core\Upload;
use App\Core\Validator;
use App\Services\Automation;
use App\Services\Insights;
use App\Services\Offers;
use App\Services\Presence;
use App\Services\Reminders;
use App\Services\Settings;

/** Public pages that belong to a gym: its website, the TV screen, the machine sticker. And the legal pages. */
final class SiteController
{
    // ───────────── The gym's own website ─────────────

    public function show(string $slug): void
    {
        $gym = $this->bySlug($slug);
        $site = self::site($gym);
        if (!$site['on'] && Auth::gymId() !== (int) $gym['id']) {
            throw new HttpException(404);
        }
        $g = (int) $gym['id'];
        view('site/gym', [
            'title'    => $gym['name'] . ($gym['city'] ? ', ' . $gym['city'] : ''),
            'desc'     => mb_substr($site['about'] ?: $gym['name'] . ': plans, timings and joining form.', 0, 160),
            'gym'      => $gym,
            'site'     => $site,
            'plans'    => DB::fetchAll('SELECT * FROM membership_plans WHERE gym_id = ? AND is_active = 1 ORDER BY sort_order, price', [$g]),
            'offers'   => Offers::live($g),
            'classes'  => DB::fetchAll('SELECT * FROM gym_classes WHERE gym_id = ? AND is_active = 1 ORDER BY starts_at', [$g]),
            'crowd'    => $site['crowd'] ? Presence::crowd($g) : null,
            'bodyClass' => 'site-body',
            'index'    => true,
        ], 'bare');
    }

    public function image(string $slug, string $which): void
    {
        $gym = $this->bySlug($slug);
        Upload::serve($which === 'logo' ? $gym['logo_path'] : ($which === 'cover' ? self::site($gym)['cover'] : null));
    }

    public function enquiry(string $slug): void
    {
        $gym = $this->bySlug($slug);
        $back = '/g/' . $gym['slug'] . '#ask';
        if (trim((string) ($_POST['website'] ?? '')) !== '') {
            redirect($back);
        }
        $v = Validator::make($_POST, ['name' => 'required|min:2|max:100', 'phone' => 'required|phone', 'note' => 'nullable|max:255']);
        if ($v->fails()) {
            back_with_errors($v->errors());
        }
        if (!Auth::allowed('enquiry', 10)) {
            flash('error', 'Too many messages from this phone today. Please call the gym.');
            redirect($back);
        }
        $in = $v->validated();
        $g = (int) $gym['id'];
        $old = DB::value("SELECT id FROM enquiries WHERE gym_id = ? AND phone = ? AND status = 'open'", [$g, $in['phone']]);
        $old
            ? DB::update('enquiries', ['follow_on' => today(), 'note' => $in['note'], 'updated_at' => now()], 'id = ?', [$old])
            : DB::insert('enquiries', $in + ['gym_id' => $g, 'source' => 'website', 'follow_on' => today(), 'ip' => Request::ip(), 'created_at' => now()]);
        Reminders::notifyStaff($g, ['title' => 'New enquiry: ' . $in['name'], 'body' => ($in['note'] ?: 'Asked about joining') . '. Tap to call them.', 'url' => 'enquiries', 'tag' => 'gs-enquiry'], ['urgency' => 'high', 'ttl' => 24 * 3600]);
        flash('success', 'Thank you, ' . first_name($in['name']) . '! ' . named($gym['name']) . ' will call you soon.');
        redirect($back);
    }

    /** @return array{on:bool, about:string, hours:string, facilities:list<string>, map:string, crowd:bool, cover:?string, insta:string} */
    public static function site(array $gym): array
    {
        $s = Automation::settings($gym)['site'] ?? [];
        return [
            'on' => (bool) ($s['on'] ?? true), 'about' => (string) ($s['about'] ?? ''), 'hours' => (string) ($s['hours'] ?? ''),
            'facilities' => array_values((array) ($s['facilities'] ?? [])), 'map' => (string) ($s['map'] ?? ''), 'insta' => (string) ($s['insta'] ?? ''),
            'crowd' => (bool) ($s['crowd'] ?? false), 'cover' => $s['cover'] ?? null,
        ];
    }

    public function editForm(): void
    {
        $gym = Tenant::gym();
        view('site/edit', ['title' => 'Your website', 'gym' => $gym, 'site' => self::site($gym)]);
    }

    public function save(): void
    {
        $gym = Tenant::gym();
        $site = self::site($gym);
        $map = trim((string) Request::input('map', ''));
        $insta = ltrim(trim((string) Request::input('insta', '')), '@');
        $errors = [];
        if ($map !== '' && !preg_match('#^https://(maps\.app\.goo\.gl|goo\.gl|www\.google\.[a-z.]{2,6}|maps\.google\.[a-z.]{2,6}|g\.co)/#', $map)) {
            $errors['map'] = 'Paste the “Share” link from Google Maps. It starts with https://maps.app.goo.gl/';
        }
        if ($insta !== '' && !preg_match('/^[A-Za-z0-9._]{1,30}$/', $insta)) {
            $errors['insta'] = 'Type only the Instagram name, like ironparadise.gym';
        }
        $logo = $cover = null;
        foreach (['logo' => 400, 'cover' => 1400] as $field => $size) {
            $file = Request::file($field);
            if ($file && !$errors) {
                try {
                    $$field = Upload::image($file, $gym['id'] . '/site', $size);
                } catch (\RuntimeException $e) {
                    $errors[$field] = $e->getMessage();
                }
            }
        }
        if ($errors) {
            back_with_errors($errors);
        }
        $new = [
            'on' => !empty($_POST['on']), 'crowd' => !empty($_POST['crowd']), 'map' => $map, 'insta' => $insta,
            'about' => mb_substr(trim((string) Request::input('about', '')), 0, 600), 'hours' => mb_substr(trim((string) Request::input('hours', '')), 0, 300),
            'facilities' => array_slice(array_values(array_filter(array_map(static fn($f) => mb_substr(trim($f), 0, 40), preg_split('/[\r\n,]+/', (string) ($_POST['facilities'] ?? '')) ?: []))), 0, 16),
            'cover' => $site['cover'],
        ];
        if ($cover) {
            $new['cover'] = $cover;
            Upload::delete($site['cover']);
        }
        if ($logo) {
            DB::update('gyms', ['logo_path' => $logo], 'id = ?', [$gym['id']]);
            Upload::delete($gym['logo_path']);
        }
        Settings::set('site', $new);
        audit('gym.settings_updated', 'gym', (int) $gym['id']);
        flash('success', 'Website saved.');
        redirect('/website');
    }

    private function bySlug(string $slug): array
    {
        return DB::fetch("SELECT * FROM gyms WHERE slug = ? AND status <> 'suspended'", [strtolower($slug)]) ?? throw new HttpException(404, 'This gym page doesn’t exist.');
    }

    // ───────────── The TV in the gym ─────────────

    public static function tvKey(array $gym): string
    {
        $k = Automation::settings($gym)['tv'] ?? '';
        if (!is_string($k) || $k === '') {
            $k = b64url_encode(random_bytes(9));
            Settings::setFor((int) $gym['id'], ['tv' => $k]);
        }
        return $k;
    }

    public function tv(string $gymId, string $key): void
    {
        view('site/tv', ['title' => 'Gym screen', 'gym' => $gym = $this->byTv($gymId, $key), 'screen' => $this->tvData($gym), 'joinUrl' => full_url('/join/' . $gym['join_code']), 'bodyClass' => 'tv-body', 'forceTheme' => 'dark', 'scripts' => ['js/tv.js']], 'bare');
    }

    public function tvJson(string $gymId, string $key): void
    {
        session_write_close();
        json_response($this->tvData($this->byTv($gymId, $key)));
    }

    private function tvData(array $gym): array
    {
        $g = (int) $gym['id'];
        return Tenant::run($gym, static function () use ($g) {
            $recent = DB::fetchAll('SELECT m.name, a.checked_in_at AS t FROM attendance a JOIN members m ON m.id = a.member_id WHERE a.gym_id = ? AND a.checked_in_at >= ? ORDER BY a.id DESC LIMIT 6', [$g, date('Y-m-d H:i:s', time() - 5400)]);
            $today = (int) date('N');
            return [
                'in'        => Presence::insideCount($g),
                'visits'    => (int) DB::value('SELECT COUNT(*) FROM attendance WHERE gym_id = ? AND checked_in_at >= ?', [$g, today() . ' 00:00:00']),
                'welcome'   => array_map(static fn($r) => first_name($r['name']), $recent),
                'birthdays' => array_values(array_map(static fn($b) => first_name($b['name']), array_filter(Insights::birthdays(1), static fn($b) => $b['in_days'] === 0))),
                'regulars'  => array_map(static fn($r) => ['name' => first_name($r['name']), 'n' => (int) $r['n']], DB::fetchAll('SELECT m.name, COUNT(DISTINCT DATE(a.checked_in_at)) AS n FROM attendance a JOIN members m ON m.id = a.member_id AND m.is_archived = 0 WHERE a.gym_id = ? AND a.checked_in_at >= ? GROUP BY m.id, m.name ORDER BY n DESC, m.name LIMIT 5', [$g, date('Y-m-01 00:00:00')])),
                'offers'    => array_map(static fn($o) => ['name' => $o['name'], 'what' => Offers::label($o)], array_slice(Offers::live($g), 0, 3)),
                'classes'   => array_values(array_map(static fn($c) => ['name' => $c['name'], 'at' => date('g:i A', strtotime($c['starts_at']))], array_filter(DB::fetchAll('SELECT * FROM gym_classes WHERE gym_id = ? AND is_active = 1 ORDER BY starts_at', [$g]), static fn($c) => in_array((string) $today, explode(',', $c['days']), true)))),
            ];
        });
    }

    private function byTv(string $gymId, string $key): array
    {
        $gym = ctype_digit($gymId) ? DB::fetch("SELECT * FROM gyms WHERE id = ? AND status <> 'suspended'", [(int) $gymId]) : null;
        $known = $gym ? (string) (Automation::settings($gym)['tv'] ?? '') : '';
        return $known !== '' && hash_equals($known, $key) ? $gym : throw new HttpException(404);
    }

    // ───────────── Machine sticker ─────────────

    private const PROBLEMS = ['Not working', 'Strange noise', 'Cable or belt damaged', 'Seat or pad torn', 'Dirty', 'Something else'];

    public function fault(string $code): void
    {
        [$machine, $gym] = $this->machine($code);
        view('site/fault', ['title' => 'Report ' . $machine['name'], 'machine' => $machine, 'gym' => $gym, 'problems' => self::PROBLEMS, 'sent' => Request::query('sent') === '1', 'bodyClass' => 'portal-body'], 'bare');
    }

    public function reportFault(string $code): void
    {
        [$machine, $gym] = $this->machine($code);
        $what = (string) Request::input('problem', '');
        if (!in_array($what, self::PROBLEMS, true) || !Auth::allowed('fault', 20)) {
            redirect('/fix/' . $machine['code']);
        }
        $note = mb_substr(trim((string) Request::input('note', '')), 0, 120);
        $g = (int) $gym['id'];
        $open = DB::value('SELECT id FROM machine_faults WHERE gym_id = ? AND machine_id = ? AND fixed_at IS NULL AND problem LIKE ? LIMIT 1', [$g, $machine['id'], $what . '%']);
        if ($open) {
            DB::query('UPDATE machine_faults SET reports = reports + 1 WHERE id = ?', [$open]);
        } else {
            DB::insert('machine_faults', ['gym_id' => $g, 'machine_id' => $machine['id'], 'problem' => $what . ($note !== '' ? ': ' . $note : ''), 'ip' => Request::ip(), 'reported_at' => now()]);
            Reminders::notifyStaff($g, ['title' => $machine['name'] . ': ' . strtolower($what), 'body' => ($note ?: 'Reported by a member') . '. Tap to see all open problems.', 'url' => 'machines', 'tag' => 'gs-machine-' . $machine['id']]);
        }
        redirect('/fix/' . $machine['code'] . '?sent=1');
    }

    /** @return array{0:array,1:array} */
    private function machine(string $code): array
    {
        $m = DB::fetch('SELECT * FROM machines WHERE code = ? AND is_active = 1', [$code]);
        $gym = $m ? DB::fetch("SELECT * FROM gyms WHERE id = ? AND status <> 'suspended'", [$m['gym_id']]) : null;
        return $gym ? [$m, $gym] : throw new HttpException(404, 'This sticker is no longer in use.');
    }

    // ───────────── Legal and search engines ─────────────

    public function privacy(): void
    {
        view('site/privacy', ['title' => 'Privacy', 'desc' => 'What ' . config('app_name') . ' stores, why, and who can see it.', 'index' => true], 'bare');
    }

    public function terms(): void
    {
        view('site/terms', ['title' => 'Terms', 'desc' => 'The rules for using ' . config('app_name') . ', in plain words.', 'index' => true], 'bare');
    }

    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nDisallow: " . url('/m/') . "\nDisallow: " . url('/admin') . "\nDisallow: " . url('/reset/') . "\nDisallow: " . url('/tv/') . "\nAllow: /\n";
    }
}
