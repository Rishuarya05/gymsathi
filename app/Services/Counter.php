<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Per-gym running numbers that never repeat, even with two receptionists at once. */
final class Counter
{
    public static function next(int $gymId, string $name): int
    {
        // LAST_INSERT_ID(expr) makes the increment and the read one atomic step.
        DB::query(
            'INSERT INTO gym_counters (gym_id, name, value) VALUES (?, ?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE value = LAST_INSERT_ID(value + 1)',
            [$gymId, $name]
        );
        return (int) DB::value('SELECT LAST_INSERT_ID()');
    }

    public static function memberCode(int $gymId): string
    {
        return 'M-' . str_pad((string) self::next($gymId, 'member'), 4, '0', STR_PAD_LEFT);
    }
}
