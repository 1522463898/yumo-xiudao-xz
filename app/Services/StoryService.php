<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Core\Setting;
use Daoyou\Domain\EnemyFactory;
use Daoyou\Domain\GameData;
use Daoyou\Support\Util;

/**
 * 世界：主线剧情、世界传闻、材料图鉴、百晓、云游商人、区域传送。
 */
final class StoryService
{
    // ------------------------------------------------------------------
    // 主线剧情
    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function chapters(array $c): array
    {
        $rows = Database::fetchAll('SELECT * FROM `dy_story_chapters` ORDER BY id');
        $progress = Database::fetchAll('SELECT chapter_id, progress, completed_at FROM `dy_story_progress` WHERE cultivator_id = ?', [$c['id']]);
        $map = [];
        foreach ($progress as $p) {
            $map[(int) $p['chapter_id']] = $p;
        }
        $current = (int) $c['story_chapter'] + 1;
        $list = [];
        foreach ($rows as $row) {
            $p = $map[(int) $row['id']] ?? null;
            $state = (int) $row['id'] <= (int) $c['story_chapter'] ? 'done' : ((int) $row['id'] === $current ? 'current' : 'locked');
            $list[] = [
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'act' => $row['act'],
                'area' => $row['area'],
                'objective' => $row['objective'],
                'target' => (int) $row['target'],
                'text' => $state === 'locked' ? '尚未解锁的章节。' : $row['text'],
                'progress' => (int) ($p['progress'] ?? 0),
                'state' => $state,
                'can_claim' => $state === 'current' && (int) ($p['progress'] ?? 0) >= (int) $row['target'],
                'reward_exp' => (int) $row['reward_exp'],
                'reward_stones' => (int) $row['reward_stones'],
                'reward_items' => Util::json($row['reward_items'] ?? null),
                'realm_req' => (int) $row['realm_req'],
            ];
        }
        return ['chapters' => $list, 'current' => $current, 'total' => count($rows)];
    }

    /** 剧情战：敌方单位取自章节配置。 */
    public function fight(array $c, int $chapterId): array
    {
        $chapter = $this->requireCurrent($c, $chapterId);
        if ((string) $chapter['objective'] !== 'enemy' || (int) $chapter['enemy_level'] <= 0) {
            throw new ApiException('这一章无需战斗');
        }
        if (HookService::currentProgress((int) $c['id'], $chapterId) >= (int) $chapter['target']) {
            throw new ApiException('此战的对手已被你击败，去领取章节奖励吧');
        }
        $stamina = new StaminaService();
        $stamina->spend($c, 'wild_search');
        $enemy = EnemyFactory::make((string) $chapter['enemy_name'], (int) $chapter['enemy_level'], ['水', '火', '土', '雷'][$chapterId % 4], [
            'realm' => '剧情',
            'hp' => (int) round((70 + $chapter['enemy_level'] * 52) * 1.6),
            'skills' => [['name' => '秘技', 'kind' => 'attack', 'power' => 1.4, 'cost' => 8, 'cooldown' => 2, 'effect' => '']],
        ]);
        $fight = (new BattleService())->fightNpc($c, $enemy, 'story', ['chapter_id' => $chapterId]);
        if ($fight['victory']) {
            HookService::writeProgress((int) $c['id'], $chapterId, 1, (int) $chapter['target']);
        }
        $exp = 60 + (int) $chapter['enemy_level'] * 12;
        (new CultivatorService())->gainExp($c, $exp, '剧情战');
        return [
            'victory' => $fight['victory'],
            'result'  => $fight['result'],
            'exp'     => $exp,
            'message' => $fight['victory'] ? '你赢下了这一战。' : '你败下阵来，回去再修炼一番吧。',
        ];
    }

