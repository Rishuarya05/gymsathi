<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Tenant;
use App\Models\Member;
use App\Models\Membership;

/**
 * Brings a gym's existing members in from Excel (.xlsx), CSV, or rows pasted from any sheet.
 * Columns are recognised by their headings, in any order. Nothing is saved until the owner
 * has seen what will happen.
 */
final class MemberImport
{
    public const MAX_ROWS = 2000;

    /** Headings we understand (lower case, letters only). The first match wins. */
    private const COLUMNS = [
        'name'    => ['name', 'membername', 'fullname', 'customername', 'clientname', 'member', 'customer', 'naam', 'नाम'],
        'phone'   => ['phone', 'mobile', 'mobileno', 'mobilenumber', 'phoneno', 'phonenumber', 'contact', 'contactno', 'contactnumber', 'whatsapp', 'whatsappno', 'whatsappnumber', 'number', 'मोबाइल'],
        'plan'    => ['plan', 'planname', 'package', 'membership', 'membershipplan', 'membershiptype', 'duration', 'type'],
        'expires' => ['expiry', 'expirydate', 'expiresOn', 'expires', 'expireson', 'expireddate', 'expiredate', 'enddate', 'endson', 'validtill', 'validupto', 'validuntil', 'validity', 'duedate', 'renewaldate', 'nextrenewal', 'planend', 'planenddate'],
        'start'   => ['start', 'startdate', 'startson', 'planstart', 'planstartdate', 'renewedon', 'lastrenewal', 'paymentdate', 'paidon'],
        'joined'  => ['joined', 'joinedon', 'joindate', 'joiningdate', 'joining', 'dateofjoining', 'doj', 'admissiondate', 'registrationdate', 'date'],
        'dues'    => ['dues', 'due', 'dueamount', 'amountdue', 'balance', 'pending', 'pendingamount', 'pendingdues', 'baki', 'baaki', 'remaining'],
        'email'   => ['email', 'emailid', 'emailaddress', 'mail'],
        'gender'  => ['gender', 'sex'],
        'dob'     => ['dob', 'dateofbirth', 'birthday', 'birthdate'],
        'address' => ['address', 'area', 'locality', 'location'],
    ];

