<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Tenant;

/**
 * Understands a spoken or typed line like "Rohit ne pandrah sau cash diye" or "bijli ka bill 2200".
 * It only fills in the form; a person always presses Save.
 */
final class Quick
{
    private const NUM = [
        'ek' => 1, 'one' => 1, 'do' => 2, 'two' => 2, 'teen' => 3, 'tin' => 3, 'three' => 3, 'char' => 4, 'chaar' => 4, 'four' => 4, 'paanch' => 5, 'panch' => 5, 'five' => 5,
        'chhe' => 6, 'che' => 6, 'chah' => 6, 'six' => 6, 'saat' => 7, 'sat' => 7, 'seven' => 7, 'aath' => 8, 'aat' => 8, 'eight' => 8, 'nau' => 9, 'nine' => 9, 'das' => 10, 'dus' => 10, 'ten' => 10,
        'gyarah' => 11, 'gyaarah' => 11, 'eleven' => 11, 'barah' => 12, 'baarah' => 12, 'twelve' => 12, 'terah' => 13, 'thirteen' => 13, 'chaudah' => 14, 'fourteen' => 14,
        'pandrah' => 15, 'pandra' => 15, 'fifteen' => 15, 'solah' => 16, 'sixteen' => 16, 'satrah' => 17, 'seventeen' => 17, 'atharah' => 18, 'atthara' => 18, 'eighteen' => 18, 'unnis' => 19, 'nineteen' => 19,
        'bees' => 20, 'bis' => 20, 'twenty' => 20, 'ikkis' => 21, 'bais' => 22, 'baees' => 22, 'teis' => 23, 'chaubis' => 24, 'pachees' => 25, 'pachis' => 25, 'tees' => 30, 'tis' => 30, 'thirty' => 30,
        'paintis' => 35, 'chalis' => 40, 'chaalis' => 40, 'forty' => 40, 'paintalis' => 45, 'pachas' => 50, 'pachaas' => 50, 'fifty' => 50, 'saath' => 60, 'sixty' => 60, 'sattar' => 70, 'seventy' => 70,
        'assi' => 80, 'eighty' => 80, 'nabbe' => 90, 'ninety' => 90,
    ];
    private const SCALE = ['sau' => 100, 'hundred' => 100, 'hazaar' => 1000, 'hazar' => 1000, 'hajar' => 1000, 'hajaar' => 1000, 'thousand' => 1000, 'lakh' => 100000, 'lac' => 100000];
    private const METHOD = [
        'cash' => ['cash', 'nakad', 'naqad', 'nagad', 'rokda'],
        'upi'  => ['upi', 'gpay', 'google', 'phonepe', 'paytm', 'online', 'scan', 'bhim'],
        'card' => ['card', 'swipe'],
        'bank' => ['bank', 'neft', 'transfer', 'imps'],
    ];
    private const EXPENSE = [
        'Electricity' => ['bijli', 'electricity', 'light'], 'Rent' => ['kiraya', 'rent'], 'Salary' => ['salary', 'tankhwah', 'tankha', 'vetan'], 'Water' => ['paani', 'pani', 'water'],
        'Cleaning' => ['safai', 'cleaning', 'jhadu'], 'Repairs' => ['repair', 'marammat', 'theek'], 'Internet & phone' => ['internet', 'wifi', 'recharge'], 'Marketing' => ['poster', 'banner', 'marketing'],
    ];
    private const FILLER = ['ne', 'se', 'ka', 'ki', 'ke', 'ko', 'diya', 'diye', 'di', 'de', 'mila', 'mile', 'aaya', 'aaye', 'liya', 'liye', 'rupaye', 'rupay', 'rupees', 'rupee', 'rs', 'me', 'mein', 'by', 'from', 'paid', 'gave',
        'received', 'fees', 'fee', 'payment', 'jama', 'the', 'a', 'in', 'aur', 'and', 'hai', 'he', 'kiya', 'kar', 'karo', 'bill', 'kharcha', 'kharch', 'expense', 'through', 'pe', 'par', 'wala', 'bhai', 'ji', 'sir'];

