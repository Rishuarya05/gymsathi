<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;

// ───────────── App & HTTP ─────────────

function config(string $key, mixed $default = null): mixed
{
    return Config::get($key, $default);
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/', array $query = []): string
{
    $url = Request::basePath() . '/' . ltrim($path, '/');
    $query = array_filter($query, static fn($v) => $v !== null && $v !== '');
    return $query ? $url . '?' . http_build_query($query) : $url;
}

function full_url(string $path = '/'): string
{
    $root = rtrim((string) config('app_url', ''), '/') ?: Request::origin();
    return $root . '/' . ltrim($path, '/');
}

function b64url_encode(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function b64url_decode(string $text): string
{
    return (string) base64_decode(strtr($text, '-_', '+/') . str_repeat('=', (4 - strlen($text) % 4) % 4), true);
}

/** The member's personal page: plan, dues, UPI payment and reminder sign-up. No login needed. */
function member_link(array $member): string
{
    return full_url('/m/' . App\Services\MemberLink::token($member));
}

function asset(string $path): string
{
    $file = BASE_PATH . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 1;
    // PHP's server started from the project folder (see /index.php) only finds files by their real place
    // (through index.php, so they come with permission to be kept: see app/static.php)
    $prefix = defined('GS_SERVED_FROM_ROOT') ? 'index.php/assets/' : 'assets/';
    return url($prefix . ltrim($path, '/')) . '?v=' . $v;
}

function redirect(string $path): never
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)), true, 303);
    exit;
}

function back(string $fallback = '/dashboard'): never
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($ref !== '' && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
        header('Location: ' . $ref, true, 303);
        exit;
    }
    redirect($fallback);
}

function abort(int $status, string $message = ''): never
{
    throw new HttpException($status, $message);
}

function view(string $view, array $data = [], ?string $layout = 'app'): void
{
    echo View::render($view, $data, $layout);
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function is_active_path(string $prefix): bool
{
    $path = Request::path();
    return $path === $prefix || str_starts_with($path, rtrim($prefix, '/') . '/');
}

// ───────────── Forms, flash & validation ─────────────

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

/** Toast shown on the next page: flash('success', 'Saved') */
function flash(string $type, string $message): void
{
    Session::flash('toast', ['type' => $type, 'message' => $message]);
}

function back_with_errors(array $errors, ?string $message = null): never
{
    Session::flash('errors', $errors);
    $old = $_POST;
    unset($old['_token'], $old['password'], $old['password_confirmation']);
    Session::flash('old', $old);
    flash('error', $message ?? 'Please fix the highlighted fields.');
    back();
}

function old(string $key, mixed $default = ''): mixed
{
    $old = Session::getFlash('old', []);
    return array_key_exists($key, $old) ? $old[$key] : $default;
}

/** Tick box state: what they had chosen if the form came back, else the default. (Unticked boxes are not sent.) */
function old_checked(string $key, bool $default): bool
{
    $old = Session::getFlash('old', []);
    return $old ? !empty($old[$key]) : $default;
}

function error_for(string $key): ?string
{
    return Session::getFlash('errors', [])[$key] ?? null;
}

/** Renders the error line under a field (empty string if none). */
function field_error(string $key): string
{
    $msg = error_for($key);
    return $msg ? '<p class="field-error">' . e($msg) . '</p>' : '';
}

function invalid(string $key): string
{
    return error_for($key) ? ' is-invalid' : '';
}

// ───────────── Dates ─────────────

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function days_between(string $from, string $to): int
{
    $a = new DateTimeImmutable(substr($from, 0, 10));
    $b = new DateTimeImmutable(substr($to, 0, 10));
    return (int) $a->diff($b)->format('%r%a');
}

function add_days(string $date, int $days): string
{
    return (new DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
}

/**
 * Last day of a plan that starts on $start. 1 month from 15 Jan ends 14 Feb;
 * 1 month from 31 Jan ends 28/29 Feb (never spills into March).
 */
function plan_end_date(string $start, int $value, string $unit): string
{
    $d = new DateTimeImmutable($start);
    if ($unit === 'day') {
        return $d->modify('+' . max(0, $value - 1) . ' days')->format('Y-m-d');
    }
    $y = (int) $d->format('Y');
    $m = (int) $d->format('n') + $value;
    $y += intdiv($m - 1, 12);
    $m = ($m - 1) % 12 + 1;
    $day = min((int) $d->format('j'), (int) date('t', mktime(0, 0, 0, $m, 1, $y)));
    return (new DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $m, $day)))->modify('-1 day')->format('Y-m-d');
}

