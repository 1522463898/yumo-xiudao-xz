<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Support\Util;

/** 宗门：拜入、任务、商店、晋升。 */
final class SectService
{
    private const RANKS = [
        ['name' => '外门弟子', 'need' => 0],
        ['name' => '内门弟子', 'need' => 200],
        ['name' => '核心弟子', 'need' => 800],
        ['name' => '长老', 'need' => 2000],
    ];

    /** @return array<int, array<string, mixed>> */
    public function list(): array
    {
        $sects = Database::fetchAll('SELECT * FROM `dy_sects` ORDER BY id');
        foreach ($sects as &$sect) {
            $sect['members'] = (int) (Database::value('SELECT COUNT(*) FROM `dy_cultivators` WHERE sect_id = ?', [$sect['id']]) ?? 0);
        }
        unset($sect);
        return $sects;
    }

    public function join(array $c, int $sectId): array
    {
        $sect = Database::fetch('SELECT * FROM `dy_sects` WHERE id = ?', [$sectId]);
        if ($sect === null) {
            throw new ApiException('没有这座宗门');
        }
        if (!empty($c['sect_id'])) {
            throw new ApiException('你已经拜入 ' . ($this->sectName((int) $c['sect_id'])) . '，需先退出宗门');
        }
        $level = (int) $c['realm'] * 4 + (int) $c['stage'];
        if ($level < (int) $sect['level_req']) {
            $need = (int) $sect['level_req'];
            $name = \Daoyou\Domain\GameData::REALMS[min(8, intdiv($need, 4))] . \Daoyou\Domain\GameData::STAGES[$need % 4];
            throw new ApiException('修为不足，需达到 ' . $name);
        }

        Database::execute(
            'UPDATE `dy_cultivators` SET sect_id = ?, sect_rank = ?, sect_contribution = 0 WHERE id = ?',
            [$sectId, self::RANKS[0]['name'], $c['id']]
        );
        (new ProgressService())->record((int) $c['id'], 'exp', 0, $sectId);
        HookService::event((int) $c['id'], 'join_sect', 1);
        RumorService::publish('sect', sprintf('%s 拜入 %s，成了门中一名%s。', $c['name'], $sect['name'], self::RANKS[0]['name']));
        return ['message' => '你拜入 ' . $sect['name'] . '，成为' . self::RANKS[0]['name'] . '。'];
    }

    public function leave(array $c): array
    {
        if (empty($c['sect_id'])) {
            throw new ApiException('你尚未加入宗门');
        }
        $name = $this->sectName((int) $c['sect_id']);
        Database::execute('UPDATE `dy_cultivators` SET sect_id = NULL, sect_rank = "", sect_contribution = 0 WHERE id = ?', [$c['id']]);
        return ['message' => '你退出了 ' . $name . '，贡献点已清零。'];
    }

    /** 宗门详情。 */
    public function detail(array $c, int $sectId): array
    {
        $sect = Database::fetch('SELECT * FROM `dy_sects` WHERE id = ?', [$sectId]);
        if ($sect === null) {
            throw new ApiException('没有这座宗门');
        }
        $isMember = (int) $c['sect_id'] === $sectId;
        $sect['joined'] = $isMember;
        $sect['members'] = (int) (Database::value('SELECT COUNT(*) FROM `dy_cultivators` WHERE sect_id = ?', [$sectId]) ?? 0);
        $sect['rank'] = $isMember ? $c['sect_rank'] : '';
        $sect['contribution'] = $isMember ? (int) $c['sect_contribution'] : 0;
        $sect['tasks'] = $isMember ? $this->tasks($c, $sectId) : [];
        $sect['shop'] = $isMember ? $this->shop($c, $sectId) : [];
        return $sect;
    }

    /** @return array<int, array<string, mixed>> */
    private function tasks(array $c, int $sectId): array
    {
        $rows = Database::fetchAll(
            'SELECT t.*, COALESCE(p.progress, 0) AS progress, p.claimed_at, p.reset_date
             FROM `dy_sect_tasks` t
             LEFT JOIN `dy_sect_task_progress` p ON p.task_id = t.id AND p.cultivator_id = ?
             WHERE t.sect_id = ? ORDER BY t.id',
            [$c['id'], $sectId]
        );
        return array_map(static function (array $row): array {
            $row['progress'] = (int) $row['progress'];
            $row['done'] = $row['progress'] >= (int) $row['target'];
            $row['claimed'] = $row['claimed_at'] !== null && ($row['reset_date'] ?? null) === Util::today();
            return $row;
        }, $rows);
    }

    /** @return array<int, array<string, mixed>> */
    private function shop(array $c, int $sectId): array
    {
        return Database::fetchAll(
            'SELECT s.*, it.name, it.type, it.quality, it.description FROM `dy_sect_shop` s
             INNER JOIN `dy_items` it ON it.id = s.item_id WHERE s.sect_id = ? ORDER BY s.cost',
            [$sectId]
        );
    }