    public function claim(array $c, int $chapterId): array
    {
        $chapter = $this->requireCurrent($c, $chapterId);
        if (HookService::currentProgress((int) $c['id'], $chapterId) < (int) $chapter['target']) {
            throw new ApiException('章节目标尚未完成');
        }
        $cultivator = new CultivatorService();
        $cultivator->gainExp($c, (int) $chapter['reward_exp'], '主线·' . $chapter['title']);
        $cultivator->gainStones((int) $c['id'], (int) $chapter['reward_stones']);
        $items = [];
        foreach (Util::json($chapter['reward_items'] ?? null) as $i) {
            if (is_array($i) && count($i) >= 2) {
                $cultivator->giveItem((int) $c['id'], (int) $i[0], (int) $i[1]);
                $items[] = ['item_id' => (int) $i[0], 'quantity' => (int) $i[1]];
            }
        }
        Database::execute('UPDATE `dy_cultivators` SET story_chapter = ? WHERE id = ?', [$chapterId, $c['id']]);
        Database::execute('UPDATE `dy_story_progress` SET completed_at = NOW() WHERE cultivator_id = ? AND chapter_id = ?', [$c['id'], $chapterId]);
        HookService::event((int) $c['id'], 'sync', 0, ['floor' => (int) $c['tower_best']]);
        if ((int) $chapter['id'] >= 4 && mt_rand(1, 100) <= 50) {
            RumorService::publish('world', sprintf('听说 %s 在%s走完了「%s」一段。', $c['name'], GameData::realmName((int) $c['realm'], (int) $c['stage']), $chapter['title']));
        }
        return [
            'chapter'  => $chapter,
            'exp'      => (int) $chapter['reward_exp'],
            'stones'   => (int) $chapter['reward_stones'],
            'items'    => $items,
            'message'  => '「' . $chapter['title'] . '」完结。' . ($chapterId >= 12 ? '主线至此告一段落，关外仍有无边的黑暗等待探索。' : '新的章节已开启。'),
        ];
    }

    // ------------------------------------------------------------------
    // 世界传闻
    // ------------------------------------------------------------------

    public function rumors(string $kind = 'all', int $afterId = 0): array
    {
        return RumorService::list($kind, $afterId, 40);
    }

    // ------------------------------------------------------------------
    // 材料图鉴
    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function library(array $c): array
    {
        $rows = Database::fetchAll(
            'SELECT l.*, i.name, i.quality, i.subtype, i.element, i.base_price FROM `dy_material_library` l
             INNER JOIN `dy_items` i ON i.id = l.item_id WHERE l.cultivator_id = ? ORDER BY i.quality DESC, i.id',
            [$c['id']]
        );
        $total = (int) Database::value("SELECT COUNT(*) FROM `dy_items` WHERE type = 'material'");
        foreach ($rows as &$row) {
            $row['identified'] = (int) $row['identified'];
            $row['detail'] = $row['identified'] ? '可用于铭刻、炼丹或炼器。' : '尚未鉴定，可在坊市花 1 气力鉴定详情。';
        }
        unset($row);
        return ['list' => $rows, 'discovered' => count($rows), 'total' => $total];
    }

    public function identify(array $c, int $itemId): array
    {
        $row = Database::fetch('SELECT * FROM `dy_material_library` WHERE cultivator_id = ? AND item_id = ?', [$c['id'], $itemId]);
        if ($row === null) {
            throw new ApiException('图鉴中还没有这种材料');
        }
        if ((int) $row['identified'] === 1) {
            throw new ApiException('这种材料已经鉴定过了');
        }
        $stamina = new StaminaService();
        $stamina->spend($c, 'inscribe');
        Database::execute('UPDATE `dy_material_library` SET identified = 1 WHERE id = ?', [$row['id']]);
        return ['message' => '鉴定完成。', 'item' => ItemService::find($itemId)];
    }

    // ------------------------------------------------------------------
    // 百晓
    // ------------------------------------------------------------------

