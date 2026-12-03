<?php

declare(strict_types=1);

namespace Daoyou\Domain;

/**
 * 游戏基础词表：境界、灵根、命格、元素、敌人模板。
 * 数值参考上游三个项目的成长曲线，按 PHP 版简化重写。
 */
final class GameData
{
    public const REALMS = ['炼气', '筑基', '金丹', '元婴', '化神', '炼虚', '合体', '大乘', '渡劫'];

    public const STAGES = ['初期', '中期', '后期', '圆满'];

    public const ELEMENTS = ['金', '木', '水', '火', '土', '风', '雷', '冰'];

    public const QUALITIES = ['凡品', '灵品', '玄品', '真品', '地品', '天品', '仙品', '神品'];

    public const QUALITY_ORDER = [
        '凡品' => 0, '灵品' => 1, '玄品' => 2, '真品' => 3,
        '地品' => 4, '天品' => 5, '仙品' => 6, '神品' => 7,
    ];

    /** 元素克制：金克木、木克土、土克水、水克火、火克金、风克雷、雷克冰、冰克风。 */
    public const COUNTER = [
        '金' => '木', '木' => '土', '土' => '水', '水' => '火',
        '火' => '金', '风' => '雷', '雷' => '冰', '冰' => '风',
    ];

    public const SPIRIT_ROOTS = [
        ['element' => '金', 'name' => '金灵根', 'exp' => 1.00, 'attack' => 1.10, 'desc' => '锋锐无匹，金系神通威力提升。'],
        ['element' => '木', 'name' => '木灵根', 'exp' => 1.08, 'attack' => 0.98, 'desc' => '生机绵长，修炼速度略胜一筹。'],
        ['element' => '水', 'name' => '水灵根', 'exp' => 1.05, 'attack' => 1.02, 'desc' => '真元绵长，法力恢复更快。'],
        ['element' => '火', 'name' => '火灵根', 'exp' => 0.98, 'attack' => 1.15, 'desc' => '烈焰焚天，攻击极为霸道。'],
        ['element' => '土', 'name' => '土灵根', 'exp' => 0.96, 'attack' => 1.00, 'desc' => '厚重沉稳，气血与防御更胜。'],
        ['element' => '风', 'name' => '风灵根', 'exp' => 1.02, 'attack' => 1.05, 'desc' => '身法迅捷，出手更快。'],
        ['element' => '雷', 'name' => '雷灵根', 'exp' => 0.94, 'attack' => 1.18, 'desc' => '雷法刚猛，暴击更高。'],
        ['element' => '冰', 'name' => '冰灵根', 'exp' => 1.00, 'attack' => 1.08, 'desc' => '寒气侵体，出手带冰。'],
    ];

    /** 先天气运（命格）。 */
    public const FATES = [
        ['code' => 'tian_sha', 'name' => '天煞孤星', 'desc' => '命犯孤煞，亲缘浅薄，却天生一副硬骨头。攻击提升，气运降低。',
         'exp' => 0.98, 'attack' => 1.12, 'hp' => 0.95, 'crit' => 0.02, 'dodge' => 0.01, 'drop' => -0.05, 'breakthrough' => -0.02, 'luck' => -5],
        ['code' => 'zi_wei', 'name' => '紫微星命', 'desc' => '生来带一分帝王气象，机缘常伴。气运与修炼速度提升。',
         'exp' => 1.10, 'attack' => 1.00, 'hp' => 1.00, 'crit' => 0.01, 'dodge' => 0.01, 'drop' => 0.10, 'breakthrough' => 0.02, 'luck' => 8],
        ['code' => 'qing_lian', 'name' => '青莲道体', 'desc' => '道体天成，灵力亲和。灵力与真元上限提升。',
         'exp' => 1.06, 'attack' => 1.06, 'hp' => 1.00, 'crit' => 0.00, 'dodge' => 0.02, 'drop' => 0.02, 'breakthrough' => 0.01, 'luck' => 2],
        ['code' => 'jin_gang', 'name' => '金刚不坏', 'desc' => '筋骨如铁，气血雄浑。气血上限大幅提升。',
         'exp' => 0.98, 'attack' => 1.02, 'hp' => 1.18, 'crit' => 0.00, 'dodge' => -0.02, 'drop' => 0.00, 'breakthrough' => 0.00, 'luck' => 0],
        ['code' => 'fu_yuan', 'name' => '福缘深厚', 'desc' => '走到哪里都能捡到好处。掉落与气运提升。',
         'exp' => 1.02, 'attack' => 1.00, 'hp' => 1.02, 'crit' => 0.00, 'dodge' => 0.01, 'drop' => 0.18, 'breakthrough' => 0.01, 'luck' => 10],
        ['code' => 'jian_xin', 'name' => '剑心通明', 'desc' => '心无杂念，剑出必中。暴击与命中提升。',
         'exp' => 1.02, 'attack' => 1.08, 'hp' => 0.98, 'crit' => 0.05, 'dodge' => 0.00, 'drop' => 0.00, 'breakthrough' => 0.00, 'luck' => 0],
        ['code' => 'gui_xi', 'name' => '龟息长寿', 'desc' => '呼吸绵长，恢复极快。自然回复与气血提升。',
         'exp' => 0.99, 'attack' => 0.98, 'hp' => 1.12, 'crit' => 0.00, 'dodge' => 0.02, 'drop' => 0.00, 'breakthrough' => 0.01, 'luck' => 1],
        ['code' => 'ni_tian', 'name' => '逆天改命', 'desc' => '不信命，只信手中之剑。突破概率显著提升。',
         'exp' => 1.00, 'attack' => 1.04, 'hp' => 1.00, 'crit' => 0.01, 'dodge' => 0.00, 'drop' => 0.02, 'breakthrough' => 0.08, 'luck' => -2],
    ];

