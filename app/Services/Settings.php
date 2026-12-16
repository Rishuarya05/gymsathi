<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Tenant;

/** Small per-gym flags and preferences stored as JSON on the gym row. */
final class Settings
{
    /** Change a setting of the signed-in user's gym. */
    public static function set(string $key, mixed $value): void
    {
        self::setFor(Tenant::id(), [$key => $value]);
        Tenant::refresh();
    }

    /** All settings of any gym (also works from the scheduled job, where nobody is signed in). */
    public static function allFor(int $gymId): array
    {
        return json_decode((string) DB::value('SELECT settings FROM gyms WHERE id = ?', [$gymId]), true) ?: [];
    }

    /** Merge $values into a gym's settings. Reads the row fresh so other changes are not lost. */
    public static function setFor(int $gymId, array $values): void
    {
        DB::transaction(function () use ($gymId, $values) {
            $settings = json_decode((string) DB::value('SELECT settings FROM gyms WHERE id = ? FOR UPDATE', [$gymId]), true) ?: [];
            $changed = false;
            foreach ($values as $k => $v) {
                if (($settings[$k] ?? null) !== $v) {
                    $settings[$k] = $v;
                    $changed = true;
                }
            }
            if ($changed) {
                DB::update('gyms', ['settings' => json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)], 'id = ?', [$gymId]);
            }
        });
    }
}
