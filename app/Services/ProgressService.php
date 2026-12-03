<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Domain\GameData;
use Daoyou\Support\Util;

/** 每日任务 / 成就 / 宗门任务进度。 */
final class ProgressService
{
    private const DAILY_TYPES = ['exp', 'battle', 'alchemy', 'forge', 'tower', 'chat'];

    /** 记录一次进度。 */
    public function record(int $cultivatorId, string $type, int $amount = 1, int $sectId = 0): void
    {
        if ($amount <= 0 || !in_array($type, self::DAILY_TYPES, true)) {
            return;
        }
        $today = Util::today();

        $tasks = Database::fetchAll('SELECT id, target FROM `dy_daily_tasks` WHERE type = ?', [$type]);
        foreach ($tasks as $task) {
            $this->bumpProgress('dy_daily_progress', $cultivatorId, (int) $task['id'], $amount, $today, (int) $task['target']);
        }

        if ($sectId > 0) {
            $sectTasks = Database::fetchAll('SELECT id, target FROM `dy_sect_tasks` WHERE sect_id = ? AND type = ?', [$sectId, $type]);
            foreach ($sectTasks as $task) {
                $this->bumpProgress('dy_sect_task_progress', $cultivatorId, (int) $task['id'], $amount, $today, (int) $task['target']);
            }
        }
    }

    private function bumpProgress(string $table, int $cid, int $taskId, int $amount, string $today, int $target): void
    {
        $column = $table === 'dy_daily_progress' ? 'task_id' : 'task_id';
        $row = Database::fetch(
            "SELECT * FROM `{$table}` WHERE cultivator_id = ? AND {$column} = ?",
            [$cid, $taskId]
        );
        if ($row === null) {
            Database::insert($table, [
                'cultivator_id' => $cid,
                'task_id'       => $taskId,
                'progress'      => min($target, $amount),
                'reset_date'    => $today,
                'claimed_at'    => null,
            ]);
            return;
        }
        if (($row['reset_date'] ?? null) !== $today) {
            Database::execute(
                "UPDATE `{$table}` SET progress = ?, reset_date = ?, claimed_at = NULL WHERE cultivator_id = ? AND task_id = ?",
                [min($target, $amount), $today, $cid, $taskId]
            );
            return;
        }
        Database::execute(
            "UPDATE `{$table}` SET progress = LEAST(?, progress + ?) WHERE cultivator_id = ? AND task_id = ?",
            [$target, $amount, $cid, $taskId]
        );
    }

    /** 每日任务列表。 */
    public function dailyState(array $c): array
    {
        $today = Util::today();
        if (($c['daily_task_reset'] ?? null) !== $today) {
            Database::execute(
                'UPDATE `dy_daily_progress` SET progress = 0, claimed_at = NULL, reset_date = ? WHERE cultivator_id = ?',
                [$today, $c['id']]
            );
            Database::execute('UPDATE `dy_cultivators` SET daily_task_reset = ? WHERE id = ?', [$today, $c['id']]);
        }

        $rows = Database::fetchAll(
            'SELECT t.*, COALESCE(p.progress, 0) AS progress, p.claimed_at, p.reset_date
             FROM `dy_daily_tasks` t
             LEFT JOIN `dy_daily_progress` p ON p.task_id = t.id AND p.cultivator_id = ?
             ORDER BY t.id',
            [$c['id']]
        );

        return array_map(static function (array $row): array {
            $row['progress'] = (int) $row['progress'];
            $row['done'] = $row['progress'] >= (int) $row['target'];
            $row['claimed'] = $row['claimed_at'] !== null && ($row['reset_date'] ?? null) === Util::today();
            return $row;
        }, $rows);
    }

    /** 领取每日任务奖励。 */
    public function claimDaily(array $c, int $taskId): array
    {
        $this->dailyState($c);
        $task = Database::fetch('SELECT * FROM `dy_daily_tasks` WHERE id = ?', [$taskId]);
        if ($task === null) {
            throw new ApiException('任务不存在');
        }
        $progress = Database::fetch(
            'SELECT * FROM `dy_daily_progress` WHERE cultivator_id = ? AND task_id = ? AND reset_date = ?',
            [$c['id'], $taskId, Util::today()]
        );
        if ($progress === null || (int) $progress['progress'] < (int) $task['target']) {
            throw new ApiException('任务尚未完成');
        }
        if ($progress['claimed_at'] !== null) {
            throw new ApiException('奖励已经领取过了');
        }

        Database::transaction(static function () use ($c, $task, $taskId): void {
            Database::execute(
                'UPDATE `dy_daily_progress` SET claimed_at = NOW() WHERE cultivator_id = ? AND task_id = ?',
                [$c['id'], $taskId]
            );
            (new CultivatorService())->gainExp($c, (int) $task['reward_exp'], '每日任务');
            (new CultivatorService())->gainStones((int) $c['id'], (int) $task['reward_stones']);
        });

        return [
            'message' => '完成任务「' . $task['title'] . '」，获得 ' . $task['reward_exp'] . ' 修为、' . $task['reward_stones'] . ' 灵石。',
            'exp' => (int) $task['reward_exp'],
            'stones' => (int) $task['reward_stones'],
        ];
    }

