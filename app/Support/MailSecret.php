<?php

declare(strict_types=1);

namespace Daoyou\Support;

/**
 * SMTP 配置读取。
 *
 * 开源版本不内置任何发信账号或授权码：邮箱与授权码一律从环境变量
 * SMTP_USER / SMTP_PASS 读取（可写在 .env，务必不要提交到仓库）。
 * 未配置时 Mailer 会自动回退为写 storage/mail.log。
 */
final class MailSecret
{
    public static function user(): string
    {
        $env = getenv('SMTP_USER');
        if (is_string($env) && $env !== '') {
            return $env;
        }
        return (string) \Daoyou\Core\Config::string('SMTP_USER', '');
    }

    public static function pass(): string
    {
        $env = getenv('SMTP_PASS');
        if (is_string($env) && $env !== '') {
            return $env;
        }
        return (string) \Daoyou\Core\Config::string('SMTP_PASS', '');
    }

    /** SMTP 主机：优先 SMTP_HOST，其次按发信邮箱域名推断。 */
    public static function host(): string
    {
        $host = getenv('SMTP_HOST') ?: \Daoyou\Core\Config::string('SMTP_HOST', '');
        if (is_string($host) && $host !== '') {
            return $host;
        }
        $user = self::user();
        $at = strrpos($user, '@');
        $domain = $at === false ? '' : substr($user, $at + 1);
        return $domain !== '' ? 'smtp.' . $domain : 'smtp.163.com';
    }
}
