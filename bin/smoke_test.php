<?php

declare(strict_types=1);

/**
 * 本机冒烟测试：跑通注册 → 创角 → 主要接口。
 * 用法：php bin/smoke_test.php [http://127.0.0.1:8089]
 * 需要 MAIL_MODE=log（验证码写入 storage/mail.log）。
 */

$base = $argv[1] ?? 'http://127.0.0.1:8089';
$root = dirname(__DIR__);
$email = 'smoke' . time() . '@example.com';
$token = null;

function call(string $method, string $path, array $body = []): array
{
    global $base, $token;
    $headers = "Content-Type: application/json\r\n";
    if ($token) {
        $headers .= "Authorization: Bearer {$token}\r\n";
    }
    $ctx = stream_context_create(['http' => [
        'method' => $method, 'header' => $headers, 'ignore_errors' => true, 'timeout' => 30,
        'content' => $body === [] ? '' : json_encode($body, JSON_UNESCAPED_UNICODE),
    ]]);
    $raw = @file_get_contents($base . $path, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#HTTP/\S+\s+(\d+)#', $h, $m)) {
            $status = (int) $m[1];
        }
    }
    $json = json_decode((string) $raw, true);
    return [$status, is_array($json) ? $json : ['raw' => substr((string) $raw, 0, 300)]];
}

function step(string $label, callable $fn): void
{
    try {
        [$status, $data] = $fn();
        $msg = $data['message'] ?? ($data['error']['message'] ?? '');
        $extra = '';
        if ($msg === '' && $status >= 400) {
            $extra = ' ' . mb_substr(json_encode($data, JSON_UNESCAPED_UNICODE), 0, 160);
        }
        if (isset($data['victory'])) {
            $extra = ' victory=' . var_export($data['victory'], true);
        }
        printf("%-28s %d  %s%s\n", $label, $status, mb_substr((string) $msg, 0, 70), $extra);
    } catch (Throwable $e) {
        printf("%-28s EXC %s\n", $label, $e->getMessage());
    }
}

step('send-code', fn () => call('POST', '/api/auth/send-code', ['email' => $email, 'scene' => 'register']));
$log = (string) @file_get_contents($root . '/storage/mail.log');
preg_match_all('/\b(\d{6})\b/', $log, $m);
$code = $m[1] ? end($m[1]) : '000000';
step('register', function () use ($email, $code) {
    [$s, $d] = call('POST', '/api/auth/register', ['email' => $email, 'password' => 'Password123', 'code' => $code]);
    if (!empty($d['token'])) {
        $GLOBALS['token'] = $d['token'];
    }
    return [$s, $d];
});
step('create-character', fn () => call('POST', '/api/cultivator/create', ['name' => '测试道友', 'gender' => '男', 'spirit_root' => '金']));
step('me', fn () => call('GET', '/api/auth/me'));
step('cultivate', fn () => call('POST', '/api/cultivator/cultivate', ['minutes' => 30]));
step('pve', fn () => call('POST', '/api/battle/pve', ['area' => 'qingxi']));
step('opponents', fn () => call('GET', '/api/battle/opponents'));
step('stamina', fn () => call('GET', '/api/progression/stamina'));
step('body-train', fn () => call('POST', '/api/progression/body/train', ['track' => 'bone']));
step('inn', fn () => call('POST', '/api/progression/inn'));
step('manual-draw', fn () => call('POST', '/api/progression/manual-draw'));
step('enlighten', fn () => call('POST', '/api/progression/enlighten'));
step('story', fn () => call('GET', '/api/story'));
step('story-claim', fn () => call('POST', '/api/story/1/claim'));
step('hunts', fn () => call('GET', '/api/hunts'));
step('hunt-attack', fn () => call('POST', '/api/hunts/1/attack'));
step('invasion', fn () => call('GET', '/api/invasion'));
step('exorcise', fn () => call('POST', '/api/invasion/exorcise'));
step('party-create', fn () => call('POST', '/api/parties', ['name' => '测试队', 'purpose' => 'hunt']));
step('party-leave', fn () => call('POST', '/api/parties/leave'));
step('rumors', fn () => call('GET', '/api/rumors'));
step('library', fn () => call('GET', '/api/library'));
step('baixiao', fn () => call('GET', '/api/baixiao?category=term'));
step('wanderer', fn () => call('GET', '/api/wanderer'));
step('map', fn () => call('GET', '/api/world/areas'));
step('transfer', fn () => call('POST', '/api/world/transfer', ['area' => 'baishui']));
step('presence', fn () => call('POST', '/api/presence', ['scene' => '洞府']));
step('online', fn () => call('GET', '/api/presence/online'));
step('alchemy-formulas', fn () => call('GET', '/api/alchemy/formulas'));
step('alchemy-brew', fn () => call('POST', '/api/alchemy/brew', ['formula_id' => 1]));
step('contest', fn () => call('GET', '/api/alchemy-contest'));
step('contest-submit', fn () => call('POST', '/api/alchemy-contest/submit'));
step('bets', fn () => call('GET', '/api/bet-battles'));
step('bet', fn () => call('POST', '/api/bet-battles/bet', ['battle_id' => 1, 'side' => 'red', 'amount' => 50]));
step('inscribe-materials', fn () => call('GET', '/api/inscriptions/materials'));
step('use-item', fn () => call('POST', '/api/cultivator/use-item', ['inventory_id' => 1]));
step('cron-daily', fn () => call('GET', '/internal/cron/daily-reset?secret=change-me-cron-secret'));
echo "done\n";