    /** @return array<int,array<int,string>> rows of cells. @throws \RuntimeException with a friendly message */
    public static function read(?array $file, string $pasted): array
    {
        if ($file) {
            if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                throw new \RuntimeException('The file could not be uploaded. Please try again.');
            }
            if ($file['size'] > 5 * 1024 * 1024) {
                throw new \RuntimeException('That file is larger than 5 MB. Save only the members sheet and try again.');
            }
            $raw = (string) file_get_contents($file['tmp_name']);
        } else {
            $raw = $pasted;
        }
        if (trim($raw) === '') {
            throw new \RuntimeException('Choose a file, or paste your list.');
        }
        if (str_starts_with($raw, "PK\x03\x04")) {
            $rows = self::xlsx($raw);
        } elseif (str_starts_with($raw, "\xD0\xCF\x11\xE0")) {
            throw new \RuntimeException('This is an old Excel (.xls) file. In Excel choose File → Save As → Excel Workbook (.xlsx), then try again.');
        } else {
            $rows = self::text($raw);
        }
        $rows = array_values(array_filter($rows, static fn($r) => trim(implode('', $r)) !== ''));
        if (!$rows) {
            throw new \RuntimeException('That list is empty.');
        }
        if (count($rows) > self::MAX_ROWS + 10) {
            throw new \RuntimeException('That’s more than ' . number_format(self::MAX_ROWS) . ' rows. Please split the list and import it in parts.');
        }
        return $rows;
    }

    /**
     * Work out what each row means, without saving anything.
     * @return array{ready:array, problems:array, duplicates:int, columns:array<string,string>}
     */
    public static function plan(array $rows): array
    {
        [$map, $headings, $first] = self::findColumns($rows);
        if (!isset($map['phone'])) {
            throw new \RuntimeException('We couldn’t find a column with mobile numbers. Give your columns headings like Name, Phone, Plan, Expiry.');
        }
        if (!isset($map['name'])) {
            throw new \RuntimeException('We couldn’t find a Name column. Give your columns headings like Name, Phone, Plan, Expiry.');
        }
        $g = Tenant::id();
        $known = $owner = [];
        foreach (DB::fetchAll('SELECT name, phone FROM members WHERE gym_id = ?', [$g]) as $m) {
            $known[self::key($m['name'], $m['phone'])] = true;
            $owner[$m['phone']] ??= $m['name'];
        }
        $plans = DB::fetchAll('SELECT * FROM membership_plans WHERE gym_id = ? ORDER BY is_active DESC, sort_order', [$g]);
        $dayFirst = self::dayFirst(array_slice($rows, $first), $map);

        $ready = $problems = [];
        $duplicates = 0;
        foreach (array_slice($rows, $first, null, true) as $i => $row) {
            $get = static fn(string $k): string => isset($map[$k]) ? trim((string) ($row[$map[$k]] ?? '')) : '';
            $date = static fn(string $k): ?string => self::date($get($k), $dayFirst);
            $line = $i + 1;
            $name = mb_substr((string) preg_replace('/\s+/u', ' ', $get('name')), 0, 100);
            $phone = normalize_phone(self::plainNumber($get('phone')));
            if (mb_strlen($name) < 2 || !$phone) {
                $problems[] = ['line' => $line, 'name' => $name ?: '—', 'why' => mb_strlen($name) < 2 ? 'No name' : ($get('phone') === '' ? 'No mobile number' : 'Mobile number “' . mb_substr($get('phone'), 0, 20) . '” isn’t valid')];
                continue;
            }
            $key = self::key($name, $phone);
            if (isset($known[$key])) {
                $duplicates++;
                continue;
            }
            $known[$key] = true;

            $plan = self::matchPlan($get('plan'), $plans);
            $start = $date('start');
            $joined = $date('joined');
            $expires = $date('expires');
            if (!$expires && $plan && ($start || $joined)) {
                $expires = plan_end_date($start ?: $joined, (int) $plan['duration_value'], $plan['duration_unit']);
            }
            $note = null;
            if (!$expires && $get('expires') !== '') {
                $note = 'Expiry “' . mb_substr($get('expires'), 0, 20) . '” not understood: added without a plan';
            } elseif (!$expires && (float) preg_replace('/[^\d.]/', '', $get('dues')) > 0) {
                $note = 'No expiry date, so their dues are not added';
            } elseif (isset($owner[$phone])) { // a family can share a phone; the same person written differently should not come in twice
                $note = 'Same number as ' . $owner[$phone] . '. Fine for family; if it is the same person, take this row out';
            }
            $owner[$phone] ??= $name;
            $start = $start ?: ($joined && $expires && $joined <= $expires && !$plan ? $joined : null);
            if ($expires && (!$start || $start > $expires)) {
                $start = $plan && $plan['duration_unit'] === 'month'
                    ? (new \DateTimeImmutable($expires))->modify('+1 day')->modify('-' . (int) $plan['duration_value'] . ' months')->format('Y-m-d')
                    : add_days($expires, $plan ? -((int) $plan['duration_value'] - 1) : -29);
            }
            $email = strtolower($get('email'));
            $dob = $date('dob');
            $gender = mb_strtolower(mb_substr($get('gender'), 0, 1));
            $dues = round(max(0, (float) preg_replace('/[^\d.]/', '', $get('dues'))), 2);
            $ready[] = [
                'name'    => $name,
                'phone'   => $phone,
                'email'   => filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_substr($email, 0, 160) : null,
                'gender'  => ['m' => 'male', 'f' => 'female', 'o' => 'other'][$gender] ?? null,
                'dob'     => $dob && $dob <= today() ? $dob : null,
                'address' => mb_substr($get('address'), 0, 255) ?: null,
                'joined'  => min(today(), $joined ?: ($start ?: today())),
                'start'   => $expires ? $start : null,
                'expires' => $expires,
                'plan_id' => $plan ? (int) $plan['id'] : null,
                'plan'    => $plan['name'] ?? (mb_substr($get('plan'), 0, 80) ?: null),
                'dues'    => $expires && $dues < 1000000 ? $dues : 0.0,
                'note'    => $note,
            ];
        }
        $columns = [];
        foreach ($map as $k => $c) {
            $columns[$k] = $headings[$c] ?? 'Column ' . ($c + 1);
        }
        return ['ready' => $ready, 'problems' => $problems, 'duplicates' => $duplicates, 'columns' => $columns];
    }

    /** Save the rows from plan(). All or nothing. Returns how many members were added. */
    public static function save(array $ready): int
    {
        return DB::transaction(static function () use ($ready) {
            $g = Tenant::id();
            foreach ($ready as $r) {
                $id = Member::create([
                    'member_code' => Counter::memberCode($g),
                    'name' => $r['name'], 'phone' => $r['phone'], 'email' => $r['email'], 'gender' => $r['gender'],
                    'dob' => $r['dob'], 'address' => $r['address'], 'joined_on' => $r['joined'],
                    'source' => 'import', 'created_by' => Auth::id(), 'created_at' => now(),
                ]);
                if ($r['expires']) {
                    // The plan they already have. Only money still owed is a bill: what they paid before isn't counted as today's collection.
                    Membership::create([
                        'member_id' => $id, 'plan_id' => $r['plan_id'], 'plan_name' => $r['plan'] ?: 'Current plan',
                        'start_date' => $r['start'], 'end_date' => $r['expires'],
                        'price' => $r['dues'], 'admission_fee' => 0, 'discount' => 0, 'total_amount' => $r['dues'], 'amount_paid' => 0,
                        'notes' => 'Imported', 'created_by' => Auth::id(), 'created_at' => now(),
                    ]);
                    Billing::sync($id);
                }
            }
            audit('members.imported', null, null, ['count' => count($ready)]);
            return count($ready);
        });
    }

    // ───────────── Understanding the list ─────────────

    private static function key(string $name, string $phone): string
    {
        return $phone . '|' . preg_replace('/[^\p{L}]+/u', '', mb_strtolower($name));
    }

    /** @return array{0:array<string,int>,1:array<int,string>,2:int} field => column, headings, first data row */
    private static function findColumns(array $rows): array
    {
        foreach (array_slice($rows, 0, 10) as $r => $row) { // a title may come before the headings
            $map = [];
            foreach ($row as $c => $cell) {
                $h = (string) preg_replace('/[^\p{L}\p{M}]+/u', '', mb_strtolower((string) $cell));
                foreach (self::COLUMNS as $field => $names) {
                    if ($h !== '' && !isset($map[$field]) && in_array($h, $names, true)) {
                        $map[$field] = $c;
                        break;
                    }
                }
            }
            if (isset($map['phone'], $map['name'])) {
                return [$map, array_map('strval', $row), $r + 1];
            }
        }
        // No headings: the column full of mobile numbers is the phone, the first wordy one the name, a date the expiry
        $sample = array_slice($rows, 0, 30);
        $score = static function (callable $is) use ($sample): array {
            $hits = [];
            foreach ($sample as $row) {
                foreach ($row as $c => $cell) {
                    $hits[$c] = ($hits[$c] ?? 0) + ($is(trim((string) $cell)) ? 1 : 0);
                }
            }
            return array_keys(array_filter($hits, static fn($n) => $n > 0 && $n >= count($sample) * .6));
        };
        $map = [];
        $phones = $score(static fn($v) => normalize_phone(self::plainNumber($v)) !== null);
        $names = $score(static fn($v) => preg_match('/^\p{L}[\p{L}\p{M} .\'-]+$/u', $v) === 1);
        $dates = $score(static fn($v) => self::date($v, true) !== null);
        if ($phones) {
            $map['phone'] = $phones[0];
        }
        if ($names) {
            $map['name'] = $names[0];
            if (isset($names[1])) {
                $map['plan'] = $names[1];
            }
        }
        if ($dates) {
            $map['expires'] = end($dates);
        }
        return [$map, [], 0];
    }

    /** 12/05/2026 is 12 May in India, unless the list itself shows months first. */
    private static function dayFirst(array $rows, array $map): bool
    {
        $monthFirst = false;
        foreach (['expires', 'start', 'joined', 'dob'] as $k) {
            foreach (isset($map[$k]) ? $rows : [] as $row) {
                if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-]\d{2,4}$/', trim((string) ($row[$map[$k]] ?? '')), $m)) {
                    if ((int) $m[1] > 12) {
                        return true;
                    }
                    $monthFirst = $monthFirst || (int) $m[2] > 12;
                }
            }
        }
        return !$monthFirst;
    }

    private static function date(string $v, bool $dayFirst): ?string
    {
        $v = trim((string) preg_replace('/\s+\d{1,2}:\d{2}.*$/', '', $v)); // drop a time
        if ($v === '') {
            return null;
        }
        $y = $m = $d = 0;
        if (preg_match('/^(\d{4})[\/.-](\d{1,2})[\/.-](\d{1,2})$/', $v, $x)) {
            [, $y, $m, $d] = array_map('intval', $x);
        } elseif (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4}|\d{2})$/', $v, $x)) {
            [$d, $m, $y] = $dayFirst ? [(int) $x[1], (int) $x[2], (int) $x[3]] : [(int) $x[2], (int) $x[1], (int) $x[3]];
        } elseif (preg_match('/^\d{5}(\.\d+)?$/', $v) && $v > 10000 && $v < 73000) { // how Excel stores dates
            return (new \DateTimeImmutable('1899-12-30'))->modify('+' . (int) $v . ' days')->format('Y-m-d');
        } elseif (preg_match('/^(\d{1,2})(?:st|nd|rd|th)?[\s.-]*([a-z]{3,9})[\s.,-]*(\d{4}|\d{2})$/i', $v, $x) && ($ts = strtotime("1 {$x[2]} 2000"))) {
            [$d, $m, $y] = [(int) $x[1], (int) date('n', $ts), (int) $x[3]];
        } else {
            return null;
        }
        if ($y < 100) {
            $y += $y > 50 ? 1900 : 2000;
        }
        return checkdate($m, $d, $y) && $y >= 1900 && $y <= 2100 ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
    }

    /** Excel likes to turn 9876543210 into 9876543210.0 or 9.87654321E9 */
    private static function plainNumber(string $v): string
    {
        $v = trim($v);
        if (preg_match('/^\d+(\.\d+)?E\+?\d+$/i', $v)) {
            return number_format((float) $v, 0, '', '');
        }
        $v = (string) preg_replace('/\.0+$/', '', $v);
        return trim(explode('/', str_replace([',', ';'], '/', $v))[0]); // "98…/99…": use the first
    }

    private static function matchPlan(string $text, array $plans): ?array
    {
        $norm = static fn(string $s) => (string) preg_replace('/[^a-z0-9]+/', '', strtolower($s));
        $t = $norm($text);
        if ($t === '') {
            return null;
        }
        foreach ($plans as $p) {
            if ($norm($p['name']) === $t) {
                return $p;
            }
        }
        // "3 months", "quarterly", "1 yr": same length, plain plan
        $months = match (true) {
            (bool) preg_match('/^(\d{1,2})(m|mo|mon|month|months|mth|mths|mahina|mahine)$/', $t, $m) => (int) $m[1],
            (bool) preg_match('/^(\d)(y|yr|yrs|year|years|saal)$/', $t, $m) => (int) $m[1] * 12,
            in_array($t, ['monthly', 'month', 'onemonth'], true) => 1,
            in_array($t, ['quarterly', 'quarter', 'threemonths'], true) => 3,
            in_array($t, ['halfyearly', 'halfyear', 'sixmonths'], true) => 6,
            in_array($t, ['yearly', 'annual', 'annually', 'year', 'oneyear'], true) => 12,
            default => 0,
        };
        foreach ($months ? $plans : [] as $p) {
            if ($p['duration_unit'] === 'month' && (int) $p['duration_value'] === $months) {
                return $p;
            }
        }
        return null;
    }

    // ───────────── Reading files ─────────────

    private static function text(string $raw): array
    {
        if (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16');
        }
        $raw = (string) preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        $line = strtok($raw, "\n") ?: '';
        $sep = ',';
        foreach (["\t", ';', ','] as $try) { // rows copied from Excel use tabs
            if (substr_count($line, $try) > 0) {
                $sep = $try;
                break;
            }
        }
        $h = fopen('php://temp', 'r+');
        fwrite($h, $raw);
        rewind($h);
        $rows = [];
        while (($r = fgetcsv($h, 0, $sep, '"', '')) !== false) {
            $rows[] = array_map(static fn($v) => trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $v)), $r);
        }
        fclose($h);
        return $rows;
    }

    /** First sheet of an .xlsx file (a zip of XML). Reads it directly, so PHP's zip extension isn't needed. */
    private static function xlsx(string $zip): array
    {
        $bad = new \RuntimeException('This Excel file can’t be read. Save it as CSV and try again, or copy the rows and paste them.');
        $files = self::unzip($zip);
        $load = static function (string $xml) use ($bad): \SimpleXMLElement {
            if (stripos($xml, '<!DOCTYPE') !== false) {
                throw $bad; // real Excel files never have one
            }
            $x = @simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
            return $x ?: throw $bad;
        };
        $strings = [];
        if (isset($files['xl/sharedStrings.xml'])) {
            foreach ($load($files['xl/sharedStrings.xml'])->si as $si) {
                $t = (string) $si->t;
                foreach ($si->r as $run) {
                    $t .= (string) $run->t;
                }
                $strings[] = $t;
            }
        }
        $sheets = array_values(array_filter(array_keys($files), static fn($f) => preg_match('#^xl/worksheets/sheet\d+\.xml$#', $f) === 1));
        natsort($sheets);
        $sheet = reset($sheets) ?: throw $bad;
        $rows = [];
        foreach ($load($files[$sheet])->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $col = 0;
                foreach (str_split((string) preg_replace('/\d+/', '', (string) $c['r'])) as $ch) {
                    $col = $col * 26 + ord($ch) - 64;
                }
                if ($col < 1 || $col > 60) {
                    continue;
                }
                $type = (string) $c['t'];
                $cells[$col - 1] = trim($type === 's' ? ($strings[(int) $c->v] ?? '') : ($type === 'inlineStr' ? (string) $c->is->t : (string) $c->v));
            }
            $line = [];
            for ($i = 0, $n = $cells ? max(array_keys($cells)) : -1; $i <= $n; $i++) {
                $line[] = $cells[$i] ?? '';
            }
            $rows[] = $line;
            if (count($rows) > self::MAX_ROWS + 50) {
                break;
            }
        }
        return $rows;
    }

    /** @return array<string,string> the XML files we need */
    private static function unzip(string $zip): array
    {
        $out = [];
        $end = strrpos($zip, "PK\x05\x06");
        if ($end === false) {
            return [];
        }
        $dir = unpack('vcount/Vsize/Voffset', substr($zip, $end + 10, 10));
        $p = $dir['offset'];
        for ($i = 0; $i < min($dir['count'], 500) && substr($zip, $p, 4) === "PK\x01\x02"; $i++) {
            $h = unpack('vmethod/vtime/vdate/Vcrc/Vpacked/Vsize/vname/vextra/vcomment/vdisk/vattr/Vext/Voffset', substr($zip, $p + 10, 36));
            $name = substr($zip, $p + 46, $h['name']);
            $p += 46 + $h['name'] + $h['extra'] + $h['comment'];
            if (!preg_match('#^xl/(sharedStrings|worksheets/sheet\d+)\.xml$#', $name) || $h['size'] > 60 * 1024 * 1024) {
                continue;
            }
            $local = unpack('vname/vextra', substr($zip, $h['offset'] + 26, 4));
            $data = substr($zip, $h['offset'] + 30 + $local['name'] + $local['extra'], $h['packed']);
            $out[$name] = $h['method'] === 8 ? (string) @gzinflate($data, 60 * 1024 * 1024) : $data;
        }
        return $out;
    }
}
