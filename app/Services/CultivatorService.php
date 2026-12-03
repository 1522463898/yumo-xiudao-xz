<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Domain\Cultivation;
use Daoyou\Domain\EnemyFactory;
use Daoyou\Domain\GameData;
use Daoyou\Domain\Stats;
use Daoyou\Support\Util;

/** 修士：创建、属性、背包、修炼、突破。 */
final class CultivatorService
{
    /** @return array<string, mixed> */
    public function create(int $userId, array $data): array
    {
        $name = Util::cleanText((string) ($data['name'] ?? ''), 20);
        if (mb_strlen($name) < 2) {
            throw new ApiException('道号至少两个字');
        }

        $gender = in_array($data['gender'] ?? '', ['男', '女'], true) ? $data['gender'] : '男';
        $element = (string) ($data['spirit_root'] ?? '金');
        if (!in_array($element, GameData::ELEMENTS, true)) {
            throw new ApiException('灵根不在五行之内');
        }

        $fates = GameData::FATES;
        $fate = null;
        if (!empty($data['fate_code'])) {
            $fate = GameData::fateByCode((string) $data['fate_code']);
        }
        if ($fate === null) {
            $fate = $fates[array_rand($fates)];
        }

        $technique = Database::fetch('SELECT * FROM `dy_techniques` WHERE id = ?', [(int) ($data['technique_id'] ?? 1)]);
        if ($technique === null) {
            $technique = Database::fetch('SELECT * FROM `dy_techniques` ORDER BY id LIMIT 1');
        }

        $exists = Database::fetch('SELECT id FROM `dy_cultivators` WHERE user_id = ? LIMIT 1', [$userId]);
        if ($exists !== null) {
            throw new ApiException('已经创建过角色了');
        }

        $id = Database::insert('dy_cultivators', [
            'user_id'       => $userId,
            'name'          => $name,
            'gender'        => $gender,
            'spirit_root'   => $element,
            'fate_code'     => $fate['code'],
            'fate_name'     => $fate['name'],
            'technique_id'  => $technique['id'],
            'hp'            => 120,
            'qi'            => 60,
            'spirit_stones' => 500,
            'extra'         => json_encode(['buffs' => [], 'breakthrough_bonus' => 0], JSON_UNESCAPED_UNICODE),
            'last_active_at' => Util::now(),
        ]);

        $starter = GameData::STARTER_SKILLS[$element] ?? GameData::STARTER_SKILLS['金'];
        Database::insert('dy_skills', [
            'cultivator_id' => $id,
            'name'          => $starter['name'],
            'element'       => $element,
            'quality'       => '凡品',
            'kind'          => $starter['kind'],
            'power'         => $starter['power'],
            'cost'          => $starter['cost'],
            'cooldown'      => $starter['cooldown'],
            'effect'        => $starter['effect'],
            'description'   => $starter['desc'],
            'source'        => 'init',
        ]);

        Database::insert('dy_skills', [
            'cultivator_id' => $id,
            'name'          => '回春诀',
            'element'       => '木',
            'quality'       => '凡品',
            'kind'          => 'heal',
            'power'         => 1.10,
            'cost'          => 8,
            'cooldown'      => 4,
            'effect'        => '',
            'description'   => '引木灵气护体，回复自身气血。',
            'source'        => 'init',
        ]);

        // 初始背包
        $starterItems = [
            [1, 1, ''],   // 桃木剑
            [6, 1, ''],   // 粗布道袍
            [12, 3, ''],  // 聚气丹
            [13, 2, ''],  // 回春丹
            [17, 5, ''],  // 灵草
            [25, 2, ''],  // 回灵符
        ];
        foreach ($starterItems as [$itemId, $qty, $slot]) {
            Database::insert('dy_inventory', [
                'cultivator_id' => $id,
                'item_id'       => $itemId,
                'quantity'      => $qty,
                'slot'          => $slot,
                'props'         => null,
            ]);
        }

        Database::insert('dy_cultivation_logs', [
            'cultivator_id' => $id,
            'action'        => 'create',
            'exp_gained'    => 0,
            'detail'        => '踏入仙途',
        ]);

        return Database::fetch('SELECT * FROM `dy_cultivators` WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed> */
    public function fullProfile(array $c): array
    {
        $equipment = $this->equipment($c);
        $technique = $c['technique_id'] ? Database::fetch('SELECT * FROM `dy_techniques` WHERE id = ?', [$c['technique_id']]) : null;
        $skills = Database::fetchAll('SELECT * FROM `dy_skills` WHERE cultivator_id = ? ORDER BY id', [$c['id']]);
        $beast = Database::fetch('SELECT * FROM `dy_beasts` WHERE cultivator_id = ? AND active = 1 LIMIT 1', [$c['id']]);
        $buffs = $this->activeBuffs($c);
        $stats = Stats::compute($c, $equipment, $technique, $beast ? [$beast] : []);

        foreach ($buffs as $buff) {
            $stats['attack'] = (int) round($stats['attack'] * (1 + (float) ($buff['attack'] ?? 0)));
            $stats['speed']  = (int) round($stats['speed'] + (float) ($buff['speed'] ?? 0));
        }

        $c['hp'] = max(0, min((int) $c['hp'], (int) $stats['hp_max']));
        $c['qi'] = max(0, min((int) $c['qi'], (int) $stats['qi_max']));
        $c['realm_name'] = GameData::REALMS[(int) $c['realm']] . GameData::STAGES[(int) $c['stage']];
        $c['exp_to_next'] = Cultivation::isMaxed((int) $c['realm'], (int) $c['stage']) ? 0 : Cultivation::expToNext((int) $c['realm'], (int) $c['stage']);
        $c['is_max_realm'] = Cultivation::isMaxed((int) $c['realm'], (int) $c['stage']);
        $c['fate_desc'] = GameData::fateByCode((string) $c['fate_code'])['desc'] ?? '';
        $c['root_desc'] = GameData::rootByElement((string) $c['spirit_root'])['desc'] ?? '';
        $c['extra'] = Util::json($c['extra'] ?? null);
        $stamina = new StaminaService();
        $c['stamina'] = $stamina->current($c);
        $c['stamina_max'] = $stamina->max($c);

        return [
            'cultivator' => $c,
            'stats'      => $stats,
            'power'      => (new BattleService())->power($c),
            'equipment'  => $equipment,
            'skills'     => $skills,
            'technique'  => $technique,
            'sect'       => $this->sect($c),
            'beast'      => $beast,
            'buffs'      => $buffs,
            'body'       => (new ProgressionService())->bodyStatus($c),
        ];
    }

    /** @return array<string, mixed> */
    public function sect(array $c): ?array
    {
        if (empty($c['sect_id'])) {
            return null;
        }
        $sect = Database::fetch('SELECT * FROM `dy_sects` WHERE id = ?', [$c['sect_id']]);
        if ($sect !== null) {
            $sect['rank'] = $c['sect_rank'];
            $sect['contribution'] = (int) $c['sect_contribution'];
        }
        return $sect;
    }

    /** @return array<string, array<string, mixed>> */
    public function equipment(array $c): array
    {
        $rows = Database::fetchAll(
            'SELECT i.*, it.name AS item_name, it.type, it.subtype, it.quality, it.level_req,
                    it.props AS base_props, it.description, it.element
             FROM `dy_inventory` i
             INNER JOIN `dy_items` it ON it.id = i.item_id
             WHERE i.cultivator_id = ? AND i.slot <> ""',
            [$c['id']]
        );
        $equipment = [];
        foreach ($rows as $row) {
            $row['effective_props'] = ItemService::effectiveProps($row);
            $equipment[$row['slot']] = $row;
        }
        return $equipment;
    }

    /** @return array<int, array<string, mixed>> */
    public function activeBuffs(array $c): array
    {
        $extra = Util::json($c['extra'] ?? null);
        $buffs = $extra['buffs'] ?? [];
        $now = time();
        $alive = [];
        foreach ((array) $buffs as $buff) {
            $expires = isset($buff['expires_at']) ? strtotime((string) $buff['expires_at']) : 0;
            if ($expires >= $now) {
                $alive[] = $buff;
            }
        }
        return $alive;
    }

    /** @return array<string, mixed> */
    public function setExtra(array $c, array $extra): array
    {
        Database::execute('UPDATE `dy_cultivators` SET extra = ? WHERE id = ?', [
            json_encode($extra, JSON_UNESCAPED_UNICODE),
            $c['id'],
        ]);
        return $extra;
    }

    /** @return array<string, mixed> */
    public function gainExp(array $c, int $exp, string $reason = ''): array
    {
        if ($exp <= 0) {
            return $c;
        }
        $maxed = Cultivation::isMaxed((int) $c['realm'], (int) $c['stage']);
        $cap = $maxed ? 0 : Cultivation::expToNext((int) $c['realm'], (int) $c['stage']);
        $newExp = $maxed ? (int) $c['exp'] : min($cap, (int) $c['exp'] + $exp);
        $capped = $newExp >= $cap && ! $maxed;

        Database::execute('UPDATE `dy_cultivators` SET exp = ? WHERE id = ?', [$newExp, $c['id']]);
        if ($reason !== '') {
            Database::insert('dy_cultivation_logs', [
                'cultivator_id' => $c['id'],
                'action'        => mb_substr($reason, 0, 20),
                'exp_gained'    => $exp,
                'detail'        => $reason,
            ]);
        }

        return ['exp' => $newExp, 'gained' => $exp, 'capped' => $capped, 'cultivator' => $c];
    }

    public function gainStones(int $cultivatorId, int $amount): void
    {
        if ($amount === 0) {
            return;
        }
        Database::execute('UPDATE `dy_cultivators` SET spirit_stones = GREATEST(0, spirit_stones + ?) WHERE id = ?', [$amount, $cultivatorId]);
    }

    public function addHpQi(array $c, int $hp, int $qi): void
    {
        Database::execute(
            'UPDATE `dy_cultivators` SET hp = GREATEST(0, hp + ?), qi = GREATEST(0, qi + ?) WHERE id = ?',
            [$hp, $qi, $c['id']]
        );
    }

    public function touch(int $id): void
    {
        Database::execute('UPDATE `dy_cultivators` SET last_active_at = NOW() WHERE id = ?', [$id]);
    }

    /** 打坐。 */
    public function cultivate(array $c, int $minutes): array
    {
        $minutes = max(1, min(180, $minutes));
        $technique = $c['technique_id'] ? Database::fetch('SELECT * FROM `dy_techniques` WHERE id = ?', [$c['technique_id']]) : null;
        $fortune = $this->todayFortune($c);
        $exp = (int) round(Cultivation::expPerMinute($c, $technique, $fortune) * $minutes);

        $result = $this->gainExp($c, $exp, '打坐' . $minutes . '分钟');
        $insight = 0;
        if (mt_rand(1, 100) <= 6 + (int) $c['sense'] / 5) {
            $insight = 1;
            Database::execute('UPDATE `dy_cultivators` SET insight = insight + 1 WHERE id = ?', [$c['id']]);
        }
        $this->touch($c['id']);
        HookService::event((int) $c['id'], 'cultivate', 1);

        return [
            'exp'      => $exp,
            'capped'   => $result['capped'],
            'insight'  => $insight,
            'fortune'  => $fortune['name'] ?? '平',
            'message'  => sprintf('你在洞府中静坐 %d 分钟，修为增加 %d 点。', $minutes, $exp),
        ];
    }

    /** 开始闭关。 */
    public function startRetreat(array $c, int $hours): array
    {
        if (!empty($c['retreat_until']) && strtotime((string) $c['retreat_until']) > time()) {
            throw new ApiException('你正在闭关之中');
        }
        $maxHours = max(1, \Daoyou\Core\Setting::int('retreat_max_hours', 12));
        $hours = max(1, min($maxHours, $hours));
        (new StaminaService())->spend($c, 'retreat');
        $started = Util::now();
        $until = date('Y-m-d H:i:s', time() + $hours * 3600);

        Database::execute(
            'UPDATE `dy_cultivators` SET retreat_started_at = ?, retreat_until = ?, retreat_hours = ?, retreat_base_exp = ? WHERE id = ?',
            [$started, $until, $hours, (int) $c['exp'], $c['id']]
        );

        return [
            'started_at' => $started,
            'until'      => $until,
            'hours'      => $hours,
            'message'    => "你封死洞门，开始闭关 {$hours} 个时辰。",
        ];
    }

    /** 结束闭关并结算。 */
    public function collectRetreat(array $c): array
    {
        if (empty($c['retreat_until'])) {
            throw new ApiException('你并未闭关');
        }
        if (strtotime((string) $c['retreat_until']) > time()) {
            throw new ApiException('闭关尚未结束，还需 ' . $this->humanLeft((int) strtotime((string) $c['retreat_until']) - time()));
        }
        $hours = max(1, (int) $c['retreat_hours']);
        $technique = $c['technique_id'] ? Database::fetch('SELECT * FROM `dy_techniques` WHERE id = ?', [$c['technique_id']]) : null;
        $gain = Cultivation::retreatGain($c, $technique, $hours, $this->todayFortune($c));
        $this->gainExp($c, $gain['exp'], '闭关' . $hours . '小时');

        if ($gain['insight'] > 0) {
            Database::execute('UPDATE `dy_cultivators` SET insight = insight + ? WHERE id = ?', [$gain['insight'], $c['id']]);
        }
        Database::execute(
            'UPDATE `dy_cultivators` SET retreat_started_at = NULL, retreat_until = NULL, retreat_hours = 0, age = age + ? WHERE id = ?',
            [max(1, intdiv($hours, 12)), $c['id']]
        );

        $this->logProgress($c, 'retreat');

        return [
            'exp'       => $gain['exp'],
            'insight'   => $gain['insight'],
            'message'   => "闭关结束，修为增加 {$gain['exp']} 点" . ($gain['insight'] > 0 ? "，并顿悟 {$gain['insight']} 次。" : '。'),
        ];
    }

    /** 突破境界。 */
    public function breakthrough(array $c): array
    {
        if (Cultivation::isMaxed((int) $c['realm'], (int) $c['stage'])) {
            throw new ApiException('已至渡劫圆满，此界再无可突破之境');
        }
        $need = Cultivation::expToNext((int) $c['realm'], (int) $c['stage']);
        if ((int) $c['exp'] < $need) {
            throw new ApiException(sprintf('修为不足，还需 %d 点', $need - (int) $c['exp']));
        }

        $extra = Util::json($c['extra'] ?? null);
        $pillBonus = (float) ($extra['breakthrough_bonus'] ?? 0);
        $technique = $c['technique_id'] ? Database::fetch('SELECT * FROM `dy_techniques` WHERE id = ?', [$c['technique_id']]) : null;
        $chance = Cultivation::breakthroughChance($c, $technique, $pillBonus);
        (new StaminaService())->spend($c, 'breakthrough');

        $fortune = $this->todayFortune($c);
        if ($fortune['code'] === 'xiong') {
            $chance = max(0.05, $chance - 0.08);
        }

        $success = mt_rand(1, 10000) <= (int) round($chance * 10000);
        $extra['breakthrough_bonus'] = 0;

        if ($success) {
            $realm = (int) $c['realm'];
            $stage = (int) $c['stage'];
            $stage++;
            if ($stage > 3) {
                $stage = 0;
                $realm = min(8, $realm + 1);
            }
            $points = Cultivation::breakthroughPoints($realm);
            $hpMax = (int) Stats::compute(array_merge($c, ['realm' => $realm, 'stage' => $stage]))['hp_max'];
            $qiMax = (int) Stats::compute(array_merge($c, ['realm' => $realm, 'stage' => $stage]))['qi_max'];

            Database::execute(
                'UPDATE `dy_cultivators` SET realm = ?, stage = ?, exp = 0, hp = ?, qi = ?, free_points = free_points + ?, extra = ?, age = age + 1 WHERE id = ?',
                [$realm, $stage, $hpMax, $qiMax, $points, json_encode($extra, JSON_UNESCAPED_UNICODE), $c['id']]
            );

            $story = $this->breakthroughStory($c, $realm, $stage);
            Database::insert('dy_cultivation_logs', [
                'cultivator_id' => $c['id'],
                'action'        => 'breakthrough',
                'exp_gained'    => 0,
                'detail'        => $story,
            ]);
            $this->logProgress($c, 'breakthrough');
            HookService::event((int) $c['id'], 'breakthrough', 1, ['realm' => $realm, 'stage' => $stage]);

            return [
                'success'  => true,
                'chance'   => $chance,
                'message'  => $story,
                'realm'    => GameData::realmName($realm, $stage),
                'points'   => $points,
            ];
        }

        $lost = (int) round((int) $c['exp'] * 0.25);
        Database::execute(
            'UPDATE `dy_cultivators` SET exp = ?, hp = GREATEST(1, hp - 30), extra = ? WHERE id = ?',
            [max(0, (int) $c['exp'] - $lost), json_encode($extra, JSON_UNESCAPED_UNICODE), $c['id']]
        );

        return [
            'success' => false,
            'chance'  => $chance,
            'message' => '冲关失败，气血翻涌，修为损失 ' . $lost . ' 点。',
        ];
    }

    /** 分配自由属性点。 */
    public function allocate(array $c, array $points): array
    {
        $total = 0;
        $allowed = ['strength', 'physique', 'agility', 'spirit', 'sense', 'luck'];
        foreach ($points as $key => $value) {
            if (!in_array($key, $allowed, true) || (int) $value <= 0) {
                continue;
            }
            $total += (int) $value;
        }
        if ($total <= 0) {
            throw new ApiException('请选择要增加的属性');
        }
        if ($total > (int) $c['free_points']) {
            throw new ApiException('可用属性点不足');
        }

        $sets = [];
        $params = [];
        foreach ($points as $key => $value) {
            if (!in_array($key, $allowed, true) || (int) $value <= 0) {
                continue;
            }
            $sets[] = "`{$key}` = `{$key}` + ?";
            $params[] = (int) $value;
        }
        $sets[] = '`free_points` = `free_points` - ?';
        $params[] = $total;
        $params[] = $c['id'];
        Database::execute('UPDATE `dy_cultivators` SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);

        return ['message' => '属性提升完毕', 'points_used' => $total];
    }

    /** 每日运势。 */
    public function todayFortune(array $c): array
    {
        $today = Util::today();
        if (($c['divination_date'] ?? null) === $today && !empty($c['divination_code'])) {
            return GameData::fortuneByCode((string) $c['divination_code']) ?? GameData::FORTUNES[3];
        }
        return GameData::FORTUNES[3];
    }

    /** 每日占卜。 */
    public function divine(array $c): array
    {
        $today = Util::today();
        if (($c['divination_date'] ?? null) === $today) {
            $fortune = GameData::fortuneByCode((string) $c['divination_code']) ?? GameData::FORTUNES[3];
            return ['fortune' => $fortune, 'message' => '今日已占卜过：' . $fortune['name'] . '，' . $fortune['text']];
        }

        $fortune = Util::pickWeighted(GameData::FORTUNES);
        if (!is_array($fortune)) {
            $fortune = GameData::FORTUNES[3];
        }

        Database::execute(
            'UPDATE `dy_cultivators` SET divination_date = ?, divination_code = ? WHERE id = ?',
            [$today, $fortune['code'], $c['id']]
        );
        Database::insert('dy_divinations', [
            'cultivator_id'   => $c['id'],
            'divination_date' => $today,
            'code'            => $fortune['code'],
            'name'            => $fortune['name'],
            'text'            => $fortune['text'],
            'effects'         => json_encode(['exp' => $fortune['exp'], 'drop' => $fortune['drop']], JSON_UNESCAPED_UNICODE),
        ]);

        return ['fortune' => $fortune, 'message' => $fortune['name'] . '：' . $fortune['text']];
    }

    /** 使用物品。 */
    public function useItem(array $c, int $inventoryId): array
    {
        $row = Database::fetch(
            'SELECT i.*, it.name, it.type, it.effect, it.effect_value, it.props AS base_props
             FROM `dy_inventory` i INNER JOIN `dy_items` it ON it.id = i.item_id
             WHERE i.id = ? AND i.cultivator_id = ?',
            [$inventoryId, $c['id']]
        );
        if ($row === null) {
            throw new ApiException('背包中没有这件物品');
        }
        if ((int) $row['quantity'] <= 0) {
            throw new ApiException('物品数量不足');
        }

        $effect = (string) $row['effect'];
        $value = (float) $row['effect_value'];
        $message = '';

        switch ($effect) {
            case 'exp':
                $gain = $this->gainExp($c, (int) $value, '服用' . $row['name']);
                $message = "服下{$row['name']}，修为增加 {$gain['gained']} 点。";
                break;
            case 'heal':
                $this->addHpQi($c, (int) $value, 0);
                $message = "服下{$row['name']}，气血回复 {$value} 点。";
                break;
            case 'qi':
                $this->addHpQi($c, 0, (int) $value);
                $message = "服下{$row['name']}，真元回复 {$value} 点。";
                break;
            case 'breakthrough':
                $extra = Util::json($c['extra'] ?? null);
                $extra['breakthrough_bonus'] = min(0.5, (float) ($extra['breakthrough_bonus'] ?? 0) + $value);
                $this->setExtra($c, $extra);
                $message = "服下{$row['name']}，下次突破成功率提升 " . round($value * 100) . "%。";
                break;
            case 'attribute':
                $attrs = ['strength', 'physique', 'agility', 'spirit', 'sense', 'luck'];
                $attr = $attrs[array_rand($attrs)];
                Database::execute("UPDATE `dy_cultivators` SET `{$attr}` = `{$attr}` + ? WHERE id = ?", [(int) $value, $c['id']]);
                $message = "服下{$row['name']}，{$this->attrName($attr)} 永久增加 {$value} 点。";
                break;
            case 'speed':
                $extra = Util::json($c['extra'] ?? null);
                $extra['buffs'][] = [
                    'code' => 'shenxing',
                    'name' => '神行',
                    'attack' => 0,
                    'speed' => (int) $value,
                    'expires_at' => date('Y-m-d H:i:s', time() + 1800),
                ];
                $this->setExtra($c, $extra);
                $message = "服下{$row['name']}，身法提升 {$value} 点，持续半小时。";
                break;
            case 'attack':
                $extra = Util::json($c['extra'] ?? null);
                $extra['buffs'][] = [
                    'code' => 'zhenyao',
                    'name' => '镇妖',
                    'attack' => $value / 100,
                    'speed' => 0,
                    'expires_at' => date('Y-m-d H:i:s', time() + 1800),
                ];
                $this->setExtra($c, $extra);
                $message = "贴身使用{$row['name']}，攻击提升，持续半小时。";
                break;
            case 'stamina':
                $stamina = new StaminaService();
                $before = $stamina->current($c);
                $after = $stamina->restore($c, (int) $value);
                $message = "捏碎{$row['name']}，气力回复 " . ($after - $before) . " 点（{$after}/{$stamina->max($c)}）。";
                break;
            case 'mystery':
                $pool = [[17, 3, 8], [18, 1, 6], [20, 1, 5], [21, 1, 4], [19, 1, 3], [12, 2, 6], [14, 1, 2], [23, 1, 1]];
                $roll = Util::pickWeighted(array_map(static fn (array $p): array => ['item' => $p, 'weight' => $p[2]], $pool));
                $got = $roll['item'];
                $this->giveItem((int) $c['id'], (int) $got[0], (int) $got[1]);
                $gotName = ItemService::find((int) $got[0])['name'] ?? '未知之物';
                $message = "打开{$row['name']}，里面竟是 {$gotName}×{$got[1]}。";
                (new ProgressService())->record((int) $c['id'], 'mystery_open', 1);
                break;
            default:
                throw new ApiException('这件物品无法直接使用');
        }

        $this->consumeInventory($row, 1);
        return ['message' => $message];
    }

    /** 装备 / 卸下。 */
    public function equip(array $c, int $inventoryId, bool $equip = true): array
    {
        $row = Database::fetch(
            'SELECT i.*, it.type, it.name FROM `dy_inventory` i INNER JOIN `dy_items` it ON it.id = i.item_id
             WHERE i.id = ? AND i.cultivator_id = ?',
            [$inventoryId, $c['id']]
        );
        if ($row === null) {
            throw new ApiException('背包中没有这件物品');
        }
        if (!in_array($row['type'], ['weapon', 'armor', 'accessory'], true)) {
            throw new ApiException('这件物品无法装备');
        }
        if ((int) $row['quantity'] > 1) {
            throw new ApiException('可叠加的物品无法装备');
        }
        if (!$equip) {
            Database::execute('UPDATE `dy_inventory` SET slot = "" WHERE id = ?', [$row['id']]);
            return ['message' => '已卸下 ' . $row['name']];
        }

        $slot = $row['type'];
        Database::execute('UPDATE `dy_inventory` SET slot = "" WHERE cultivator_id = ? AND slot = ?', [$c['id'], $slot]);
        Database::execute('UPDATE `dy_inventory` SET slot = ? WHERE id = ?', [$slot, $row['id']]);

        $stats = Stats::compute($c, $this->equipment($c));
        Database::execute('UPDATE `dy_cultivators` SET hp = LEAST(hp, ?), qi = LEAST(qi, ?) WHERE id = ?', [
            $stats['hp_max'], $stats['qi_max'], $c['id'],
        ]);

        return ['message' => '装备了 ' . $row['name']];
    }

    /** 使用残卷学习神通。 */
    public function learnSkill(array $c, int $inventoryId): array
    {
        $row = Database::fetch(
            'SELECT i.*, it.name, it.props AS base_props, it.effect
             FROM `dy_inventory` i INNER JOIN `dy_items` it ON it.id = i.item_id
             WHERE i.id = ? AND i.cultivator_id = ?',
            [$inventoryId, $c['id']]
        );
        if ($row === null) {
            throw new ApiException('背包中没有这件物品');
        }
        if ((string) $row['effect'] !== 'learn_skill') {
            throw new ApiException('这不是可修习的残卷');
        }
        $props = ItemService::effectiveProps($row);
        $code = (string) ($props['skill'] ?? '');
        $skill = GameData::LEARNABLE_SKILLS[$code] ?? null;
        if ($skill === null) {
            throw new ApiException('残卷已经残破，无法参悟');
        }

        $exists = Database::fetch('SELECT id FROM `dy_skills` WHERE cultivator_id = ? AND name = ?', [$c['id'], $skill['name']]);
        if ($exists !== null) {
            throw new ApiException('你已经学会这门神通');
        }

        Database::insert('dy_skills', [
            'cultivator_id' => $c['id'],
            'name'          => $skill['name'],
            'element'       => $skill['element'],
            'quality'       => $skill['quality'],
            'kind'          => $skill['kind'],
            'power'         => $skill['power'],
            'cost'          => $skill['cost'],
            'cooldown'      => $skill['cooldown'],
            'effect'        => $skill['effect'],
            'description'   => $skill['desc'],
            'source'        => 'manual',
        ]);
        $this->consumeInventory($row, 1);
        return ['message' => '参悟成功，习得「' . $skill['name'] . '」', 'skill' => $skill];
    }

    /** @param array<string, mixed> $row */
    public function consumeInventory(array $row, int $quantity): void
    {
        $left = (int) $row['quantity'] - $quantity;
        if ($left <= 0) {
            Database::execute('DELETE FROM `dy_inventory` WHERE id = ?', [$row['id']]);
        } else {
            Database::execute('UPDATE `dy_inventory` SET quantity = ? WHERE id = ?', [$left, $row['id']]);
        }
    }

    /** 增加物品（自动合并可叠加物品）。 */
    public function giveItem(int $cultivatorId, int $itemId, int $quantity = 1, ?array $props = null): void
    {
        if ($quantity <= 0) {
            return;
        }
        $item = Database::fetch('SELECT * FROM `dy_items` WHERE id = ?', [$itemId]);
        if ($item === null) {
            return;
        }
        if ((string) $item['type'] === 'material') {
            $this->discoverMaterial($cultivatorId, $itemId, $quantity);
        }

        if ((int) $item['stackable'] === 1 && $props === null) {
            $existing = Database::fetch(
                'SELECT id FROM `dy_inventory` WHERE cultivator_id = ? AND item_id = ? AND slot = "" AND props IS NULL LIMIT 1',
                [$cultivatorId, $itemId]
            );
            if ($existing !== null) {
                Database::execute('UPDATE `dy_inventory` SET quantity = quantity + ? WHERE id = ?', [$quantity, $existing['id']]);
                return;
            }
        }

        Database::insert('dy_inventory', [
            'cultivator_id' => $cultivatorId,
            'item_id'       => $itemId,
            'quantity'      => $quantity,
            'slot'          => '',
            'props'         => $props === null ? null : json_encode($props, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** 材料入库时登记到图鉴。 */
    private function discoverMaterial(int $cultivatorId, int $itemId, int $quantity): void
    {
        Database::execute(
            'INSERT INTO `dy_material_library` (cultivator_id, item_id, count) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE count = count + VALUES(count)',
            [$cultivatorId, $itemId, $quantity]
        );
    }

    /** 记录日常进度（成就 / 每日任务 / 宗门任务）。 */
    public function logProgress(array $c, string $type, int $amount = 1, int $sectId = 0): void
    {
        (new ProgressService())->record((int) $c['id'], $type, $amount, $sectId);
    }

    private function breakthroughStory(array $c, int $realm, int $stage): string
    {
        $realmName = GameData::REALMS[$realm];
        $stageName = GameData::STAGES[$stage];
        $stories = [
            '灵气自百会涌入，周身经脉如春水初融。你睁开眼，窗外的月光比方才亮了几分。',
            '丹田中那团气旋骤然一紧，随即扩散开来。你听见自己的心跳，像远处的鼓声。',
            '一声轻响自识海深处传来，仿佛有什么东西破开了。你笑了，掌心里全是汗。',
        ];
        $story = $stories[array_rand($stories)];
        return sprintf('%s　你突破至【%s%s】。%s', $c['name'], $realmName, $stageName, $story);
    }

    private function humanLeft(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . ' 秒';
        }
        if ($seconds < 3600) {
            return intdiv($seconds, 60) . ' 分钟';
        }
        return intdiv($seconds, 3600) . ' 小时 ' . intdiv($seconds % 3600, 60) . ' 分钟';
    }

    private function attrName(string $attr): string
    {
        return [
            'strength' => '力量',
            'physique' => '体魄',
            'agility'  => '身法',
            'spirit'   => '灵力',
            'sense'    => '神识',
            'luck'     => '气运',
        ][$attr] ?? $attr;
    }
}
