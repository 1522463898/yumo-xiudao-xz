<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Core\Setting;

/**
 * 气力（上游 Qi）：上限 240，每 6 分钟自然恢复 1 点，各类行动消耗。
 * 气力按「最后结算时间」惰性恢复，读取时计算，消耗时落库。
 */
final class StaminaService
{
    public const RESTORE_INTERVAL_SECONDS = 360;

    /** 各行动消耗（取自上游 qi/config.ts 的 QI_ACTION_COSTS）。 */
    public const COSTS = [
        'dungeon_start'       => 50,
        'exorcism_start'      => 40,
        'wild_search'         => 2,
        'retreat'             => 4,
        'breakthrough'       => 20,
        'alchemy'             => 1,
        'forge'               => 7,
        'enlighten'           => 1,
        'inscribe'            => 1,
        'black_market_entry'  => 5,
        'hunt'                => 10,
        'body_train'          => 2,
        'inn'                 => 0,
    ];

    public function max(array $c): int
    {
        return max(1, Setting::int('stamina_max', 240));
    }

    /** 当前气力（含自然恢复），并返回带 stamina 的修士副本。 */
    public function current(array &$c): int
    {
        $max = $this->max($c);
        $stamina = (int) ($c['stamina'] ?? $max);
        $at = $c['stamina_at'] ?? null;
        if ($at === null) {
            Database::execute('UPDATE `dy_cultivators` SET stamina = ?, stamina_at = NOW() WHERE id = ?', [$stamina, $c['id']]);
            $c['stamina_at'] = date('Y-m-d H:i:s');
            return min($max, $stamina);
        }
        $elapsed = time() - strtotime((string) $at);
        if ($elapsed < self::RESTORE_INTERVAL_SECONDS || $stamina >= $max) {
            return min($max, $stamina);
        }
        $regen = intdiv($elapsed, self::RESTORE_INTERVAL_SECONDS);
        $value = min($max, $stamina + $regen);
        $newAt = date('Y-m-d H:i:s', strtotime((string) $at) + $regen * self::RESTORE_INTERVAL_SECONDS);
        Database::execute('UPDATE `dy_cultivators` SET stamina = ?, stamina_at = ? WHERE id = ?', [$value, $newAt, $c['id']]);
        $c['stamina'] = $value;
        $c['stamina_at'] = $newAt;
        return $value;
    }

    /** 距下次恢复的秒数。 */
    public function nextIn(array $c): int
    {
        $at = $c['stamina_at'] ?? null;
        if ($at === null) {
            return 0;
        }
        $elapsed = time() - strtotime((string) $at);
        return max(0, self::RESTORE_INTERVAL_SECONDS - ($elapsed % self::RESTORE_INTERVAL_SECONDS));
    }

    /** 消耗气力，不足则抛错。 */
    public function spend(array &$c, string $action, ?int $custom = null): int
    {
        $cost = $custom ?? (self::COSTS[$action] ?? 0);
        if ($cost <= 0) {
            return $this->current($c);
        }
        $current = $this->current($c);
        if ($current < $cost) {
            throw new ApiException("气力不足：需要 {$cost} 点，当前 {$current} 点（每 6 分钟恢复 1 点，可用聚灵符补充）");
        }
        $left = $current - $cost;
        Database::execute('UPDATE `dy_cultivators` SET stamina = ? WHERE id = ?', [$left, $c['id']]);
        $c['stamina'] = $left;
        return $left;
    }

    /** 恢复气力（999 视为回满）。 */
    public function restore(array &$c, int $amount): int
    {
        $current = $this->current($c);
        $max = $this->max($c);
        $value = $amount >= 999 ? $max : min($max, $current + $amount);
        Database::execute('UPDATE `dy_cultivators` SET stamina = ? WHERE id = ?', [$value, $c['id']]);
        $c['stamina'] = $value;
        return $value;
    }
}
