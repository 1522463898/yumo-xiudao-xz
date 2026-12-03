<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Core\Setting;
use Daoyou\Support\Util;

/**
 * 丹药大赛（alchemy contest）、押注战（bet battle）与铭刻（inscriptions）。
 */
final class ContestService
{
    // ------------------------------------------------------------------
    // 丹药大赛
    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function contest(array $c): array
    {
        $contest = Database::fetch('SELECT * FROM `dy_alchemy_contests` WHERE contest_date = CURDATE() ORDER BY id DESC LIMIT 1');
        if ($contest === null) {
            $formula = Database::fetch('SELECT * FROM `dy_formulas` WHERE id = 1') ?? Database::fetch('SELECT * FROM `dy_formulas` ORDER BY id LIMIT 1');
            Database::insert('dy_alchemy_contests', [
                'title' => '每日炼丹大会 · ' . ($formula['name'] ?? '聚气丹'),
                'formula_id' => (int) $formula['id'],
                'contest_date' => date('Y-m-d'),
                'reward_first' => json_encode(['stones' => 2000, 'items' => [[33, 1]]], JSON_UNESCAPED_UNICODE),
                'reward_top' => json_encode(['stones' => 500, 'items' => [[14, 1]]], JSON_UNESCAPED_UNICODE),
            ]);
            $contest = Database::fetch('SELECT * FROM `dy_alchemy_contests` WHERE contest_date = CURDATE() ORDER BY id DESC LIMIT 1');
        }
        $contest['formula'] = Database::fetch('SELECT * FROM `dy_formulas` WHERE id = ?', [$contest['formula_id']]);
        $contest['mine'] = Database::fetch('SELECT * FROM `dy_alchemy_contest_entries` WHERE contest_id = ? AND cultivator_id = ?', [$contest['id'], $c['id']]);
        $contest['board'] = Database::fetchAll(
            'SELECT e.score, e.quality, c.name FROM `dy_alchemy_contest_entries` e INNER JOIN `dy_cultivators` c ON c.id = e.cultivator_id
             WHERE e.contest_id = ? ORDER BY e.score DESC LIMIT 20',
            [$contest['id']]
        );
        return $contest;
    }

    /** 提交一枚当日赛题丹药，按熟练度与运气评分。 */
    public function submit(array $c): array
    {
        $contest = $this->contest($c);
        if ($contest['mine'] !== null) {
            throw new ApiException('今日已提交过作品，明日再来');
        }
        $output = (int) ($contest['formula']['output_item_id'] ?? 0);
        $row = Database::fetch('SELECT * FROM `dy_inventory` WHERE cultivator_id = ? AND item_id = ? AND slot = "" AND quantity > 0 LIMIT 1', [$c['id'], $output]);
        if ($row === null) {
            throw new ApiException('背包里没有赛题丹药「' . (ItemService::find($output)['name'] ?? '') . '」，先去炼一炉吧');
        }
        $stamina = new StaminaService();
        $stamina->spend($c, 'alchemy');
        (new CultivatorService())->consumeInventory($row, 1);

        $mastery = (new CraftService())->mastery((int) $c['id'], 'alchemy');
        $level = (int) ($mastery['level'] ?? 1);
        $qualities = ['凡品', '灵品', '玄品', '真品', '地品'];
        $roll = Util::random(0, 100) + $level * 4;
        $quality = $qualities[min(4, intdiv(max(0, $roll), 26))];
        $score = round(ItemService::qualityRank($quality) * 22 + Util::random(0, 25) + $level * 3 + (int) $c['luck'] * 0.5, 2);

        Database::insert('dy_alchemy_contest_entries', [
            'contest_id' => $contest['id'], 'cultivator_id' => $c['id'], 'quality' => $quality, 'score' => $score,
        ]);
        $formulaName = (string) ($contest['formula']['name'] ?? '');
        return ['quality' => $quality, 'score' => $score, 'message' => '你呈上了一炉【' . $quality . '】' . $formulaName . '，评分为 ' . $score . '。'];
    }

