<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Core\ApiException;
use Daoyou\Core\Config;
use Daoyou\Core\Database;
use Daoyou\Core\Setting;
use Daoyou\Http\Request;
use Daoyou\Support\Mailer;
use Daoyou\Support\Util;

/** 注册、登录、验证码、找回密码。 */
final class AuthController
{
    /** @return array<string, mixed> */
    public function register(Request $request): array
    {
        if (!Setting::bool('register_open', true) || !Config::bool('REGISTER_OPEN', true)) {
            throw new ApiException('本界暂未开放注册', 403);
        }

        $email = strtolower($request->str('email'));
        $password = (string) $request->input('password', '');
        $code = $request->str('code');
        $nickname = $request->str('nickname');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiException('邮箱格式不正确');
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            throw new ApiException('密码长度需在 8-72 位之间');
        }
        if (Database::fetch('SELECT id FROM `dy_users` WHERE email = ?', [$email]) !== null) {
            throw new ApiException('这个邮箱已经注册过了');
        }
        $this->verifyCode($email, 'register', $code);
        $this->verifyTurnstile($request);

        $nickname = Util::cleanText($nickname, 30);
        if ($nickname === '') {
            $nickname = mb_substr(strstr($email, '@', true) ?: '道友', 0, 12);
        }
        Database::insert('dy_users', [
            'email'            => $email,
            'password_hash'    => password_hash($password, PASSWORD_DEFAULT),
            'nickname'         => $nickname,
            'is_admin'         => $this->isAdminEmail($email) ? 1 : 0,
            'email_verified_at' => Util::now(),
        ]);
        $user = Database::fetch('SELECT * FROM `dy_users` WHERE email = ?', [$email]);

