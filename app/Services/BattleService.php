<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Core\Setting;
use Daoyou\Domain\Battle;
use Daoyou\Domain\Cultivation;
use Daoyou\Domain\EnemyFactory;
use Daoyou\Domain\GameData;
use Daoyou\Domain\Stats;
use Daoyou\Support\Util;

/** 战斗：野外、论剑、镇妖塔、秘境。 */
final class BattleService
{
    /** 组装玩家战斗单位。 */
    public function playerUnit(array $c): array
    {
        $cultivator = new CultivatorService();
        $equipment = $cultivator->equipment($c);
        $technique = !empty($c['technique_id']) ? Database::fetch('SELECT * FROM `dy_techniques` WHERE id = ?', [$c['technique_id']]) : null;
        $skills = Database::fetchAll('SELECT * FROM `dy_skills` WHERE cultivator_id = ? ORDER BY id', [$c['id']]);
        $beast = Database::fetch('SELECT * FROM `dy_beasts` WHERE cultivator_id = ? AND active = 1 LIMIT 1', [$c['id']]);

        $unit = Stats::toCombatUnit($c, $equipment, $technique, $skills, $beast ? [$beast] : []);
        $unit['level'] = Cultivation::level((int) $c['realm'], (int) $c['stage']);

        foreach ($cultivator->activeBuffs($c) as $buff) {
            $unit['attack'] = (int) round($unit['attack'] * (1 + (float) ($buff['attack'] ?? 0)));
            $unit['speed']  = (int) round($unit['speed'] + (float) ($buff['speed'] ?? 0));
        }
        return $unit;
    }

    /** 野外战斗。 */
    public function pve(array $c, string $area = ''): array
    {
        $level = Cultivation::level((int) $c['realm'], (int) $c['stage']);
        $enemy = EnemyFactory::wild($level, (int) $c['luck']);
        (new StaminaService())->spend($c, 'wild_search');
        $player = $this->playerUnit($c);
        $result = Battle::fight($player, $enemy);

        $victory = (bool) $result['victory'];
        $exp = Cultivation::battleExp($level, $victory);
        $stones = $victory ? (int) round(15 + $level * 9 + (int) $c['luck'] * 0.8) : 0;

        $drops = [];
        if ($victory && !empty($enemy['template']['drops'])) {
            $dropChance = 0.35 + (int) $c['luck'] * 0.005;
            foreach ($enemy['template']['drops'] as [$itemId, $min, $max]) {
                if (mt_rand(1, 100) <= (int) round($dropChance * 100)) {
                    $qty = random_int($min, $max);
                    $drops[] = ['item_id' => $itemId, 'quantity' => $qty];
                    (new CultivatorService())->giveItem((int) $c['id'], $itemId, $qty);
                }
            }
            if ($drops === [] && mt_rand(1, 100) <= 45) {
                $drops[] = ['item_id' => 17, 'quantity' => 2];
                (new CultivatorService())->giveItem((int) $c['id'], 17, 2);
            }
        }

        $this->finish($c, $player, $result, 'pve', $exp, $stones, $victory);
        $this->dropLog($drops);

        return [
            'victory'  => $victory,
            'result'   => $result,
            'exp'      => $exp,
            'stones'   => $stones,
            'drops'    => $drops,
            'message'  => $victory
                ? '你击败了 ' . $enemy['name'] . '，获得 ' . $exp . ' 修为、' . $stones . ' 灵石。'
                : '你不敌 ' . $enemy['name'] . '，狼狈逃回洞府。',
        ];
    }

