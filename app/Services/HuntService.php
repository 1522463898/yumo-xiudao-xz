<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Core\Setting;
use Daoyou\Domain\EnemyFactory;
use Daoyou\Support\Util;

/**
 * 围猎（hunts）、魔潮入侵（invasion）与组队（parties）。
 * 围猎妖王名称取自上游 game-content/hunts/bosses.ts。
 */
final class HuntService
{
    // ------------------------------------------------------------------
    // 组队
    // ------------------------------------------------------------------

    /** @return array<string, mixed>|null */
    public function myParty(array $c): ?array
    {
        $row = Database::fetch(
            'SELECT p.* FROM `dy_party_members` m INNER JOIN `dy_parties` p ON p.id = m.party_id WHERE m.cultivator_id = ? LIMIT 1',
            [$c['id']]
        );
        return $row === null ? null : $this->decorateParty($row);
    }

    /** @return array<int, array<string, mixed>> */
    public function parties(string $purpose = ''): array
    {
        $sql = 'SELECT p.*, (SELECT COUNT(*) FROM `dy_party_members` WHERE party_id = p.id) AS members FROM `dy_parties` p';
        $params = [];
        if ($purpose !== '') {
            $sql .= ' WHERE p.purpose = ?';
            $params[] = $purpose;
        }
        $sql .= ' HAVING members < p.max_members ORDER BY p.id DESC LIMIT 30';
        return array_map(fn (array $p): array => $this->decorateParty($p), Database::fetchAll($sql, $params));
    }

    public function createParty(array $c, string $name, string $purpose): array
    {
        if ($this->myParty($c) !== null) {
            throw new ApiException('你已经在一支队伍里了');
        }
        if (!in_array($purpose, ['hunt', 'dungeon', 'invasion'], true)) {
            $purpose = 'hunt';
        }
        $name = Util::cleanText($name, 20);
        if ($name === '') {
            $name = $c['name'] . '的队伍';
        }
        $id = Database::insert('dy_parties', ['leader_id' => $c['id'], 'name' => $name, 'purpose' => $purpose]);
        Database::insert('dy_party_members', ['party_id' => $id, 'cultivator_id' => $c['id']]);
        return $this->decorateParty(Database::fetch('SELECT * FROM `dy_parties` WHERE id = ?', [$id]));
    }

    public function joinParty(array $c, int $partyId): array
    {
        if ($this->myParty($c) !== null) {
            throw new ApiException('你已经在一支队伍里了');
        }
        $party = Database::fetch('SELECT * FROM `dy_parties` WHERE id = ?', [$partyId]);
        if ($party === null) {
            throw new ApiException('队伍不存在');
        }
        $count = (int) Database::value('SELECT COUNT(*) FROM `dy_party_members` WHERE party_id = ?', [$partyId]);
        if ($count >= (int) $party['max_members']) {
            throw new ApiException('队伍已满');
        }
        Database::insert('dy_party_members', ['party_id' => $partyId, 'cultivator_id' => $c['id']]);
        return $this->decorateParty($party);
    }

    public function leaveParty(array $c): array
    {
        $party = $this->myParty($c);
        if ($party === null) {
            throw new ApiException('你不在任何队伍中');
        }
        Database::execute('DELETE FROM `dy_party_members` WHERE party_id = ? AND cultivator_id = ?', [$party['id'], $c['id']]);
        $left = (int) Database::value('SELECT COUNT(*) FROM `dy_party_members` WHERE party_id = ?', [$party['id']]);
        if ($left === 0) {
            Database::execute('DELETE FROM `dy_parties` WHERE id = ?', [$party['id']]);
        } elseif ((int) $party['leader_id'] === (int) $c['id']) {
            $next = Database::fetch('SELECT cultivator_id FROM `dy_party_members` WHERE party_id = ? ORDER BY joined_at LIMIT 1', [$party['id']]);
            Database::execute('UPDATE `dy_parties` SET leader_id = ? WHERE id = ?', [$next['cultivator_id'] ?? 0, $party['id']]);
        }
        return ['message' => '你离开了队伍。'];
    }

    /** 队伍加成：每多一名队友 +5% 攻防与气血。 */
    public function partyBonus(array $c): array
    {
        $party = $this->myParty($c);
        if ($party === null) {
            return ['attack' => 0, 'defense' => 0, 'hp' => 0, 'size' => 1];
        }
        $extra = max(0, count($party['members']) - 1);
        return ['attack' => 0.05 * $extra, 'defense' => 0.05 * $extra, 'hp' => 0.05 * $extra, 'size' => count($party['members'])];
    }

