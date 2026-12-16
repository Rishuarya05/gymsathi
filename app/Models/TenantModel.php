<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Tenant;

/**
 * Base for every table that belongs to a gym.
 *
 * Every read and write here is automatically limited to the signed-in user's
 * gym. The gym id always comes from the session — never from a form or URL —
 * so one gym can never see or change another gym's data.
 */
abstract class TenantModel
{
    protected const TABLE = '';

    protected static function gymId(): int
    {
        return Tenant::id();
    }

    public static function find(int|string $id): ?array
    {
        return DB::fetch('SELECT * FROM `' . static::TABLE . '` WHERE id = ? AND gym_id = ?', [(int) $id, static::gymId()]);
    }

    public static function findOrFail(int|string $id): array
    {
        return static::find($id) ?? throw new HttpException(404);
    }

    /** @param string $where extra SQL condition using ? placeholders */
    public static function where(string $where = '1=1', array $params = [], string $order = 'id DESC', ?int $limit = null): array
    {
        $sql = 'SELECT * FROM `' . static::TABLE . "` WHERE gym_id = ? AND ({$where}) ORDER BY {$order}";
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, $limit);
        }
        return DB::fetchAll($sql, [static::gymId(), ...$params]);
    }

    public static function count(string $where = '1=1', array $params = []): int
    {
        return (int) DB::value('SELECT COUNT(*) FROM `' . static::TABLE . "` WHERE gym_id = ? AND ({$where})", [static::gymId(), ...$params]);
    }

    public static function create(array $data): int
    {
        $data['gym_id'] = static::gymId();
        return DB::insert(static::TABLE, $data);
    }

    public static function updateById(int|string $id, array $data): int
    {
        unset($data['gym_id'], $data['id']);
        return DB::update(static::TABLE, $data, 'id = ? AND gym_id = ?', [(int) $id, static::gymId()]);
    }
}
