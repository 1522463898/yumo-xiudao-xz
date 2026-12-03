<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\Database;
use Daoyou\Support\Util;

/** 世界传闻：由战斗、拍卖、突破、围猎等事件自动生成的动态流。 */
final class RumorService
{
    public const KINDS = ['world', 'battle', 'arena', 'auction', 'breakthrough', 'hunt', 'invasion', 'market', 'sect'];

    public static function publish(string $kind, string $content): void
    {
        if (!in_array($kind, self::KINDS, true)) {
            $kind = 'world';
        }
        Database::insert('dy_rumors', ['kind' => $kind, 'content' => mb_substr($content, 0, 250)]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function list(string $kind = '', int $afterId = 0, int $limit = 30): array
    {
        $sql = 'SELECT id, kind, content, created_at FROM `dy_rumors`';
        $params = [];
        if ($kind !== '' && $kind !== 'all') {
            $sql .= ' WHERE kind = ?';
            $params[] = $kind;
        }
        if ($afterId > 0) {
            $sql .= ($params === [] ? ' WHERE' : ' AND') . ' id > ?';
            $params[] = $afterId;
        }
        $sql .= ' ORDER BY id DESC LIMIT ' . max(1, min(100, $limit));
        return Database::fetchAll($sql, $params);
    }

    /** 清理 7 天前的传闻。 */
    public static function cleanup(): int
    {
        return Database::execute('DELETE FROM `dy_rumors` WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)');
    }
}
