<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Domain\GameData;
use Daoyou\Support\Util;

/** 炼丹与炼器。 */
final class CraftService
{
    /** @return array<int, array<string, mixed>> */
    public function formulas(): array
    {
        return array_map(static function (array $row): array {
            $row['materials'] = Util::json($row['materials']);
            return $row;
        }, Database::fetchAll('SELECT * FROM `dy_formulas` ORDER BY id'));
    }

    /** @return array<int, array<string, mixed>> */
    public function blueprints(): array
    {
        return array_map(static function (array $row): array {
            $row['materials'] = Util::json($row['materials']);
            return $row;
        }, Database::fetchAll('SELECT * FROM `dy_blueprints` ORDER BY id'));
    }

    /** @return array<string, mixed> */
    public function mastery(int $cultivatorId, string $craft): array
    {
        $row = Database::fetch(
            'SELECT * FROM `dy_craft_mastery` WHERE cultivator_id = ? AND craft = ?',
            [$cultivatorId, $craft]
        );
        if ($row === null) {
            Database::insert('dy_craft_mastery', [
                'cultivator_id' => $cultivatorId,
                'craft'         => $craft,
                'level'         => 0,
                'exp'           => 0,
                'success_count' => 0,
            ]);
            $row = Database::fetch(
                'SELECT * FROM `dy_craft_mastery` WHERE cultivator_id = ? AND craft = ?',
                [$cultivatorId, $craft]
            );
        }
        $row['next_level_exp'] = $this->expForLevel((int) $row['level'] + 1);
        return $row;
    }

    public function expForLevel(int $level): int
    {
        return (int) round(60 * pow($level, 1.8));
    }

    /** 炼丹。 */
    public function brew(array $c, int $formulaId): array
    {
        $formula = Database::fetch('SELECT * FROM `dy_formulas` WHERE id = ?', [$formulaId]);
        if ($formula === null) {
            throw new ApiException('丹方不存在');
        }
        $materials = Util::json($formula['materials']);
        $mastery = $this->mastery((int) $c['id'], 'alchemy');
        if ((int) $mastery['level'] < (int) $formula['mastery_req']) {
            throw new ApiException('丹道造诣不足，需要 ' . (int) $formula['mastery_req'] . ' 级');
        }
        foreach ($materials as $material) {
            $this->requireItem((int) $c['id'], (int) $material['item_id'], (int) $material['quantity']);
        }
        if ((int) $c['spirit_stones'] < (int) $formula['stone_cost']) {
            throw new ApiException('灵石不足');
        }
        (new StaminaService())->spend($c, 'alchemy');

        return Database::transaction(function () use ($c, $formula, $materials, $mastery): array {
            foreach ($materials as $material) {
                $this->consumeItem((int) $c['id'], (int) $material['item_id'], (int) $material['quantity']);
            }
            (new CultivatorService())->gainStones((int) $c['id'], -(int) $formula['stone_cost']);

            $chance = min(0.98, (float) $formula['base_success'] + (int) $mastery['level'] * 0.025 + (int) $c['spirit'] * 0.002);
            $success = mt_rand(1, 10000) <= (int) round($chance * 10000);
            $exp = (int) $formula['exp_reward'];
            $quantity = 0;
            $quality = '凡品';

            if ($success) {
                $quantity = random_int((int) $formula['output_min'], (int) $formula['output_max']);
                $quality = $this->rollQuality((int) $mastery['level']);
                for ($i = 0; $i < $quantity; $i++) {
                    (new CultivatorService())->giveItem((int) $c['id'], (int) $formula['output_item_id'], 1, ['quality' => $quality]);
                }
                $this->addMastery((int) $c['id'], 'alchemy', $exp, true);
                $exp = (int) round($exp * 1.3);
            } else {
                $this->addMastery((int) $c['id'], 'alchemy', intdiv($exp, 2), false);
                $exp = intdiv($exp, 2);
            }

            (new CultivatorService())->gainExp($c, $exp, $success ? '炼丹' : '炼丹失败');
            (new ProgressService())->record((int) $c['id'], 'alchemy', 1, (int) ($c['sect_id'] ?? 0));
            HookService::event((int) $c['id'], 'alchemy', 1);
            if ($success && ItemService::qualityRank($quality) >= 3 && mt_rand(1, 100) <= 50) {
                RumorService::publish('market', sprintf('%s 开炉得了一炉【%s】%s，香气飘出三条街。', $c['name'], $quality, $formula['name']));
            }

            return [
                'success'  => $success,
                'chance'   => round($chance, 4),
                'item'     => ItemService::find((int) $formula['output_item_id']),
                'quantity' => $quantity,
                'quality'  => $quality,
                'exp'      => $exp,
                'message'  => $success
                    ? '炉火渐熄，开炉得到「' . $formula['name'] . '」×' . $quantity . '（' . $quality . '）。'
                    : '炉火失控，一炉材料尽废，好歹长了些经验。',
            ];
        });
    }

