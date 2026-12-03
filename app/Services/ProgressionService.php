<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Core\Setting;
use Daoyou\Domain\GameData;
use Daoyou\Support\Util;

/**
 * 修行进阶：炼体（body cultivation）、客栈恢复、属性重置、洗髓换灵根、命格重塑、顿悟、功法抽取。
 * 数值口径取自上游 body-cultivation/pack.ts、manuals/enlightenment.ts、InnRecoveryService、FateReshapeService。
 */
final class ProgressionService
{
    public const BODY_TRACKS = ['skin', 'bone', 'organ', 'blood', 'spirit'];

    public const BODY_REALMS = [
        ['key' => 'mortal_body', 'label' => '凡躯', 'total' => 0, 'realm' => 0],
        ['key' => 'bronze_skin', 'label' => '铜皮', 'total' => 12, 'realm' => 0],
        ['key' => 'iron_bone', 'label' => '铁骨', 'total' => 30, 'realm' => 1],
        ['key' => 'jade_marrow', 'label' => '玉髓', 'total' => 55, 'realm' => 2],
        ['key' => 'golden_body', 'label' => '金身', 'total' => 90, 'realm' => 3],
        ['key' => 'dharma_body', 'label' => '法身', 'total' => 140, 'realm' => 4],
        ['key' => 'dao_body', 'label' => '道体', 'total' => 220, 'realm' => 6],
    ];

    /** @return array<string, mixed> */
    public function bodyStatus(array $c): array
    {
        $total = $this->bodyTotal($c);
        $realmIndex = 0;
        foreach (self::BODY_REALMS as $i => $realm) {
            if ($total >= $realm['total']) {
                $realmIndex = $i;
            }
        }
        $next = self::BODY_REALMS[$realmIndex + 1] ?? null;
        return [
            'tracks' => [
                ['key' => 'skin', 'name' => '炼体·皮肤', 'level' => (int) $c['body_skin'], 'desc' => '减少受到的物理伤害'],
                ['key' => 'bone', 'name' => '炼体·筋骨', 'level' => (int) $c['body_bone'], 'desc' => '提高造成的物理伤害'],
                ['key' => 'organ', 'name' => '炼体·脏腑', 'level' => (int) $c['body_organ'], 'desc' => '提高法术伤害与命中'],
                ['key' => 'blood', 'name' => '炼体·气血', 'level' => (int) $c['body_blood'], 'desc' => '提高气血上限'],
                ['key' => 'spirit', 'name' => '炼体·元神', 'level' => (int) $c['body_spirit'], 'desc' => '减少受到的法术伤害'],
            ],
            'realm'       => self::BODY_REALMS[$realmIndex],
            'next_realm'  => $next,
            'total_level' => $total,
            'exp'         => (int) $c['body_exp'],
            'exp_needed'  => $this->bodyExpNeeded($total),
            'train_cost'  => $this->trainCost($total),
            'capped'      => $next !== null && (int) $c['realm'] < $next['realm'],
        ];
    }

    /** 炼体：消耗灵石与气力积累进度，进度满则所选脉升一级。 */
    public function trainBody(array $c, string $track): array
    {
        if (!in_array($track, self::BODY_TRACKS, true)) {
            throw new ApiException('未知的炼体脉络');
        }
        $stamina = new StaminaService();
        $stamina->spend($c, 'body_train');

        $total = $this->bodyTotal($c);
        $status = $this->bodyStatus($c);
        if ($status['next_realm'] === null && $status['exp'] >= $status['exp_needed']) {
            throw new ApiException('已炼至道体，肉身再无可精进之处');
        }
        if ($status['capped'] && $status['exp'] >= $status['exp_needed']) {
            throw new ApiException('需先突破至【' . GameData::REALMS[$status['next_realm']['realm']] . '】，肉身才能承载更高一重的炼体境界');
        }
        $cost = $this->trainCost($total);
        if ((int) $c['spirit_stones'] < $cost) {
            throw new ApiException("灵石不足：炼体需要 {$cost} 灵石");
        }
        (new CultivatorService())->gainStones((int) $c['id'], -$cost);

        $gain = Util::random(10, 16) + (int) ($c['physique'] * 0.3);
        $exp = (int) $c['body_exp'] + $gain;
        $needed = $this->bodyExpNeeded($total);
        $levelUp = false;
        if ($exp >= $needed && !($status['capped'] || $status['next_realm'] === null)) {
            $exp -= $needed;
            $levelUp = true;
            Database::execute("UPDATE `dy_cultivators` SET `body_{$track}` = `body_{$track}` + 1 WHERE id = ?", [$c['id']]);
        }
        Database::execute('UPDATE `dy_cultivators` SET body_exp = ? WHERE id = ?', [min($exp, $needed), $c['id']]);
        Database::insert('dy_cultivation_logs', [
            'cultivator_id' => $c['id'],
            'action'        => '炼体',
            'exp_gained'    => $gain,
            'detail'        => '淬炼' . ['skin' => '皮肤', 'bone' => '筋骨', 'organ' => '脏腑', 'blood' => '气血', 'spirit' => '元神'][$track] . ($levelUp ? '，更进一层' : ''),
        ]);
        HookService::event((int) $c['id'], 'body_train', 1);

        $fresh = Database::fetch('SELECT * FROM `dy_cultivators` WHERE id = ?', [$c['id']]);
        return [
            'gain'     => $gain,
            'level_up' => $levelUp,
            'track'    => $track,
            'message'  => $levelUp ? '筋骨铮鸣，炼体更进一层。' : "淬炼得法，炼体进度 +{$gain}。",
            'status'   => $this->bodyStatus($fresh),
        ];
    }