    /** 评奖（每日 cron 调用）：冠军与前十发放奖励。 */
    public function judge(): int
    {
        $contests = Database::fetchAll("SELECT * FROM `dy_alchemy_contests` WHERE status = 'open' AND contest_date < CURDATE()");
        $count = 0;
        foreach ($contests as $contest) {
            $entries = Database::fetchAll('SELECT * FROM `dy_alchemy_contest_entries` WHERE contest_id = ? ORDER BY score DESC LIMIT 10', [$contest['id']]);
            foreach ($entries as $i => $entry) {
                $reward = Util::json($i === 0 ? $contest['reward_first'] : $contest['reward_top']);
                $attachments = array_map(static fn (array $it): array => ['item_id' => (int) $it[0], 'quantity' => (int) $it[1]], $reward['items'] ?? []);
                SocialService::systemMail((int) $entry['cultivator_id'], '炼丹大会 · ' . $contest['title'], sprintf('你的作品获得第 %d 名（%s，评分 %s）。', $i + 1, $entry['quality'], $entry['score']), $attachments);
                if (!empty($reward['stones'])) {
                    (new CultivatorService())->gainStones((int) $entry['cultivator_id'], (int) $reward['stones']);
                }
                $count++;
            }
            Database::execute('UPDATE `dy_alchemy_contests` SET status = "judged" WHERE id = ?', [$contest['id']]);
        }
        return $count;
    }

    // ------------------------------------------------------------------
    // 押注战
    // ------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    public function betBattles(array $c): array
    {
        $this->settleBets();
        $rows = Database::fetchAll('SELECT * FROM `dy_bet_battles` WHERE created_at >= CURDATE() ORDER BY id DESC LIMIT 10');
        $mine = Database::fetchAll('SELECT * FROM `dy_bet_bets` WHERE cultivator_id = ? AND battle_id IN (SELECT id FROM `dy_bet_battles` WHERE created_at >= CURDATE())', [$c['id']]);
        $myBets = [];
        foreach ($mine as $b) {
            $myBets[(int) $b['battle_id']] = $b;
        }
        $pool = Database::fetchAll('SELECT battle_id, side, COALESCE(SUM(amount),0) AS total FROM `dy_bet_bets` WHERE battle_id IN (SELECT id FROM `dy_bet_battles` WHERE created_at >= CURDATE()) GROUP BY battle_id, side');
        $pools = [];
        foreach ($pool as $p) {
            $pools[(int) $p['battle_id']][(string) $p['side']] = (int) $p['total'];
        }
        $out = [];
        foreach ($rows as $row) {
            $row['result'] = Util::json($row['result'] ?? null);
            $row['settled'] = (int) $row['settled'];
            $row['my_bet'] = $myBets[(int) $row['id']] ?? null;
            $row['pool'] = ['red' => $pools[(int) $row['id']]['red'] ?? 0, 'blue' => $pools[(int) $row['id']]['blue'] ?? 0];
            $row['odds'] = $this->odds($row['pool']);
            $out[] = $row;
        }
        if (count($out) < 3) {
            for ($i = count($out); $i < 3; $i++) {
                $out[] = $this->createBetBattle();
            }
        }
        return $out;
    }

    public function createBetBattle(): array
    {
        $players = Database::fetchAll('SELECT id, name FROM `dy_cultivators` WHERE last_active_at > DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY RAND() LIMIT 2');
        if (count($players) < 2) {
            $pool = ['游方散修', '无名剑客', '青石道人', '白芦刀客', '落霞散人', '卖药郎', '听雨楼主', '云台修士', '北岭樵夫', '断桥琴师'];
            shuffle($pool);
            $players = [['id' => 0, 'name' => $pool[0]], ['id' => 0, 'name' => $pool[1]]];
        }
        $id = Database::insert('dy_bet_battles', [
            'red_id' => $players[0]['id'], 'blue_id' => $players[1]['id'],
            'red_name' => $players[0]['name'], 'blue_name' => $players[1]['name'],
        ]);
        return Database::fetch('SELECT * FROM `dy_bet_battles` WHERE id = ?', [$id]);
    }

    public function bet(array $c, int $battleId, string $side, int $amount): array
    {
        if (!in_array($side, ['red', 'blue'], true)) {
            throw new ApiException('请选择押注红方或蓝方');
        }
        $battle = Database::fetch('SELECT * FROM `dy_bet_battles` WHERE id = ?', [$battleId]);
        if ($battle === null) {
            throw new ApiException('战局不存在');
        }
        if ((int) $battle['settled'] === 1) {
            throw new ApiException('这场战局已经结束了');
        }
        if ((int) $battle['red_id'] === (int) $c['id'] || (int) $battle['blue_id'] === (int) $c['id']) {
            throw new ApiException('对局双方不能押注自己的比赛');
        }
        $amount = max(10, min(10000, $amount));
        if ((int) $c['spirit_stones'] < $amount) {
            throw new ApiException('灵石不足');
        }
        $exists = Database::fetch('SELECT id FROM `dy_bet_bets` WHERE battle_id = ? AND cultivator_id = ?', [$battleId, $c['id']]);
        if ($exists !== null) {
            throw new ApiException('你已经在这一局下过注了');
        }
        (new CultivatorService())->gainStones((int) $c['id'], -$amount);
        Database::insert('dy_bet_bets', ['battle_id' => $battleId, 'cultivator_id' => $c['id'], 'side' => $side, 'amount' => $amount]);
        return ['message' => "你押了 {$amount} 灵石在" . ($side === 'red' ? '红方' : '蓝方') . '。'];
    }