function fmt_date(?string $date, string $format = 'j M Y'): string
{
    return $date ? date($format, strtotime($date)) : '—';
}

function fmt_datetime(?string $dt): string
{
    return $dt ? date('j M Y, g:i A', strtotime($dt)) : '—';
}

function time_ago(?string $dt): string
{
    if (!$dt) {
        return '—';
    }
    $s = time() - strtotime($dt);
    return match (true) {
        $s < 60       => 'just now',
        $s < 3600     => floor($s / 60) . ' min ago',
        $s < 86400    => floor($s / 3600) . ' hr ago',
        $s < 172800   => 'yesterday',
        $s < 604800   => floor($s / 86400) . ' days ago',
        default       => fmt_date($dt),
    };
}

/** "in 3 days", "today", "2 days ago" */
function relative_day(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $d = days_between(today(), $date);
    return match (true) {
        $d === 0  => 'today',
        $d === 1  => 'tomorrow',
        $d === -1 => 'yesterday',
        $d > 1    => "in {$d} days",
        default   => abs($d) . ' days ago',
    };
}

// ───────────── Money (Indian format) ─────────────

/** ₹12,34,567 — Indian digit grouping. Shows paise only when present. */
function money(float|int|string|null $amount, bool $symbol = true): string
{
    $amount = (float) $amount;
    $neg = $amount < 0;
    $amount = abs($amount);
    $hasPaise = ((int) round($amount * 100)) % 100 !== 0;
    $fixed = number_format($amount, $hasPaise ? 2 : 0, '.', '');
    [$int, $frac] = array_pad(explode('.', $fixed), 2, null);
    if (strlen($int) > 3) {
        $rest = substr($int, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $int = $rest . ',' . substr($int, -3);
    }
    $out = $int . ($frac !== null ? '.' . $frac : '');
    return ($neg ? '−' : '') . ($symbol ? config('currency', '₹') : '') . $out;
}

/** Compact for tiles: ₹84,500 · ₹1.25L · ₹2.4Cr */
function money_short(float|int|string|null $amount): string
{
    $a = (float) $amount;
    $abs = abs($a);
    $sym = config('currency', '₹');
    if ($abs >= 1e7) {
        return $sym . rtrim(rtrim(number_format($a / 1e7, 2), '0'), '.') . 'Cr';
    }
    if ($abs >= 1e5) {
        return $sym . rtrim(rtrim(number_format($a / 1e5, 2), '0'), '.') . 'L';
    }
    return money(round($a));
}

// ───────────── People & phones ─────────────

/** Accepts 98765 43210, +91-9876543210, 09876543210 … returns 9876543210 or null. */
function normalize_phone(?string $raw): ?string
{
    $digits = preg_replace('/\D+/', '', (string) $raw);
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        $digits = substr($digits, 2);
    } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        $digits = substr($digits, 1);
    }
    return preg_match('/^[6-9]\d{9}$/', $digits) ? $digits : null;
}

function fmt_phone(?string $phone): string
{
    return $phone && strlen($phone) === 10 ? substr($phone, 0, 5) . ' ' . substr($phone, 5) : (string) $phone;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = mb_substr($parts[0] ?? '', 0, 1);
    $last = count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last) ?: '?';
}

/** Stable soft colour for an initials avatar (decoration only). */
function avatar_tone(string $seed): int
{
    return (crc32($seed) % 6) + 1;
}

/** A name inside a message: in Hindi and Hinglish the sentence changes and the name stays. */
function named(string $name): string
{
    \App\Services\Lang::name($name);
    return $name;
}

function first_name(string $name): string
{
    $first = explode(' ', trim($name))[0] ?? $name;
    \App\Services\Lang::name($first);
    return $first;
}

