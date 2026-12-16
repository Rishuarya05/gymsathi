<?php
/**
 * The reminder job. Lines up each gym's reminders, sends phone notifications that
 * are due, and nudges staff about WhatsApp reminders still waiting.
 *
 * Run it every 15 minutes. On cPanel hosting ("Cron Jobs"):
 *     0,15,30,45 * * * *  php /home/USER/gymownership/cron/run.php >/dev/null 2>&1
 *
 * On Windows (XAMPP), Task Scheduler can run:
 *     C:\xampp\php\php.exe C:\xampp\htdocs\gymownership\cron\run.php
 *
 * Without cron it still works while someone has the app open: the app runs the
 * same job in the background every few minutes.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\DB;
use App\Core\Tenant;
use App\Services\Reminders;

$started = microtime(true);
$totals = ['gyms' => 0, 'added' => 0, 'pushed' => 0, 'staff' => 0];

try {
    $gyms = DB::fetchAll("SELECT * FROM gyms WHERE status <> 'suspended' ORDER BY id");
} catch (PDOException $e) {
    // database down or restarting: say so and try again next run, without a stack trace
    fwrite(STDERR, '[' . date('Y-m-d H:i') . '] database not reachable, will retry next run: ' . $e->getMessage() . PHP_EOL);
    exit(DB::isUnavailable($e) ? 0 : 1);
}

// Housekeeping: failed-login records only matter for the 15-minute lockout window.
try {
    DB::query('DELETE FROM login_attempts WHERE attempted_at < ? LIMIT 5000', [date('Y-m-d H:i:s', time() - 86400)]);
} catch (PDOException $e) {
    error_log('cron: login_attempts cleanup failed: ' . $e->getMessage());
}

foreach ($gyms as $gym) {
    if (Tenant::access($gym) === 'readonly') {
        continue; // subscription ended: reminders pause until they renew
    }
    try {
        $r = Reminders::tick($gym);
        $totals['gyms']++;
        foreach (['added', 'pushed', 'staff'] as $k) {
            $totals[$k] += (int) ($r[$k] ?? 0);
        }
    } catch (Throwable $e) {
        error_log("cron: gym {$gym['id']} failed: " . $e->getMessage());
        fwrite(STDERR, "gym {$gym['id']}: " . $e->getMessage() . PHP_EOL);
    }
}

printf(
    "[%s] %d gyms · %d reminders lined up · %d sent automatically · %d staff alerts · %.1fs\n",
    date('Y-m-d H:i'), $totals['gyms'], $totals['added'], $totals['pushed'], $totals['staff'], microtime(true) - $started
);
