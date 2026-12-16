<?php
/**
 * Installer: creates the database from scratch. Run from the project folder:
 *
 *   php database/install.php --admin-email=you@example.com --admin-pass=YourPassword --admin-name="Your Name"
 *
 *   --demo                 also create the demo gym "Iron Paradise Fitness"
 *   --fresh                DELETE this app's tables first and start over
 *   --force                with --fresh: allowed even when real gyms exist (you will lose them)
 *   --app-user=NAME        also create a limited MySQL user for the website and print its password
 *   --app-host=HOST        where that user connects from (default: both localhost and 127.0.0.1)
 *
 * Safe by design: it refuses to touch tables that aren't this app's, refuses to wipe
 * real gyms without --force, and if anything fails half-way it removes what it made,
 * so you can fix the problem and simply run it again.
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';

use App\Core\DB;

$opts = getopt('', ['admin-email:', 'admin-pass:', 'admin-name::', 'admin-phone::', 'demo', 'fresh', 'force', 'app-user::', 'app-host::']);

out('GymSathi installer');
foreach (php_requirements() as $problem) {
    fail($problem);
}

// Check the admin details before touching anything
$admin = null;
if (!empty($opts['admin-email']) || !empty($opts['admin-pass'])) {
    $email = strtolower(trim((string) ($opts['admin-email'] ?? '')));
    $pass = (string) ($opts['admin-pass'] ?? '');
    $name = trim((string) ($opts['admin-name'] ?? 'Platform Admin'));
    $phone = isset($opts['admin-phone']) ? normalize_phone((string) $opts['admin-phone']) : null;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 160) {
        fail('--admin-email is not a valid email.');
    }
    if (strlen($pass) < 8 || strlen($pass) > 72) {
        fail('--admin-pass must be 8 to 72 characters.');
    }
    if ($name === '' || mb_strlen($name) > 100) {
        fail('--admin-name must be 1 to 100 characters.');
    }
    if (isset($opts['admin-phone']) && $phone === null) {
        fail('--admin-phone must be a 10-digit Indian mobile number.');
    }
    $admin = compact('email', 'pass', 'name', 'phone');
}

$cfg = db_admin_config();
$db = $cfg['name'];
$server = db_admin_connect(false);
$info = db_require_supported_server($server);
ok("Connected to {$info['label']} as {$cfg['user']}");

$server->exec("CREATE DATABASE IF NOT EXISTS `{$db}` CHARACTER SET utf8mb4 COLLATE " . DB::COLLATION);
$pdo = db_admin_connect(true);
DB::use($pdo); // app code (demo data, counters) runs on this connection

// ───────── What's there already? ─────────
$existing = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
if ($existing) {
    if (!isset($opts['fresh'])) {
        fail("`{$db}` already has tables. To update it, run: php database/migrate.php\n"
            . "  To delete everything and start over, add --fresh.");
    }
    $unknown = array_diff($existing, schema_tables());
    if ($unknown) {
        fail("`{$db}` has tables that don't belong to this app: " . implode(', ', $unknown) . "\n"
            . "  Is config/config.local.php pointing at another project's database? Nothing was deleted.");
    }
    if (in_array('gyms', $existing, true) && !isset($opts['force'])) {
        $real = (int) $pdo->query("SELECT COUNT(*) FROM gyms WHERE phone <> '9999900001'")->fetchColumn();
        if ($real > 0) {
            fail("`{$db}` holds {$real} real " . ($real === 1 ? 'gym' : 'gyms') . '. --fresh would delete ' . ($real === 1 ? 'it' : 'them') . " and all their payments.\n"
                . "  If you really mean it, add --force. Nothing was deleted.");
        }
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($existing as $t) {
        $pdo->exec("DROP TABLE IF EXISTS `{$t}`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    ok('Old tables removed (--fresh)');
}
$server->exec("ALTER DATABASE `{$db}` CHARACTER SET utf8mb4 COLLATE " . DB::COLLATION);

// ───────── Build ─────────
$created = [];
try {
    foreach (sql_statements((string) file_get_contents(__DIR__ . '/schema.sql')) as $i => $stmt) {
        try {
            $pdo->exec($stmt);
        } catch (PDOException $e) {
            throw new RuntimeException('schema.sql, statement ' . ($i + 1) . ' (' . strtok($stmt, "\n") . "):\n  " . $e->getMessage(), 0, $e);
        }
        if (preg_match('/^CREATE TABLE\s+`?(\w+)/i', $stmt, $m)) {
            $created[] = $m[1];
        }
    }
    ok(count($created) . " tables created in `{$db}`");

    $applied = run_migrations($pdo, static fn(string $v) => ok("Migration {$v}"));
    if (!$applied) {
        ok('No migrations to apply');
    }
} catch (Throwable $e) {
    // Leave nothing half-built behind
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (array_reverse($created) as $t) {
        $pdo->exec("DROP TABLE IF EXISTS `{$t}`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    fail("Install stopped, nothing was kept:\n  " . $e->getMessage());
}

$triggerProblem = apply_triggers($pdo);
$triggerProblem === null
    ? ok(count(trigger_names()) . ' tamper guards installed (payments, bills and the activity log can’t be rewritten)')
    : warn('Tamper guards not installed: ' . $triggerProblem);

// ───────── Accounts and data ─────────
if ($admin) {
    DB::insert('users', [
        'name' => $admin['name'], 'email' => $admin['email'], 'phone' => $admin['phone'],
        'password_hash' => password_hash($admin['pass'], PASSWORD_DEFAULT), 'role' => 'super_admin', 'created_at' => now(),
    ]);
    ok("Platform admin created — sign in with {$admin['email']}");
} else {
    warn('No platform admin created (pass --admin-email and --admin-pass to create one).');
}

if (isset($opts['demo'])) {
    require __DIR__ . '/DemoSeeder.php';
    $login = DB::transaction(static fn() => DemoSeeder::run());
    ok('Demo gym created — sign in with mobile ' . $login['phone'] . ' / password ' . $login['password']);
}

if (!empty($opts['app-user'])) {
    setup_app_user($server, $db, $cfg['user'], (string) $opts['app-user'], $opts['app-host'] ?? null);
}

out();
out('All done. Check the database any time with:  php database/check.php');