    /** 各元素入门神通。 */
    public const STARTER_SKILLS = [
        '金' => ['name' => '金刃术', 'kind' => 'attack', 'power' => 1.30, 'cost' => 5, 'cooldown' => 1, 'effect' => '', 'desc' => '凝聚金行灵气为刃，斩向敌手。'],
        '木' => ['name' => '青藤缚', 'kind' => 'attack', 'power' => 1.05, 'cost' => 6, 'cooldown' => 2, 'effect' => 'defense_down', 'desc' => '藤蔓缠身，令敌手防御下降。'],
        '水' => ['name' => '寒冰箭', 'kind' => 'attack', 'power' => 1.25, 'cost' => 6, 'cooldown' => 1, 'effect' => '', 'desc' => '凝水成箭，寒气透骨。'],
        '火' => ['name' => '火球术', 'kind' => 'attack', 'power' => 1.40, 'cost' => 7, 'cooldown' => 1, 'effect' => '', 'desc' => '烈焰成球，轰然而落。'],
        '土' => ['name' => '落石术', 'kind' => 'attack', 'power' => 1.35, 'cost' => 6, 'cooldown' => 1, 'effect' => '', 'desc' => '引土成石，当头砸下。'],
        '风' => ['name' => '风刃', 'kind' => 'attack', 'power' => 1.20, 'cost' => 5, 'cooldown' => 0, 'effect' => '', 'desc' => '风化利刃，出手极快。'],
        '雷' => ['name' => '雷击', 'kind' => 'attack', 'power' => 1.50, 'cost' => 8, 'cooldown' => 2, 'effect' => '', 'desc' => '雷霆一击，势不可挡。'],
        '冰' => ['name' => '冰锥术', 'kind' => 'attack', 'power' => 1.30, 'cost' => 6, 'cooldown' => 1, 'effect' => 'speed_down', 'desc' => '冰锥刺骨，令敌手身法迟滞。'],
    ];

    /** 通用神通（可通过残卷学习）。 */
    public const LEARNABLE_SKILLS = [
        'qinglian' => ['name' => '青莲剑诀', 'element' => '金', 'quality' => '灵品', 'kind' => 'attack', 'power' => 1.75, 'cost' => 12, 'cooldown' => 2, 'effect' => '', 'desc' => '一念青莲开，剑光如莲瓣层叠。'],
        'leifa'    => ['name' => '九天雷法', 'element' => '雷', 'quality' => '玄品', 'kind' => 'attack', 'power' => 2.10, 'cost' => 18, 'cooldown' => 3, 'effect' => 'stun', 'desc' => '引九天神雷落，有几率令敌手麻痹。'],
        'huichun'  => ['name' => '回春诀', 'element' => '木', 'quality' => '灵品', 'kind' => 'heal', 'power' => 1.60, 'cost' => 10, 'cooldown' => 3, 'effect' => '', 'desc' => '木灵气护体，回复自身气血。'],
        'pojia'    => ['name' => '破甲符', 'element' => '火', 'quality' => '灵品', 'kind' => 'debuff', 'power' => 0.90, 'cost' => 8, 'cooldown' => 3, 'effect' => 'defense_down', 'desc' => '符火燃甲，大幅降低敌手防御。'],
        'juling'   => ['name' => '聚灵阵', 'element' => '土', 'quality' => '灵品', 'kind' => 'buff', 'power' => 1.00, 'cost' => 9, 'cooldown' => 4, 'effect' => 'attack_up', 'desc' => '聚四周灵气，提升自身攻击。'],
    ];