    /** 论剑（切磋，不损耗）。 */
    public function arena(array $c, int $opponentId): array
    {
        if ($opponentId === (int) $c['id']) {
            throw new ApiException('不能与自己切磋');
        }
        $opponent = Database::fetch('SELECT * FROM `dy_cultivators` WHERE id = ?', [$opponentId]);
        if ($opponent === null) {
            throw new ApiException('找不到这位道友');
        }

        $player = $this->playerUnit($c);
        $enemy = $this->playerUnit($opponent);
        $enemy['is_enemy'] = true;
        $result = Battle::fight($player, $enemy);

        $victory = (bool) $result['victory'];
        $exp = $victory ? 120 : 40;
        $stones = $victory ? 60 : 0;

        $this->finish($c, $player, $result, 'arena', $exp, $stones, $victory, $opponent);
        (new ProgressService())->record((int) $c['id'], 'battle', 1, (int) ($c['sect_id'] ?? 0));

        return [
            'victory' => $victory,
            'result'  => $result,
            'exp'     => $exp,
            'stones'  => $stones,
            'opponent' => ['id' => $opponent['id'], 'name' => $opponent['name']],
            'message' => $victory
                ? '你与 ' . $opponent['name'] . ' 切磋，略胜一筹。'
                : '你与 ' . $opponent['name'] . ' 切磋，落了下风。',
        ];
    }

    /** 镇妖塔。 */
    public function tower(array $c, int $floor): array
    {
        $maxAttempts = Setting::int('tower_daily_attempts', 5);
        if ((int) $c['tower_attempts'] <= 0) {
            throw new ApiException('今日镇妖塔的挑战次数已经用完');
        }
        $next = (int) $c['tower_best'] + 1;
        if ($floor !== $next) {
            throw new ApiException('只能挑战下一层：第 ' . $next . ' 层');
        }
        if ($floor > 99) {
            throw new ApiException('镇妖塔已经没有更高的层数了');
        }

        $enemy = EnemyFactory::tower($floor);
        $player = $this->playerUnit($c);
        $result = Battle::fight($player, $enemy);
        $victory = (bool) $result['victory'];

        Database::execute('UPDATE `dy_cultivators` SET tower_attempts = tower_attempts - 1 WHERE id = ?', [$c['id']]);

        $exp = $victory ? 150 + $floor * 40 : 60;
        $stones = $victory ? 40 + $floor * 15 : 0;
        $rewards = [];
        if ($victory) {
            Database::execute(
                'UPDATE `dy_cultivators` SET tower_best = ?, tower_floor = ? WHERE id = ?',
                [$floor, $floor, $c['id']]
            );
            if ($floor % 5 === 0) {
                $bonus = $floor % 10 === 0 ? 21 : 18;
                $rewards[] = ['item_id' => $bonus, 'quantity' => max(1, intdiv($floor, 5))];
                (new CultivatorService())->giveItem((int) $c['id'], $bonus, max(1, intdiv($floor, 5)));
            }
        }

        $this->finish($c, $player, $result, 'tower', $exp, $stones, $victory, null, ['floor' => $floor]);
        Database::insert('dy_tower_runs', [
            'cultivator_id' => $c['id'],
            'floor'         => $floor,
            'victory'       => $victory ? 1 : 0,
            'rewards'       => json_encode(['exp' => $exp, 'stones' => $stones, 'items' => $rewards], JSON_UNESCAPED_UNICODE),
        ]);
        (new ProgressService())->record((int) $c['id'], 'tower', 1, (int) ($c['sect_id'] ?? 0));
        HookService::event((int) $c['id'], 'tower', 1, ['floor' => $victory ? $floor : 0]);

        return [
            'victory' => $victory,
            'result'  => $result,
            'exp'     => $exp,
            'stones'  => $stones,
            'floor'   => $floor,
            'rewards' => $rewards,
            'message' => $victory
                ? '你闯过镇妖塔第 ' . $floor . ' 层。'
                : '你在镇妖塔第 ' . $floor . ' 层败下阵来。',
        ];
    }