    /** 结算超过 10 分钟的战局（cron 与列表读取时调用）。 */
    public function settleBets(): int
    {
        $battles = Database::fetchAll('SELECT * FROM `dy_bet_battles` WHERE settled = 0 AND created_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE) LIMIT 20');
        $count = 0;
        foreach ($battles as $battle) {
            $red = Database::fetch('SELECT * FROM `dy_cultivators` WHERE id = ?', [$battle['red_id']]);
            $blue = Database::fetch('SELECT * FROM `dy_cultivators` WHERE id = ?', [$battle['blue_id']]);
            $service = new BattleService();
            if ($red !== null && $blue !== null) {
                $redUnit = $service->playerUnit($red);
                $blueUnit = $service->playerUnit($blue);
                $blueUnit['is_enemy'] = true;
            } else {
                $level = Util::random(3, 12);
                $redUnit = \Daoyou\Domain\EnemyFactory::make($battle['red_name'], $level, '金', ['is_enemy' => false]);
                $blueUnit = \Daoyou\Domain\EnemyFactory::make($battle['blue_name'], $level + Util::random(-1, 1), '火');
            }
            $result = \Daoyou\Domain\Battle::fight($redUnit, $blueUnit);
            $redWins = (bool) $result['victory'];
            $winnerSide = $redWins ? 'red' : 'blue';
            $winnerId = $redWins ? (int) $battle['red_id'] : (int) $battle['blue_id'];

            $bets = Database::fetchAll('SELECT * FROM `dy_bet_bets` WHERE battle_id = ?', [$battle['id']]);
            $pool = array_sum(array_column($bets, 'amount'));
            $winSide = array_sum(array_map(static fn (array $b): int => $b['side'] === $winnerSide ? (int) $b['amount'] : 0, $bets));
            $prize = (int) floor($pool * 0.9);
            foreach ($bets as $bet) {
                $payout = 0;
                if ($bet['side'] === $winnerSide && $winSide > 0) {
                    $payout = (int) floor($prize * ((int) $bet['amount'] / $winSide));
                }
                Database::execute('UPDATE `dy_bet_bets` SET payout = ?, settled = 1 WHERE id = ?', [$payout, $bet['id']]);
                if ($payout > 0) {
                    (new CultivatorService())->gainStones((int) $bet['cultivator_id'], $payout);
                }
            }
            Database::execute('UPDATE `dy_bet_battles` SET winner_id = ?, result = ?, settled = 1 WHERE id = ?', [
                $winnerId, json_encode(['victory' => $redWins, 'rounds' => $result['rounds'], 'red' => $result['attacker'], 'blue' => $result['defender']], JSON_UNESCAPED_UNICODE), $battle['id'],
            ]);
            RumorService::publish('arena', sprintf('押注战：%s 与 %s 一战，%s 胜出，%d 位道友押中了结果。', $battle['red_name'], $battle['blue_name'], $redWins ? $battle['red_name'] : $battle['blue_name'], count(array_filter($bets, static fn (array $b): bool => $b['side'] === $winnerSide))));
            $count++;
        }
        return $count;
    }

    /** @param array{red: int, blue: int} $pool */
    private function odds(array $pool): array
    {
        $red = max(1, (int) ($pool['red'] ?? 0));
        $blue = max(1, (int) ($pool['blue'] ?? 0));
        $total = $red + $blue;
        return [
            'red'  => $red >= $total ? 1.9 : round(max(1.1, $total * 0.9 / $red), 2),
            'blue' => $blue >= $total ? 1.9 : round(max(1.1, $total * 0.9 / $blue), 2),
        ];
    }

    // ------------------------------------------------------------------
    // 铭刻
    // ------------------------------------------------------------------

