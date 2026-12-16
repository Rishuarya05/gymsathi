<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Hinglish and Hindi for the words people see most: the menu, buttons, headings, form labels, and the
 * member's own page. Pages are written in English; just before a page is sent, every piece of text that
 * exactly matches a line in app/lang/{lang}.php is swapped. Text that isn't in the list stays in English,
 * and nothing inside scripts, styles or text boxes is touched (WhatsApp messages keep the gym's own words).
 *
 * In a line of the list, # stands for any number, amount, date or time, and @ for a person or the gym.
 * When the order of the numbers changes, the translation says which one it means: {1}, {2}…
 */
final class Lang
{
    private const VALUE = '/(?:\b(?:Mon|Tue|Tues|Wed|Wednes|Thu|Thurs|Fri|Sat|Satur|Sun)(?:day)?,? )?₹?\d[\d,.]*(?<![,.])(?::\d\d)?(?: ?[AaPp][Mm]\b)?'
        . '(?: (?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|June?|July?|Aug(?:ust)?|Sep(?:tember)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)\b(?: \d{4})?)?/u';

    /** @var array<string,true> names written on this page */
    private static array $names = [];

    /** A name that is about to be written inside a sentence. */
    public static function name(string $name): void
    {
        if ($name !== '' && count(self::$names) < 400) {
            self::$names[$name] = true;
        }
    }

    /** @return string[] names written so far: a message shown on the next page needs them there too */
    public static function names(): array
    {
        return array_map('strval', array_keys(self::$names));
    }

    /** One sentence that is sent on its own, not inside a page. */
    public static function line(string $text): string
    {
        return html_entity_decode(strip_tags(self::apply('<p>' . e($text) . '</p>')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Words that the scripts write by themselves, for window.tr() in app.js. Empty in English. */
    public static function scriptWords(): array
    {
        $file = APP_PATH . '/lang/' . lang() . '.php';
        return lang() === 'en' || !is_file($file) ? [] : array_intersect_key(require $file, array_flip(require APP_PATH . '/lang/scripts.php'));
    }

    public static function apply(string $html): string
    {
        $lang = lang();
        $file = APP_PATH . '/lang/' . $lang . '.php';
        if ($lang === 'en' || !is_file($file)) {
            return $html;
        }
        $dict = require $file;
        if (($app = (string) config('app_name')) !== 'GymSathi') { // the lists use the name the product started with
            foreach ($dict as $k => $v) {
                if (str_contains((string) $k, 'GymSathi')) {
                    $dict[str_replace('GymSathi', $app, $k)] = str_replace('GymSathi', $app, $v);
                }
            }
        }
        $names = null;
        if (self::$names) {
            $list = array_map('strval', array_keys(self::$names));
            usort($list, static fn($a, $b) => strlen($b) <=> strlen($a));
            $names = '/(?<![\p{L}\p{N}])(?:' . implode('|', array_map(static fn($n) => preg_quote($n, '/'), $list)) . ')(?![\p{L}\p{N}])/u';
        }
        $tail = ' · ' . config('app_name'); // page titles: "Members · GymSathi"
        $swap = static function (string $raw) use ($dict, $names, $tail, &$swap): ?string {
            $key = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($key === '' || isset($dict[$key])) {
                return $dict[$key] ?? null;
            }
            if (str_ends_with($key, $tail)) {
                $front = $swap(substr($key, 0, -strlen($tail)));
                return $front === null ? null : $front . $tail;
            }
            $found = ['#' => [], '@' => []];
            $take = static function (string $sign) use (&$found): \Closure {
                return static function (array $m) use (&$found, $sign): string {
                    $found[$sign][] = $m[0];
                    return $sign;
                };
            };
            $shape = (string) preg_replace_callback(self::VALUE, $take('#'), $key);
            if (!isset($dict[$shape]) && $names !== null) { // a name can hold a number ("Water 1L"), so names go first
                $found = ['#' => [], '@' => []];
                $shape = (string) preg_replace_callback($names, $take('@'), $key);
                $shape = (string) preg_replace_callback(self::VALUE, $take('#'), $shape);
            }
            if (!isset($dict[$shape])) {
                return null;
            }
            $next = ['#' => 0, '@' => 0];
            return preg_replace_callback('/\{(\d)\}|[#@]/', static function (array $m) use ($found, $dict, &$next): string {
                $value = isset($m[1]) ? ($found['#'][(int) $m[1] - 1] ?? '') : ($found[$m[0]][$next[$m[0]]++] ?? $m[0]);
                return $m[0] === '@' ? ($dict[$value] ?? $value) : $value; // "Name is required": the field has its own line
            }, $dict[$shape]);
        };
        // A choice without a value sends its text, so it keeps the English text as its value
        $html = (string) preg_replace('#<option\b(?![^>]*\svalue=)([^>]*)>\s*([^<]*?)\s*<#u', '<option value="$2"$1>$2<', $html);
        return (string) preg_replace_callback(
            '#(<(script|style|textarea)\b[^>]*>.*?</\2>)|>([^<>]+)(?=<)|\b(placeholder|aria-label|title|data-toast|data-confirm(?:-note|-yes)?)="([^"]*)"#s',
            static function (array $m) use ($swap): string {
                if (($m[1] ?? '') !== '') {
                    return $m[1];
                }
                if (isset($m[3]) && $m[3] !== '' && !isset($m[4])) {
                    $new = $swap($m[3]);
                    if ($new === null) {
                        return $m[0];
                    }
                    preg_match('/^(\s*).*?(\s*)$/s', $m[3], $ws);
                    return '>' . $ws[1] . e($new) . $ws[2];
                }
                $new = $swap($m[5] ?? '');
                return $new === null ? $m[0] : $m[4] . '="' . e($new) . '"';
            },
            $html
        );
    }
}
