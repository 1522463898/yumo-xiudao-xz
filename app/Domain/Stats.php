<?php

declare(strict_types=1);

namespace Daoyou\Domain;

use Daoyou\Support\Util;

/** 属性与衍生数值计算。 */
final class Stats
{
    /**
     * 汇总修士最终属性。
     *
     * @param array<string, mixed> $c          修士行
     * @param array<int, array<string, mixed>> $equipment 已装备物品行（含 props）
     * @param array<string, mixed>|null $technique 功法
     * @param array<int, array<string, mixed>> $beasts   出战灵兽
     * @return array<string, float|int>
     */
    public static function compute(array $c, array $equipment = [], ?array $technique = null, array $beasts = []): array
    {
        $fate = GameData::fateByCode((string) ($c['fate_code'] ?? '')) ?? ['exp' => 1, 'attack' => 1, 'hp' => 1, 'crit' => 0, 'dodge' => 0, 'drop' => 0, 'breakthrough' => 0, 'luck' => 0];
        $root = GameData::rootByElement((string) ($c['spirit_root'] ?? '金'));

        $hpBonus = 0.0;
        $qiBonus = 0.0;
        $atkBonus = 0.0;
        $defBonus = 0.0;
        $speedBonus = 0.0;
        $critBonus = 0.0;
        $spiritBonus = 0.0;
        $recovery = 0.0;

        foreach ($equipment as $item) {
            $props = is_array($item['props'] ?? null) ? $item['props'] : Util::json($item['props'] ?? null);
            $hpBonus      += (float) ($props['hp'] ?? 0);
            $qiBonus      += (float) ($props['qi'] ?? 0);
            $atkBonus     += (float) ($props['attack'] ?? 0);
            $defBonus     += (float) ($props['defense'] ?? 0);
            $speedBonus   += (float) ($props['speed'] ?? 0);
            $critBonus    += (float) ($props['crit'] ?? 0);
            $spiritBonus  += (float) ($props['spirit'] ?? 0);
            $recovery     += (float) ($props['recovery'] ?? 0);
        }

        $techniqueBonus = [];
        if ($technique !== null) {
            $techniqueBonus = is_array($technique['stat_bonus'] ?? null)
                ? $technique['stat_bonus']
                : Util::json($technique['stat_bonus'] ?? null);
        }

        foreach ($beasts as $beast) {
            $hpBonus   += (float) ($beast['hp_bonus'] ?? 0);
            $atkBonus  += (float) ($beast['attack_bonus'] ?? 0);
        }

        $strength  = (int) ($c['strength'] ?? 0);
        $physique  = (int) ($c['physique'] ?? 0);
        $agility   = (int) ($c['agility'] ?? 0);
        $spirit    = (int) ($c['spirit'] ?? 0);
        $sense     = (int) ($c['sense'] ?? 0);
        $luck      = (int) ($c['luck'] ?? 0);
        $realm     = (int) ($c['realm'] ?? 0);
        $stage     = (int) ($c['stage'] ?? 0);

        $level = $realm * 4 + $stage;

        // 炼体五脉：皮肤减伤、筋骨增攻、脏腑增法伤、气血增命、元神抗法
        $bodySkin   = (int) ($c['body_skin'] ?? 0);
        $bodyBone   = (int) ($c['body_bone'] ?? 0);
        $bodyOrgan  = (int) ($c['body_organ'] ?? 0);
        $bodyBlood  = (int) ($c['body_blood'] ?? 0);
        $bodySpirit = (int) ($c['body_spirit'] ?? 0);

        $hpMax  = (int) round(((120 + $physique * 18 + $realm * 90 + $stage * 22) * (float) $fate['hp'] + $hpBonus) * (1 + $bodyBlood * 0.005));
        $qiMax  = (int) round((60 + $spirit * 13 + $realm * 45 + $stage * 12) + $qiBonus);
        $attack = (int) round(((12 + $strength * 3.0 + $spirit * 1.8 + $level * 2) * (float) $fate['attack'] * (float) $root['attack']
            * (1 + (float) ($techniqueBonus['attack'] ?? 0) / 100) + $atkBonus + $bodyBone * 2 + $bodyOrgan * 1.5));
        $defense = (int) round((5 + $physique * 1.6 + $level * 1.2) * (1 + (float) ($techniqueBonus['defense'] ?? 0) / 100) + $defBonus + $bodySkin * 1.5 + $bodySpirit);
        $speed   = (int) round((10 + $agility * 1.8 + $level) * (1 + (float) ($techniqueBonus['speed'] ?? 0) / 100) + $speedBonus);
        $crit    = round(0.05 + $sense * 0.004 + (float) $fate['crit'] + (float) ($techniqueBonus['crit'] ?? 0) + $critBonus, 4);
        $dodge   = round(max(0.0, 0.03 + $agility * 0.003 + (float) $fate['dodge'] + $bodySpirit * 0.0005), 4);
        $hit     = round(min(1.0, 0.90 + $sense * 0.002 + $bodyOrgan * 0.0005), 4);
        $expMult = round((float) $root['exp'] * (float) $fate['exp'] * (1 + (float) ($technique['exp_bonus'] ?? 0.10)), 4);
        $dropMult = round(1 + (float) $fate['drop'] + $luck * 0.002, 4);
        $breakthroughBonus = round((float) $fate['breakthrough'], 4);

        return [
            'level'              => $level,
            'hp_max'             => $hpMax,
            'qi_max'             => $qiMax,
            'attack'             => $attack,
            'defense'            => $defense,
            'speed'              => $speed,
            'crit'               => min(0.75, $crit),
            'dodge'              => min(0.50, $dodge),
            'hit'                => min(1.0, $hit),
            'exp_mult'           => $expMult,
            'drop_mult'          => $dropMult,
            'breakthrough_bonus' => $breakthroughBonus,
            'recovery'           => $recovery,
            'luck'               => $luck + (int) $fate['luck'],
            'spirit'             => $spirit + (int) $spiritBonus,
        ];
    }

    /** 战斗单位（供 Battle 使用）。 */
    public static function toCombatUnit(array $c, array $equipment = [], ?array $technique = null, array $skills = [], array $beasts = []): array
    {
        $stats = self::compute($c, $equipment, $technique, $beasts);
        $hpMax = (int) $stats['hp_max'];
        $hp    = (int) $c['hp'];
        if ($hp <= 0 || $hp > $hpMax) {
            $hp = $hpMax;
        }
        $qiMax = (int) $stats['qi_max'];
        $qi    = (int) $c['qi'];
        if ($qi < 0 || $qi > $qiMax) {
            $qi = $qiMax;
        }

        return [
            'id'       => (int) $c['id'],
            'name'     => (string) $c['name'],
            'realm'    => GameData::realmName((int) $c['realm'], (int) $c['stage']),
            'element'  => (string) $c['spirit_root'],
            'hp'       => $hp,
            'hp_max'   => $hpMax,
            'qi'       => $qi,
            'qi_max'   => $qiMax,
            'attack'   => (int) $stats['attack'],
            'defense'  => (int) $stats['defense'],
            'speed'    => (int) $stats['speed'],
            'crit'     => (float) $stats['crit'],
            'dodge'    => (float) $stats['dodge'],
            'hit'      => (float) $stats['hit'],
            'skills'   => array_values($skills),
            'is_enemy' => false,
        ];
    }
}
