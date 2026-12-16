<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Tenant;

/** Offers the owner makes: percent off, rupees off, or free days. */
final class Offers
{
    /** Offers that can be used today. */
    public static function live(?int $gymId = null): array
    {
        return DB::fetchAll(
            'SELECT o.*, p.name AS plan_name FROM offers o LEFT JOIN membership_plans p ON p.id = o.plan_id AND p.gym_id = o.gym_id
              WHERE o.gym_id = ? AND o.is_active = 1 AND (o.starts_on IS NULL OR o.starts_on <= ?) AND (o.ends_on IS NULL OR o.ends_on >= ?)
              ORDER BY o.id DESC',
            [$gymId ?? Tenant::id(), today(), today()]
        );
    }

    public static function usable(int $id, int $planId): ?array
    {
        foreach (self::live() as $o) {
            if ((int) $o['id'] === $id && ($o['plan_id'] === null || (int) $o['plan_id'] === $planId)) {
                return $o;
            }
        }
        return null;
    }

    /** Whole rupees off the plan price (never the joining fee). */
    public static function discount(array $offer, float $price): float
    {
        return match ($offer['kind']) {
            'percent' => min($price, round($price * (float) $offer['value'] / 100)),
            'flat'    => min($price, (float) $offer['value']),
            default   => 0.0,
        };
    }

    public static function label(array $offer): string
    {
        $v = (float) $offer['value'];
        return match ($offer['kind']) {
            'percent' => rtrim(rtrim(number_format($v, 2), '0'), '.') . '% off',
            'flat'    => money($v) . ' off',
            default   => (int) $v . ' ' . plural((int) $v, 'day') . ' free',
        };
    }
}
