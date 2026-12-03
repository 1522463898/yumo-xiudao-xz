<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\Database;
use Daoyou\Domain\GameData;
use Daoyou\Support\Util;

/** 物品工具。 */
final class ItemService
{
    /** 合并物品基础属性与锻造/洗练词条。 */
    public static function effectiveProps(array $row): array
    {
        $base = Util::json($row['base_props'] ?? null);
        $rolled = Util::json($row['props'] ?? null);
        $props = $base;
        foreach ($rolled as $key => $value) {
            if (is_numeric($value) && isset($props[$key]) && is_numeric($props[$key])) {
                $props[$key] = $props[$key] + $value;
            } else {
                $props[$key] = $value;
            }
        }
        return $props;
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM `dy_items` WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public static function findByCode(string $code): ?array
    {
        return Database::fetch('SELECT * FROM `dy_items` WHERE code = ?', [$code]);
    }

    public static function qualityRank(string $quality): int
    {
        return GameData::QUALITY_ORDER[$quality] ?? 0;
    }

    /** 把属性数组转成可读文本。 */
    public static function propText(array $props): string
    {
        $labels = [
            'attack'   => '攻击',
            'defense'  => '防御',
            'hp'       => '气血',
            'qi'       => '真元',
            'spirit'   => '灵力',
            'speed'    => '身法',
            'crit'     => '暴击',
            'recovery' => '回复',
        ];
        $parts = [];
        foreach ($props as $key => $value) {
            if (!isset($labels[$key]) || !is_numeric($value) || (float) $value == 0.0) {
                continue;
            }
            $label = $labels[$key];
            if (in_array($key, ['crit', 'recovery'], true)) {
                $parts[] = $label . ' +' . round((float) $value * 100, 1) . '%';
            } else {
                $parts[] = $label . ' +' . (int) $value;
            }
        }
        return implode('　', $parts);
    }

    /** 物品来源说明。 */
    public static function typeLabel(string $type): string
    {
        return [
            'weapon'    => '法器',
            'armor'     => '护甲',
            'accessory' => '饰品',
            'pill'      => '丹药',
            'material'  => '材料',
            'manual'    => '残卷',
            'talisman'  => '符箓',
            'seed'      => '种子',
            'beast'     => '灵兽',
        ][$type] ?? '杂物';
    }
}