/** wa.me link that opens WhatsApp with the message ready — free, no API. */
function wa_link(string $phone, string $text = ''): string
{
    return 'https://wa.me/91' . preg_replace('/\D/', '', $phone) . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

/** UPI deep link with amount pre-filled. Works with PhonePe, GPay, Paytm, BHIM… */
function upi_link(string $upiId, string $payee, float $amount, string $note): string
{
    return 'upi://pay?' . http_build_query([
        'pa' => $upiId,
        'pn' => $payee,
        'am' => number_format($amount, 2, '.', ''),
        'cu' => 'INR',
        'tn' => mb_substr($note, 0, 50),
    ], '', '&', PHP_QUERY_RFC3986);
}

// ───────────── Members & plans ─────────────

function plan_duration(int|string $value, string $unit): string
{
    $value = (int) $value;
    if ($unit === 'month' && $value % 12 === 0) {
        $y = intdiv($value, 12);
        return $y . ' ' . ($y === 1 ? 'year' : 'years');
    }
    return $value . ' ' . $unit . ($value === 1 ? '' : 's');
}

/**
 * @return array{key:string,label:string,days:?int}
 *   key: active | expiring | expired | new | upcoming (starts later) | paused
 */
function member_status(array $member): array
{
    $exp = $member['expires_on'] ?? null;
    if (!$exp) {
        return ['key' => 'new', 'label' => 'No plan', 'days' => null];
    }
    $days = days_between(today(), $exp);
    if (!empty($member['starts_on']) && $member['starts_on'] > today() && $days >= 0) {
        return ['key' => 'upcoming', 'label' => 'Starts ' . fmt_date($member['starts_on'], 'j M'), 'days' => $days];
    }
    if (!empty($member['paused_from']) && $member['paused_from'] <= today() && $member['paused_till'] >= today()) {
        return ['key' => 'paused', 'label' => 'Paused', 'days' => $days];
    }
    if ($days < 0) {
        return ['key' => 'expired', 'label' => 'Expired', 'days' => $days];
    }
    if ($days <= (int) config('expiring_days', 7)) {
        return ['key' => 'expiring', 'label' => $days === 0 ? 'Ends today' : 'Expiring', 'days' => $days];
    }
    return ['key' => 'active', 'label' => 'Active', 'days' => $days];
}

function status_badge(array $member): string
{
    $s = member_status($member);
    return '<span class="badge badge-' . $s['key'] . '"><span class="dot"></span>' . e($s['label']) . '</span>';
}

function payment_method_label(string $method): string
{
    return [
        'cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank' => 'Bank transfer',
        'cheque' => 'Cheque', 'online' => 'Online',
    ][$method] ?? ucfirst($method);
}

function member_photo_url(array $member): ?string
{
    return photo_url('media/members/' . ($member['member_id'] ?? $member['id']) . '/photo', $member['photo_path'] ?? null);
}

/**
 * Address of a stored photo, or null (initials are shown) if there is none.
 * ?v= changes with the photo, so a new one shows at once instead of the browser's saved copy.
 */
function photo_url(string $route, ?string $path): ?string
{
    return App\Core\Upload::absolute($path) ? url($route) . '?v=' . substr(sha1((string) $path), 0, 8) : null;
}

/** Hidden field + preview style for a photo that was already sent when the form came back with a mistake. */
function photo_draft(): ?array
{
    $key = old('photo_draft', '');
    $src = is_string($key) && $key !== '' ? App\Core\Upload::draftPreview($key) : null;
    return $src ? ['key' => $key, 'src' => $src] : null;
}

/** Avatar: photo if present, coloured initials otherwise. */
function avatar(string $name, ?string $photoUrl = null, string $size = 'md'): string
{
    if ($photoUrl) {
        return '<span class="avatar avatar-' . $size . '"><img src="' . e($photoUrl) . '" alt="" loading="lazy"></span>';
    }
    return '<span class="avatar avatar-' . $size . ' tone-' . avatar_tone($name) . '" aria-hidden="true">' . e(initials($name)) . '</span>';
}

// ───────────── UI bits ─────────────

/** An icon as inline SVG, from app/icons.php (Lucide). */
function icon(string $name, string $class = ''): string
{
    static $icons = null, $aliases = ['check-circle-2' => 'circle-check', 'pause-circle' => 'circle-pause', 'alert-triangle' => 'triangle-alert'];
    $icons ??= require APP_PATH . '/icons.php';
    $name = $aliases[$name] ?? $name;
    $inner = $icons[$name] ?? $icons['circle-dot'];
    return '<svg class="icon ' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
}

/**
 * The GymSathi mark: two linked rings ("sathi" = companion) on a blue tile.
 * They pass over and under each other (left on top above, right on top below), so they read as linked.
 * The app icons in public/assets/img are drawn from the same geometry.
 */
function brand_mark_svg(): string
{
    $tile = '#2457F5';
    $ink = '#FFFFFF';
    // Each crossing: a tile-coloured gap is cut, then the ring on top is drawn again a little longer than the gap,
    // so no hairline is left where the pieces meet.
    $topGap = 'M13.85 10.57A5.6 5.6 0 0 1 17.62 13.72'; // left ring, where it crosses over the right one
    $top = 'M13.47 10.49A5.6 5.6 0 0 1 17.76 14.08';
    $bottom = 'M18.53 21.51A5.6 5.6 0 0 1 14.24 17.92'; // right ring, where it crosses over the left one
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" aria-hidden="true" focusable="false">'
        . '<rect width="32" height="32" rx="8" fill="' . $tile . '"/>'
        . '<g fill="none" stroke="' . $ink . '" stroke-width="2.5">'
        . '<circle cx="12.5" cy="16" r="5.6"/>'
        . '<path d="' . $bottom . '" stroke="' . $tile . '" stroke-width="4.6"/>'
        . '<circle cx="19.5" cy="16" r="5.6"/>'
        . '<path d="' . $topGap . '" stroke="' . $tile . '" stroke-width="4.6"/>'
        . '<path d="' . $top . '"/>'
        . '</g></svg>';
}

/** "light" or "dark": each person's own choice, kept in their browser. */
function theme(): string
{
    return ($_COOKIE['gs_theme'] ?? '') === 'dark' ? 'dark' : 'light';
}

/** The language this person picked: en, hinglish (Hindi in English letters) or hi. */
function lang(): string
{
    return in_array($_COOKIE['gs_lang'] ?? '', ['hi', 'hinglish'], true) ? $_COOKIE['gs_lang'] : 'en';
}

/** For <html lang="…">. */
function lang_code(): string
{
    return ['hi' => 'hi', 'hinglish' => 'hi-Latn'][lang()] ?? 'en-IN';
}

/**
 * Small drawings for empty places and banners, in the brand gradient. Parts with class "fl" float gently.
 * @param 'members'|'money'|'done'|'calendar'|'search'|'gym' $name
 */
function illus(string $name): string
{
    static $n = 0;
    $id = 'ig' . (++$n);
    $defs = '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#2f6bff"/><stop offset="1" stop-color="#17bde3"/></linearGradient>'
        . '<linearGradient id="' . $id . 's" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#2f6bff" stop-opacity=".16"/><stop offset="1" stop-color="#17bde3" stop-opacity=".10"/></linearGradient></defs>';
    $g = 'url(#' . $id . ')';
    $soft = 'url(#' . $id . 's)';
    $blob = '<path d="M66 10c26 0 50 16 52 44s-16 52-46 54S12 96 10 66 40 10 66 10z" fill="' . $soft . '"/>';
    $dots = '<circle class="fl2" cx="18" cy="26" r="4" fill="#17bde3" opacity=".7"/><circle class="fl" cx="112" cy="20" r="3" fill="#2f6bff" opacity=".6"/><circle class="fl2" cx="116" cy="96" r="5" fill="#10a36b" opacity=".35"/>';
    $art = match ($name) {
        'members' => '<g class="fl"><circle cx="50" cy="52" r="13" fill="' . $g . '"/><path d="M26 92c2-15 12-23 24-23s22 8 24 23z" fill="' . $g . '"/></g>'
            . '<g class="fl2" opacity=".85"><circle cx="84" cy="58" r="10" fill="#fff" stroke="#2f6bff" stroke-width="3"/><path d="M66 94c2-12 9-18 18-18s16 6 18 18z" fill="#fff" stroke="#2f6bff" stroke-width="3"/></g>',
        'money' => '<g class="fl"><rect x="24" y="38" width="76" height="48" rx="10" fill="' . $g . '"/><rect x="24" y="50" width="76" height="9" fill="#fff" opacity=".35"/><rect x="34" y="68" width="26" height="6" rx="3" fill="#fff" opacity=".7"/></g>'
            . '<g class="fl2"><circle cx="94" cy="84" r="17" fill="#fff" stroke="#10a36b" stroke-width="3"/><text x="94" y="91" text-anchor="middle" font-size="19" font-weight="700" fill="#10a36b" font-family="system-ui">₹</text></g>',
        'done' => '<g class="fl"><circle cx="64" cy="60" r="30" fill="' . $g . '"/><path d="M50 61l10 10 19-21" fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/></g>'
            . '<path class="fl2" d="M100 34l3 7 7 3-7 3-3 7-3-7-7-3 7-3z" fill="#f59e0b"/><path class="fl" d="M26 84l2 5 5 2-5 2-2 5-2-5-5-2 5-2z" fill="#2f6bff"/>',
        'calendar' => '<g class="fl"><rect x="28" y="30" width="72" height="66" rx="12" fill="#fff" stroke="#2f6bff" stroke-width="3"/><rect x="28" y="30" width="72" height="20" rx="10" fill="' . $g . '"/>'
            . '<circle cx="48" cy="66" r="5" fill="#2f6bff" opacity=".35"/><circle cx="64" cy="66" r="5" fill="' . $g . '"/><circle cx="80" cy="66" r="5" fill="#2f6bff" opacity=".35"/><circle cx="48" cy="81" r="5" fill="#2f6bff" opacity=".35"/><circle cx="64" cy="81" r="5" fill="#2f6bff" opacity=".35"/></g>',
        'search' => '<g class="fl"><circle cx="58" cy="56" r="24" fill="#fff" stroke="' . $g . '" stroke-width="7"/><path d="M76 74l20 20" stroke="' . $g . '" stroke-width="9" stroke-linecap="round"/></g>',
        default => '<g class="fl"><rect x="22" y="56" width="10" height="26" rx="4" fill="' . $g . '"/><rect x="32" y="62" width="8" height="14" rx="3" fill="' . $g . '"/><rect x="40" y="66" width="48" height="6" rx="3" fill="#2f6bff" opacity=".55"/>'
            . '<rect x="88" y="62" width="8" height="14" rx="3" fill="' . $g . '"/><rect x="96" y="56" width="10" height="26" rx="4" fill="' . $g . '"/></g>',
    };
    return '<svg class="illus" viewBox="0 0 128 112" aria-hidden="true" focusable="false">' . $defs . $blob . $dots . $art . '</svg>';
}

/** A small line without axes, for the number tiles. */
function spark(array $values): string
{
    $n = count($values);
    if ($n < 2 || max($values) <= 0) {
        return '';
    }
    [$lo, $hi] = [min($values), max($values)];
    $pts = [];
    foreach (array_values($values) as $i => $v) {
        $pts[] = round($i / ($n - 1) * 100, 2) . ' ' . round(24 - ($hi > $lo ? ($v - $lo) / ($hi - $lo) : .5) * 20, 2);
    }
    $line = 'M' . implode(' L', $pts);
    return '<svg class="spark" viewBox="0 0 100 26" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path class="wash" d="' . $line . ' L100 26 L0 26 Z"/><path pathLength="1" d="' . $line . '"/></svg>';
}

function plural(int|float $n, string $singular, ?string $pluralForm = null): string
{
    return $n == 1 ? $singular : ($pluralForm ?? $singular . 's');
}

/** Record who did what. */
function audit(string $action, ?string $entityType = null, ?int $entityId = null, array $details = [], ?int $gymId = null): void
{
    DB::insert('activity_log', [
        'gym_id'      => $gymId ?? App\Core\Tenant::currentId(),
        'user_id'     => App\Core\Auth::id(),
        'action'      => $action,
        'entity_type' => $entityType,
        'entity_id'   => $entityId,
        // never fails: odd characters are replaced, so logging can't break the action being logged
        'details'     => $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
        'ip'          => Request::ip(),
        'created_at'  => now(),
    ]);
}

/** Simple pagination helper: returns [offset, perPage, page]. */
function page_params(int $perPage = 25): array
{
    $page = max(1, min(100000, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1)));
    return [($page - 1) * $perPage, $perPage, $page];
}
