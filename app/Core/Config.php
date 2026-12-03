<?php

declare(strict_types=1);

namespace Daoyou\Core;

/** 配置读取：优先环境变量，其次默认值。 */
final class Config
{
    private const DEFAULTS = [
        'APP_NAME'            => '域魔修道·XZ · PHP 版',
        'APP_URL'             => 'http://localhost:8080',
        'APP_DEBUG'           => 'false',
        'DB_DRIVER'           => 'mysql',
        'DB_HOST'             => '127.0.0.1',
        'DB_PORT'             => '3306',
        'DB_NAME'             => 'daoyou',
        'DB_USER'             => 'daoyou',
        'DB_PASS'             => 'daoyou',
        'SESSION_TTL_DAYS'    => '30',
        'CRON_SECRET'         => 'change-me-cron-secret',
        'FEDERATION_KEY'      => 'change-me-federation-key',
        'AI_ENABLED'          => 'true',
        'AI_BASE_URL'         => 'https://api.deepseek.com',
        'AI_API_KEY'          => '',
        'AI_MODEL'            => 'deepseek-chat',
        'REGISTER_OPEN'       => 'true',
        'MAIL_MODE'           => 'smtp',
        'MAIL_FROM'           => '',
        'SMTP_HOST'           => '',
        'SMTP_PORT'           => '465',
        'SMTP_USER'           => '',
        'SMTP_PASS'           => '',
        'TURNSTILE_SITE_KEY'  => '',
        'TURNSTILE_SECRET'    => '',
        'MAX_UPLOAD_SIZE'     => '2097152',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        $env = getenv($key);
        if ($env !== false && $env !== '') {
            return $env;
        }
        return self::DEFAULTS[$key] ?? $default;
    }

    public static function string(string $key, string $default = ''): string
    {
        $value = self::get($key, $default);
        return is_scalar($value) ? (string) $value : $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) self::get($key, $default);
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key, $default ? 'true' : 'false');
        if (is_bool($value)) {
            return $value;
        }
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
