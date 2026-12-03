<?php

declare(strict_types=1);

namespace Daoyou\Core;

/** 站点设置（dy_settings），带进程内缓存。 */
final class Setting
{
    /** @var array<string, string>|null */
    private static ?array $cache = null;

    public static function get(string $key, string $default = ''): string
    {
        if (self::$cache === null) {
            self::load();
        }
        $value = self::$cache[$key] ?? null;
        return $value === null ? $default : $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key, $default ? '1' : '0');
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) self::get($key, (string) $default);
    }

    public static function set(string $key, string $value): void
    {
        Database::q(
            'INSERT INTO `dy_settings` (`key`, `value`) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)',
            [$key, $value]
        );
        if (self::$cache !== null) {
            self::$cache[$key] = $value;
        }
    }

    public static function all(): array
    {
        if (self::$cache === null) {
            self::load();
        }
        return self::$cache;
    }

    private static function load(): void
    {
        self::$cache = [];
        try {
            $rows = Database::fetchAll('SELECT `key`, `value` FROM `dy_settings`');
        } catch (\Throwable) {
            return;
        }
        foreach ($rows as $row) {
            self::$cache[(string) $row['key']] = (string) $row['value'];
        }
    }
}
