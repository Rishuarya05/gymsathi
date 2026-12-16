<?php
/**
 * Database health check and stress test.
 *
 *   php database/check.php              check the live database (read-only, safe on a live site)
 *   php database/check.php --selftest   build a throwaway copy, attack it with bad data, cross-gym
 *                                       tricks, double taps, races and break-in attempts, then delete it
 *   php database/check.php --selftest --keep    keep the throwaway copy for inspection
 *
 * Exit code 0 = all good, 1 = something needs attention.
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';

use App\Core\Auth;
use App\Core\DB;
use App\Services\Billing;
use App\Services\Counter;

$opts = getopt('', ['selftest', 'keep', 'quick', 'worker:', 'db:', 'gym:', 'member:', 'a:', 'b:', 'n:']);

if (isset($opts['worker'])) {
    worker($opts);
    exit(0);
}
if (isset($opts['quick'])) {
    exit(quick_check());
}
exit(isset($opts['selftest']) ? selftest(isset($opts['keep'])) : live_check());

/**
 * One-second check used by start.bat: can the website use its database right now?
 * Exit 0 = ready, 1 = works but needs attention, 2 = the website won't work.
 */
function quick_check(): int
{
    $cfg = (array) config('db');
    try {
        $pdo = DB::connect($cfg);
    } catch (PDOException $e) {
        out('  ✗ ' . (DB::setupHint($e) ?? $e->getMessage()));
        return 2;
    }
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_diff(schema_tables(), $tables);
    if ($missing && in_array('gyms', $tables, true) && in_array('schema_migrations', $tables, true)
        && array_diff_key(migration_files(), applied_migrations($pdo))) {
        // An update of the code brought new tables: add them, never reinstall (that would delete the gyms)
        out('  ! A database update is waiting. Run: C:\xampp\php\php.exe database\migrate.php   (your data is kept)');
        return 1;
    }
    if ($missing) {
        out($tables
            ? "  ✗ `{$cfg['name']}` is missing " . count($missing) . ' tables (made by hand?). If it holds no real data, set it up again with: '
              . 'C:\xampp\php\php.exe database\install.php --admin-email=you@example.com --admin-pass=ChooseAPassword --demo --fresh'
            : "  ✗ `{$cfg['name']}` is empty. Set it up once with: "
              . 'C:\xampp\php\php.exe database\install.php --admin-email=you@example.com --admin-pass=ChooseAPassword --demo');
        return 2;
    }
    $pending = array_diff_key(migration_files(), applied_migrations($pdo));
    if ($pending) {
        out('  ! ' . count($pending) . ' database update(s) waiting. Run: C:\xampp\php\php.exe database\migrate.php');
        return 1;
    }
    out("  ✓ Database `{$cfg['name']}` is ready");
    return 0;
}

// ════════════════════════════════════════════════════════════════════════════
//  Small report helper
// ════════════════════════════════════════════════════════════════════════════

final class Report
{
    public static int $pass = 0;
    public static int $warn = 0;
    public static array $failed = [];

    public static function section(string $title): void
    {
        out();
        out($title);
    }

    public static function check(string $name, bool $ok, string $why = ''): bool
    {
        if ($ok) {
            self::$pass++;
            ok($name);
        } else {
            self::$failed[] = $name;
            out("  ✗ {$name}" . ($why !== '' ? "\n      " . str_replace("\n", "\n      ", $why) : ''));
        }
        return $ok;
    }

    public static function note(string $m): void
    {
        self::$warn++;
        warn($m);
    }