    public function baixiao(string $category = 'term', string $keyword = ''): array
    {
        if (in_array($category, ['item', 'sect', 'beast', 'enemy'], true)) {
            return $this->baixiaoDynamic($category, $keyword);
        }
        $rows = Database::fetchAll('SELECT * FROM `dy_baixiao_entries` WHERE category = ? AND enabled = 1 ORDER BY id', [$category]);
        if ($keyword !== '') {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => str_contains((string) $r['title'], $keyword) || str_contains((string) $r['content'], $keyword)));
        }
        return ['category' => $category, 'list' => $rows];
    }

    private function baixiaoDynamic(string $category, string $keyword): array
    {
        $like = '%' . $keyword . '%';
        $list = [];
        if ($category === 'item') {
            $rows = $keyword === '' ? Database::fetchAll("SELECT * FROM `dy_items` WHERE type IN ('pill','talisman','manual') ORDER BY id") : Database::fetchAll('SELECT * FROM `dy_items` WHERE name LIKE ? ORDER BY id', [$like]);
            foreach ($rows as $r) {
                $list[] = ['title' => $r['name'], 'summary' => ItemService::typeLabel($r['type']) . '·' . $r['quality'], 'content' => $r['description']];
            }
        } elseif ($category === 'sect') {
            foreach (Database::fetchAll('SELECT * FROM `dy_sects ORDER BY id') as $r) {
                $list[] = ['title' => $r['name'], 'summary' => $r['element'] . '行 · ' . $r['doctrine'], 'content' => $r['description']];
            }
        } elseif ($category === 'beast') {
            foreach (GameData::ENEMIES as $e) {
                $list[] = ['title' => $e['name'], 'summary' => $e['element'] . '行妖物 · 建议 ' . $e['min_level'] . ' 级', 'content' => '出没于山野，击败后可能获得材料。'];
            }
        } else {
            foreach (Database::fetchAll('SELECT * FROM `dy_hunt_bosses ORDER BY level') as $r) {
                $list[] = ['title' => $r['name'], 'summary' => $r['element'] . '行妖王 · ' . $r['level'] . ' 级', 'content' => $r['hint']];
            }
        }
        return ['category' => $category, 'list' => $list];
    }

    // ------------------------------------------------------------------
    // 云游商人
    // ------------------------------------------------------------------

    public function wanderer(array $c): array
    {
        $this->refreshWanderer();
        $rows = Database::fetchAll(
            'SELECT w.*, i.name, i.quality, i.type, i.description FROM `dy_wanderer_goods` w INNER JOIN `dy_items` i ON i.id = w.item_id
             WHERE w.refresh_key = CURDATE() ORDER BY w.id',
        );
        return ['arrived' => Setting::bool('wanderer_enabled', true), 'goods' => $rows, 'refresh_at' => date('Y-m-d') . ' 23:59:59'];
    }

    public function buyFromWanderer(array $c, int $goodsId, int $quantity = 1): array
    {
        $goods = Database::fetch('SELECT w.*, i.name FROM `dy_wanderer_goods` w INNER JOIN `dy_items` i ON i.id = w.item_id WHERE w.id = ? AND w.refresh_key = CURDATE()', [$goodsId]);
        if ($goods === null) {
            throw new ApiException('货架上的货品不存在');
        }
        $quantity = max(1, min(10, $quantity));
        if ((int) $goods['stock'] < $quantity) {
            throw new ApiException('货品库存不足');
        }
        $price = (int) $goods['price'] * $quantity;
        if ((int) $c['spirit_stones'] < $price) {
            throw new ApiException("灵石不足：需要 {$price} 灵石");
        }
        (new CultivatorService())->gainStones((int) $c['id'], -$price);
        Database::execute('UPDATE `dy_wanderer_goods` SET stock = stock - ? WHERE id = ?', [$quantity, $goodsId]);
        (new CultivatorService())->giveItem((int) $c['id'], (int) $goods['item_id'], $quantity);
        return ['message' => "从云游商人处购得 {$goods['name']}×{$quantity}，花费 {$price} 灵石。"];
    }

    /** 每日刷新货架（cron 调用）。 */
    public function refreshWanderer(): int
    {
        $exists = Database::value('SELECT COUNT(*) FROM `dy_wanderer_goods` WHERE refresh_key = CURDATE()');
        if ((int) $exists > 0) {
            return 0;
        }
        Database::execute('DELETE FROM `dy_wanderer_goods` WHERE refresh_key < CURDATE()');
        $pool = Database::fetchAll("SELECT id, base_price, quality FROM `dy_items` WHERE type IN ('pill','talisman','manual','material','accessory') AND base_price > 0 ORDER BY RAND() LIMIT 6");
        $n = 0;
        foreach ($pool as $item) {
            Database::insert('dy_wanderer_goods', [
                'item_id' => (int) $item['id'],
                'price' => (int) round((float) $item['base_price'] * (ItemService::qualityRank((string) $item['quality']) >= 4 ? 0.7 : 0.8)),
                'stock' => ItemService::qualityRank((string) $item['quality']) >= 4 ? 1 : 5,
                'refresh_key' => date('Y-m-d'),
            ]);
            $n++;
        }
        if ($n > 0) {
            RumorService::publish('market', '一位云游商人挑着担子进了村，说是只在今日停留。');
        }
        return $n;
    }

    // ------------------------------------------------------------------
    // 区域传送
    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    public function map(array $c): array
    {
        $extra = Util::json($c['extra'] ?? null);
        $current = (string) ($extra['area_code'] ?? 'qingxi');
        $level = (int) $c['realm'] * 4 + (int) $c['stage'];
        $areas = [];
        foreach (GameData::AREAS as $area) {
            $areas[] = $area + [
                'current' => $area['code'] === $current,
                'unlocked' => $level + 2 >= (int) $area['level'],
                'cost' => $area['code'] === $current ? 0 : 50 * (int) $area['level'],
            ];
        }
        $here = Database::value('SELECT COUNT(*) FROM `dy_presence` WHERE area = ? AND updated_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)', [$current]);
        return ['areas' => $areas, 'current' => $current, 'here_count' => (int) $here];
    }

    public function transfer(array $c, string $areaCode): array
    {
        $area = null;
        foreach (GameData::AREAS as $a) {
            if ($a['code'] === $areaCode) {
                $area = $a;
            }
        }
        if ($area === null) {
            throw new ApiException('没有这个地方');
        }
        $level = (int) $c['realm'] * 4 + (int) $c['stage'];
        if ($level + 2 < (int) $area['level']) {
            throw new ApiException('修为不足，还去不了' . $area['name']);
        }
        $extra = Util::json($c['extra'] ?? null);
        if (($extra['area_code'] ?? 'qingxi') === $areaCode) {
            throw new ApiException('你已经在这里了');
        }
        $cost = 50 * (int) $area['level'];
        if ((int) $c['spirit_stones'] < $cost) {
            throw new ApiException("灵石不足：传送需要 {$cost} 灵石");
        }
        (new CultivatorService())->gainStones((int) $c['id'], -$cost);
        $extra['area_code'] = $areaCode;
        (new CultivatorService())->setExtra($c, $extra);
        Database::execute('INSERT INTO `dy_presence` (cultivator_id, area, scene) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE area = VALUES(area), scene = VALUES(scene), updated_at = NOW()', [$c['id'], $areaCode, $area['name']]);
        return ['area' => $area, 'cost' => $cost, 'message' => '传送阵白光一闪，你到了' . $area['name'] . '。'];
    }

    /** 心跳：记录当前所在区域与场景。 */
    public function presence(array $c, string $scene): void
    {
        $extra = Util::json($c['extra'] ?? null);
        $area = (string) ($extra['area_code'] ?? 'qingxi');
        Database::execute('INSERT INTO `dy_presence` (cultivator_id, area, scene) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE scene = VALUES(scene), updated_at = NOW()', [$c['id'], $area, mb_substr(Util::cleanText($scene, 40), 0, 40)]);
    }

    // ------------------------------------------------------------------

    private function requireCurrent(array $c, int $chapterId): array
    {
        if ($chapterId !== (int) $c['story_chapter'] + 1) {
            throw new ApiException('这一章现在还不能进行');
        }
        $chapter = Database::fetch('SELECT * FROM `dy_story_chapters` WHERE id = ?', [$chapterId]);
        if ($chapter === null) {
            throw new ApiException('章节不存在');
        }
        if ((int) $c['realm'] < (int) $chapter['realm_req']) {
            throw new ApiException('需达到【' . GameData::REALMS[(int) $chapter['realm_req']] . '】才能进入这一章');
        }
        return $chapter;
    }
}
