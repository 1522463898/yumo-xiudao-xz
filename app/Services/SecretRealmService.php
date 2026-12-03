<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Core\Setting;
use Daoyou\Domain\Battle;
use Daoyou\Domain\EnemyFactory;
use Daoyou\Support\Util;

/** 天灵秘境等副本（衍极界特色玩法）。 */
final class SecretRealmService
{
    /** @return array<int, array<string, mixed>> */
    public function list(array $c): array
    {
        $realms = Database::fetchAll('SELECT * FROM `dy_secret_realms` WHERE enabled = 1 ORDER BY id');
        $level = (int) $c['realm'] * 4 + (int) $c['stage'];
        foreach ($realms as &$realm) {
            $realm['guards'] = Util::json($realm['guards']);
            $realm['boss'] = Util::json($realm['boss']);
            $realm['rewards'] = Util::json($realm['rewards']);
            $realm['locked'] = $level < (int) $realm['level_req'];
            $realm['cooldown_left'] = $this->cooldownLeft($c, (int) $realm['id'], (int) $realm['cooldown_hours']);
        }
        unset($realm);
        return $realms;
    }

    /** 进入秘境。 */
    public function enter(array $c, int $realmId): array
    {
        if (!Setting::bool('secret_realm_enabled', true)) {
            throw new ApiException('秘境尚未开启');
        }
        $realm = Database::fetch('SELECT * FROM `dy_secret_realms` WHERE id = ? AND enabled = 1', [$realmId]);
        if ($realm === null) {
            throw new ApiException('秘境不存在');
        }
        $level = (int) $c['realm'] * 4 + (int) $c['stage'];
        if ($level < (int) $realm['level_req']) {
            throw new ApiException('修为不足，需达到 ' . $this->levelName((int) $realm['level_req']));
        }

        $running = Database::fetch(
            'SELECT * FROM `dy_secret_realm_runs` WHERE cultivator_id = ? AND realm_id = ? AND status = "running" ORDER BY id DESC LIMIT 1',
            [$c['id'], $realmId]
        );
        if ($running !== null && strtotime((string) $running['expires_at']) > time()) {
            return ['run' => $running, 'realm' => $realm, 'message' => '你已在秘境之中。'];
        }

        $left = $this->cooldownLeft($c, $realmId, (int) $realm['cooldown_hours']);
        if ($left > 0) {
            throw new ApiException('机缘尚未来临，还需等待 ' . $this->human($left));
        }
        (new StaminaService())->spend($c, 'dungeon_start');

        $id = Database::insert('dy_secret_realm_runs', [
            'cultivator_id' => $c['id'],
            'realm_id'      => $realmId,
            'progress'      => 0,
            'status'        => 'running',
            'expires_at'    => date('Y-m-d H:i:s', time() + 2 * 3600),
        ]);
        $run = Database::fetch('SELECT * FROM `dy_secret_realm_runs` WHERE id = ?', [$id]);

        return [
            'run'     => $run,
            'realm'   => $realm,
            'message' => '你踏入「' . $realm['name'] . '」，四周灵气浓郁得几乎凝成水汽。',
        ];
    }

