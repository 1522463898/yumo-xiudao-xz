<?php

declare(strict_types=1);

namespace Daoyou\Domain;

/** 修炼、突破与成长数值。 */
final class Cultivation
{
    /** 当前等级升到下一级所需修为。 */
    public static function expToNext(int $realm, int $stage): int
    {
        return (int) round(100 * pow($realm + 1, 2.05) * ($stage + 1));
    }

    /** 总等级（境界×阶段）。 */
    public static function level(int $realm, int $stage): int
    {
        return $realm * 4 + $stage;
    }

    public static function isMaxed(int $realm, int $stage): bool
    {
        return $realm >= 8 && $stage >= 3;
    }

    /** 打坐每分钟修为。 */
    public static function expPerMinute(array $c, ?array $technique, ?array $fortune = null): float
    {
        $fate = GameData::fateByCode((string) ($c['fate_code'] ?? '')) ?? ['exp' => 1];
        $root = GameData::rootByElement((string) ($c['spirit_root'] ?? '金'));
        $level = self::level((int) $c['realm'], (int) $c['stage']);

        $base = 7 + (int) $c['spirit'] * 1.15 + $level * 1.6;
        $mult = (float) $root['exp'] * (float) $fate['exp'] * (1 + (float) ($technique['exp_bonus'] ?? 0.10));
        if ($fortune !== null) {
            $mult *= (float) ($fortune['exp'] ?? 1);
        }
        $mult *= 1 + (int) ($c['technique_level'] ?? 1) * 0.03;
        return round($base * $mult, 2);
    }

    /** 闭关：按小时结算，返回本次获得的修为与顿悟点。 */
    public static function retreatGain(array $c, ?array $technique, int $hours, ?array $fortune = null): array
    {
        $minutes = max(0, $hours) * 60;
        $exp = (int) round(self::expPerMinute($c, $technique, $fortune) * $minutes * 0.75);

        $insightChance = 0.02 + (int) $c['sense'] * 0.0015;
        $insight = 0;
        if (mt_rand(1, 10000) <= (int) round($insightChance * 10000)) {
            $insight = (int) max(1, round($hours / 3));
        }
        return ['exp' => $exp, 'insight' => $insight];
    }

    /** 突破成功率。 */
    public static function breakthroughChance(array $c, ?array $technique, float $pillBonus = 0.0): float
    {
        $fate = GameData::fateByCode((string) ($c['fate_code'] ?? '')) ?? ['breakthrough' => 0];
        $stage = (int) $c['stage'];
        $base = 0.82 - $stage * 0.06;
        $bonus = (float) $fate['breakthrough'] + $pillBonus + ((int) ($c['technique_level'] ?? 1) - 1) * 0.015;
        return round(max(0.05, min(0.95, $base + $bonus)), 4);
    }

    /** 战斗胜利修为。 */
    public static function battleExp(int $level, bool $victory = true): int
    {
        $base = 40 + $level * 26;
        return (int) round($victory ? $base : $base * 0.25);
    }

    /** 境界压制：高境界对低境界的伤害倍率。 */
    public static function realmPressure(int $attackerLevel, int $defenderLevel): float
    {
        $diff = $attackerLevel - $defenderLevel;
        if ($diff >= 4) {
            return 1.25;
        }
        if ($diff >= 2) {
            return 1.12;
        }
        if ($diff <= -4) {
            return 0.80;
        }
        if ($diff <= -2) {
            return 0.90;
        }
        return 1.0;
    }

    /** 突破后的属性点奖励。 */
    public static function breakthroughPoints(int $realm): int
    {
        return 3 + intdiv($realm, 2);
    }
}