    /** 客栈：花灵石一次回满气血与真元。 */
    public function innRest(array $c): array
    {
        $level = (int) $c['realm'] * 4 + (int) $c['stage'];
        $price = Setting::int('inn_price', 30) + $level * 10;
        if ((int) $c['spirit_stones'] < $price) {
            throw new ApiException("灵石不足：住店需要 {$price} 灵石");
        }
        $stats = (new CultivatorService())->fullProfile($c)['stats'];
        (new CultivatorService())->gainStones((int) $c['id'], -$price);
        Database::execute('UPDATE `dy_cultivators` SET hp = ?, qi = ? WHERE id = ?', [(int) $stats['hp_max'], (int) $stats['qi_max'], $c['id']]);
        Database::insert('dy_cultivation_logs', [
            'cultivator_id' => $c['id'], 'action' => '客栈', 'exp_gained' => 0, 'detail' => '在悦来客栈歇了一晚，气血真元尽复。',
        ]);
        return ['price' => $price, 'message' => "你在悦来客栈歇了一晚（{$price} 灵石），气血与真元尽复。"];
    }

    /** 属性重置：把已分配的属性点收回。 */
    public function resetAttributes(array $c): array
    {
        $price = Setting::int('attribute_reset_price', 2000);
        if ((int) $c['spirit_stones'] < $price) {
            throw new ApiException("灵石不足：重置属性需要 {$price} 灵石");
        }
        $attrs = ['strength', 'physique', 'agility', 'spirit', 'sense', 'luck'];
        $refund = 0;
        $sets = [];
        foreach ($attrs as $attr) {
            $base = $attr === 'luck' ? 10 : 10;
            $points = max(0, (int) $c[$attr] - $base);
            $refund += $points;
            $sets[] = "`{$attr}` = {$base}";
        }
        if ($refund === 0) {
            throw new ApiException('当前没有已分配的属性点');
        }
        (new CultivatorService())->gainStones((int) $c['id'], -$price);
        $refundTotal = $refund + (int) $c['free_points'];
        Database::execute('UPDATE `dy_cultivators` SET ' . implode(', ', $sets) . ', free_points = ? WHERE id = ?', [$refundTotal, $c['id']]);
        return ['refund' => $refundTotal, 'price' => $price, 'message' => "属性已重置，{$refundTotal} 点可重新分配（花费 {$price} 灵石）。"];
    }

    /** 洗髓：消耗洗髓丹，随机换一个与当前不同的灵根。 */
    public function marrowWash(array $c): array
    {
        $pill = ItemService::findByCode('pill_xisui');
        $row = $this->firstInventoryOf($c, (int) $pill['id']);
        if ($row === null) {
            throw new ApiException('需要一枚洗髓丹才能洗髓换根');
        }
        $stamina = new StaminaService();
        $stamina->spend($c, 'breakthrough');

        $candidates = array_values(array_filter(GameData::SPIRIT_ROOTS, static fn (array $r): bool => $r['element'] !== $c['spirit_root']));
        $root = $candidates[array_rand($candidates)];
        (new CultivatorService())->consumeInventory($row, 1);
        Database::execute('UPDATE `dy_cultivators` SET spirit_root = ? WHERE id = ?', [$root['element'], $c['id']]);
        RumorService::publish('world', sprintf('%s 服下洗髓丹，换得一分%s。', $c['name'], $root['name']));
        return ['root' => $root, 'message' => '药力洗筋伐髓，你感到经脉中的灵气变了属性——如今的灵根是【' . $root['name'] . '】。'];
    }

    /** 命格重塑：花灵石与气力，换一个不同的命格。 */
    public function reshapeFate(array $c): array
    {
        $price = 5000;
        if ((int) $c['spirit_stones'] < $price) {
            throw new ApiException("灵石不足：重塑命格需要 {$price} 灵石");
        }
        $stamina = new StaminaService();
        $stamina->spend($c, 'breakthrough');
        (new CultivatorService())->gainStones((int) $c['id'], -$price);

        $oldLuck = (int) ((GameData::fateByCode((string) $c['fate_code']) ?? ['luck' => 0])['luck']);
        $candidates = array_values(array_filter(GameData::FATES, static fn (array $f): bool => $f['code'] !== $c['fate_code']));
        $fate = $candidates[array_rand($candidates)];
        Database::execute('UPDATE `dy_cultivators` SET fate_code = ?, fate_name = ?, luck = luck - ? + ? WHERE id = ?', [
            $fate['code'], $fate['name'], $oldLuck, (int) $fate['luck'], $c['id'],
        ]);
        return ['fate' => $fate, 'price' => $price, 'message' => '改命逆天。你的命格变成了【' . $fate['name'] . '】。'];
    }