    /** 炼器。 */
    public function forge(array $c, int $blueprintId): array
    {
        $blueprint = Database::fetch('SELECT * FROM `dy_blueprints` WHERE id = ?', [$blueprintId]);
        if ($blueprint === null) {
            throw new ApiException('器谱不存在');
        }
        $materials = Util::json($blueprint['materials']);
        $mastery = $this->mastery((int) $c['id'], 'forge');
        if ((int) $mastery['level'] < (int) $blueprint['mastery_req']) {
            throw new ApiException('器道造诣不足，需要 ' . (int) $blueprint['mastery_req'] . ' 级');
        }
        foreach ($materials as $material) {
            $this->requireItem((int) $c['id'], (int) $material['item_id'], (int) $material['quantity']);
        }
        if ((int) $c['spirit_stones'] < (int) $blueprint['stone_cost']) {
            throw new ApiException('灵石不足');
        }
        (new StaminaService())->spend($c, 'forge');

        return Database::transaction(function () use ($c, $blueprint, $materials, $mastery): array {
            foreach ($materials as $material) {
                $this->consumeItem((int) $c['id'], (int) $material['item_id'], (int) $material['quantity']);
            }
            (new CultivatorService())->gainStones((int) $c['id'], -(int) $blueprint['stone_cost']);

            $chance = min(0.98, (float) $blueprint['base_success'] + (int) $mastery['level'] * 0.03 + (int) $c['sense'] * 0.002);
            $success = mt_rand(1, 10000) <= (int) round($chance * 10000);
            $exp = (int) $blueprint['exp_reward'];
            $affixes = [];

            if ($success) {
                $affixes = $this->rollAffixes((int) $mastery['level']);
                (new CultivatorService())->giveItem((int) $c['id'], (int) $blueprint['output_item_id'], 1, $affixes);
                $this->addMastery((int) $c['id'], 'forge', $exp, true);
                $exp = (int) round($exp * 1.3);
            } else {
                $this->addMastery((int) $c['id'], 'forge', intdiv($exp, 2), false);
                $exp = intdiv($exp, 2);
            }

            (new CultivatorService())->gainExp($c, $exp, $success ? '炼器' : '炼器失败');
            (new ProgressService())->record((int) $c['id'], 'forge', 1, (int) ($c['sect_id'] ?? 0));
            HookService::event((int) $c['id'], 'forge', 1);
            if ($success && !empty($affixes['crit']) && (float) $affixes['crit'] >= 0.05 && mt_rand(1, 100) <= 50) {
                RumorService::publish('market', sprintf('%s 锻出了一件%s，锋芒毕露。', $c['name'], $blueprint['name']));
            }

            return [
                'success' => $success,
                'chance'  => round($chance, 4),
                'item'    => ItemService::find((int) $blueprint['output_item_id']),
                'affixes' => $affixes,
                'affix_text' => ItemService::propText($affixes),
                'exp'     => $exp,
                'message' => $success
                    ? '炉中金光一闪，' . $blueprint['name'] . '成形' . ($affixes ? '，附带：' . ItemService::propText($affixes) : '') . '。'
                    : '锤落偏了半分，这件器物废了。',
            ];
        });
    }

