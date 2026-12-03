<?php

declare(strict_types=1);

namespace Daoyou\Domain;

/** 敌人生成：野外、镇妖塔、秘境共用。 */
final class EnemyFactory
{
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function make(string $name, int $level, string $element, array $overrides = []): array
    {
        $level = max(1, $level);
        $unit = [
            'id'       => 0,
            'name'     => $name,
            'realm'    => '妖物',
            'element'  => $element,
            'hp'       => (int) round(70 + $level * 52),
            'hp_max'   => (int) round(70 + $level * 52),
            'qi'       => 30 + $level * 6,
            'qi_max'   => 30 + $level * 6,
            'attack'   => (int) round(9 + $level * 6.5),
            'defense'  => (int) round(2 + $level * 2.4),
            'speed'    => (int) round(8 + $level * 2.1),
            'crit'     => 0.05,
            'dodge'    => 0.03,
            'hit'      => 0.92,
            'skills'   => [
                ['name' => '扑击', 'kind' => 'attack', 'power' => 1.0, 'cost' => 0, 'cooldown' => 0, 'effect' => ''],
            ],
            'is_enemy' => true,
        ];

        if ($level >= 5) {
            $unit['skills'][] = ['name' => '妖风', 'kind' => 'attack', 'power' => 1.25, 'cost' => 6, 'cooldown' => 2, 'effect' => ''];
        }
        if ($level >= 10) {
            $unit['skills'][] = ['name' => '狂化', 'kind' => 'buff', 'power' => 1.0, 'cost' => 8, 'cooldown' => 4, 'effect' => 'attack_up'];
        }

        foreach ($overrides as $key => $value) {
            if ($key === 'skills' && is_array($value)) {
                $unit['skills'] = array_merge($unit['skills'], $value);
                continue;
            }
            if (array_key_exists($key, $unit) || in_array($key, ['realm'], true)) {
                $unit[$key] = $value;
            }
        }
        if (isset($overrides['hp']) && !isset($overrides['hp_max'])) {
            $unit['hp_max'] = $overrides['hp'];
        }
        return $unit;
    }

    /** 按模板随机生成野外敌人。 */
    public static function wild(int $playerLevel, int $luck = 10): array
    {
        $candidates = array_values(array_filter(GameData::ENEMIES, static fn (array $e): bool => $e['min_level'] <= max(1, $playerLevel + 2)));
        if ($candidates === []) {
            $candidates = [GameData::ENEMIES[0]];
        }
        $template = \Daoyou\Support\Util::pickWeighted($candidates);
        $level = max(1, $playerLevel + \Daoyou\Support\Util::random(-2, 2));
        $enemy = self::make($template['name'], $level, $template['element']);
        $enemy['template'] = $template;
        $enemy['luck'] = $luck;
        return $enemy;
    }

    /** 镇妖塔敌人。 */
    public static function tower(int $floor): array
    {
        $level = 2 + $floor * 3;
        $names = ['塔中妖影', '镇妖石像', '守塔夜叉', '锁灵妖蟒', '塔灵'];
        $name = $names[($floor - 1) % count($names)];
        $element = GameData::ELEMENTS[($floor - 1) % 8];
        return self::make($name . '·' . $floor . '层', $level, $element, [
            'realm' => '第' . $floor . '层',
            'crit' => 0.06 + min(0.2, $floor * 0.004),
        ]);
    }

    /** 秘境守卫。 */
    public static function fromConfig(array $config): array
    {
        $skills = [];
        foreach ((array) ($config['skills'] ?? []) as $skill) {
            $skills[] = [
                'name' => (string) ($skill['name'] ?? '秘技'),
                'kind' => 'attack',
                'power' => (float) ($skill['power'] ?? 1.2),
                'cost' => (int) ($skill['cost'] ?? 6),
                'cooldown' => (int) ($skill['cooldown'] ?? 2),
                'effect' => (string) ($skill['effect'] ?? ''),
            ];
        }
        return self::make((string) $config['name'], (int) $config['level'], (string) ($config['element'] ?? '金'), [
            'hp' => (int) $config['hp'],
            'attack' => (int) $config['attack'],
            'defense' => (int) ($config['defense'] ?? 10),
            'speed' => (int) ($config['speed'] ?? 10),
            'realm' => '秘境守卫',
            'skills' => $skills,
        ]);
    }
}
