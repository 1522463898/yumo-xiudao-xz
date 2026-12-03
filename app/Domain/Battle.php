<?php

declare(strict_types=1);

namespace Daoyou\Domain;

use Random\Randomizer;

/** 可复现的战斗随机数（用于跨服战报回放）。 */
final class BattleRandom
{
    private Randomizer $rng;

    public function __construct(int $seed = 0)
    {
        $this->rng = new Randomizer($seed === 0 ? null : new \Random\Engine\Xoshiro256StarStar($seed));
    }

    public function int(int $min, int $max): int
    {
        return $this->rng->getInt($min, $max);
    }

    public function float(): float
    {
        return $this->rng->getInt(0, PHP_INT_MAX) / PHP_INT_MAX;
    }

    public function chance(float $probability): bool
    {
        return $this->float() <= $probability;
    }

    public function pick(array $items): mixed
    {
        if ($items === []) {
            return null;
        }
        $keys = array_keys($items);
        return $items[$this->rng->pickArrayKeys($items, 1)[0] ?? 0];
    }
}

/**
 * 时间轴回合制战斗内核（对应上游 battle-v5 的精简实现）。
 *
 * 支持：速度出手、神通消耗与冷却、元素克制、暴击/闪避、
 * 增伤/减防/中毒/眩晕/护盾/回复，以及可复现的战报。
 */
final class Battle
{
    private BattleRandom $rng;
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $buffs = ['a' => [], 'b' => []];
    /** @var array<string, array<int, int>> */
    private array $cooldowns = ['a' => [], 'b' => []];
    /** @var array<int, string> */
    private array $log = [];
    /** @var array<string, array<string, mixed>> */
    private array $units = [];

    public function __construct(int $seed = 0)
    {
        $this->rng = new BattleRandom($seed);
    }

    /**
     * @param array<string, mixed> $attacker
     * @param array<string, mixed> $defender
     * @return array<string, mixed>
     */
    public static function fight(array $attacker, array $defender, int $seed = 0, int $maxRounds = 30): array
    {
        $engine = new self($seed ?: random_int(1, PHP_INT_MAX));
        return $engine->run($attacker, $defender, $maxRounds);
    }

    private function run(array $attacker, array $defender, int $maxRounds): array
    {
        $this->units = ['a' => $attacker, 'b' => $defender];
        $rounds = 0;

        $this->log[] = sprintf('【%s】对阵【%s】', $attacker['name'], $defender['name']);

        while ($rounds < $maxRounds) {
            $rounds++;
            $this->log[] = "— 第 {$rounds} 回合 —";

            $this->tickPoison('a');
            $this->tickPoison('b');
            if ($this->someoneDead()) {
                break;
            }

            foreach ($this->order() as $side) {
                $foe = $side === 'a' ? 'b' : 'a';
                if ($this->units[$side]['hp'] <= 0 || $this->units[$foe]['hp'] <= 0) {
                    continue;
                }
                $this->act($side, $foe);
                if ($this->units[$foe]['hp'] <= 0) {
                    $this->log[] = sprintf('%s 倒下了。', $this->units[$foe]['name']);
                    break;
                }
            }

            $this->tickBuffs();
            if ($this->someoneDead()) {
                break;
            }
        }

        $aAlive = $this->units['a']['hp'] > 0;
        $bAlive = $this->units['b']['hp'] > 0;
        $victory = $aAlive && !$bAlive;
        $draw = $aAlive && $bAlive;

        return [
            'victory'   => $victory,
            'draw'      => $draw,
            'winner'    => $draw ? 'none' : ($victory ? 'attacker' : 'defender'),
            'rounds'    => $rounds,
            'log'       => $this->log,
            'attacker'  => [
                'name' => $this->units['a']['name'],
                'hp'   => max(0, (int) $this->units['a']['hp']),
                'hp_max' => (int) $this->units['a']['hp_max'],
                'qi'   => max(0, (int) $this->units['a']['qi']),
            ],
            'defender'  => [
                'name' => $this->units['b']['name'],
                'hp'   => max(0, (int) $this->units['b']['hp']),
                'hp_max' => (int) $this->units['b']['hp_max'],
                'qi'   => max(0, (int) $this->units['b']['qi']),
            ],
            'seed'      => $this->rng->int(1, PHP_INT_MAX),
        ];
    }

    /** @return array<int, string> */
    private function order(): array
    {
        $order = [];
        foreach (['a', 'b'] as $side) {
            if ($this->units[$side]['hp'] <= 0) {
                continue;
            }
            $speed = (float) $this->units[$side]['speed'];
            $speed *= 1 - $this->effectValue($side, 'speed_down');
            $speed += $this->rng->float() * 6;
            $order[$side] = $speed;
        }
        arsort($order);
        return array_keys($order);
    }

