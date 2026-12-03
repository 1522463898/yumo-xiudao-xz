<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\Database;
use Daoyou\Domain\GameData;

/**
 * 领域事件钩子：把各模块里发生的事（战斗、炼丹、突破……）汇聚到主线进度与世界传闻。
 * 上游用 NATS 领域事件 + 投影器实现，这里用同步调用替代。
 */
final class HookService
{
    /**
     * @param array<string, mixed> $ctx 例如 ['floor'=>5] / ['realm'=>2] / ['victory'=>true]
     */
    public static function event(int $cultivatorId, string $type, int $amount = 1, array $ctx = []): void
    {
        $c = Database::fetch('SELECT id, name, realm, stage, story_chapter, tower_best FROM `dy_cultivators` WHERE id = ?', [$cultivatorId]);
        if ($c === null) {
            return;
        }

        self::advanceStory($c, $type, $amount, $ctx);

        if ($type === 'breakthrough' && mt_rand(1, 100) <= 60) {
            $realm = GameData::REALMS[(int) $c['realm']] ?? '';
            RumorService::publish('breakthrough', sprintf('%s 突破至【%s】，引来一阵灵气动荡。', $c['name'], $realm));
        }
        if ($type === 'hunt' && ($ctx['defeated'] ?? false)) {
            RumorService::publish('hunt', sprintf('围猎告捷：%s 所在的队伍讨伐了妖王「%s」。', $c['name'], (string) ($ctx['boss'] ?? '')));
        }
        if ($type === 'invasion' && ($ctx['wave_clear'] ?? false)) {
            RumorService::publish('invasion', sprintf('魔潮第 %d 波被正道修士击退，%s 亦在其中。', (int) ($ctx['wave'] ?? 0), $c['name']));
        }
    }

    /** 推进当前主线章节。 */
    private static function advanceStory(array $c, string $type, int $amount, array $ctx): void
    {
        $chapterId = (int) $c['story_chapter'] + 1;
        $chapter = Database::fetch('SELECT * FROM `dy_story_chapters` WHERE id = ?', [$chapterId]);
        if ($chapter === null) {
            return;
        }

        $objective = (string) $chapter['objective'];
        $progress = null;
        switch ($objective) {
            case 'battle':
                if ($type === 'battle' && ($ctx['victory'] ?? false)) {
                    $progress = (int) self::currentProgress((int) $c['id'], $chapterId) + $amount;
                }
                break;
            case 'cultivate':
                if ($type === 'cultivate') {
                    $progress = (int) self::currentProgress((int) $c['id'], $chapterId) + $amount;
                }
                break;
            case 'alchemy':
                if ($type === 'alchemy') {
                    $progress = (int) self::currentProgress((int) $c['id'], $chapterId) + $amount;
                }
                break;
            case 'join_sect':
                if ($type === 'join_sect') {
                    $progress = 1;
                }
                break;
            case 'tower':
                if ($type === 'tower') {
                    $progress = max((int) ($ctx['floor'] ?? 0), (int) $c['tower_best']);
                }
                break;
            case 'realm':
                if ($type === 'breakthrough' || $type === 'sync') {
                    $progress = (int) $c['realm'] * 4 + (int) $c['stage'];
                }
                break;
            case 'enemy':
                return; // 由 StoryService::fight 直接写入
        }
        if ($progress === null) {
            return;
        }
        self::writeProgress((int) $c['id'], $chapterId, $progress, (int) $chapter['target']);
    }

    public static function currentProgress(int $cid, int $chapterId): int
    {
        return (int) (Database::value('SELECT progress FROM `dy_story_progress` WHERE cultivator_id = ? AND chapter_id = ?', [$cid, $chapterId]) ?? 0);
    }

    public static function writeProgress(int $cid, int $chapterId, int $progress, int $target): void
    {
        $progress = min($progress, max(1, $target));
        $exists = Database::fetch('SELECT id FROM `dy_story_progress` WHERE cultivator_id = ? AND chapter_id = ?', [$cid, $chapterId]);
        if ($exists !== null) {
            Database::execute('UPDATE `dy_story_progress` SET progress = GREATEST(progress, ?) WHERE id = ?', [$progress, $exists['id']]);
            return;
        }
        Database::insert('dy_story_progress', [
            'cultivator_id' => $cid,
            'chapter_id'    => $chapterId,
            'progress'      => $progress,
        ]);
    }

    /** 修士登录时同步一次状态型目标（境界 / 镇妖塔）。 */
    public static function sync(array $c): void
    {
        self::event((int) $c['id'], 'sync', 0, ['floor' => (int) $c['tower_best']]);
    }
}