    private function addMastery(int $cid, string $craft, int $exp, bool $success): void
    {
        $row = $this->mastery($cid, $craft);
        $newExp = (int) $row['exp'] + max(0, $exp);
        $level = 0;
        while ($level < 9 && $newExp >= $this->expForLevel($level + 1)) {
            $level++;
        }
        Database::execute(
            'UPDATE `dy_craft_mastery` SET exp = ?, level = ?, success_count = success_count + ? WHERE cultivator_id = ? AND craft = ?',
            [$newExp, $level, $success ? 1 : 0, $cid, $craft]
        );
    }

    private function rollQuality(int $masteryLevel): string
    {
        $roll = mt_rand(1, 100);
        if ($roll <= 5 + $masteryLevel * 2) {
            return '玄品';
        }
        if ($roll <= 30 + $masteryLevel * 4) {
            return '灵品';
        }
        return '凡品';
    }

    /** @return array<string, float|int> */
    private function rollAffixes(int $masteryLevel): array
    {
        $pool = [
            ['attack', 3 + $masteryLevel, 8 + $masteryLevel * 2],
            ['defense', 2 + $masteryLevel, 6 + $masteryLevel * 2],
            ['hp', 20 + $masteryLevel * 10, 60 + $masteryLevel * 15],
            ['qi', 10 + $masteryLevel * 5, 30 + $masteryLevel * 10],
            ['crit', 0.01, 0.03],
            ['speed', 2 + $masteryLevel, 6 + $masteryLevel],
        ];
        shuffle($pool);
        $count = 1 + (mt_rand(1, 100) <= 30 + $masteryLevel * 5 ? 1 : 0) + ($masteryLevel >= 6 ? 1 : 0);
        $affixes = [];
        foreach (array_slice($pool, 0, $count) as [$key, $min, $max]) {
            if ($key === 'crit') {
                $affixes['crit'] = round($min + (mt_rand() / mt_getrandmax()) * ($max - $min), 3);
            } else {
                $affixes[$key] = (int) round($min + (mt_rand() / mt_getrandmax()) * ($max - $min));
            }
        }
        return $affixes;
    }

    public function countItem(int $cid, int $itemId): int
    {
        return (int) (Database::value(
            'SELECT COALESCE(SUM(quantity), 0) FROM `dy_inventory` WHERE cultivator_id = ? AND item_id = ? AND slot = ""',
            [$cid, $itemId]
        ) ?? 0);
    }

    /** 供其他服务调用：扣除材料。 */
    public function consumeItemPublic(int $cid, int $itemId, int $quantity): void
    {
        $this->requireItem($cid, $itemId, $quantity);
        $this->consumeItem($cid, $itemId, $quantity);
    }

    private function requireItem(int $cid, int $itemId, int $quantity): void
    {
        $have = $this->countItem($cid, $itemId);
        if ($have < $quantity) {
            $item = ItemService::find($itemId);
            throw new ApiException('材料不足：' . ($item['name'] ?? '未知') . "，需要 {$quantity} 个，现有 {$have} 个");
        }
    }

    private function consumeItem(int $cid, int $itemId, int $quantity): void
    {
        $rows = Database::fetchAll(
            'SELECT id, quantity FROM `dy_inventory` WHERE cultivator_id = ? AND item_id = ? AND slot = "" ORDER BY quantity ASC',
            [$cid, $itemId]
        );
        $left = $quantity;
        foreach ($rows as $row) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, (int) $row['quantity']);
            $left -= $take;
            if ($take >= (int) $row['quantity']) {
                Database::execute('DELETE FROM `dy_inventory` WHERE id = ?', [$row['id']]);
            } else {
                Database::execute('UPDATE `dy_inventory` SET quantity = quantity - ? WHERE id = ?', [$take, $row['id']]);
            }
        }
    }
}
