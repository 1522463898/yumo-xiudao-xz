<?php

declare(strict_types=1);

namespace Daoyou\Auth;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Http\Request;

/** 账号会话与登录态。 */
final class Auth
{
    private const COOKIE = 'daoyou_token';

    private static ?array $user = null;
    private static bool $loaded = false;

    /** @return array<string, mixed>|null */
    public static function user(?Request $request = null): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $request ??= new Request();

        $token = $request->bearer() ?? ($_COOKIE[self::COOKIE] ?? null);
        if (!is_string($token) || $token === '') {
            return null;
        }

        $row = Database::fetch(
            'SELECT u.* FROM `dy_sessions` s
             INNER JOIN `dy_users` u ON u.id = s.user_id
             WHERE s.token = ? AND s.expires_at > NOW() AND u.status = "active"
             LIMIT 1',
            [$token]
        );
        if ($row === null) {
            return null;
        }
        $row['token'] = $token;
        self::$user = $row;
        return $row;
    }

    /** @return array<string, mixed> */
    public static function requireUser(?Request $request = null): array
    {
        $user = self::user($request);
        if ($user === null) {
            throw new ApiException('请先登录', 401);
        }
        return $user;
    }

    /** @return array<string, mixed> */
    public static function requireAdmin(?Request $request = null): array
    {
        $user = self::requireUser($request);
        if ((int) $user['is_admin'] !== 1) {
            throw new ApiException('需要管理员权限', 403);
        }
        return $user;
    }

    /**
     * 当前修士（角色），不存在则 400。
     *
     * @return array<string, mixed>
     */
    public static function cultivator(?Request $request = null): array
    {
        $user = self::requireUser($request);
        $cultivator = Database::fetch(
            'SELECT * FROM `dy_cultivators` WHERE user_id = ? LIMIT 1',
            [$user['id']]
        );
        if ($cultivator === null) {
            throw new ApiException('尚未创建角色', 400, ['need_character' => true]);
        }
        return $cultivator;
    }

    /** @return array<string, mixed>|null */
    public static function maybeCultivator(?Request $request = null): ?array
    {
        $user = self::user($request);
        if ($user === null) {
            return null;
        }
        return Database::fetch('SELECT * FROM `dy_cultivators` WHERE user_id = ? LIMIT 1', [$user['id']]);
    }

    /** 登录成功后签发会话令牌。 */
    public static function issueToken(int $userId, Request $request): string
    {
        $token = bin2hex(random_bytes(32));
        $ttlDays = max(1, (int) \Daoyou\Core\Config::int('SESSION_TTL_DAYS', 30));
        Database::insert('dy_sessions', [
            'token'      => $token,
            'user_id'    => $userId,
            'ip'         => $request->ip(),
            'user_agent' => $request->userAgent(),
            'expires_at' => date('Y-m-d H:i:s', time() + $ttlDays * 86400),
        ]);
        Database::execute('UPDATE `dy_users` SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?', [
            $request->ip(),
            $userId,
        ]);
        setcookie(self::COOKIE, $token, [
            'expires'  => time() + $ttlDays * 86400,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        return $token;
    }

    public static function logout(?Request $request = null): void
    {
        $request ??= new Request();
        $token = $request->bearer() ?? ($_COOKIE[self::COOKIE] ?? null);
        if (is_string($token) && $token !== '') {
            Database::execute('DELETE FROM `dy_sessions` WHERE token = ?', [$token]);
        }
        setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/']);
    }
}