    /**
     * 自定义对敌战斗（围猎 / 魔潮 / 剧情战 / 押注战）。
     * 调用方提供敌人和结算口径，这里只负责打、落库、更新气血。
     *
     * @param array<string, mixed> $meta 写入战报 result 的附加信息
     * @return array{victory: bool, result: array, player: array, damage: int}
     */
    public function fightNpc(array $c, array $enemy, string $type, array $meta = [], ?array $partyBonus = null): array
    {
        $player = $this->playerUnit($c);
        if ($partyBonus !== null) {
            $player['attack'] = (int) round($player['attack'] * (1 + (float) ($partyBonus['attack'] ?? 0)));
            $player['defense'] = (int) round($player['defense'] * (1 + (float) ($partyBonus['defense'] ?? 0)));
            $player['hp'] = (int) round($player['hp'] * (1 + (float) ($partyBonus['hp'] ?? 0)));
            $player['hp_max'] = (int) round($player['hp_max'] * (1 + (float) ($partyBonus['hp'] ?? 0)));
        }
        $result = Battle::fight($player, $enemy);
        $victory = (bool) $result['victory'];

        Database::execute(
            'UPDATE `dy_cultivators` SET hp = ?, qi = ?, battles = battles + 1, wins = wins + ?, last_active_at = NOW() WHERE id = ?',
            [max(1, (int) $result['attacker']['hp']), max(0, (int) $result['attacker']['qi']), $victory ? 1 : 0, $c['id']]
        );

        $damage = (int) ($enemy['hp'] - $result['defender']['hp']);
        $meta['damage'] = max(0, $damage);
        Database::insert('dy_battles', [
            'attacker_id'   => $c['id'],
            'defender_id'   => null,
            'attacker_name' => $c['name'],
            'defender_name' => $enemy['name'],
            'type'          => $type,
            'winner_id'     => $victory ? $c['id'] : null,
            'result'        => json_encode([
                'victory'  => $victory,
                'rounds'   => $result['rounds'],
                'attacker' => $result['attacker'],
                'defender' => $result['defender'],
                'exp'      => 0,
                'stones'   => 0,
            ] + $meta, JSON_UNESCAPED_UNICODE),
            'report'        => implode("\n", $result['log']),
            'seed'          => $result['seed'],
        ]);

        return ['victory' => $victory, 'result' => $result, 'player' => $player, 'damage' => max(0, $damage)];
    }

    /** 战后结算。 */
    private function finish(
        array $c,
        array $player,
        array $result,
        string $type,
        int $exp,
        int $stones,
        bool $victory,
        ?array $opponent = null,
        array $extra = []
    ): int {
        $cultivator = new CultivatorService();
        $cultivator->gainExp($c, $exp, $type === 'arena' ? '论剑' : '战斗');
        $cultivator->gainStones((int) $c['id'], $stones);

        Database::execute(
            'UPDATE `dy_cultivators` SET hp = ?, qi = ?, battles = battles + 1, wins = wins + ?, last_active_at = NOW() WHERE id = ?',
            [
                max(1, (int) $result['attacker']['hp']),
                max(0, (int) $result['attacker']['qi']),
                $victory ? 1 : 0,
                $c['id'],
            ]
        );

        return Database::insert('dy_battles', [
            'attacker_id'   => $c['id'],
            'defender_id'   => $opponent['id'] ?? null,
            'attacker_name' => $c['name'],
            'defender_name' => $opponent['name'] ?? $result['defender']['name'],
            'type'          => $type,
            'winner_id'     => $victory ? $c['id'] : ($opponent['id'] ?? null),
            'result'        => json_encode([
                'victory' => $result['victory'],
                'rounds'  => $result['rounds'],
                'attacker' => $result['attacker'],
                'defender' => $result['defender'],
                'exp' => $exp,
                'stones' => $stones,
            ] + $extra, JSON_UNESCAPED_UNICODE),
            'report'        => implode("\n", $result['log']),
            'seed'          => $result['seed'],
        ]);

        $battleId = (int) Database::pdo()->lastInsertId();
        HookService::event((int) $c['id'], $type === 'arena' ? 'arena' : 'battle', $victory ? 1 : 0, ['type' => $type, 'victory' => $victory]);
        if ($type === 'arena' && $victory && $opponent !== null && mt_rand(1, 100) <= 40) {
            RumorService::publish('arena', sprintf('%s 与 %s 在演武场切磋，%s 略胜一筹。', $c['name'], $opponent['name'], $c['name']));
        }

        return $battleId;
    }

