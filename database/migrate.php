<?php
/**
 * Brings an existing database up to date, keeping all its data.
 * Run it after every update of the code (and after restoring a backup):
 *
 *   php database/migrate.php            apply new migrations and refresh the tamper guards
 *   php database/migrate.php --status   only show what is applied and what is waiting
 *   php database/migrate.php --app-user=gymsathi_app [--app-host=HOST]
 *                                       also create the website's limited database user
 *                                       (or reset its password); prints the config lines
 *
 * Migrations are .sql files in database/migrations/, applied once each, in name order.
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';

use App\Core\DB;

$opts = getopt('', ['status', 'app-user::', 'app-host::']);
$pdo = db_admin_connect(true);
db_require_supported_server($pdo);
DB::use($pdo);

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('gyms', $tables, true)) {
    fail('This database is empty. Install it first: php database/install.php --help');
}
if (!in_array('schema_migrations', $tables, true)) {
    fail('This database is missing the schema_migrations table. It was installed by an older version; reinstall it.');
}

$files = migration_files();
$applied = applied_migrations($pdo);
$pending = array_diff_key($files, $applied);

out('Migrations');
foreach ($applied as $version => $row) {
    $changed = isset($files[$version]) && hash('sha256', (string) file_get_contents($files[$version])) !== $row['checksum'];
    $changed
        ? warn("{$version} — applied {$row['applied_at']}, but the file was edited afterwards. Edits never run again: add a new migration instead.")
        : ok("{$version} — applied {$row['applied_at']}");
}
foreach (array_keys($pending) as $version) {
    out("  · {$version} — waiting");
}
if (!$files) {
    ok('None yet');
}

if (isset($opts['status'])) {
    exit(0);
}

// One run at a time per database, even if two deploys overlap. Everything that
// changes the structure (migrations AND the tamper-guard refresh) happens inside.
$lock = 'gs_migrate:' . substr((string) $pdo->query('SELECT DATABASE()')->fetchColumn(), 0, 50);
$got = $pdo->prepare('SELECT GET_LOCK(?, 60)');
$got->execute([$lock]);
if ((int) $got->fetchColumn() !== 1) {
    fail('Another migration is running on this database. Try again in a minute.');
}
try {
    $done = run_migrations($pdo, static fn(string $v) => ok("Applied {$v}"));
    out($done ? '  ' . count($done) . ' applied.' : '  Nothing new to apply.');
    $problem = apply_triggers($pdo);
    $problem === null ? ok('Tamper guards refreshed') : warn('Tamper guards: ' . $problem);
} catch (Throwable $e) {
    fail("Migration stopped:\n  " . $e->getMessage() . "\n  Fix the migration file and run this again; finished ones are not repeated.");
} finally {
    $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
}

if (!empty($opts['app-user'])) {
    $cfg = db_admin_config();
    setup_app_user($pdo, $cfg['name'], $cfg['user'], (string) $opts['app-user'], $opts['app-host'] ?? null);
}
