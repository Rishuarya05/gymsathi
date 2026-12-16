<?php
/**
 * Shared helpers for the command-line database tools (install, migrate, check).
 * Not loaded by the website.
 */
declare(strict_types=1);

use App\Core\DB;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

const GS_MIN_PHP = '8.1.0';
const GS_PHP_EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'curl', 'gd'];

// ───────── Output ─────────

function out(string $m = ''): void
{
    fwrite(STDOUT, $m . PHP_EOL);
}

function ok(string $m): void
{
    out("  ✓ {$m}");
}

function warn(string $m): void
{
    out("  ! {$m}");
}

function fail(string $m, int $code = 1): never
{
    fwrite(STDERR, PHP_EOL . "✗ {$m}" . PHP_EOL);
    exit($code);
}

// ───────── Connections ─────────

/**
 * Database settings for the tools. They can use stronger credentials than the
 * website: put them under 'db_admin' in config.local.php (user and pass), and keep
 * the website on a limited user under 'db'. Without 'db_admin', 'db' is used.
 */
function db_admin_config(): array
{
    $c = (array) config('db');
    foreach ((array) config('db_admin', []) as $k => $v) {
        $c[$k] = $v;
    }
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', (string) $c['name'])) {
        fail('The database name may only contain letters, numbers and underscores.');
    }
    return $c;
}

function db_admin_connect(bool $selectDatabase = true, ?string $database = null): PDO
{
    $c = db_admin_config();
    if ($database !== null) {
        $c['name'] = $database;
    }
    try {
        return DB::connect($c, $selectDatabase);
    } catch (PDOException $e) {
        fail("Could not connect to MySQL as '{$c['user']}': " . $e->getMessage()
            . "\n  Check the user and password in config/config.local.php.");
    }
}

/** @return array{version:string, maria:bool, checks:bool, label:string} */
function db_server_info(PDO $pdo): array
{
    $v = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $maria = stripos($v, 'mariadb') !== false;
    preg_match('/^(\d+\.\d+\.\d+)/', $v, $m);
    $num = $m[1] ?? '0.0.0';
    // CHECK rules are enforced from MySQL 8.0.16 and MariaDB 10.2.1
    $checks = $maria ? version_compare($num, '10.2.1', '>=') : version_compare($num, '8.0.16', '>=');
    return ['version' => $num, 'maria' => $maria, 'checks' => $checks, 'label' => ($maria ? 'MariaDB ' : 'MySQL ') . $num];
}

/** Refuse servers too old to run the schema at all; warn where rules wouldn't be enforced. */
function db_require_supported_server(PDO $pdo): array
{
    $info = db_server_info($pdo);
    $tooOld = $info['maria'] ? version_compare($info['version'], '10.2.7', '<') : version_compare($info['version'], '5.7.8', '<');
    if ($tooOld) {
        fail("{$info['label']} is too old. Use MySQL 8.0.16+ or MariaDB 10.4+.");
    }
    if (!$info['checks']) {
        warn("{$info['label']} ignores CHECK rules. The app still validates everything, but upgrade to MySQL 8.0.16+ for full protection.");
    }
    $engines = $pdo->query("SELECT SUPPORT FROM information_schema.ENGINES WHERE ENGINE = 'InnoDB'")->fetchColumn();
    if (!in_array($engines, ['YES', 'DEFAULT'], true)) {
        fail('The InnoDB storage engine is not available on this server.');
    }
    return $info;
}

function php_requirements(): array
{
    $problems = [];
    if (version_compare(PHP_VERSION, GS_MIN_PHP, '<')) {
        $problems[] = 'PHP ' . GS_MIN_PHP . '+ is needed (this is ' . PHP_VERSION . ').';
    }
    foreach (GS_PHP_EXTENSIONS as $ext) {
        if (!extension_loaded($ext)) {
            $problems[] = "PHP extension '{$ext}' is not enabled (php.ini: extension={$ext}).";
        }
    }
    return $problems;
}

// ───────── Running SQL files ─────────

/** Split a file of ";"-terminated statements (the format of schema.sql and migrations). */
function sql_statements(string $sql): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    return array_values(array_filter(array_map('trim', preg_split('/;\s*(\r?\n|$)/', (string) $sql))));
}

/** Split a file whose statements are separated by a line holding only $$ (triggers). */
function sql_blocks(string $sql): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    return array_values(array_filter(array_map('trim', preg_split('/^\s*\$\$\s*$/m', (string) $sql))));
}

/** Run statements one by one; on failure say exactly which one and why. */
function run_statements(PDO $pdo, array $statements, string $what): void
{
    foreach ($statements as $i => $stmt) {
        try {
            $pdo->exec($stmt);
        } catch (PDOException $e) {
            $first = strtok($stmt, "\n");
            throw new RuntimeException("{$what}, statement " . ($i + 1) . " ({$first}):\n  " . $e->getMessage(), 0, $e);
        }
    }
}

/** Names of the tables schema.sql creates. */
function schema_tables(): array
{
    preg_match_all('/^CREATE TABLE\s+`?(\w+)`?/mi', (string) file_get_contents(__DIR__ . '/schema.sql'), $m);
    return $m[1];
}

function trigger_names(): array
{
    preg_match_all('/^CREATE TRIGGER\s+`?(\w+)`?/mi', (string) file_get_contents(__DIR__ . '/triggers.sql'), $m);
    return $m[1];
}

/**
 * (Re)create the tamper guards. Returns null when done, or why it couldn't.
 * Shared hosting sometimes forbids triggers (error 1419); the site still works then.
 */