    /** @return array{type:string, amount:?int, method:?string, category?:string, members?:list<array>} */
    public static function read(string $line): array
    {
        $t = mb_strtolower(strtr($line, array_combine(['०', '१', '२', '३', '४', '५', '६', '७', '८', '९'], range('0', '9'))));
        $t = (string) preg_replace('/(?<=\d),(?=\d)/', '', str_replace(['₹', '-'], ' ', $t));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $method = null;
        foreach (self::METHOD as $k => $names) {
            if (array_intersect($names, $words)) {
                $method = $k;
                break;
            }
        }
        [$amount, $rest] = self::amount($words);

        foreach (self::EXPENSE as $cat => $names) {
            if (array_intersect($names, $words)) {
                return ['type' => 'expense', 'amount' => $amount, 'method' => $method ?? 'cash', 'category' => $cat];
            }
        }
        if (array_intersect(['kharcha', 'kharch', 'expense'], $words)) {
            return ['type' => 'expense', 'amount' => $amount, 'method' => $method ?? 'cash', 'category' => 'Other'];
        }
        $skip = array_merge(self::FILLER, ...array_values(self::METHOD));
        $name = array_values(array_filter($rest, static fn($w) => !in_array($w, $skip, true) && !ctype_digit($w) && mb_strlen($w) > 1));
        $members = $name ? self::members($name) : [];
        return ['type' => $amount || $method ? 'payment' : 'search', 'amount' => $amount, 'method' => $method, 'members' => $members];
    }

    /** "1500", "15 sau", "ek hazaar paanch sau", "dedh hazaar". @return array{0:?int, 1:list<string>} amount and the other words */
    private static function amount(array $words): array
    {
        $total = 0.0;
        $run = null;
        $found = false;
        $rest = [];
        foreach ($words as $i => $w) {
            $n = ctype_digit($w) && strlen($w) <= 7 ? (float) $w : (self::NUM[$w] ?? ['dedh' => 1.5, 'dhai' => 2.5, 'adhai' => 2.5, 'aadha' => 0.5, 'half' => 0.5][$w] ?? null);
            $next = $words[$i + 1] ?? '';
            if ($w === 'do' && $run === null && !isset(self::SCALE[$next])) { // "do" also means "give"
                $n = null;
            }
            if ($n !== null) {
                $run = ($run ?? 0) + $n;
                $found = true;
            } elseif (isset(self::SCALE[$w])) {
                $total += ($run ?? 1) * self::SCALE[$w];
                $run = null;
                $found = true;
            } else {
                $rest[] = $w;
            }
        }
        $total += $run ?? 0;
        return [$found && $total >= 1 ? (int) round($total) : null, $rest];
    }

    /** The members whose names sound closest. */
    private static function members(array $name): array
    {
        $sound = static fn(string $w): string => metaphone(strtr($w, ['aa' => 'a', 'ee' => 'i', 'oo' => 'u', 'w' => 'v', 'sh' => 's', 'ph' => 'f', 'z' => 'j']));
        $scored = [];
        foreach (DB::fetchAll('SELECT * FROM members WHERE gym_id = ? AND is_archived = 0', [Tenant::id()]) as $m) {
            $parts = preg_split('/\s+/', mb_strtolower($m['name'])) ?: [];
            $score = 0.0;
            foreach ($name as $w) {
                $best = 0.0;
                foreach ($parts as $p) {
                    $max = max(strlen($w), strlen($p));
                    $like = $w === $p ? 1.0 : ($max && levenshtein(substr($w, 0, 60), substr($p, 0, 60)) <= ($max > 5 ? 2 : 1) ? 0.8 : ($sound($w) !== '' && $sound($w) === $sound($p) ? 0.75 : 0.0));
                    $best = max($best, $like);
                }
                $score += $best;
            }
            if ($score >= 0.75) {
                $scored[] = ['score' => $score + ($m['due_amount'] > 0 ? 0.05 : 0), 'm' => $m];
            }
        }
        usort($scored, static fn($a, $b) => $b['score'] <=> $a['score']);
        $top = $scored[0]['score'] ?? 0;
        return array_map(static fn($s) => $s['m'], array_slice(array_filter($scored, static fn($s) => $s['score'] >= $top - 0.3), 0, 5));
    }
}
