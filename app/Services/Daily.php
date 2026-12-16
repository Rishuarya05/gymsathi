<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Once a day for each gym, whoever opens the site first: dates brought up to date, monthly costs added, backup saved. */
final class Daily
{
    public static function run(array $gym): void
    {
        $g = (int) $gym['id'];
        if ((Settings::allFor($g)['daily_on'] ?? '') === today()) {
            return;
        }
        Settings::setFor($g, ['daily_on' => today()]);
        foreach ([
            'dates'    => static fn() => Billing::syncAll($g),
            'expenses' => static fn() => Money::addRepeating($g),
            'backup'   => static fn() => Backup::daily($g),
            'tidy'     => static function () use ($g) {
                DB::query('DELETE FROM pay_intents WHERE gym_id = ? AND created_at < ?', [$g, date('Y-m-d H:i:s', time() - 3 * 86400)]);
                DB::query('UPDATE lockers SET member_id = NULL, till = NULL WHERE gym_id = ? AND till < ?', [$g, today()]);
            },
        ] as $what => $job) {
            try {
                $job();
            } catch (\Throwable $e) { // one failing must not stop the others
                error_log("daily {$what}, gym {$g}: " . $e->getMessage());
            }
        }
    }
}