    /** 成就列表并同步进度。 */
    public function achievements(array $c): array
    {
        $this->syncAchievements($c);
        return Database::fetchAll(
            'SELECT a.*, COALESCE(p.progress, 0) AS progress, p.claimed_at
             FROM `dy_achievements` a
             LEFT JOIN `dy_achievement_progress` p ON p.achievement_id = a.id AND p.cultivator_id = ?
             ORDER BY a.id',
            [$c['id']]
        );
    }

    private function syncAchievements(array $c): void
    {
        $stats = [
            'create'   => 1,
            'realm'    => (int) $c['realm'],
            'wins'     => (int) $c['wins'],
            'tower'    => (int) $c['tower_best'],
            'alchemy'  => (int) (Database::value('SELECT success_count FROM `dy_craft_mastery` WHERE cultivator_id = ? AND craft = "alchemy"', [$c['id']]) ?? 0),
            'forge'    => (int) (Database::value('SELECT success_count FROM `dy_craft_mastery` WHERE cultivator_id = ? AND craft = "forge"', [$c['id']]) ?? 0),
            'stones'   => (int) $c['spirit_stones'],
            'secret'   => (int) (Database::value('SELECT COUNT(*) FROM `dy_secret_realm_runs` WHERE cultivator_id = ? AND status = "cleared"', [$c['id']]) ?? 0),
            'sect'     => !empty($c['sect_id']) ? 1 : 0,
        ];

        foreach (Database::fetchAll('SELECT * FROM `dy_achievements`') as $achievement) {
            $condition = Util::json($achievement['condition'] ?? null);
            $type = (string) ($condition['type'] ?? '');
            $target = (int) ($condition['value'] ?? 1);
            $progress = (int) ($stats[$type] ?? 0);

            $exists = Database::fetch(
                'SELECT * FROM `dy_achievement_progress` WHERE cultivator_id = ? AND achievement_id = ?',
                [$c['id'], $achievement['id']]
            );
            if ($exists === null) {
                Database::insert('dy_achievement_progress', [
                    'cultivator_id'   => $c['id'],
                    'achievement_id'  => $achievement['id'],
                    'progress'        => min($target, $progress),
                    'claimed_at'      => null,
                ]);
            } elseif ((int) $exists['progress'] < $target && (int) $exists['claimed_at'] === 0) {
                Database::execute(
                    'UPDATE `dy_achievement_progress` SET progress = ? WHERE cultivator_id = ? AND achievement_id = ?',
                    [min($target, $progress), $c['id'], $achievement['id']]
                );
            }
        }
    }

    /** 领取成就奖励。 */
    public function claimAchievement(array $c, int $achievementId): array
    {
        $achievement = Database::fetch('SELECT * FROM `dy_achievements` WHERE id = ?', [$achievementId]);
        if ($achievement === null) {
            throw new ApiException('成就不存在');
        }
        $progress = Database::fetch(
            'SELECT * FROM `dy_achievement_progress` WHERE cultivator_id = ? AND achievement_id = ?',
            [$c['id'], $achievementId]
        );
        if ($progress === null) {
            throw new ApiException('成就尚未解锁');
        }
        $condition = Util::json($achievement['condition'] ?? null);
        if ((int) $progress['progress'] < (int) ($condition['value'] ?? 1)) {
            throw new ApiException('成就尚未解锁');
        }
        if ($progress['claimed_at'] !== null) {
            throw new ApiException('成就奖励已经领取过了');
        }

        Database::transaction(static function () use ($c, $achievement, $achievementId): void {
            Database::execute(
                'UPDATE `dy_achievement_progress` SET claimed_at = NOW() WHERE cultivator_id = ? AND achievement_id = ?',
                [$c['id'], $achievementId]
            );
            $service = new CultivatorService();
            $service->gainStones((int) $c['id'], (int) $achievement['reward_stones']);
            if ((int) $achievement['reward_reputation'] > 0) {
                Database::execute(
                    'UPDATE `dy_cultivators` SET reputation = reputation + ? WHERE id = ?',
                    [(int) $achievement['reward_reputation'], $c['id']]
                );
            }
            if (!empty($achievement['reward_item_id'])) {
                $service->giveItem((int) $c['id'], (int) $achievement['reward_item_id'], (int) $achievement['reward_item_qty']);
            }
        });

        return [
            'message' => '达成成就「' . $achievement['name'] . '」，获得 ' . $achievement['reward_stones'] . ' 灵石'
                . ((int) $achievement['reward_reputation'] > 0 ? '、' . $achievement['reward_reputation'] . ' 声望' : '')
                . '。',
        ];
    }
}