    /** Run $fn in a transaction that is always rolled back; the database must refuse it for the expected reason. */
    public static function refuses(string $name, callable $fn, string $because): void
    {
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $fn();
            self::check($name, false, 'The database ACCEPTED this.');
        } catch (PDOException $e) {
            self::check($name, str_contains($e->getMessage(), $because), "Refused, but for another reason: {$e->getMessage()}");
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    /** Same, but the database must accept it (proves the refusals aren't false alarms). */
    public static function accepts(string $name, callable $fn): void
    {
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $fn();
            self::check($name, true);
        } catch (Throwable $e) {
            self::check($name, false, 'Refused: ' . $e->getMessage());
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    public static function summary(): int
    {
        out();
        $failed = count(self::$failed);
        out(str_repeat('─', 60));
        out(sprintf('%d passed, %d failed, %d warnings', self::$pass, $failed, self::$warn));
        foreach (self::$failed as $f) {
            out("  ✗ {$f}");
        }
        return $failed ? 1 : 0;
    }
}

// ════════════════════════════════════════════════════════════════════════════
//  Live check (read-only)
// ════════════════════════════════════════════════════════════════════════════

function live_check(): int
{
    out('Database health check — read-only, nothing is changed');

    Report::section('PHP');
    $problems = php_requirements();
    Report::check('PHP ' . PHP_VERSION . ' with ' . implode(', ', GS_PHP_EXTENSIONS), !$problems, implode("\n", $problems));

    Report::section('Connection');
    // First exactly as the website connects...
    $cfg = (array) config('db');
    try {
        $site = DB::connect($cfg);
    } catch (PDOException $e) {
        Report::check("The website can connect to `{$cfg['name']}` as {$cfg['user']}", false, $e->getMessage());
        return Report::summary();
    }
    DB::use($site);
    $info = db_server_info($site);
    Report::check("The website connects to {$info['label']} as " . $site->query('SELECT CURRENT_USER()')->fetchColumn(), true);
    Report::check('Server enforces CHECK rules', $info['checks'], 'Upgrade to MySQL 8.0.16+ or MariaDB 10.4+.');
    session_settings_checks($site);

    // ...then, if set up, as the admin account the tools use: it can see everything
    $pdo = $site;
    $admin = db_admin_config();
    if ($admin['user'] !== $cfg['user']) {
        try {
            $pdo = DB::connect($admin);
            Report::check("Install/migrate/check connect as {$admin['user']} ('db_admin')", true);
        } catch (PDOException $e) {
            Report::note("Could not connect with 'db_admin' ({$e->getMessage()}). Checking as the website user instead, which can't see everything.");
        }
    }

    Report::section('Structure');
    structure_checks($pdo, $info);

    Report::section('Data consistency');
    $issues = consistency_problems($pdo);
    Report::check('Bills, payments, dues, expiry dates and running numbers all agree', !$issues, implode("\n", $issues));
    housekeeping_notes($pdo);

    Report::section('Security');
    security_checks($site);

    return Report::summary();
}

function session_settings_checks(PDO $pdo): void
{
    $s = $pdo->query('SELECT @@SESSION.sql_mode m, @@SESSION.time_zone tz, @@collation_connection c, NOW() now_db')->fetch();
    $modes = explode(',', (string) $s['m']);
    $need = ['STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES', 'NO_ZERO_DATE', 'NO_ZERO_IN_DATE', 'ERROR_FOR_DIVISION_BY_ZERO', 'ONLY_FULL_GROUP_BY'];
    $missing = array_diff($need, $modes);
    Report::check('Strict mode: bad or too-long data is refused, never silently cut', !$missing, 'Missing: ' . implode(', ', $missing));
    Report::check("Time zone {$s['tz']} matches PHP (" . date('P') . ')', $s['tz'] === date('P'));
    $drift = abs(strtotime((string) $s['now_db']) - time());
    Report::check('Database clock agrees with the web server' . ($drift > 0 ? " (off by {$drift}s)" : ''), $drift <= 120,
        'Dates like "paid today" would be wrong. Fix the server clock.');
    Report::check("Text stored as {$s['c']} (Hindi and emoji safe)", $s['c'] === DB::COLLATION);
}

function structure_checks(PDO $pdo, array $info): void
{
    $tables = [];
    foreach ($pdo->query("SELECT TABLE_NAME n, ENGINE e, TABLE_COLLATION c FROM information_schema.TABLES
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'") as $r) {
        $tables[$r['n']] = $r;
    }
    $expected = schema_tables();
    $missing = array_diff($expected, array_keys($tables));
    Report::check(count($expected) . ' tables present', !$missing, 'Missing: ' . implode(', ', $missing));
    $notInno = array_keys(array_filter($tables, static fn($t) => strcasecmp((string) $t['e'], 'InnoDB') !== 0));
    Report::check('All tables use InnoDB (transactions, foreign keys, crash-safe)', !$notInno, implode(', ', $notInno));
    $badColl = array_keys(array_filter($tables, static fn($t) => $t['c'] !== DB::COLLATION));
    Report::check('All tables use ' . DB::COLLATION, !$badColl, implode(', ', $badColl));

    $schema = (string) file_get_contents(__DIR__ . '/schema.sql');
    preg_match_all('/CONSTRAINT\s+(chk_\w+)/', $schema, $chk);
    preg_match_all('/CONSTRAINT\s+(fk_\w+)/', $schema, $fk);
    $have = [];
    foreach ($pdo->query("SELECT CONSTRAINT_NAME n, CONSTRAINT_TYPE t FROM information_schema.TABLE_CONSTRAINTS
                           WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_TYPE IN ('CHECK', 'FOREIGN KEY')") as $r) {
        $have[$r['n']] = true;
    }
    $noFk = array_diff($fk[1], array_keys($have));
    Report::check(count($fk[1]) . ' links between tables (foreign keys)', !$noFk, 'Missing: ' . implode(', ', $noFk));
    if ($info['checks']) {
        $noChk = array_diff($chk[1], array_keys($have));
        Report::check(count($chk[1]) . ' value rules (CHECK constraints)', !$noChk, 'Missing: ' . implode(', ', $noChk));
    }

    // Prove the guards work by making one fire on a scratch row, then undo it all. This
    // also catches a guard whose creator account is gone (e.g. a backup restored on a
    // new server): such a guard blocks every write to its table.
    $fireProblem = null;
    $pdo->beginTransaction();
    try {
        $pdo->exec("INSERT INTO activity_log (action, created_at) VALUES ('health.check', NOW())");
        $pdo->exec('UPDATE activity_log SET action = action WHERE id = LAST_INSERT_ID()');
        $fireProblem = 'Editing the activity log was allowed.' . "\nRun: php database/migrate.php";
    } catch (PDOException $e) {
        $fireProblem = match (DB::code($e)) {
            1644    => null,
            1449    => "Their creator account is gone (restored backup?).\nRun: php database/migrate.php",
            default => $e->getMessage(),
        };
    } finally {
        $pdo->rollBack();
    }

    $triggers = $pdo->query('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
    $noTrg = array_diff(trigger_names(), $triggers);
    if (!$triggers && $fireProblem === null) {
        // MySQL hides triggers from accounts without the TRIGGER right, but they demonstrably work
        Report::check(count(trigger_names()) . ' tamper guards (triggers): working; this account may not list them', true);
    } else {
        Report::check(count(trigger_names()) . ' tamper guards (triggers)', !$noTrg,
            'Missing: ' . implode(', ', $noTrg) . "\nRun: php database/migrate.php");
    }
    Report::check('Tamper guards fire', $fireProblem === null, (string) $fireProblem);

    // The probe above tries one guard; this covers all of them, when the account may read the user list
    try {
        $orphans = $pdo->query(
            "SELECT t.TRIGGER_NAME FROM information_schema.TRIGGERS t
              WHERE t.TRIGGER_SCHEMA = DATABASE()
                AND NOT EXISTS (SELECT 1 FROM mysql.user u
                                 WHERE CONVERT(CONCAT(u.User, '@', u.Host) USING utf8mb4) COLLATE utf8mb4_bin
                                     = CONVERT(t.DEFINER USING utf8mb4) COLLATE utf8mb4_bin)"
        )->fetchAll(PDO::FETCH_COLUMN);
        if ($triggers) {
            Report::check('Every tamper guard’s creator account still exists', !$orphans,
                'Orphaned: ' . implode(', ', $orphans) . "\nWrites to their tables will fail. Run: php database/migrate.php");
        }
    } catch (PDOException) {
        // this account can't read mysql.user: the probe above is the best we can do
    }

    if (isset($tables['schema_migrations'])) {
        $applied = applied_migrations($pdo);
        $files = migration_files();
        $pending = array_keys(array_diff_key($files, $applied));
        Report::check('Database is up to date with the code', !$pending, 'Waiting: ' . implode(', ', $pending) . "\nRun: php database/migrate.php");
        foreach ($applied as $v => $row) {
            if (isset($files[$v]) && hash('sha256', (string) file_get_contents($files[$v])) !== $row['checksum']) {
                Report::note("Migration {$v} was edited after it ran. Add a new migration instead.");
            }
        }
    }
}

/** @return string[] human-readable problems; empty when everything adds up */
function consistency_problems(PDO $pdo): array
{
    $problems = [];
    $q = static function (string $label, string $sql) use ($pdo, &$problems): void {
        $rows = $pdo->query($sql . ' LIMIT 5')->fetchAll();
        foreach ($rows as $r) {
            $problems[] = $label . ': ' . json_encode($r);
        }
    };
    $q('Bill paid amount ≠ its payments', "
        SELECT ms.gym_id, ms.id bill, ms.amount_paid, COALESCE(SUM(CASE WHEN p.status = 'completed' THEN a.amount END), 0) from_payments
          FROM memberships ms
          LEFT JOIN payment_allocations a ON a.gym_id = ms.gym_id AND a.membership_id = ms.id
          LEFT JOIN payments p ON p.gym_id = a.gym_id AND p.id = a.payment_id
         GROUP BY ms.gym_id, ms.id, ms.amount_paid
        HAVING ms.amount_paid <> from_payments");
    $q('Payment ≠ the bills it paid', "
        SELECT p.gym_id, p.id payment, p.amount, COALESCE(SUM(a.amount), 0) allocated
          FROM payments p LEFT JOIN payment_allocations a ON a.gym_id = p.gym_id AND a.payment_id = p.id
         WHERE p.status = 'completed'
         GROUP BY p.gym_id, p.id, p.amount
        HAVING p.amount <> allocated");
    $q('Member dues/expiry out of date', "
        SELECT m.gym_id, m.id member_id, m.due_amount, x.due, m.expires_on, x.last_day
          FROM members m
          LEFT JOIN (SELECT gym_id, member_id, SUM(total_amount - amount_paid) due, MAX(valid_till) last_day
                       FROM memberships WHERE status = 'active' GROUP BY gym_id, member_id) x
                 ON x.gym_id = m.gym_id AND x.member_id = m.id
         WHERE m.due_amount <> COALESCE(x.due, 0) OR NOT (m.expires_on <=> x.last_day)");
    $q('Receipt counter behind the receipts', "
        SELECT p.gym_id, MAX(p.receipt_no) highest, c.value counter
          FROM payments p LEFT JOIN gym_counters c ON c.gym_id = p.gym_id AND c.name = 'receipt'
         GROUP BY p.gym_id, c.value
        HAVING c.value IS NULL OR c.value < highest");
    $q('Member-code counter behind the members', "
        SELECT m.gym_id, MAX(CAST(SUBSTRING(m.member_code, 3) AS UNSIGNED)) highest, c.value counter
          FROM members m LEFT JOIN gym_counters c ON c.gym_id = m.gym_id AND c.name = 'member'
         WHERE m.member_code LIKE 'M-%'
         GROUP BY m.gym_id, c.value
        HAVING c.value IS NULL OR c.value < highest");
    return $problems;
}

function housekeeping_notes(PDO $pdo): void
{
    $old = (int) $pdo->query("SELECT COUNT(*) FROM payment_claims WHERE status = 'pending' AND created_at < NOW() - INTERVAL 3 DAY")->fetchColumn();
    if ($old) {
        Report::note("{$old} “I’ve paid” " . ($old === 1 ? 'claim has' : 'claims have') . ' waited over 3 days for staff to confirm.');
    }
    $attempts = (int) $pdo->query('SELECT COUNT(*) FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 2 DAY')->fetchColumn();
    if ($attempts > 1000) {
        Report::note("{$attempts} old login attempts are kept. Is the reminder job (cron/run.php) running? It clears them.");
    }
}

function security_checks(PDO $pdo): void
{
    $who = (string) $pdo->query('SELECT CURRENT_USER()')->fetchColumn();
    $grants = implode("\n", $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN));
    $risky = [];
    foreach (['ALL PRIVILEGES' => 'all privileges', 'GRANT OPTION' => 'can give rights to others', 'SUPER' => 'SUPER',
              ' FILE' => 'can read/write server files', 'DROP' => 'can drop tables', 'CREATE USER' => 'can create users'] as $needle => $label) {
        if (stripos($grants, $needle) !== false) {
            $risky[] = $label;
        }
    }
    if ($risky) {
        Report::note("The website connects as {$who}, which " . implode(', ', array_unique($risky)) . '. '
            . 'Fine on your own computer; on the live server give the website a limited user: php database/migrate.php --app-user=gymsathi_app (see README).');
    } else {
        Report::check("The website’s database user ({$who}) has only the rights it needs", true);
    }
    if (config('debug') && str_starts_with((string) config('app_url'), 'https://')) {
        Report::note("'debug' is on for a live site: visitors would see error details. Set 'debug' => false.");
    }
    foreach (['sessions', 'uploads', 'logs'] as $dir) {
        Report::check("storage/{$dir} is writable", is_writable(STORAGE_PATH . '/' . $dir));
    }
}

// ════════════════════════════════════════════════════════════════════════════
//  Self-test: a throwaway database, attacked from every side
// ════════════════════════════════════════════════════════════════════════════

final class Fx
{
    public static int $gymA, $gymB, $ownerA, $ownerB, $planA, $planB, $memberA, $memberA2, $memberB, $billA, $billB, $payA, $payB, $jrA;
    private static int $phone = 0;

    public static function phone(): string
    {
        return (string) (9100000000 + ++self::$phone);
    }

    /** A valid row for $table, with $over replacing some values. */
    public static function row(string $table, array $over = []): array
    {
        $now = now();
        $base = match ($table) {
            'gyms' => ['name' => 'Test Gym', 'slug' => 'test-gym-' . bin2hex(random_bytes(3)), 'join_code' => strtoupper(bin2hex(random_bytes(3))),
                       'owner_name' => 'Owner', 'phone' => self::phone(), 'trial_ends_at' => add_days(today(), 14), 'settings' => '{}'],
            'users' => ['gym_id' => self::$gymA, 'name' => 'Staff', 'phone' => self::phone(), 'role' => 'receptionist',
                        'password_hash' => password_hash('secret123', PASSWORD_DEFAULT)],
            'membership_plans' => ['gym_id' => self::$gymA, 'name' => 'Monthly', 'duration_value' => 1, 'duration_unit' => 'month', 'price' => 800, 'admission_fee' => 500],
            'members' => ['gym_id' => self::$gymA, 'member_code' => 'T-' . bin2hex(random_bytes(4)), 'name' => 'Rahul Kumar',
                          'phone' => self::phone(), 'joined_on' => today()],
            'memberships' => ['gym_id' => self::$gymA, 'member_id' => self::$memberA, 'plan_id' => self::$planA, 'plan_name' => 'Monthly',
                              'start_date' => today(), 'end_date' => add_days(today(), 30), 'price' => 800, 'admission_fee' => 500,
                              'discount' => 100, 'total_amount' => 1200, 'amount_paid' => 0],
            'payments' => ['gym_id' => self::$gymA, 'member_id' => self::$memberA, 'receipt_no' => random_int(100000, 999999), 'amount' => 500,
                           'method' => 'cash', 'paid_at' => $now, 'received_by' => self::$ownerA],
            'payment_allocations' => ['gym_id' => self::$gymA, 'payment_id' => self::$payA, 'membership_id' => self::$billA, 'amount' => 1],
            'attendance' => ['gym_id' => self::$gymA, 'member_id' => self::$memberA, 'checked_in_at' => $now],
            'join_requests' => ['gym_id' => self::$gymA, 'name' => 'Aditi', 'phone' => self::phone(), 'consent_at' => $now, 'created_at' => $now],
            'reminders' => ['gym_id' => self::$gymA, 'member_id' => self::$memberA, 'kind' => 'renew_soon', 'ref' => 'r' . random_int(1, 999999999),
                            'due_on' => today(), 'created_at' => $now],
            'payment_claims' => ['gym_id' => self::$gymA, 'member_id' => self::$memberA, 'kind' => 'renew', 'plan_id' => self::$planA,
                                 'amount' => 800, 'created_at' => $now],
            'push_subscriptions' => (static function () use ($now) {
                $ep = 'https://fcm.googleapis.com/fcm/send/' . bin2hex(random_bytes(8));
                return ['gym_id' => self::$gymA, 'owner' => 'm:' . self::$memberA, 'member_id' => self::$memberA, 'endpoint' => $ep,
                        'endpoint_hash' => hash('sha256', $ep), 'p256dh' => str_repeat('B', 87), 'auth' => str_repeat('a', 22), 'created_at' => $now];
            })(),
            'subscription_payments' => ['gym_id' => self::$gymA, 'amount' => 999, 'months' => 1, 'period_start' => today(), 'period_end' => add_days(today(), 30)],
            'activity_log' => ['gym_id' => self::$gymA, 'action' => 'test.done', 'created_at' => $now],
            default => throw new LogicException("No test row for {$table}"),
        };
        return array_merge($base, $over);
    }

    public static function add(string $table, array $over = []): int
    {
        return DB::insert($table, self::row($table, $over));
    }

    /** Two gyms with a member, plan, bill and payment each. */
    public static function build(): void
    {
        self::$gymA = self::add('gyms', ['name' => 'Gym A']);
        self::$gymB = self::add('gyms', ['name' => 'Gym B']);
        self::$ownerA = self::add('users', ['gym_id' => self::$gymA, 'role' => 'owner']);
        self::$ownerB = self::add('users', ['gym_id' => self::$gymB, 'role' => 'owner']);
        self::$planA = self::add('membership_plans', ['gym_id' => self::$gymA]);
        self::$planB = self::add('membership_plans', ['gym_id' => self::$gymB]);
        self::$memberA = self::add('members', ['gym_id' => self::$gymA]);
        self::$memberA2 = self::add('members', ['gym_id' => self::$gymA, 'name' => 'Priya Kumari']);
        self::$memberB = self::add('members', ['gym_id' => self::$gymB]);
        self::$billA = self::add('memberships');
        self::$billB = self::add('memberships', ['gym_id' => self::$gymB, 'member_id' => self::$memberB, 'plan_id' => self::$planB]);
        self::$payA = self::add('payments', ['receipt_no' => 1]);
        self::$payB = self::add('payments', ['gym_id' => self::$gymB, 'member_id' => self::$memberB, 'receipt_no' => 1, 'received_by' => self::$ownerB]);
        DB::insert('payment_allocations', ['gym_id' => self::$gymA, 'payment_id' => self::$payA, 'membership_id' => self::$billA, 'amount' => 500]);
        DB::insert('payment_allocations', ['gym_id' => self::$gymB, 'payment_id' => self::$payB, 'membership_id' => self::$billB, 'amount' => 500]);
        DB::query('UPDATE memberships SET amount_paid = 500 WHERE id IN (?, ?)', [self::$billA, self::$billB]);
        self::$jrA = self::add('join_requests');
        DB::insert('gym_counters', ['gym_id' => self::$gymA, 'name' => 'receipt', 'value' => 1]);
        DB::insert('gym_counters', ['gym_id' => self::$gymB, 'name' => 'receipt', 'value' => 1]);
        DB::insert('activity_log', self::row('activity_log'));
        // members' dues and expiry follow their bills, as Billing::sync keeps them
        DB::query("UPDATE members m SET
            due_amount = (SELECT COALESCE(SUM(total_amount - amount_paid), 0) FROM memberships ms WHERE ms.gym_id = m.gym_id AND ms.member_id = m.id AND ms.status = 'active'),
            expires_on = (SELECT MAX(valid_till) FROM memberships ms WHERE ms.gym_id = m.gym_id AND ms.member_id = m.id AND ms.status = 'active')");
    }
}

function selftest(bool $keep): int
{
    out('Database self-test — builds a throwaway copy, attacks it, then deletes it');
    $cfg = db_admin_config();
    $testDb = substr($cfg['name'], 0, 50) . '_selftest';

    $server = db_admin_connect(false);
    $info = db_require_supported_server($server);
    out("  {$info['label']}, throwaway database `{$testDb}`");
    $server->exec("DROP DATABASE IF EXISTS `{$testDb}`");
    $server->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE " . DB::COLLATION);

    try {
        $pdo = db_admin_connect(true, $testDb);
        DB::use($pdo);
        run_statements($pdo, sql_statements((string) file_get_contents(__DIR__ . '/schema.sql')), 'schema.sql');
        run_migrations($pdo, static fn() => null);
        $trgProblem = apply_triggers($pdo);
        Report::section('Build');
        Report::check('Schema, migrations and ' . count(trigger_names()) . ' tamper guards install cleanly', $trgProblem === null, (string) $trgProblem);
        Fx::build();
        Report::check('Two test gyms with members, plans, bills and payments', true);

        attack_valid_rows();
        attack_money();
        attack_values();
        attack_tenants();
        attack_duplicates();
        if ($trgProblem === null) {
            attack_history();
        }
        attack_app_logic();
        attack_races($testDb);
        attack_security($server, $pdo, $cfg, $testDb);

        Report::section('Health check on the attacked copy');
        $issues = consistency_problems($pdo);
        Report::check('Everything still adds up after all of the above', !$issues, implode("\n", $issues));
    } catch (Throwable $e) {
        Report::check('Self-test ran to the end', false, $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine());
    } finally {
        DB::use(null);
        foreach (['localhost', '127.0.0.1'] as $h) {
            try {
                $server->exec("DROP USER IF EXISTS 'gs_selftest_app'@'{$h}'");
            } catch (PDOException) {
            }
        }
        if ($keep) {
            out("\n  Kept `{$testDb}` for inspection. Delete it with: DROP DATABASE `{$testDb}`;");
        } else {
            $server->exec("DROP DATABASE IF EXISTS `{$testDb}`");
        }
    }
    return Report::summary();
}

function attack_valid_rows(): void
{
    Report::section('Valid data is accepted (so the refusals below are real)');
    foreach (['users', 'membership_plans', 'members', 'memberships', 'payments', 'attendance', 'join_requests', 'reminders',
              'payment_claims', 'push_subscriptions', 'subscription_payments', 'activity_log'] as $t) {
        Report::accepts("a normal {$t} row", static fn() => Fx::add($t));
    }
    Report::accepts('Hindi and emoji in names: नमस्ते 💪', static fn() => Fx::add('members', ['name' => 'राहुल कुमार 💪']));
    Report::accepts('a gym with valid UPI, GSTIN, PIN code', static fn() => Fx::add('gyms', [
        'upi_id' => 'ironparadise@okaxis', 'gstin' => '10ABCDE1234F1Z5', 'gst_enabled' => 1, 'pincode' => '812001']));
}

function attack_money(): void
{
    Report::section('Money can’t be wrong');
    Report::refuses('negative payment', static fn() => Fx::add('payments', ['amount' => -500]), 'chk_pay_amount');
    Report::refuses('zero payment', static fn() => Fx::add('payments', ['amount' => 0]), 'chk_pay_amount');
    Report::refuses('payment of ₹10 crore (too big for the column)', static fn() => Fx::add('payments', ['amount' => 1000000000]), 'Out of range');
    Report::refuses('bill whose total doesn’t add up', static fn() => Fx::add('memberships', ['total_amount' => 900]), 'chk_ms_total');
    Report::refuses('discount bigger than the price', static fn() => Fx::add('memberships', ['discount' => 2000, 'total_amount' => -700]), 'chk_ms_');
    Report::refuses('bill paid more than its total', static fn() => Fx::add('memberships', ['amount_paid' => 1300]), 'chk_ms_paid');
    Report::refuses('bill ending before it starts', static fn() => Fx::add('memberships', ['end_date' => add_days(today(), -1)]), 'chk_ms_dates');
    Report::refuses('negative dues on a member', static fn() => DB::query('UPDATE members SET due_amount = -1 WHERE id = ?', [Fx::$memberA]), 'chk_members_due');
    Report::refuses('plan with negative price', static fn() => Fx::add('membership_plans', ['price' => -1]), 'chk_plans_money');
    Report::refuses('plan lasting 0 months', static fn() => Fx::add('membership_plans', ['duration_value' => 0]), 'chk_plans_duration');
    Report::refuses('“I’ve paid” claim of ₹0', static fn() => Fx::add('payment_claims', ['amount' => 0]), 'chk_claim_money');
    Report::refuses('claim with more old dues than its total', static fn() => Fx::add('payment_claims', ['dues_included' => 900]), 'chk_claim_money');
    Report::refuses('payment split of ₹0', static fn() => Fx::add('payment_allocations', ['amount' => 0]), 'chk_alloc_amount');
    Report::refuses('subscription for 0 months', static fn() => Fx::add('subscription_payments', ['months' => 0]), 'chk_subpay_months');
    Report::refuses('subscription period ending before it starts', static fn() => Fx::add('subscription_payments', ['period_end' => add_days(today(), -1)]), 'chk_subpay_period');
}

function attack_values(): void
{
    Report::section('Records stay valid');
    Report::refuses('phone with 5 digits', static fn() => Fx::add('members', ['phone' => '12345']), 'chk_members_phone');
    Report::refuses('phone starting with 5', static fn() => Fx::add('members', ['phone' => '5123456789']), 'chk_members_phone');
    Report::refuses('emergency phone with letters', static fn() => Fx::add('members', ['emergency_phone' => '98765abcde']), 'chk_members_ephone');
    Report::refuses('email without @', static fn() => Fx::add('members', ['email' => 'rahul.gmail.com']), 'chk_members_email');
    Report::refuses('blood group “Z+”', static fn() => Fx::add('members', ['blood_group' => 'Z+']), 'chk_members_blood');
    Report::refuses('born in 1850', static fn() => Fx::add('members', ['dob' => '1850-01-01']), 'chk_members_dates');
    Report::refuses('name made of spaces', static fn() => Fx::add('members', ['name' => '    ']), 'chk_members_name');
    Report::refuses('personal link token with odd characters', static fn() => Fx::add('members', ['portal_token' => "abc'; DROP--xxxxxx"]), 'chk_members_token');
    Report::refuses('UPI ID “abc”', static fn() => Fx::add('gyms', ['upi_id' => 'abc']), 'chk_gyms_upi');
    Report::refuses('GSTIN “12345”', static fn() => Fx::add('gyms', ['gstin' => '123456789012345']), 'chk_gyms_gstin');
    Report::refuses('PIN code starting with 0', static fn() => Fx::add('gyms', ['pincode' => '012345']), 'chk_gyms_pincode');
    Report::refuses('GST on without a GSTIN', static fn() => Fx::add('gyms', ['gst_enabled' => 1]), 'chk_gyms_gst');
    Report::refuses('web address with spaces', static fn() => Fx::add('gyms', ['slug' => 'Bad Slug']), 'chk_gyms_slug');
    Report::refuses('broken settings (not JSON)', static fn() => Fx::add('gyms', ['settings' => '{broken']), 'settings');
    Report::refuses('plain-text password', static fn() => Fx::add('users', ['password_hash' => 'secret123']), 'chk_users_hash');
    Report::refuses('platform admin tied to a gym', static fn() => Fx::add('users', ['role' => 'super_admin']), 'chk_users_role');
    Report::refuses('gym owner without a gym', static fn() => Fx::add('users', ['gym_id' => null, 'role' => 'owner']), 'chk_users_role');
    Report::refuses('account with no email and no phone', static fn() => Fx::add('users', ['phone' => null]), 'chk_users_login');
    Report::refuses('payment method “bitcoin”', static fn() => Fx::add('payments', ['method' => 'bitcoin']), 'method');
    Report::refuses('date 0000-00-00', static fn() => Fx::add('payments', ['paid_at' => '0000-00-00 00:00:00']), 'paid_at');
    Report::refuses('name 101 characters long (not silently cut)', static fn() => Fx::add('members', ['name' => str_repeat('a', 101)]), 'name');
    Report::refuses('broken UTF-8 bytes', static fn() => Fx::add('members', ['name' => "Ra\xC3\x28hul"]), 'name');
    Report::refuses('voided payment without a reason', static fn() => Fx::add('payments', ['status' => 'void', 'voided_at' => now()]), 'chk_pay_void');
    Report::refuses('normal payment carrying a void reason', static fn() => Fx::add('payments', ['void_reason' => 'oops', 'voided_at' => now()]), 'chk_pay_void');
    Report::refuses('claim confirmed with no payment', static fn() => Fx::add('payment_claims', ['status' => 'confirmed', 'reviewed_at' => now()]), 'chk_claim_payment');
    Report::refuses('renewal claim without a plan', static fn() => Fx::add('payment_claims', ['plan_id' => null]), 'chk_claim_kind');
    Report::refuses('reminder “sent” with no time', static fn() => Fx::add('reminders', ['status' => 'sent', 'channel' => 'push']), 'chk_rem_sent');
    Report::refuses('reminder cancelled with no reason', static fn() => Fx::add('reminders', ['status' => 'cancelled']), 'chk_rem_cancelled');
    Report::refuses('join request approved with no member', static fn() => Fx::add('join_requests', ['status' => 'approved', 'reviewed_at' => now()]), 'chk_jr_approved');
    Report::refuses('notification owner label that lies', static fn() => Fx::add('push_subscriptions', ['owner' => 'm:999999']), 'chk_push_owner');
    Report::refuses('notification with no owner at all', static fn() => Fx::add('push_subscriptions', ['owner' => 'x', 'member_id' => null]), 'chk_push_owner');
    Report::refuses('notification address not matching its hash', static fn() => Fx::add('push_subscriptions', ['endpoint_hash' => str_repeat('0', 64)]), 'chk_push_endpoint');
    Report::refuses('activity log action with SQL in it', static fn() => Fx::add('activity_log', ['action' => 'x; DROP TABLE payments']), 'chk_log_action');
}

function attack_tenants(): void
{
    Report::section('One gym can never reach another gym’s data');
    $A = Fx::$gymA;
    Report::refuses('bill in gym A for gym B’s member', static fn() => Fx::add('memberships', ['member_id' => Fx::$memberB]), 'fk_ms_member');
    Report::refuses('bill in gym A on gym B’s plan', static fn() => Fx::add('memberships', ['plan_id' => Fx::$planB]), 'fk_ms_plan');
    Report::refuses('payment in gym A from gym B’s member', static fn() => Fx::add('payments', ['member_id' => Fx::$memberB]), 'fk_pay_member');
    Report::refuses('gym A payment paying gym B’s bill', static fn() => Fx::add('payment_allocations', ['membership_id' => Fx::$billB]), 'fk_alloc_ms');
    Report::refuses('gym B payment slipped into gym A’s books', static fn() => Fx::add('payment_allocations', ['payment_id' => Fx::$payB]), 'fk_alloc_payment');
    Report::refuses('check-in at gym A by gym B’s member', static fn() => Fx::add('attendance', ['member_id' => Fx::$memberB]), 'fk_att_member');
    Report::refuses('reminder from gym A to gym B’s member', static fn() => Fx::add('reminders', ['member_id' => Fx::$memberB]), 'fk_rem_member');
    Report::refuses('claim in gym A for gym B’s plan', static fn() => Fx::add('payment_claims', ['plan_id' => Fx::$planB]), 'fk_claim_plan');
    Report::refuses('claim in gym A confirmed with gym B’s payment', static fn() => Fx::add('payment_claims', [
        'status' => 'confirmed', 'reviewed_at' => now(), 'payment_id' => Fx::$payB]), 'fk_claim_payment');
    Report::refuses('gym A notifications to gym B’s member', static fn() => Fx::add('push_subscriptions', [
        'owner' => 'm:' . Fx::$memberB, 'member_id' => Fx::$memberB]), 'fk_push_member');
    Report::refuses('gym A staff alerts to gym B’s owner', static fn() => Fx::add('push_subscriptions', [
        'owner' => 'u:' . Fx::$ownerB, 'member_id' => null, 'user_id' => Fx::$ownerB]), 'fk_push_user');
    Report::refuses('join request at gym A choosing gym B’s plan', static fn() => Fx::add('join_requests', ['preferred_plan_id' => Fx::$planB]), 'fk_jr_plan');
    Report::refuses('gym A member on gym B’s plan', static fn() => DB::query('UPDATE members SET current_plan_id = ? WHERE id = ?', [Fx::$planB, Fx::$memberA]), 'fk_member_plan');
    Report::refuses('moving a bill to another gym', static fn() => DB::query('UPDATE memberships SET gym_id = ? WHERE id = ?', [Fx::$gymB, Fx::$billA]), '');
    Report::refuses('staff of gym A placed in gym B’s branch', static function () use ($A) {
        $branchB = DB::insert('branches', ['gym_id' => Fx::$gymB, 'name' => 'B main']);
        Fx::add('users', ['gym_id' => $A, 'branch_id' => $branchB]);
    }, 'fk_user_branch');
}

function attack_duplicates(): void
{
    Report::section('No duplicates, even when someone taps twice');
    Report::refuses('same receipt number twice in one gym', static fn() => Fx::add('payments', ['receipt_no' => 1]), 'uq_receipt');
    Report::accepts('the same receipt number in another gym', static fn() => Fx::add('payments', [
        'gym_id' => Fx::$gymB, 'member_id' => Fx::$memberB, 'receipt_no' => 2, 'received_by' => Fx::$ownerB]));
    Report::refuses('same member code twice in one gym', static function () {
        Fx::add('members', ['member_code' => 'M-0001']);
        Fx::add('members', ['member_code' => 'M-0001']);
    }, 'uq_member_code');
    Report::refuses('two “I’ve paid” claims waiting for one member', static function () {
        Fx::add('payment_claims');
        Fx::add('payment_claims');
    }, 'uq_claim_pending');
    Report::accepts('a new claim once the last one was handled', static function () {
        $id = Fx::add('payment_claims');
        DB::query("UPDATE payment_claims SET status = 'rejected', reviewed_at = NOW() WHERE id = ?", [$id]);
        Fx::add('payment_claims');
    });
    Report::refuses('two joining requests waiting for one phone', static function () {
        Fx::add('join_requests', ['phone' => '9876543210']);
        Fx::add('join_requests', ['phone' => '9876543210']);
    }, 'uq_jr_pending');
    Report::refuses('the same reminder twice', static function () {
        Fx::add('reminders', ['ref' => '2027-01-01']);
        Fx::add('reminders', ['ref' => '2027-01-01']);
    }, 'uq_reminder');
    Report::refuses('two staff accounts with one phone', static function () {
        Fx::add('users', ['phone' => '9876501111']);
        Fx::add('users', ['phone' => '9876501111']);
    }, 'uq_user_phone');
    Report::refuses('two accounts with one email in different case', static function () {
        Fx::add('users', ['email' => 'owner@gym.in']);
        Fx::add('users', ['email' => 'OWNER@Gym.in']);
    }, 'uq_user_email');
    Report::refuses('one online-payment transaction recorded twice', static function () {
        Fx::add('payments', ['source' => 'gateway', 'gateway' => 'razorpay', 'gateway_ref' => 'pay_123']);
        Fx::add('payments', ['source' => 'gateway', 'gateway' => 'razorpay', 'gateway_ref' => 'pay_123']);
    }, 'uq_pay_gateway');
}

function attack_history(): void
{
    Report::section('Money history can’t be rewritten (tamper guards)');
    Report::refuses('deleting a payment', static fn() => DB::query('DELETE FROM payments WHERE id = ?', [Fx::$payA]), 'never deleted');
    Report::refuses('changing a payment’s amount', static fn() => DB::query('UPDATE payments SET amount = 50 WHERE id = ?', [Fx::$payA]), 'cannot be edited');
    Report::refuses('moving a payment to another member', static fn() => DB::query('UPDATE payments SET member_id = ? WHERE id = ?', [Fx::$memberA2, Fx::$payA]), 'cannot be edited');
    Report::refuses('back-dating a payment', static fn() => DB::query('UPDATE payments SET paid_at = paid_at - INTERVAL 1 DAY WHERE id = ?', [Fx::$payA]), 'cannot be edited');
    Report::accepts('voiding a payment with a reason', static fn() => DB::query(
        "UPDATE payments SET status = 'void', void_reason = 'Entered twice', voided_at = NOW() WHERE id = ?", [Fx::$payA]));
    Report::refuses('un-voiding a voided payment', static function () {
        DB::query("UPDATE payments SET status = 'void', void_reason = 'Entered twice', voided_at = NOW() WHERE id = ?", [Fx::$payA]);
        DB::query("UPDATE payments SET status = 'completed', void_reason = NULL, voided_at = NULL WHERE id = ?", [Fx::$payA]);
    }, 'final');
    Report::refuses('deleting a bill', static fn() => DB::query('DELETE FROM memberships WHERE id = ?', [Fx::$billA]), 'never deleted');
    Report::refuses('lowering a bill’s total', static fn() => DB::query('UPDATE memberships SET discount = 400, total_amount = 900 WHERE id = ?', [Fx::$billA]), 'cannot be edited');
    Report::accepts('recording money against a bill', static fn() => DB::query('UPDATE memberships SET amount_paid = 600 WHERE id = ?', [Fx::$billA]));
    Report::refuses('editing a payment split', static fn() => DB::query('UPDATE payment_allocations SET amount = 1 WHERE payment_id = ?', [Fx::$payA]), 'write-once');
    Report::refuses('deleting a payment split', static fn() => DB::query('DELETE FROM payment_allocations WHERE payment_id = ?', [Fx::$payA]), 'write-once');
    Report::refuses('editing the activity log', static fn() => DB::query("UPDATE activity_log SET action = 'nothing.happened'"), 'append-only');
    Report::refuses('wiping the activity log', static fn() => DB::query('DELETE FROM activity_log'), 'append-only');
    Report::refuses('deleting a member', static fn() => DB::query('DELETE FROM members WHERE id = ?', [Fx::$memberA2]), 'Archive');
    Report::refuses('changing a member’s code', static fn() => DB::query("UPDATE members SET member_code = 'X-1' WHERE id = ?", [Fx::$memberA]), 'cannot change');
    Report::refuses('deleting a gym', static fn() => DB::query('DELETE FROM gyms WHERE id = ?', [Fx::$gymB]), 'Suspend');
    Report::refuses('deleting a staff account', static fn() => DB::query('DELETE FROM users WHERE id = ?', [Fx::$ownerB]), 'Disable');
    Report::refuses('turning the receipt counter back to reuse numbers', static fn() => DB::query(
        "UPDATE gym_counters SET value = 0 WHERE gym_id = ? AND name = 'receipt'", [Fx::$gymA]), 'only go up');
    Report::refuses('editing a subscription payment', static function () {
        $id = Fx::add('subscription_payments');
        DB::query('UPDATE subscription_payments SET amount = 1 WHERE id = ?', [$id]);
    }, 'cannot be edited');
}

function attack_app_logic(): void
{
    Report::section('The app’s own money code works within the rules');
    $owner = DB::fetch('SELECT * FROM users WHERE id = ?', [Fx::$ownerA]);
    Auth::actAs($owner);
    $member = Fx::add('members');
    $r = Billing::renew($member, ['plan_id' => Fx::$planA, 'start_date' => today(), 'admission' => true, 'discount' => 99.99, 'discount_reason' => 'Self-test',
                                 'amount_paid' => 600.01, 'method' => 'upi']);
    $m = DB::fetch('SELECT due_amount, expires_on FROM members WHERE id = ?', [$member]);
    Report::check('renewal with paise: bill, payment, dues and expiry all correct',
        (float) $m['due_amount'] === 600.0 && $m['expires_on'] !== null && $r['payment_id'] !== null, json_encode($m));
    try {
        Billing::collect($member, 5000, 'cash');
        Report::check('taking more money than is owed is refused', false, 'It was accepted.');
    } catch (RuntimeException) {
        Report::check('taking more money than is owed is refused', true);
    }
    DB::transaction(static fn() => Billing::collect($member, 600, 'cash'));
    Report::check('paying the rest clears the dues', (float) DB::value('SELECT due_amount FROM members WHERE id = ?', [$member]) === 0.0);
    Billing::void((int) $r['payment_id'], 'Entered by mistake');
    Report::check('voiding a payment puts the dues back exactly', (float) DB::value('SELECT due_amount FROM members WHERE id = ?', [$member]) === 600.01);
    try {
        Billing::void((int) $r['payment_id'], 'again');
        Report::check('voiding the same payment twice is refused', false, 'It was accepted.');
    } catch (RuntimeException) {
        Report::check('voiding the same payment twice is refused', true);
    }
    Auth::actAs(DB::fetch('SELECT * FROM users WHERE id = ?', [Fx::$ownerB]));
    try {
        Billing::collect($member, 1, 'cash');
        Report::check('gym B staff can’t take money from gym A’s member', false, 'It was accepted.');
    } catch (Throwable $e) {
        Report::check('gym B staff can’t take money from gym A’s member', !$e instanceof PDOException || DB::code($e) !== null);
    }
    Auth::actAs(null);
}

function attack_races(string $testDb): void
{
    Report::section('Many people at once');
    $workers = 4;
    $each = 25;
    $total = $workers * $each;
    $counterSql = "SELECT value FROM gym_counters WHERE gym_id = ? AND name = 'receipt'";
    $start = (int) DB::value($counterSql, [Fx::$gymA]);
    $results = run_workers(array_fill(0, $workers, ['--worker=receipts', "--db={$testDb}", '--gym=' . Fx::$gymA, '--member=' . Fx::$memberA, "--n={$each}"]));
    $end = (int) DB::value($counterSql, [Fx::$gymA]);
    $r = DB::fetch('SELECT COUNT(*) n, COUNT(DISTINCT receipt_no) d, MIN(receipt_no) lo, MAX(receipt_no) hi FROM payments
                     WHERE gym_id = ? AND receipt_no > ? AND receipt_no < 100000', [Fx::$gymA, $start]);
    Report::check("{$workers} front desks taking {$each} payments each at the same moment: {$total} receipts, no number repeated or skipped",
        (int) $r['n'] === $total && (int) $r['d'] === $total && (int) $r['lo'] === $start + 1 && (int) $r['hi'] === $start + $total && $end === $start + $total,
        'receipts ' . json_encode($r) . ", counter {$start} → {$end}; workers: " . json_encode($results));

    $deadlock = run_workers([
        ['--worker=deadlock', "--db={$testDb}", '--a=' . Fx::$memberA, '--b=' . Fx::$memberA2],
        ['--worker=deadlock', "--db={$testDb}", '--a=' . Fx::$memberA2, '--b=' . Fx::$memberA],
    ]);
    $tries = array_sum(array_map(static fn($r) => (int) ($r['tries'] ?? 0), $deadlock));
    $allDone = count(array_filter($deadlock, static fn($r) => !empty($r['done']))) === 2;
    Report::check('two saves that lock each other (deadlock): both still succeed' . ($tries > 2 ? ', one was retried automatically' : ''),
        $allDone, json_encode($deadlock));
    if ($allDone && $tries <= 2) {
        Report::note('The two saves didn’t happen to collide this time, so the automatic retry wasn’t exercised.');
    }
}

/** Start PHP workers in parallel, wait for all, return their JSON answers. */
function run_workers(array $argLists): array
{
    $procs = [];
    $pipes = [];
    foreach ($argLists as $i => $args) {
        $cmd = array_merge([PHP_BINARY, __FILE__], $args);
        $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
    }
    $out = [];
    foreach ($procs as $i => $p) {
        $stdout = stream_get_contents($pipes[$i][1]);
        $stderr = stream_get_contents($pipes[$i][2]);
        proc_close($p);
        $out[$i] = json_decode((string) $stdout, true) ?: ['error' => trim($stdout . ' ' . $stderr)];
    }
    return $out;
}

function worker(array $o): void
{
    DB::use(db_admin_connect(true, (string) $o['db']));
    $tries = 0;
    try {
        if ($o['worker'] === 'receipts') {
            for ($i = 0; $i < (int) $o['n']; $i++) {
                DB::transaction(static function () use ($o, &$tries) {
                    $tries++;
                    $receipt = Counter::next((int) $o['gym'], 'receipt');
                    // recorded as void test entries, so they don't change anyone's dues
                    DB::insert('payments', ['gym_id' => (int) $o['gym'], 'member_id' => (int) $o['member'], 'receipt_no' => $receipt,
                                            'amount' => 100, 'method' => 'cash', 'paid_at' => now(), 'status' => 'void',
                                            'void_reason' => 'race test', 'voided_at' => now()]);
                });
            }
        } elseif ($o['worker'] === 'deadlock') {
            DB::transaction(static function () use ($o, &$tries) {
                $tries++;
                DB::query('UPDATE members SET notes = ? WHERE id = ?', ['locked by worker', (int) $o['a']]);
                usleep(800000);
                DB::query('UPDATE members SET notes = ? WHERE id = ?', ['locked by worker', (int) $o['b']]);
            });
        }
        echo json_encode(['done' => true, 'tries' => $tries]);
    } catch (Throwable $e) {
        echo json_encode(['done' => false, 'tries' => $tries, 'error' => $e->getMessage()]);
    }
}

function attack_security(PDO $server, PDO $pdo, array $cfg, string $testDb): void
{
    Report::section('Break-in attempts');
    $evil = "Robert'); DROP TABLE payments; -- \" OR 1=1 #";
    $id = Fx::add('members', ['name' => mb_substr($evil, 0, 100)]);
    Report::check('SQL injection text is stored as plain text, tables untouched',
        DB::value('SELECT name FROM members WHERE id = ?', [$id]) === $evil
        && (int) DB::value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments'") === 1);
    try {
        $pdo->query('SELECT 1; DROP TABLE attendance');
        $smuggled = true;
    } catch (PDOException) {
        $smuggled = false;
    }
    $stillThere = (int) DB::value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance'") === 1;
    Report::check('a second statement can’t be smuggled into a query', !$smuggled && $stillThere);
    $hindi = 'नमस्ते 🙏 Iron Paradise में आपका स्वागत है 💪';
    $id = Fx::add('members', ['name' => mb_substr($hindi, 0, 100)]);
    Report::check('Hindi and emoji come back exactly as written', DB::value('SELECT name FROM members WHERE id = ?', [$id]) === $hindi);

    // A limited user, exactly like the one the installer makes for the live website
    $pass = bin2hex(random_bytes(12));
    try {
        foreach (['localhost', '127.0.0.1'] as $h) {
            grant_app_user($server, $testDb, 'gs_selftest_app', $h, $pass);
        }
    } catch (PDOException $e) {
        Report::note('Skipped the limited-user test: this account may not create users (' . $e->getMessage() . ')');
        return;
    }
    $app = DB::connect(['host' => $cfg['host'], 'port' => $cfg['port'], 'name' => $testDb, 'user' => 'gs_selftest_app', 'pass' => $pass]);
    // Runs $sql as the website user; null when it worked, else the error.
    $run = static function (string $sql) use ($app): ?PDOException {
        try {
            $st = $app->query($sql);
            if ($st->columnCount() > 0) {
                $st->fetchAll(); // read the result, or the next statement fails for the wrong reason
            }
            $st->closeCursor();
            return null;
        } catch (PDOException $e) {
            return $e;
        }
    };
    // "Access denied" in its various forms (table, database, global, GRANT, CREATE USER)
    $deniedCodes = [1044, 1045, 1142, 1143, 1227, 1370, 1410];
    $a = Fx::$gymA;
    foreach ([
        'website user can read and write member data' => ["UPDATE members SET notes = 'ok' WHERE gym_id = {$a}", 'SELECT COUNT(*) FROM payments',
                                                          "INSERT INTO attendance (gym_id, member_id, checked_in_at) VALUES ({$a}, " . Fx::$memberA . ', NOW())'],
        'website user can clean up old login attempts and dead notification addresses' => ['DELETE FROM login_attempts WHERE id = 0',
                                                          'DELETE FROM push_subscriptions WHERE id = 0'],
    ] as $what => $sqls) {
        $errors = array_filter(array_map($run, $sqls));
        Report::check($what, !$errors, implode("\n", array_map(static fn($e) => $e->getMessage(), $errors)));
    }
    $denied = [
        'drop a table'                => 'DROP TABLE attendance',
        'change a table'              => 'ALTER TABLE members ADD COLUMN hacked INT',
        'empty a table'               => 'TRUNCATE TABLE activity_log',
        'delete payments'             => 'DELETE FROM payments',
        'delete members'              => 'DELETE FROM members',
        'remove a tamper guard'       => 'DROP TRIGGER trg_payments_no_delete',
        'create a database user'      => "CREATE USER 'evil'@'%' IDENTIFIED BY 'x'",
        'give itself more rights'     => "GRANT ALL ON *.* TO 'gs_selftest_app'@'localhost'",
        'read the server’s user list' => 'SELECT * FROM mysql.user',
        'write files on the server'   => "SELECT 1 INTO OUTFILE 'gs_selftest_pwned.txt'",
        'touch another database'      => 'CREATE DATABASE gs_selftest_evil',
    ];
    foreach ($denied as $what => $sql) {
        $e = $run($sql);
        Report::check("website user can’t {$what}", $e !== null && in_array(DB::code($e), $deniedCodes, true),
            $e === null ? 'It was allowed.' : 'Refused, but not for lack of rights: ' . $e->getMessage());
    }
    // the session must still be healthy, so the refusals above weren't side effects of a broken connection
    Report::check('website user’s connection still works after all the refusals', $run('SELECT 1') === null);
}
