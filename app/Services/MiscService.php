<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Support\Util;

/** 灵田、灵兽、功德、兑换码、公告、反馈。 */
final class MiscService
{
    /** 灵田。 */
    public function spiritField(array $c): array
    {
        $plots = [];
        for ($i = 0; $i < 3; $i++) {
            $row = Database::fetch('SELECT * FROM `dy_spirit_fields` WHERE cultivator_id = ? AND plot = ?', [$c['id'], $i]);
            if ($row === null) {
                Database::insert('dy_spirit_fields', ['cultivator_id' => $c['id'], 'plot' => $i]);
                $row = Database::fetch('SELECT * FROM `dy_spirit_fields` WHERE cultivator_id = ? AND plot = ?', [$c['id'], $i]);
            }
            $row['ready'] = !empty($row['ready_at']) && strtotime((string) $row['ready_at']) <= time();
            $row['seed_name'] = $row['seed_item_id'] ? (ItemService::find((int) $row['seed_item_id'])['name'] ?? '') : '';
            $row['ready_in'] = $this->left((string) ($row['ready_at'] ?? ''));
            $plots[] = $row;
        }
        return $plots;
    }

    public function plant(array $c, int $plot, int $seedItemId): array
    {
        $seed = ItemService::find($seedItemId);
        if ($seed === null || (string) $seed['type'] !== 'seed') {
            throw new ApiException('这不是可以栽种的种子');
        }
        $row = Database::fetch('SELECT * FROM `dy_spirit_fields` WHERE cultivator_id = ? AND plot = ?', [$c['id'], $plot]);
        if ($row === null) {
            throw new ApiException('这块灵田不存在');
        }
        if (!empty($row['seed_item_id']) && !empty($row['ready_at']) && strtotime((string) $row['ready_at']) > time()) {
            throw new ApiException('这块灵田里还有作物');
        }
        $craft = new CraftService();
        if ($craft->countItem((int) $c['id'], $seedItemId) < 1) {
            throw new ApiException('背包里没有这种种子');
        }

        $minutes = 10;
        $craft->consumeItemPublic((int) $c['id'], $seedItemId, 1);
        Database::execute(
            'UPDATE `dy_spirit_fields` SET seed_item_id = ?, planted_at = NOW(), ready_at = ?, crop = ? WHERE cultivator_id = ? AND plot = ?',
            [$seedItemId, date('Y-m-d H:i:s', time() + $minutes * 60), '灵草', $c['id'], $plot]
        );
        return ['message' => '你把种子埋进灵田，大约 ' . $minutes . ' 分钟后可以收成。'];
    }

    public function harvest(array $c, int $plot): array
    {
        $row = Database::fetch('SELECT * FROM `dy_spirit_fields` WHERE cultivator_id = ? AND plot = ?', [$c['id'], $plot]);
        if ($row === null || empty($row['seed_item_id'])) {
            throw new ApiException('这块灵田是空的');
        }
        if (empty($row['ready_at']) || strtotime((string) $row['ready_at']) > time()) {
            throw new ApiException('灵草尚未成熟，还需 ' . $this->left((string) $row['ready_at']));
        }

        $quantity = random_int(3, 6);
        (new CultivatorService())->giveItem((int) $c['id'], 17, $quantity);
        $extra = '';
        if (mt_rand(1, 100) <= 15 + (int) $c['luck']) {
            (new CultivatorService())->giveItem((int) $c['id'], 21, 1);
            $extra = '，还意外挖到一枚妖丹';
        }
        Database::execute(
            'UPDATE `dy_spirit_fields` SET seed_item_id = NULL, planted_at = NULL, ready_at = NULL, crop = "" WHERE cultivator_id = ? AND plot = ?',
            [$c['id'], $plot]
        );
        return ['message' => '你收成了灵草 ×' . $quantity . $extra . '。', 'quantity' => $quantity];
    }