    /** 每日运势。 */
    public const FORTUNES = [
        ['code' => 'da_ji', 'name' => '大吉', 'text' => '紫气东来，今日修行事半功倍。', 'exp' => 1.20, 'drop' => 1.20, 'weight' => 12],
        ['code' => 'zhong_ji', 'name' => '中吉', 'text' => '运势平顺，宜静修。', 'exp' => 1.10, 'drop' => 1.10, 'weight' => 28],
        ['code' => 'xiao_ji', 'name' => '小吉', 'text' => '小有机缘，不宜远行。', 'exp' => 1.05, 'drop' => 1.05, 'weight' => 30],
        ['code' => 'ping', 'name' => '平', 'text' => '诸事皆平，守常即可。', 'exp' => 1.00, 'drop' => 1.00, 'weight' => 20],
        ['code' => 'xiao_xiong', 'name' => '小凶', 'text' => '今日气机滞涩，谨慎出手。', 'exp' => 0.92, 'drop' => 0.92, 'weight' => 7],
        ['code' => 'xiong', 'name' => '凶', 'text' => '心神不宁，今日不宜突破。', 'exp' => 0.85, 'drop' => 0.85, 'weight' => 3],
    ];

    /** 野外敌人模板。 */
    public const ENEMIES = [
        ['name' => '山野妖狼', 'element' => '风', 'min_level' => 1, 'weight' => 22, 'drops' => [[17, 1, 3]]],
        ['name' => '赤尾火狐', 'element' => '火', 'min_level' => 2, 'weight' => 16, 'drops' => [[20, 1, 2]]],
        ['name' => '石皮妖龟', 'element' => '土', 'min_level' => 3, 'weight' => 14, 'drops' => [[18, 1, 2]]],
        ['name' => '食气阴灵', 'element' => '水', 'min_level' => 4, 'weight' => 12, 'drops' => [[19, 1, 1]]],
        ['name' => '雷翅妖蜂', 'element' => '雷', 'min_level' => 5, 'weight' => 10, 'drops' => [[21, 1, 1]]],
        ['name' => '千年树妖', 'element' => '木', 'min_level' => 6, 'weight' => 8, 'drops' => [[17, 3, 6], [21, 1, 1]]],
        ['name' => '冰魄蛟', 'element' => '冰', 'min_level' => 7, 'weight' => 6, 'drops' => [[19, 1, 2], [21, 1, 2]]],
        ['name' => '金睛猿王', 'element' => '金', 'min_level' => 8, 'weight' => 4, 'drops' => [[18, 2, 4], [21, 1, 2]]],
    ];

    /** 地图区域。 */
    public const AREAS = [
        ['code' => 'qingxi', 'name' => '青溪村', 'desc' => '山脚下的村落，村口有座破道观，是许多散修的起点。', 'level' => 1],
        ['code' => 'baishui', 'name' => '白水涧', 'desc' => '涧水湍急，两岸生着灵草，偶有妖物出没。', 'level' => 2],
        ['code' => 'luoxia', 'name' => '落霞山', 'desc' => '每日黄昏霞光最盛，山腰有一处天然洞天。', 'level' => 4],
        ['code' => 'wanyao', 'name' => '万妖岭', 'desc' => '妖气弥漫的深山，寻常修士不敢深入。', 'level' => 7],
        ['code' => 'youdu', 'name' => '幽都关', 'desc' => '镇守幽冥入口的雄关，关外便是无边黑暗。', 'level' => 10],
    ];

    public static function realmName(int $realm, int $stage): string
    {
        return self::REALMS[$realm] . self::STAGES[$stage];
    }

    public static function fateByCode(string $code): ?array
    {
        foreach (self::FATES as $fate) {
            if ($fate['code'] === $code) {
                return $fate;
            }
        }
        return null;
    }

    public static function rootByElement(string $element): array
    {
        foreach (self::SPIRIT_ROOTS as $root) {
            if ($root['element'] === $element) {
                return $root;
            }
        }
        return self::SPIRIT_ROOTS[0];
    }

    public static function fortuneByCode(string $code): ?array
    {
        foreach (self::FORTUNES as $fortune) {
            if ($fortune['code'] === $code) {
                return $fortune;
            }
        }
        return null;
    }
}