    /** @param array<int, array<string, int>> $drops */
    private function dropLog(array $drops): void
    {
        if ($drops === []) {
            return;
        }
        $names = [];
        foreach ($drops as $drop) {
            $item = ItemService::find((int) $drop['item_id']);
            $names[] = ($item['name'] ?? '未知') . '×' . $drop['quantity'];
        }
        Database::insert('dy_cultivation_logs', [
            'cultivator_id' => 0,
            'action'        => 'drop',
            'exp_gained'    => 0,
            'detail'        => '战利品：' . implode('、', $names),
        ]);
    }

    /** 战报列表。 */
    public function records(int $cid, int $page = 1, int $size = 20): array
    {
        [$page, $size, $offset] = Util::paging($page, $size);
        $rows = Database::fetchAll(
            'SELECT id, type, attacker_name, defender_name, winner_id, created_at,
                    JSON_EXTRACT(result, "$.victory") AS victory, JSON_EXTRACT(result, "$.rounds") AS rounds
             FROM `dy_battles` WHERE attacker_id = ? ORDER BY id DESC LIMIT ' . $size . ' OFFSET ' . $offset,
            [$cid]
        );
        $total = (int) (Database::value('SELECT COUNT(*) FROM `dy_battles` WHERE attacker_id = ?', [$cid]) ?? 0);
        return ['list' => $rows, 'total' => $total, 'page' => $page, 'size' => $size];
    }

    /** 战报详情。 */
    public function record(int $cid, int $battleId): array
    {
        $row = Database::fetch('SELECT * FROM `dy_battles` WHERE id = ? AND attacker_id = ?', [$battleId, $cid]);
        if ($row === null) {
            throw new ApiException('战报不存在');
        }
        $row['result'] = Util::json($row['result']);
        $row['report'] = $row['report'] ? explode("\n", (string) $row['report']) : [];
        return $row;
    }

    /** 按名搜索道友。 */
    public function search(string $keyword): array
    {
        $keyword = Util::cleanText($keyword, 20);
        if ($keyword === '') {
            return [];
        }
        return Database::fetchAll(
            'SELECT id, name, realm, stage, wins, spirit_root FROM `dy_cultivators`
             WHERE name LIKE ? ORDER BY realm DESC, stage DESC LIMIT 20',
            ['%' . $keyword . '%']
        );
    }

    /** 论剑对手：按战力相近推荐，附带在线状态。 */
    public function opponents(array $c, int $limit = 10): array
    {
        $power = $this->power($c);
        $rows = Database::fetchAll(
            'SELECT c.id, c.name, c.realm, c.stage, c.wins, c.spirit_root, c.last_active_at,
                    (SELECT COUNT(*) FROM `dy_presence` p WHERE p.cultivator_id = c.id AND p.updated_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)) AS online
             FROM `dy_cultivators` c WHERE c.id <> ? ORDER BY ABS((c.realm * 4 + c.stage) - ?) , c.wins DESC LIMIT ' . max(1, min(50, $limit)),
            [(int) $c['id'], (int) $c['realm'] * 4 + (int) $c['stage']]
        );
        foreach ($rows as &$row) {
            $row['online'] = (int) $row['online'] === 1;
            $row['realm_name'] = GameData::realmName((int) $row['realm'], (int) $row['stage']);
            $row['power'] = (int) round($power * (0.7 + ((int) $row['wins'] % 7) * 0.1));
        }
        unset($row);
        return ['power' => $power, 'list' => $rows];
    }

    /** 战力评估（用于排行榜与对手选择）。 */
    public function power(array $c): int
    {
        $stats = Stats::compute($c, (new CultivatorService())->equipment($c));
        return (int) round(
            $stats['attack'] * 2.2 + $stats['defense'] * 1.6 + $stats['hp_max'] * 0.35
            + $stats['speed'] * 2 + $stats['crit'] * 500
        );
    }
}