    /** 灵兽。 */
    public function beasts(array $c): array
    {
        return Database::fetchAll('SELECT * FROM `dy_beasts` WHERE cultivator_id = ? ORDER BY active DESC, id DESC', [$c['id']]);
    }

    public function capture(array $c): array
    {
        $cost = 300;
        if ((int) $c['spirit_stones'] < $cost) {
            throw new ApiException('灵石不足，驯兽需要 ' . $cost . ' 灵石');
        }
        $chance = 0.35 + (int) $c['luck'] * 0.012;
        if (mt_rand(1, 10000) > (int) round($chance * 10000)) {
            (new CultivatorService())->gainStones((int) $c['id'], -$cost);
            return ['success' => false, 'message' => '灵兽挣脱了束缚，消失在山林里。', 'stones' => -$cost];
        }

        $pool = [26, 27, 28, 29];
        $weights = [50, 30, 15, 5];
        $roll = mt_rand(1, 100);
        $itemId = 26;
        $acc = 0;
        foreach ($weights as $i => $weight) {
            $acc += $weight;
            if ($roll <= $acc) {
                $itemId = $pool[$i];
                break;
            }
        }
        $item = ItemService::find($itemId);
        (new CultivatorService())->gainStones((int) $c['id'], -$cost);
        Database::insert('dy_beasts', [
            'cultivator_id' => $c['id'],
            'item_id'       => $itemId,
            'name'          => $item['name'],
            'element'       => $item['element'],
            'level'         => 1,
            'attack_bonus'  => (int) ($item['props']['attack'] ?? 0),
            'hp_bonus'      => (int) ($item['props']['hp'] ?? 0),
            'active'        => 0,
        ]);
        return ['success' => true, 'beast' => $item, 'message' => '你驯服了一只「' . $item['name'] . '」。', 'stones' => -$cost];
    }

    public function feedBeast(array $c, int $beastId): array
    {
        $beast = Database::fetch('SELECT * FROM `dy_beasts` WHERE id = ? AND cultivator_id = ?', [$beastId, $c['id']]);
        if ($beast === null) {
            throw new ApiException('没有这只灵兽');
        }
        if ((int) $beast['level'] >= 20) {
            throw new ApiException('这只灵兽已经成长到极限');
        }
        $craft = new CraftService();
        if ($craft->countItem((int) $c['id'], 17) < 3) {
            throw new ApiException('需要灵草 ×3 作为饲料');
        }
        $craft->consumeItemPublic((int) $c['id'], 17, 3);
        $level = (int) $beast['level'] + 1;
        $attack = (int) round((int) $beast['attack_bonus'] * (1 + 0.12 * $level));
        $hp = (int) round((int) $beast['hp_bonus'] * (1 + 0.12 * $level));
        Database::execute('UPDATE `dy_beasts` SET level = ?, attack_bonus = ?, hp_bonus = ? WHERE id = ?', [$level, $attack, $hp, $beastId]);
        return ['message' => '「' . $beast['name'] . '」升到 ' . $level . ' 级。'];
    }

    public function setActiveBeast(array $c, int $beastId): array
    {
        $beast = Database::fetch('SELECT * FROM `dy_beasts` WHERE id = ? AND cultivator_id = ?', [$beastId, $c['id']]);
        if ($beast === null) {
            throw new ApiException('没有这只灵兽');
        }
        Database::execute('UPDATE `dy_beasts` SET active = 0 WHERE cultivator_id = ?', [$c['id']]);
        Database::execute('UPDATE `dy_beasts` SET active = 1 WHERE id = ?', [$beastId]);
        return ['message' => '「' . $beast['name'] . '」开始跟随你。'];
    }

    /** 功德簿。 */
    public function sponsors(): array
    {
        return Database::fetchAll('SELECT name, amount, message, created_at FROM `dy_sponsors` WHERE visible = 1 ORDER BY amount DESC, id DESC LIMIT 50');
    }

