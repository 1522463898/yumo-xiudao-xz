<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\Database;
use Daoyou\Domain\GameData;

/** 排行榜。 */
final class RankService
{
    public function board(string $type, int $page = 1, int $size = 50): array
    {
        [$page, $size, $offset] = \Daoyou\Support\Util::paging($page, $size);

        $orders = [
            'realm'  => 'realm DESC, stage DESC, exp DESC',
            'power'  => '(strength + physique + agility + spirit + sense) DESC, realm DESC',
            'tower'  => 'tower_best DESC, tower_floor DESC',
            'wealth' => 'spirit_stones DESC',
            'wins'   => 'wins DESC',
            'sect'   => 'sect_contribution DESC',
        ];
        $order = $orders[$type] ?? $orders['realm'];

        $rows = Database::fetchAll(
            'SELECT * FROM `dy_cultivators` ORDER BY ' . $order . ' LIMIT ' . $size . ' OFFSET ' . $offset
        );

        foreach ($rows as $i => &$row) {
            $row['rank'] = $offset + $i + 1;
            $row['realm_name'] = GameData::realmName((int) $row['realm'], (int) $row['stage']);
            $row['power'] = (new BattleService())->power($row);
        }
        unset($row);

        return ['list' => $rows, 'page' => $page, 'size' => $size, 'type' => $type];
    }

    /** 我的排名。 */
    public function mine(array $c): array
    {
        $all = Database::fetchAll(
            'SELECT id, realm, stage, exp, spirit_stones, tower_best, wins, sect_contribution,
                    (strength + physique + agility + spirit + sense) AS attr_sum
             FROM `dy_cultivators`'
        );

        $rankOf = static function (array $rows, callable $sort) use ($c): int {
            usort($rows, $sort);
            foreach ($rows as $i => $row) {
                if ((int) $row['id'] === (int) $c['id']) {
                    return $i + 1;
                }
            }
            return count($rows);
        };

        return [
            'realm'  => $rankOf($all, static fn (array $a, array $b): int =>
                ((int) $b['realm'] <=> (int) $a['realm'])
                ?: ((int) $b['stage'] <=> (int) $a['stage'])
                ?: ((int) $b['exp'] <=> (int) $a['exp'])),
            'tower'  => $rankOf($all, static fn (array $a, array $b): int => (int) $b['tower_best'] <=> (int) $a['tower_best']),
            'power'  => $rankOf($all, static fn (array $a, array $b): int => (int) $b['attr_sum'] <=> (int) $a['attr_sum']),
            'wealth' => $rankOf($all, static fn (array $a, array $b): int => (int) $b['spirit_stones'] <=> (int) $a['spirit_stones']),
            'wins'   => $rankOf($all, static fn (array $a, array $b): int => (int) $b['wins'] <=> (int) $a['wins']),
            'total'  => count($all),
        ];
    }
}