    /** 可用于铭刻的材料及其每份提供的「份数」。 */
    public function inscriptionMaterials(array $c): array
    {
        $shares = [10, 60, 200, 600, 2000, 10000, 40000, 200000];
        $tenths = ['ore' => 10, 'monster' => 12, 'aux' => 15, 'liquid' => 25, 'gem' => 25, 'core' => 25, 'herb' => 15];
        $rows = Database::fetchAll(
            "SELECT it.*, SUM(i.quantity) AS quantity FROM `dy_inventory` i INNER JOIN `dy_items` it ON it.id = i.item_id
             WHERE i.cultivator_id = ? AND i.slot = '' AND it.type = 'material' GROUP BY it.id ORDER BY it.quality DESC",
            [$c['id']]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'item_id' => (int) $r['id'], 'name' => $r['name'], 'quality' => $r['quality'], 'subtype' => $r['subtype'], 'quantity' => (int) $r['quantity'],
                'shares' => (int) (($shares[ItemService::qualityRank((string) $r['quality'])] ?? 10) * ($tenths[$r['subtype']] ?? 10) / 10),
            ];
        }
        return $out;
    }

    /** 为装备附加一条随机词条。第 n 次铭刻需要 100×n 份。 */
    public function inscribe(array $c, int $inventoryId, int $materialItemId): array
    {
        $inv = Database::fetch(
            'SELECT i.*, it.type, it.name FROM `dy_inventory` i INNER JOIN `dy_items` it ON it.id = i.item_id WHERE i.id = ? AND i.cultivator_id = ?',
            [$inventoryId, $c['id']]
        );
        if ($inv === null || !in_array((string) $inv['type'], ['weapon', 'armor', 'accessory'], true)) {
            throw new ApiException('只能铭刻法器、护甲与饰品');
        }
        $material = null;
        foreach ($this->inscriptionMaterials($c) as $m) {
            if ($m['item_id'] === $materialItemId) {
                $material = $m;
            }
        }
        if ($material === null) {
            throw new ApiException('背包中没有这种铭刻材料');
        }
        $times = (int) Database::value('SELECT COUNT(*) FROM `dy_inscriptions` WHERE inventory_id = ?', [$inventoryId]);
        $required = 100 * ($times + 1);
        $units = (int) ceil($required / max(1, $material['shares']));
        if ($material['quantity'] < $units) {
            throw new ApiException("材料不足：第 " . ($times + 1) . ' 次铭刻需要 ' . $units . ' 份' . $material['name']);
        }
        $stamina = new StaminaService();
        $stamina->spend($c, 'inscribe');

        $materialRows = Database::fetchAll('SELECT * FROM `dy_inventory` WHERE cultivator_id = ? AND item_id = ? AND slot = "" ORDER BY id', [$c['id'], $materialItemId]);
        $left = $units;
        $cultivator = new CultivatorService();
        foreach ($materialRows as $mrow) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, (int) $mrow['quantity']);
            $cultivator->consumeInventory($mrow, $take);
            $left -= $take;
        }

        $props = Util::json($inv['props'] ?? null);
        $scale = 1 + $times * 0.5 + ItemService::qualityRank((string) $material['quality']) * 0.25;
        $table = [
            ['attack', (int) round(Util::random(2, 5) * $scale)],
            ['defense', (int) round(Util::random(2, 5) * $scale)],
            ['hp', (int) round(Util::random(15, 40) * $scale)],
            ['speed', (int) round(Util::random(1, 3) * $scale)],
            ['crit', round(Util::random(5, 15) / 1000 * $scale, 3)],
            ['spirit', (int) round(Util::random(1, 4) * $scale)],
        ];
        [$prop, $value] = $table[array_rand($table)];
        $props[$prop] = round((float) ($props[$prop] ?? 0) + (float) $value, 3);
        Database::execute('UPDATE `dy_inventory` SET props = ? WHERE id = ?', [json_encode($props, JSON_UNESCAPED_UNICODE), $inventoryId]);
        Database::insert('dy_inscriptions', [
            'cultivator_id' => $c['id'], 'inventory_id' => $inventoryId, 'prop' => $prop, 'value' => $value, 'shares' => $required,
        ]);
        return [
            'prop' => $prop, 'value' => $value, 'shares' => $required, 'times' => $times + 1,
            'message' => sprintf('铭刻成功：%s 获得「%s」。', $inv['name'], ItemService::propText([$prop => $value])),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function inscriptionLogs(int $cid): array
    {
        return Database::fetchAll('SELECT * FROM `dy_inscriptions` WHERE cultivator_id = ? ORDER BY id DESC LIMIT 30', [$cid]);
    }

    /** 每日重置围猎次数等（由 cron 调用）。 */
    public function dailyReset(): void
    {
        Database::execute('UPDATE `dy_cultivators` SET hunt_attacks = ?', [Setting::int('hunt_attacks_daily', 3)]);
        (new HuntService())->resetBosses();
        $this->judge();
        $this->settleBets();
    }
}