    public function addSponsor(string $name, float $amount, string $message): array
    {
        $name = Util::cleanText($name, 30) ?: '无名道友';
        $message = Util::cleanText($message, 100);
        if ($amount <= 0) {
            throw new ApiException('请填写功德数额');
        }
        Database::insert('dy_sponsors', ['name' => $name, 'amount' => round($amount, 2), 'message' => $message]);
        return ['message' => '功德已记入功德簿，多谢道友。'];
    }

    /** 兑换码。 */
    public function redeem(array $c, string $code): array
    {
        $code = trim($code);
        $row = Database::fetch('SELECT * FROM `dy_redeem_codes` WHERE code = ?', [$code]);
        if ($row === null || (int) $row['enabled'] !== 1) {
            throw new ApiException('兑换码无效');
        }
        if (!empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time()) {
            throw new ApiException('兑换码已过期');
        }
        if ((int) $row['max_uses'] > 0 && (int) $row['used_count'] >= (int) $row['max_uses']) {
            throw new ApiException('兑换码已被用完');
        }
        if (Database::fetch('SELECT id FROM `dy_redeem_records` WHERE code_id = ? AND cultivator_id = ?', [$row['id'], $c['id']]) !== null) {
            throw new ApiException('你已经用过这个兑换码了');
        }

        $rewards = Util::json($row['rewards']);
        $stones = (int) ($rewards['stones'] ?? 0);
        $exp = (int) ($rewards['exp'] ?? 0);
        $reputation = (int) ($rewards['reputation'] ?? 0);
        $items = [];
        foreach ((array) ($rewards['items'] ?? []) as $drop) {
            $items[] = ['item_id' => (int) $drop['item_id'], 'quantity' => (int) ($drop['quantity'] ?? 1)];
        }

        Database::transaction(static function () use ($c, $row, $stones, $exp, $reputation, $items): void {
            $service = new CultivatorService();
            $service->gainStones((int) $c['id'], $stones);
            $service->gainExp($c, $exp, '兑换码');
            foreach ($items as $item) {
                $service->giveItem((int) $c['id'], $item['item_id'], $item['quantity']);
            }
            if ($reputation > 0) {
                Database::execute('UPDATE `dy_cultivators` SET reputation = reputation + ? WHERE id = ?', [$reputation, $c['id']]);
            }
            Database::execute('UPDATE `dy_redeem_codes` SET used_count = used_count + 1 WHERE id = ?', [$row['id']]);
            Database::insert('dy_redeem_records', ['code_id' => $row['id'], 'cultivator_id' => $c['id']]);
        });

        $text = [];
        if ($stones > 0) {
            $text[] = $stones . ' 灵石';
        }
        if ($exp > 0) {
            $text[] = $exp . ' 修为';
        }
        if ($reputation > 0) {
            $text[] = $reputation . ' 声望';
        }
        foreach ($items as $item) {
            $text[] = (ItemService::find($item['item_id'])['name'] ?? '物品') . '×' . $item['quantity'];
        }

        return ['message' => '兑换成功，获得：' . implode('、', $text) . '。'];
    }

    /** 公告。 */
    public function announcements(): array
    {
        return Database::fetchAll('SELECT * FROM `dy_announcements` WHERE enabled = 1 ORDER BY id DESC LIMIT 10');
    }

    public function feedback(int $cid, string $content, string $contact): array
    {
        $content = Util::cleanText($content, 500);
        if (mb_strlen($content) < 5) {
            throw new ApiException('反馈内容太短了');
        }
        Database::insert('dy_feedbacks', [
            'cultivator_id' => $cid,
            'content'       => $content,
            'contact'       => Util::cleanText($contact, 60),
        ]);
        return ['message' => '多谢道友反馈，我们会尽快查看。'];
    }

    private function left(string $time): string
    {
        $left = strtotime($time) - time();
        if ($left <= 0) {
            return '已成熟';
        }
        if ($left < 3600) {
            return ceil($left / 60) . ' 分钟';
        }
        return intdiv($left, 3600) . ' 小时 ' . intdiv($left % 3600, 60) . ' 分钟';
    }
}