    /** 顿悟：消耗顿悟点，随机领悟一门神通或永久属性。 */
    public function enlighten(array $c): array
    {
        $cost = max(1, Setting::int('enlighten_insight_cost', 1));
        if ((int) $c['insight'] < $cost) {
            throw new ApiException("顿悟点不足：需要 {$cost} 点（突破境界可获得顿悟点）");
        }
        $stamina = new StaminaService();
        $stamina->spend($c, 'enlighten');
        Database::execute('UPDATE `dy_cultivators` SET insight = insight - ? WHERE id = ?', [$cost, $c['id']]);

        $realm = (int) $c['realm'];
        if (mt_rand(1, 100) <= 60 + $realm * 3) {
            $pool = GameData::LEARNABLE_SKILLS;
            $known = array_column(Database::fetchAll('SELECT name FROM `dy_skills` WHERE cultivator_id = ?', [$c['id']]), 'name');
            $pool = array_filter($pool, static fn (array $s): bool => !in_array($s['name'], $known, true));
            if ($pool !== []) {
                $skill = $pool[array_rand($pool)];
                Database::insert('dy_skills', [
                    'cultivator_id' => $c['id'], 'name' => $skill['name'], 'element' => $skill['element'], 'quality' => $skill['quality'],
                    'kind' => $skill['kind'], 'power' => $skill['power'], 'cost' => $skill['cost'], 'cooldown' => $skill['cooldown'],
                    'effect' => $skill['effect'], 'source' => 'enlighten', 'description' => $skill['desc'],
                ]);
                Database::insert('dy_enlightenments', ['cultivator_id' => $c['id'], 'insight_cost' => $cost, 'quality' => $skill['quality'], 'skill_name' => $skill['name']]);
                return ['type' => 'skill', 'skill' => $skill, 'message' => '灵光一闪，你领悟了神通【' . $skill['name'] . '】。'];
            }
        }

        $attrs = ['strength' => '力量', 'physique' => '体魄', 'agility' => '身法', 'spirit' => '灵力', 'sense' => '神识', 'luck' => '气运'];
        $attr = array_rand($attrs);
        $amount = Util::random(1, 2 + intdiv($realm, 2));
        Database::execute("UPDATE `dy_cultivators` SET `{$attr}` = `{$attr}` + ? WHERE id = ?", [$amount, $c['id']]);
        Database::insert('dy_enlightenments', ['cultivator_id' => $c['id'], 'insight_cost' => $cost, 'quality' => '凡品', 'stat' => $attr, 'amount' => $amount]);
        return ['type' => 'stat', 'stat' => $attr, 'amount' => $amount, 'message' => "静坐间有所明悟，{$attrs[$attr]} 永久增加 {$amount} 点。"];
    }

    /** 功法抽取：花灵石在藏经阁抽取残卷。 */
    public function manualDraw(array $c): array
    {
        $price = Setting::int('manual_draw_price', 600);
        if ((int) $c['spirit_stones'] < $price) {
            throw new ApiException("灵石不足：抽取残卷需要 {$price} 灵石");
        }
        (new CultivatorService())->gainStones((int) $c['id'], -$price);
        $pool = [
            ['item' => 22, 'weight' => 30], ['item' => 41, 'weight' => 28], ['item' => 42, 'weight' => 22],
            ['item' => 43, 'weight' => 14], ['item' => 23, 'weight' => 9], ['item' => 44, 'weight' => 3],
        ];
        $roll = Util::pickWeighted($pool);
        $item = ItemService::find((int) $roll['item']);
        (new CultivatorService())->giveItem((int) $c['id'], (int) $roll['item'], 1);
        Database::insert('dy_cultivation_logs', [
            'cultivator_id' => $c['id'], 'action' => '藏经阁', 'exp_gained' => 0, 'detail' => '抽得残卷《' . ($item['name'] ?? '未知') . '》',
        ]);
        return ['item' => $item, 'price' => $price, 'message' => '你在藏经阁的檀香中翻开一卷残页——《' . ($item['name'] ?? '未知') . '》。'];
    }

    /** 顿悟记录。 */
    public function enlightenments(int $cid, int $limit = 20): array
    {
        return Database::fetchAll('SELECT * FROM `dy_enlightenments` WHERE cultivator_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit), [$cid]);
    }

    private function bodyTotal(array $c): int
    {
        return (int) $c['body_skin'] + (int) $c['body_bone'] + (int) $c['body_organ'] + (int) $c['body_blood'] + (int) $c['body_spirit'];
    }

    private function bodyExpNeeded(int $total): int
    {
        return 100 + $total * 70;
    }

    private function trainCost(int $total): int
    {
        return 50 + $total * 25;
    }

    /** @return array<string, mixed>|null */
    private function firstInventoryOf(array $c, int $itemId): ?array
    {
        return Database::fetch('SELECT * FROM `dy_inventory` WHERE cultivator_id = ? AND item_id = ? AND slot = "" AND quantity > 0 LIMIT 1', [$c['id'], $itemId]);
    }
}