        $token = Auth::issueToken((int) $user['id'], $request);
        return [
            'token' => $token,
            'user'  => $this->publicUser($user),
            'message' => '注册成功，愿你在此界得一二知己。',
        ];
    }

    /** @return array<string, mixed> */
    public function login(Request $request): array
    {
        $email = strtolower($request->str('email'));
        $password = (string) $request->input('password', '');
        $user = Database::fetch('SELECT * FROM `dy_users` WHERE email = ?', [$email]);

        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            throw new ApiException('邮箱或密码不正确', 401);
        }
        if ($user['status'] === 'banned') {
            throw new ApiException('此账号已被封禁', 403);
        }
        $this->verifyTurnstile($request);

        $token = Auth::issueToken((int) $user['id'], $request);
        return [
            'token' => $token,
            'user'  => $this->publicUser($user),
            'message' => '欢迎回来，道友。',
        ];
    }

    /** @return array<string, mixed> */
    public function logout(): array
    {
        Auth::logout();
        return ['message' => '已退出登录。'];
    }

    /** @return array<string, mixed> */
    public function me(): array
    {
        $user = Auth::requireUser();
        $cultivator = Auth::maybeCultivator();
        $result = ['user' => $this->publicUser($user)];
        if ($cultivator !== null) {
            \Daoyou\Services\HookService::sync($cultivator);
            (new \Daoyou\Services\CultivatorService())->touch((int) $cultivator['id']);
            $result['cultivator'] = (new \Daoyou\Services\CultivatorService())->fullProfile($cultivator);
            $stamina = new \Daoyou\Services\StaminaService();
            $result['stamina'] = ['current' => $stamina->current($cultivator), 'max' => $stamina->max($cultivator), 'next_in' => $stamina->nextIn($cultivator)];
        }
        return $result;
    }

    /** 发送验证码。 */
    public function sendCode(Request $request): array
    {
        $email = strtolower($request->str('email'));
        $purpose = $request->str('purpose') === 'reset' ? 'reset' : 'register';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiException('邮箱格式不正确');
        }
        if ($purpose === 'register' && Database::fetch('SELECT id FROM `dy_users` WHERE email = ?', [$email]) !== null) {
            throw new ApiException('这个邮箱已经注册过了');
        }
        if ($purpose === 'reset' && Database::fetch('SELECT id FROM `dy_users` WHERE email = ?', [$email]) === null) {
            throw new ApiException('这个邮箱尚未注册');
        }

        $recent = Database::fetch(
            'SELECT created_at FROM `dy_email_codes` WHERE email = ? ORDER BY id DESC LIMIT 1',
            [$email]
        );
        if ($recent !== null && time() - strtotime((string) $recent['created_at']) < 60) {
            throw new ApiException('发送太频繁，请一分钟后再试');
        }

        $code = (string) random_int(100000, 999999);
        Database::insert('dy_email_codes', [
            'email'      => $email,
            'code'       => $code,
            'purpose'    => $purpose,
            'expires_at' => date('Y-m-d H:i:s', time() + 900),
        ]);

        $subject = $purpose === 'register' ? '【域魔修道·XZ】注册验证码' : '【域魔修道·XZ】重置密码验证码';
        $body = "道友，你好：\n\n你的验证码是 {$code}，15 分钟内有效。\n\n若非本人操作，请忽略此信。\n";
        $sent = Mailer::send($email, $subject, $body);
        if (!$sent && strtolower(Config::string('MAIL_MODE', 'smtp')) === 'smtp') {
            throw new ApiException('验证码邮件发送失败，请稍后重试（若反复失败，请联系界主检查发信邮箱）', 503);
        }

        return ['message' => '验证码已发送，请查收邮件（含垃圾箱）。', 'dev_code' => Config::bool('APP_DEBUG') ? $code : null];
    }

    /** 重置密码。 */
    public function resetPassword(Request $request): array
    {
        $email = strtolower($request->str('email'));
        $code = $request->str('code');
        $password = (string) $request->input('password', '');
        if (strlen($password) < 8 || strlen($password) > 72) {
            throw new ApiException('密码长度需在 8-72 位之间');
        }
        $this->verifyCode($email, 'reset', $code);
        $user = Database::fetch('SELECT * FROM `dy_users` WHERE email = ?', [$email]);
        if ($user === null) {
            throw new ApiException('账号不存在');
        }
        Database::execute('UPDATE `dy_users` SET password_hash = ? WHERE id = ?', [
            password_hash($password, PASSWORD_DEFAULT),
            $user['id'],
        ]);
        Database::execute('DELETE FROM `dy_sessions` WHERE user_id = ?', [$user['id']]);
        return ['message' => '密码已重置，请重新登录。'];
    }

    private function verifyCode(string $email, string $purpose, string $code): void
    {
        if ($code === '') {
            throw new ApiException('请输入邮箱验证码');
        }
        $row = Database::fetch(
            'SELECT * FROM `dy_email_codes` WHERE email = ? AND purpose = ? AND used_at IS NULL ORDER BY id DESC LIMIT 1',
            [$email, $purpose]
        );
        if ($row === null || !hash_equals((string) $row['code'], $code)) {
            throw new ApiException('验证码不正确');
        }
        if (strtotime((string) $row['expires_at']) < time()) {
            throw new ApiException('验证码已过期，请重新获取');
        }
        Database::execute('UPDATE `dy_email_codes` SET used_at = NOW() WHERE id = ?', [$row['id']]);
    }

    private function verifyTurnstile(Request $request): void
    {
        $secret = Config::string('TURNSTILE_SECRET');
        if ($secret === '') {
            return;
        }
        $token = $request->str('turnstile_token');
        if ($token === '') {
            throw new ApiException('请完成人机验证');
        }
        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['secret' => $secret, 'response' => $token]),
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
        $decoded = is_string($response) ? json_decode($response, true) : null;
        if (!is_array($decoded) || empty($decoded['success'])) {
            throw new ApiException('人机验证未通过');
        }
    }

    private function isAdminEmail(string $email): bool
    {
        $admins = array_filter(array_map('trim', explode(',', Config::string('ADMIN_EMAILS', ''))));
        return in_array($email, $admins, true);
    }

    /** @return array<string, mixed> */
    private function publicUser(array $user): array
    {
        return [
            'id'              => (int) $user['id'],
            'email'           => $user['email'],
            'nickname'        => $user['nickname'],
            'is_admin'        => (int) $user['is_admin'] === 1,
            'email_verified'  => $user['email_verified_at'] !== null,
            'created_at'      => $user['created_at'],
        ];
    }
}