    private function act(string $side, string $foe): void
    {
        $unit = &$this->units[$side];
        $target = &$this->units[$foe];

        $stun = $this->effectValue($side, 'stun');
        if ($stun > 0) {
            $this->log[] = sprintf('%s 被定在原地，无法出手。', $unit['name']);
            $this->consume($side, 'stun');
            return;
        }

        $skill = $this->chooseSkill($side, $foe);
        if ($skill === null) {
            $skill = ['name' => '普通攻击', 'kind' => 'attack', 'power' => 1.0, 'cost' => 0, 'cooldown' => 0, 'effect' => ''];
        }

        $cost = (int) ($skill['cost'] ?? 0);
        if ($unit['qi'] < $cost) {
            $skill = ['name' => '普通攻击', 'kind' => 'attack', 'power' => 1.0, 'cost' => 0, 'cooldown' => 0, 'effect' => ''];
            $cost = 0;
        }
        $unit['qi'] -= $cost;

        $kind = (string) ($skill['kind'] ?? 'attack');
        $power = (float) ($skill['power'] ?? 1.0);

        if ($kind === 'heal') {
            $amount = (int) round(($power * (int) ($unit['spirit'] ?? 10) * 2.2) + $unit['attack'] * 0.5);
            $amount = max(1, $amount);
            $unit['hp'] = min((int) $unit['hp_max'], (int) $unit['hp'] + $amount);
            $this->log[] = sprintf('%s 施展「%s」，回复 %d 点气血。', $unit['name'], $skill['name'], $amount);
            $this->setCooldown($side, $skill);
            return;
        }

        if ($kind === 'buff') {
            $effect = (string) ($skill['effect'] ?? 'attack_up');
            $this->addBuff($side, $effect, 0.25, 3);
            $this->log[] = sprintf('%s 施展「%s」，气势大涨。', $unit['name'], $skill['name']);
            $this->setCooldown($side, $skill);
            return;
        }

        if ($kind === 'debuff') {
            $this->addBuff($foe, (string) ($skill['effect'] ?? 'defense_down'), 0.22, 3);
            $this->log[] = sprintf('%s 施展「%s」，%s 状态异常。', $unit['name'], $skill['name'], $target['name']);
            $this->setCooldown($side, $skill);
            // 削弱类神通仍附带少量伤害
            $this->dealDamage($side, $foe, $power * 0.55, $skill);
            return;
        }

        // 攻击类
        if ($this->rng->chance((float) $target['dodge'])) {
            $this->log[] = sprintf('%s 施展「%s」，却被 %s 闪身避开。', $unit['name'], $skill['name'], $target['name']);
            $this->setCooldown($side, $skill);
            return;
        }

        $this->dealDamage($side, $foe, $power, $skill);
        $this->setCooldown($side, $skill);

        if (!empty($skill['effect']) && str_contains((string) $skill['effect'], 'down')) {
            $this->addBuff($foe, (string) $skill['effect'], 0.15, 2);
        }
    }

    /** @param array<string, mixed> $skill */
    private function dealDamage(string $side, string $foe, float $power, array $skill): void
    {
        $unit = &$this->units[$side];
        $target = &$this->units[$foe];

        $attackUp = $this->effectValue($side, 'attack_up');
        $defenseDown = $this->effectValue($foe, 'defense_down');
        $attack = (float) $unit['attack'] * (1 + $attackUp);
        $defense = (float) $target['defense'] * (1 - $defenseDown);

        $raw = max(1.0, $attack * $power - $defense * 0.55);
        $raw *= 0.90 + $this->rng->float() * 0.20;

        $skillElement = (string) ($skill['element'] ?? $unit['element']);
        $raw *= $this->elementMultiplier($skillElement, (string) $target['element']);
        $raw *= Cultivation::realmPressure($this->levelOf($side), $this->levelOf($foe));

        $crit = $this->rng->chance((float) $unit['crit']);
        if ($crit) {
            $raw *= 1.65;
        }

        $damage = (int) round($raw);
        $shield = $this->effectValue($foe, 'shield');
        if ($shield > 0) {
            $absorbed = (int) min($shield, $damage);
            $damage -= $absorbed;
            $this->consume($foe, 'shield', $absorbed);
            if ($absorbed > 0) {
                $this->log[] = sprintf('%s 的护盾吸收了 %d 点伤害。', $target['name'], $absorbed);
            }
        }

        $target['hp'] -= $damage;
        $suffix = $crit ? '（暴击）' : '';
        $this->log[] = sprintf(
            '%s 施展「%s」，%s 受到 %d 点伤害%s。',
            $unit['name'],
            $skill['name'],
            $target['name'],
            max(0, $damage),
            $suffix
        );

        if ($this->rng->chance(0.12)) {
            $this->addBuff($foe, 'poison', 0.04, 3);
            $this->log[] = sprintf('%s 中的毒素发作。', $target['name']);
        }
    }