function apply_triggers(PDO $pdo): ?string
{
    try {
        run_statements($pdo, sql_blocks((string) file_get_contents(__DIR__ . '/triggers.sql')), 'triggers.sql');
        return null;
    } catch (RuntimeException $e) {
        $code = DB::code($e->getPrevious() ?? $e);
        if ($code === 1419 || $code === 1227 || $code === 1142) {
            return 'this database user may not create triggers. Ask your host to allow TRIGGER (or set '
                . 'log_bin_trust_function_creators=1), then run: php database/migrate.php';
        }
        return $e->getMessage();
    }
}

// ───────── Migrations ─────────

/** @return array<string,string> version => file path, in order */
function migration_files(): array
{
    $files = glob(__DIR__ . '/migrations/*.sql') ?: [];
    sort($files, SORT_STRING);
    $out = [];
    foreach ($files as $f) {
        $out[basename($f, '.sql')] = $f;
    }
    return $out;
}

/** @return array<string,array{checksum:string,applied_at:string}> */
function applied_migrations(PDO $pdo): array
{
    $rows = $pdo->query('SELECT version, checksum, applied_at FROM schema_migrations ORDER BY version')->fetchAll();
    return array_column($rows, null, 'version');
}

/** Apply every migration not yet applied. Returns the versions applied now. */
function run_migrations(PDO $pdo, callable $log): array
{
    $done = applied_migrations($pdo);
    $applied = [];
    foreach (migration_files() as $version => $file) {
        if (isset($done[$version])) {
            continue;
        }
        $sql = (string) file_get_contents($file);
        // MySQL commits table changes immediately, so a migration can't be undone half-way. A column, key or
        // rule that is already there (a fresh install, or a run that stopped in the middle) is simply passed over.
        foreach (sql_statements($sql) as $i => $stmt) {
            try {
                $pdo->exec($stmt);
            } catch (PDOException $e) {
                if (preg_match('/^ALTER TABLE/i', $stmt) && in_array(DB::code($e), [1060, 1061, 1826, 3822, 1022], true)) {
                    continue;
                }
                throw new RuntimeException("migration {$version}, statement " . ($i + 1) . ' (' . strtok($stmt, "\n") . "):\n  " . $e->getMessage(), 0, $e);
            }
        }
        $pdo->prepare('INSERT INTO schema_migrations (version, checksum, applied_at) VALUES (?, ?, NOW())')
            ->execute([$version, hash('sha256', $sql)]);
        $log($version);
        $applied[] = $version;
    }
    return $applied;
}

// ───────── A limited database user for the website ─────────

/**
 * Creates the website's limited user (or resets its password and rights) and prints
 * the config lines to switch the website over to it.
 */
function setup_app_user(PDO $server, string $database, string $adminUser, string $user, ?string $host): void
{
    // 'localhost' covers socket/named-pipe connections, '127.0.0.1' covers TCP ones.
    // MySQL treats them as different accounts, so by default make both.
    $hosts = ($host !== null && $host !== '') ? [$host] : ['localhost', '127.0.0.1'];
    $password = rtrim(strtr(base64_encode(random_bytes(24)), '+/', 'Az'), '=');
    try {
        foreach ($hosts as $h) {
            grant_app_user($server, $database, $user, $h, $password);
        }
    } catch (PDOException $e) {
        warn("Could not create the limited user ({$e->getMessage()}). On shared hosting, create it in cPanel → MySQL Databases "
            . 'with SELECT, INSERT, UPDATE on this database, plus DELETE on push_subscriptions, login_attempts, devices, pay_intents, class_bookings and member_coach_plans only.');
        return;
    }
    ok("Limited database user '{$user}' ready (from " . implode(', ', $hosts) . '). Put this in config/config.local.php now:');
    out("      'db'       => [... 'user' => '{$user}', 'pass' => '{$password}'],");
    out("      'db_admin' => ['user' => '{$adminUser}', 'pass' => '…your current password…'],");
    out('    The website then uses the limited user; install/migrate/check use the admin one.');
    out('    If this user existed before, its password just changed: the website needs the new one.');
}

/**
 * The website needs to read and write data, nothing more. This user can't drop or
 * alter tables, create users, read files, or delete anything except the two tables
 * the app cleans up. Money tables are further protected by triggers.sql.
 */
function grant_app_user(PDO $pdo, string $database, string $user, string $host, ?string $password): void
{
    if (!preg_match('/^[A-Za-z0-9_]{1,32}$/', $user) || !preg_match('/^[A-Za-z0-9_.%:-]{1,255}$/', $host)) {
        fail('The user name may only contain letters, numbers and underscores.');
    }
    $account = $pdo->quote($user) . '@' . $pdo->quote($host);
    if ($password !== null) {
        $pdo->exec("CREATE USER IF NOT EXISTS {$account} IDENTIFIED BY " . $pdo->quote($password));
        $pdo->exec("ALTER USER {$account} IDENTIFIED BY " . $pdo->quote($password));
    }
    $pdo->exec("REVOKE ALL PRIVILEGES, GRANT OPTION FROM {$account}");
    $pdo->exec("GRANT SELECT, INSERT, UPDATE ON `{$database}`.* TO {$account}");
    foreach (['push_subscriptions', 'login_attempts', 'devices', 'pay_intents', 'class_bookings', 'member_coach_plans'] as $table) {
        $pdo->exec("GRANT DELETE ON `{$database}`.`{$table}` TO {$account}");
    }
}