    /** 战斗下一关。 */
    public function next(array $c, int $runId): array
    {
        $run = Database::fetch('SELECT * FROM `dy_secret_realm_runs` WHERE id = ? AND cultivator_id = ?', [$runId, $c['id']]);
        if ($run === null) {
            throw new ApiException('秘境进度不存在');
        }
        if ($run['status'] !== 'running') {
            throw new ApiException('这次秘境探索已经结束');
        }
        if (strtotime((string) $run['expires_at']) < time()) {
            Database::execute('UPDATE `dy_secret_realm_runs` SET status = "expired" WHERE id = ?', [$runId]);
            throw new ApiException('秘境入口已经关闭');
        }

        $realm = Database::fetch('SELECT * FROM `dy_secret_realms` WHERE id = ?', [$run['realm_id']]);
        $guards = Util::json($realm['guards']);
        $progress = (int) $run['progress'];

        if ($progress < count($guards)) {
            $enemy = EnemyFactory::fromConfig($guards[$progress]);
            $isBoss = false;
        } else {
            $enemy = EnemyFactory::fromConfig(Util::json($realm['boss']));
            $isBoss = true;
        }

        $player = (new BattleService())->playerUnit($c);
        $result = Battle::fight($player, $enemy);
        $victory = (bool) $result['victory'];

        if (!$victory) {
            Database::execute('UPDATE `dy_secret_realm_runs` SET status = "failed" WHERE id = ?', [$runId]);
            $this->saveBattle($c, $result, $enemy, false, $isBoss, $realm);
            return [
                'victory' => false,
                'is_boss' => $isBoss,
                'result'  => $result,
                'message' => '你在「' . $realm['name'] . '」中败下阵来，被传送阵送了出来。',
            ];
        }

        $this->saveBattle($c, $result, $enemy, true, $isBoss, $realm);

        if (!$isBoss) {
            Database::execute('UPDATE `dy_secret_realm_runs` SET progress = progress + 1 WHERE id = ?', [$runId]);
            $nextIndex = $progress + 1;
            return [
                'victory' => true,
                'is_boss' => false,
                'result'  => $result,
                'message' => '你击败了 ' . $enemy['name'] . '，继续深入秘境。',
                'next'    => $nextIndex < count($guards) ? '还有守卫' : '首领就在前方',
            ];
        }

        // 击败首领，结算
        $rewards = Util::json($realm['rewards']);
        $items = [];
        foreach ((array) ($rewards['items'] ?? []) as $drop) {
            $qty = (int) ($drop['quantity'] ?? 1);
            $items[] = ['item_id' => (int) $drop['item_id'], 'quantity' => $qty];
            (new CultivatorService())->giveItem((int) $c['id'], (int) $drop['item_id'], $qty);
        }
        $stones = (int) ($rewards['stones'] ?? 0);
        $exp = (int) ($rewards['exp'] ?? 0);
        $reputation = (int) ($rewards['reputation'] ?? 0);

        $cultivator = new CultivatorService();
        $cultivator->gainExp($c, $exp, '秘境通关');
        $cultivator->gainStones((int) $c['id'], $stones);
        if ($reputation > 0) {
            Database::execute('UPDATE `dy_cultivators` SET reputation = reputation + ? WHERE id = ?', [$reputation, $c['id']]);
        }
        Database::execute(
            'UPDATE `dy_secret_realm_runs` SET status = "cleared", rewards = ? WHERE id = ?',
            [json_encode(['stones' => $stones, 'exp' => $exp, 'reputation' => $reputation, 'items' => $items], JSON_UNESCAPED_UNICODE), $runId]
        );

        return [
            'victory'    => true,
            'is_boss'    => true,
            'result'     => $result,
            'rewards'    => ['stones' => $stones, 'exp' => $exp, 'reputation' => $reputation, 'items' => $items],
            'message'    => '你击败了 ' . $enemy['name'] . '，秘境深处的宝箱缓缓打开。',
        ];
    }

    /** 秘境进度列表。 */
    public function runs(array $c): array
    {
        return Database::fetchAll(
            'SELECT r.*, sr.name AS realm_name FROM `dy_secret_realm_runs` r
             INNER JOIN `dy_secret_realms` sr ON sr.id = r.realm_id
             WHERE r.cultivator_id = ? ORDER BY r.id DESC LIMIT 20',
            [$c['id']]
        );
    }

    private function saveBattle(array $c, array $result, array $enemy, bool $victory, bool $isBoss, array $realm): void
    {
        Database::insert('dy_battles', [
            'attacker_id'   => $c['id'],
            'defender_id'   => null,
            'attacker_name' => $c['name'],
            'defender_name' => $enemy['name'],
            'type'          => 'secret',
            'winner_id'     => $victory ? $c['id'] : null,
            'result'        => json_encode([
                'victory' => $victory,
                'rounds'  => $result['rounds'],
                'realm'   => $realm['name'],
                'boss'    => $isBoss,
                'attacker' => $result['attacker'],
                'defender' => $result['defender'],
            ], JSON_UNESCAPED_UNICODE),
            'report'        => implode("\n", $result['log']),
            'seed'          => $result['seed'],
        ]);
        Database::execute(
            'UPDATE `dy_cultivators` SET hp = ?, qi = ?, last_active_at = NOW() WHERE id = ?',
            [max(1, (int) $result['attacker']['hp']), max(0, (int) $result['attacker']['qi']), $c['id']]
        );
    }

    private function cooldownLeft(array $c, int $realmId, int $hours): int
    {
        if ($hours <= 0) {
            return 0;
        }
        $last = Database::value(
            'SELECT MAX(created_at) FROM `dy_secret_realm_runs` WHERE cultivator_id = ? AND realm_id = ? AND status = "cleared"',
            [$c['id'], $realmId]
        );
        if ($last === null) {
            return 0;
        }
        $left = strtotime((string) $last) + $hours * 3600 - time();
        return max(0, $left);
    }

    private function human(int $seconds): string
    {
        if ($seconds < 3600) {
            return (intdiv($seconds, 60) + 1) . ' 分钟';
        }
        return intdiv($seconds, 3600) . ' 小时 ' . intdiv($seconds % 3600, 60) . ' 分钟';
    }

    private function levelName(int $level): string
    {
        $realm = intdiv($level, 4);
        $stage = $level % 4;
        return \Daoyou\Domain\GameData::REALMS[min(8, $realm)] . \Daoyou\Domain\GameData::STAGES[$stage];
    }
}