    /** 领取宗门任务奖励。 */
    public function claimTask(array $c, int $taskId): array
    {
        $task = Database::fetch('SELECT * FROM `dy_sect_tasks` WHERE id = ? AND sect_id = ?', [$taskId, $c['sect_id']]);
        if ($task === null) {
            throw new ApiException('宗门任务不存在');
        }
        $progress = Database::fetch(
            'SELECT * FROM `dy_sect_task_progress` WHERE cultivator_id = ? AND task_id = ? AND reset_date = ?',
            [$c['id'], $taskId, Util::today()]
        );
        if ($progress === null || (int) $progress['progress'] < (int) $task['target']) {
            throw new ApiException('任务尚未完成');
        }
        if ($progress['claimed_at'] !== null) {
            throw new ApiException('任务奖励已经领取过了');
        }

        Database::transaction(static function () use ($c, $task, $taskId): void {
            Database::execute(
                'UPDATE `dy_sect_task_progress` SET claimed_at = NOW() WHERE cultivator_id = ? AND task_id = ?',
                [$c['id'], $taskId]
            );
            $service = new CultivatorService();
            $service->gainExp($c, (int) $task['reward_exp'], '宗门任务');
            $service->gainStones((int) $c['id'], (int) $task['reward_stones']);
            Database::execute(
                'UPDATE `dy_cultivators` SET sect_contribution = sect_contribution + ? WHERE id = ?',
                [(int) $task['reward_contribution'], $c['id']]
            );
        });

        return [
            'message' => '完成宗门任务「' . $task['title'] . '」，获得 ' . $task['reward_exp'] . ' 修为、'
                . $task['reward_contribution'] . ' 贡献点、' . $task['reward_stones'] . ' 灵石。',
            'contribution' => (int) $task['reward_contribution'],
        ];
    }

    /** 宗门商店购买。 */
    public function buy(array $c, int $shopId): array
    {
        return Database::transaction(function () use ($c, $shopId): array {
            $row = Database::fetch('SELECT * FROM `dy_sect_shop` WHERE id = ? AND sect_id = ? FOR UPDATE', [$shopId, $c['sect_id']]);
            if ($row === null) {
                throw new ApiException('宗门商店中没有这件商品');
            }
            if ((int) $c['sect_contribution'] < (int) $row['cost']) {
                throw new ApiException('贡献点不足，需要 ' . $row['cost'] . ' 点');
            }
            Database::execute('UPDATE `dy_cultivators` SET sect_contribution = sect_contribution - ? WHERE id = ?', [(int) $row['cost'], $c['id']]);
            (new CultivatorService())->giveItem((int) $c['id'], (int) $row['item_id'], 1);
            return ['message' => '以 ' . $row['cost'] . ' 点贡献换得「' . ItemService::find((int) $row['item_id'])['name'] . '」。'];
        });
    }

    /** 晋升。 */
    public function promote(array $c): array
    {
        if (empty($c['sect_id'])) {
            throw new ApiException('你尚未加入宗门');
        }
        $current = 0;
        foreach (self::RANKS as $i => $rank) {
            if ($rank['name'] === $c['sect_rank']) {
                $current = $i;
                break;
            }
        }
        $next = self::RANKS[$current + 1] ?? null;
        if ($next === null) {
            throw new ApiException('你已经是本门长老，无可再升');
        }
        if ((int) $c['sect_contribution'] < (int) $next['need']) {
            throw new ApiException('晋升需要 ' . $next['need'] . ' 点贡献，当前 ' . $c['sect_contribution'] . ' 点');
        }
        $cost = (int) round((int) $next['need'] * 0.3);
        Database::execute(
            'UPDATE `dy_cultivators` SET sect_rank = ?, sect_contribution = sect_contribution - ? WHERE id = ?',
            [$next['name'], $cost, $c['id']]
        );
        return ['message' => '你晋升为' . $next['name'] . '，消耗 ' . $cost . ' 点贡献。', 'rank' => $next['name']];
    }

    /** @return array<string, mixed> */
    public function rankInfo(array $c): array
    {
        $current = 0;
        foreach (self::RANKS as $i => $rank) {
            if ($rank['name'] === $c['sect_rank']) {
                $current = $i;
                break;
            }
        }
        return [
            'current' => self::RANKS[$current]['name'],
            'next'    => self::RANKS[$current + 1] ?? null,
            'ranks'   => self::RANKS,
        ];
    }

    private function sectName(int $id): string
    {
        return (string) (Database::value('SELECT name FROM `dy_sects` WHERE id = ?', [$id]) ?? '宗门');
    }
}