    // ------------------------------------------------------------------
    // 围猎
    // ------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    public function bosses(array $c): array
    {
        $rows = Database::fetchAll('SELECT * FROM `dy_hunt_bosses` WHERE enabled = 1 ORDER BY level');
        $level = (int) $c['realm'] * 4 + (int) $c['stage'];
        return array_map(function (array $b) use ($c, $level): array {
            $b['rewards'] = Util::json($b['rewards']);
            $b['participants'] = (int) Database::value('SELECT COUNT(DISTINCT cultivator_id) FROM `dy_hunt_hits` WHERE boss_id = ?', [$b['id']]);
            $b['my_damage'] = (int) (Database::value('SELECT COALESCE(SUM(damage),0) FROM `dy_hunt_hits` WHERE boss_id = ? AND cultivator_id = ?', [$b['id'], $c['id']]) ?? 0);
            $b['defeated'] = (int) $b['hp'] <= 0;
            $b['level_locked'] = $level + 4 < (int) $b['level'];
            return $b;
        }, $rows);
    }

    public function attack(array $c, int $bossId): array
    {
        $boss = Database::fetch('SELECT * FROM `dy_hunt_bosses` WHERE id = ? AND enabled = 1', [$bossId]);
        if ($boss === null) {
            throw new ApiException('妖王不存在');
        }
        if ((int) $boss['hp'] <= 0) {
            throw new ApiException('这位妖王已被讨伐');
        }
        $level = (int) $c['realm'] * 4 + (int) $c['stage'];
        if ($level + 4 < (int) $boss['level']) {
            throw new ApiException('修为不足，贸然前往只是送死（需接近 ' . $boss['level'] . ' 级）');
        }
        $limit = Setting::int('hunt_attacks_daily', 3);
        if ((int) $c['hunt_attacks'] <= 0) {
            throw new ApiException('今日围猎次数已用完');
        }

        $stamina = new StaminaService();
        $stamina->spend($c, 'hunt');
        Database::execute('UPDATE `dy_cultivators` SET hunt_attacks = hunt_attacks - 1 WHERE id = ?', [$c['id']]);

        $enemy = EnemyFactory::make((string) $boss['name'], (int) $boss['level'], (string) $boss['element'], [
            'realm' => '围猎妖王',
            'hp'    => (int) round(70 + $boss['level'] * 52 * 2.5),
            'attack' => (int) round((9 + $boss['level'] * 6.5) * 1.15),
            'crit'  => 0.08,
            'skills' => [
                ['name' => '妖王之怒', 'kind' => 'attack', 'power' => 1.45, 'cost' => 10, 'cooldown' => 3, 'effect' => ''],
                ['name' => '煞气', 'kind' => 'debuff', 'power' => 0.8, 'cost' => 8, 'cooldown' => 4, 'effect' => 'defense_down'],
            ],
        ]);
        $bonus = $this->partyBonus($c);
        $fight = (new BattleService())->fightNpc($c, $enemy, 'hunt', ['boss_id' => $boss['id']], $bonus);

        $damage = $fight['damage'];
        Database::insert('dy_hunt_hits', [
            'boss_id' => $bossId, 'cultivator_id' => $c['id'], 'damage' => $damage, 'party_id' => $this->myParty($c)['id'] ?? 0,
        ]);
        $exp = 80 + $damage / 4;
        (new CultivatorService())->gainExp($c, (int) $exp, '围猎');

        $left = max(0, (int) $boss['hp'] - $damage);
        Database::execute('UPDATE `dy_hunt_bosses` SET hp = GREATEST(0, hp - ?) WHERE id = ?', [$damage, $bossId]);
        $defeated = $left <= 0;

        $message = $fight['victory']
            ? sprintf('你重创了「%s」，造成 %s 点伤害。', $boss['name'], Util::shortNumber($damage))
            : sprintf('你不敌「%s」，但仍造成了 %s 点伤害。', $boss['name'], Util::shortNumber($damage));

        HookService::event((int) $c['id'], 'hunt', 1, ['defeated' => $defeated, 'boss' => $boss['name']]);
        if ($defeated) {
            $this->settle($boss);
            $message .= '　妖王轰然倒地，围猎告捷！奖励已按伤害分发。';
        }

        return [
            'victory'   => $fight['victory'],
            'result'    => $fight['result'],
            'damage'    => $damage,
            'exp'       => (int) $exp,
            'boss_left' => $left,
            'defeated'  => $defeated,
            'message'   => $message,
        ];
    }