    /** @return array<string, mixed>|null */
    private function chooseSkill(string $side, string $foe): ?array
    {
        $unit = $this->units[$side];
        $skills = array_values((array) ($unit['skills'] ?? []));
        if ($skills === []) {
            return null;
        }

        $hpRatio = $unit['hp'] / max(1, (int) $unit['hp_max']);
        if ($hpRatio < 0.38) {
            foreach ($skills as $skill) {
                if (($skill['kind'] ?? '') === 'heal' && $this->skillReady($side, $skill) && $unit['qi'] >= (int) $skill['cost']) {
                    return $skill;
                }
            }
        }

        $usable = [];
        foreach ($skills as $skill) {
            if (!in_array($skill['kind'] ?? 'attack', ['attack', 'debuff', 'buff'], true)) {
                continue;
            }
            if (!$this->skillReady($side, $skill) || $unit['qi'] < (int) $skill['cost']) {
                continue;
            }
            $usable[] = $skill;
        }
        if ($usable === []) {
            return null;
        }

        usort($usable, static fn (array $x, array $y): int => (float) $y['power'] <=> (float) $x['power']);
        $top = array_slice($usable, 0, 2);
        return $this->rng->pick($top);
    }

    /** @param array<string, mixed> $skill */
    private function skillReady(string $side, array $skill): bool
    {
        $index = $this->skillIndex($skill);
        $cd = $this->cooldowns[$side][$index] ?? 0;
        return $cd <= 0;
    }

    /** @param array<string, mixed> $skill */
    private function setCooldown(string $side, array $skill): void
    {
        $index = $this->skillIndex($skill);
        $this->cooldowns[$side][$index] = (int) ($skill['cooldown'] ?? 0);
    }

    /** @param array<string, mixed> $skill */
    private function skillIndex(array $skill): int
    {
        return crc32((string) ($skill['name'] ?? '') . '|' . (string) ($skill['power'] ?? ''));
    }

    private function addBuff(string $side, string $code, float $value, int $turns): void
    {
        foreach ($this->buffs[$side] as &$buff) {
            if ($buff['code'] === $code) {
                $buff['turns'] = max($buff['turns'], $turns);
                $buff['value'] = max($buff['value'], $value);
                return;
            }
        }
        unset($buff);
        $this->buffs[$side][] = ['code' => $code, 'value' => $value, 'turns' => $turns];
    }

    private function effectValue(string $side, string $code): float
    {
        $total = 0.0;
        foreach ($this->buffs[$side] as $buff) {
            if ($buff['code'] === $code) {
                $total += (float) $buff['value'];
            }
        }
        return $total;
    }

    private function consume(string $side, string $code, int $amount = 1): void
    {
        foreach ($this->buffs[$side] as $i => $buff) {
            if ($buff['code'] !== $code) {
                continue;
            }
            if ($code === 'shield') {
                $buff['value'] -= $amount;
                if ($buff['value'] <= 0) {
                    unset($this->buffs[$side][$i]);
                } else {
                    $this->buffs[$side][$i] = $buff;
                }
            } else {
                $buff['turns'] -= $amount;
                if ($buff['turns'] <= 0) {
                    unset($this->buffs[$side][$i]);
                } else {
                    $this->buffs[$side][$i] = $buff;
                }
            }
            return;
        }
    }

    private function tickPoison(string $side): void
    {
        if ($this->units[$side]['hp'] <= 0) {
            return;
        }
        $poison = $this->effectValue($side, 'poison');
        if ($poison > 0) {
            $damage = (int) max(1, round((int) $this->units[$side]['hp_max'] * $poison));
            $this->units[$side]['hp'] -= $damage;
            $this->log[] = sprintf('%s 毒发，损失 %d 点气血。', $this->units[$side]['name'], $damage);
        }
    }

    private function tickBuffs(): void
    {
        foreach (['a', 'b'] as $side) {
            foreach ($this->buffs[$side] as $i => $buff) {
                if (in_array($buff['code'], ['shield'], true)) {
                    continue;
                }
                $buff['turns']--;
                if ($buff['turns'] <= 0) {
                    unset($this->buffs[$side][$i]);
                } else {
                    $this->buffs[$side][$i] = $buff;
                }
            }
            foreach ($this->cooldowns[$side] as $i => $cd) {
                if ($cd > 0) {
                    $this->cooldowns[$side][$i] = $cd - 1;
                }
            }
        }
    }

    private function elementMultiplier(string $attackElement, string $defendElement): float
    {
        if ($attackElement === '' || $defendElement === '') {
            return 1.0;
        }
        if ((GameData::COUNTER[$attackElement] ?? '') === $defendElement) {
            return 1.25;
        }
        if ((GameData::COUNTER[$defendElement] ?? '') === $attackElement) {
            return 0.85;
        }
        if ($attackElement === $defendElement) {
            return 1.05;
        }
        return 1.0;
    }

    private function levelOf(string $side): int
    {
        $level = $this->units[$side]['level'] ?? null;
        if ($level !== null) {
            return (int) $level;
        }
        return (int) (($this->units[$side]['realm'] ?? 0));
    }

    private function someoneDead(): bool
    {
        return $this->units['a']['hp'] <= 0 || $this->units['b']['hp'] <= 0;
    }
}