    /** 围猎结算：按伤害占比分发灵石，全员获得贡献与物品。 */
    public function settle(array $boss): int
    {
        $rewards = Util::json($boss['rewards']);
        $hits = Database::fetchAll('SELECT cultivator_id, SUM(damage) AS damage FROM `dy_hunt_hits` WHERE boss_id = ? GROUP BY cultivator_id', [$boss['id']]);
        $total = max(1, (int) array_sum(array_column($hits, 'damage')));
        $count = 0;
        foreach ($hits as $hit) {
            $already = Database::fetch('SELECT id FROM `dy_hunt_rewards` WHERE boss_id = ? AND cultivator_id = ?', [$boss['id'], $hit['cultivator_id']]);
            if ($already !== null) {
                continue;
            }
            $share = (int) $hit['damage'] / $total;
            $stones = (int) round(((int) ($rewards['stones'] ?? 0)) * $share * count($hits) * 0.6 + 100);
            $items = array_map(static fn (array $i): array => ['item_id' => (int) $i[0], 'quantity' => max(1, (int) round($i[1] * max(0.3, $share)))], $rewards['items'] ?? []);
            $cultivator = new CultivatorService();
            $cultivator->gainStones((int) $hit['cultivator_id'], $stones);
            $contribution = (int) ($rewards['contribution'] ?? 0);
            Database::execute('UPDATE `dy_cultivators` SET reputation = reputation + ?, sect_contribution = sect_contribution + ? WHERE id = ?', [$contribution, $contribution, $hit['cultivator_id']]);
            $attachments = $items;
            SocialService::systemMail((int) $hit['cultivator_id'], '围猎告捷 · ' . $boss['name'], sprintf('妖王「%s」已被讨伐。你造成 %s 点伤害，分得 %d 灵石、%d 声望与贡献，物品见附件。', $boss['name'], Util::shortNumber((int) $hit['damage']), $stones, $contribution), $attachments);
            Database::insert('dy_hunt_rewards', ['boss_id' => $boss['id'], 'cultivator_id' => $hit['cultivator_id'], 'damage' => (int) $hit['damage'], 'rewards' => json_encode(['stones' => $stones, 'contribution' => $contribution, 'items' => $items], JSON_UNESCAPED_UNICODE)]);
            $count++;
        }
        Database::execute('DELETE FROM `dy_hunt_hits` WHERE boss_id = ?', [$boss['id']]);
        return $count;
    }

    /** 重置已讨伐的妖王（由每日 cron 调用）。 */
    public function resetBosses(): int
    {
        return Database::execute('UPDATE `dy_hunt_bosses` SET hp = hp_max WHERE hp <= 0');
    }

    // ------------------------------------------------------------------
    // 魔潮入侵
    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function invasion(array $c): array
    {
        $row = Database::fetch('SELECT * FROM `dy_invasions` WHERE status = "active" ORDER BY id DESC LIMIT 1');
        if ($row === null) {
            $row = $this->openInvasion();
        }
        $row['my'] = Database::fetch('SELECT kills, contribution FROM `dy_invasion_contrib` WHERE invasion_id = ? AND cultivator_id = ?', [$row['id'], $c['id']])
            ?? ['kills' => 0, 'contribution' => 0];
        $row['board'] = Database::fetchAll(
            'SELECT c.name, co.kills, co.contribution FROM `dy_invasion_contrib` co INNER JOIN `dy_cultivators` c ON c.id = co.cultivator_id
             WHERE co.invasion_id = ? ORDER BY co.contribution DESC LIMIT 10',
            [$row['id']]
        );
        return $row;
    }

    public function exorcise(array $c): array
    {
        $invasion = $this->invasion($c);
        $stamina = new StaminaService();
        $stamina->spend($c, 'exorcism_start');

        $level = (int) $c['realm'] * 4 + (int) $c['stage'] + (int) $invasion['wave'];
        $names = ['魔潮小卒', '噬魂魔兵', '赤目魔将', '黑雾妖灵', '裂地魔猿'];
        $enemy = EnemyFactory::make($names[($level + (int) $invasion['wave']) % count($names)] . '·第' . $invasion['wave'] . '波', max(1, $level), ['水', '火', '雷', '土', '风'][$level % 5]);
        $bonus = $this->partyBonus($c);
        $fight = (new BattleService())->fightNpc($c, $enemy, 'invasion', ['wave' => (int) $invasion['wave']], $bonus);

        $exp = 60 + $level * 8;
        $stones = $fight['victory'] ? 40 + $level * 4 : 10;
        $cultivator = new CultivatorService();
        $cultivator->gainExp($c, $exp, '除魔');
        $cultivator->gainStones((int) $c['id'], $stones);

        $waveClear = false;
        if ($fight['victory']) {
            Database::execute('UPDATE `dy_invasions` SET wave_kills = wave_kills + 1, total_kills = total_kills + 1 WHERE id = ?', [$invasion['id']]);
            Database::execute(
                'INSERT INTO `dy_invasion_contrib` (invasion_id, cultivator_id, kills, contribution) VALUES (?, ?, 1, 10)
                 ON DUPLICATE KEY UPDATE kills = kills + 1, contribution = contribution + 10',
                [$invasion['id'], $c['id']]
            );
            $kills = (int) Database::value('SELECT wave_kills FROM `dy_invasions` WHERE id = ?', [$invasion['id']]);
            if ($kills >= (int) $invasion['wave_goal']) {
                $waveClear = true;
                $this->advanceWave((int) $invasion['id'], (int) $invasion['wave'] + 1);
            }
        }
        HookService::event((int) $c['id'], 'invasion', 1, ['wave_clear' => $waveClear, 'wave' => (int) $invasion['wave'] + ($waveClear ? 1 : 0)]);
        (new ProgressService())->record((int) $c['id'], 'battle', 1, (int) ($c['sect_id'] ?? 0));

        return [
            'victory'    => $fight['victory'],
            'result'     => $fight['result'],
            'exp'        => $exp,
            'stones'     => $stones,
            'wave'       => (int) $invasion['wave'],
            'wave_clear' => $waveClear,
            'message'    => $fight['victory'] ? '你斩杀了一头魔物，守住了关隘。' : '魔物凶猛，你负伤退回关内。',
        ];
    }

    public function openInvasion(): array
    {
        $id = Database::insert('dy_invasions', [
            'name' => '幽都关魔潮',
            'wave' => 1,
            'wave_goal' => Setting::int('invasion_wave_goal', 200),
            'ends_at' => date('Y-m-d H:i:s', time() + 7 * 86400),
        ]);
        RumorService::publish('invasion', '幽都关外魔气翻涌，新一轮魔潮开始了。正道修士速往关内集结。');
        return Database::fetch('SELECT * FROM `dy_invasions` WHERE id = ?', [$id]);
    }

    private function advanceWave(int $invasionId, int $wave): void
    {
        Database::execute('UPDATE `dy_invasions` SET wave = ?, wave_kills = 0, wave_goal = wave_goal + 50 WHERE id = ?', [$wave, $invasionId]);
        $top = Database::fetchAll('SELECT cultivator_id, contribution FROM `dy_invasion_contrib` WHERE invasion_id = ? ORDER BY contribution DESC LIMIT 3', [$invasionId]);
        foreach ($top as $i => $row) {
            SocialService::systemMail((int) $row['cultivator_id'], '魔潮第 ' . ($wave - 1) . ' 波击退', '你在本波除魔中位列第 ' . ($i + 1) . '，守关有功。', [['item_id' => $i === 0 ? 33 : 14, 'quantity' => 1]]);
        }
        Database::execute('DELETE FROM `dy_invasion_contrib` WHERE invasion_id = ?', [$invasionId]);
    }

    /** @param array<string, mixed> $p */
    private function decorateParty(array $p): array
    {
        $p['members'] = Database::fetchAll(
            'SELECT m.cultivator_id AS id, c.name, c.realm, c.stage FROM `dy_party_members` m INNER JOIN `dy_cultivators` c ON c.id = m.cultivator_id WHERE m.party_id = ?',
            [$p['id']]
        );
        $p['leader_name'] = Database::value('SELECT name FROM `dy_cultivators` WHERE id = ?', [$p['leader_id']]);
        return $p;
    }
}
