<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Config;
use Daoyou\Core\Database;
use Daoyou\Core\Setting;
use Daoyou\Domain\Battle;
use Daoyou\Support\Util;

/**
 * 跨服切磋（对应衍极界 federation 模块）。
 *
 * 协议：HMAC-SHA256 签名 + 时间戳 + 随机串，双方各自保存战报。
 * 不搬运物品、不扣除资源、不结算奖励。
 */
final class FederationService
{
    /** @return array<int, array<string, mixed>> */
    public function peers(): array
    {
        return Database::fetchAll('SELECT id, name, base_url, enabled, trusted, last_sync_at, created_at FROM `dy_federation_peers` ORDER BY id');
    }

    /** 本站公开信息。 */
    public function info(): array
    {
        return [
            'name'      => Setting::get('site_name', Config::string('APP_NAME')),
            'realm'     => 'php',
            'version'   => '1.0.0',
            'players'   => (int) (Database::value('SELECT COUNT(*) FROM `dy_cultivators`') ?? 0),
            'features'  => ['secret_realm', 'tower', 'sect', 'alchemy', 'forge', 'beast', 'federation'],
            'time'      => time(),
        ];
    }

    /** 发起跨服切磋。 */
    public function challengeOut(array $c, int $peerId, string $defenderName): array
    {
        if (!Setting::bool('federation_enabled', true)) {
            throw new ApiException('跨服功能尚未开启');
        }
        $peer = Database::fetch('SELECT * FROM `dy_federation_peers` WHERE id = ? AND enabled = 1', [$peerId]);
        if ($peer === null) {
            throw new ApiException('对方站点不存在或未启用');
        }
        $defenderName = Util::cleanText($defenderName, 20);
        if ($defenderName === '') {
            throw new ApiException('请填写对方道号');
        }

        $snapshot = $this->snapshot($c);
        $payload = [
            'challenger' => $snapshot,
            'defender_name' => $defenderName,
            'nonce' => bin2hex(random_bytes(8)),
            'issued_at' => time(),
        ];
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $timestamp = (string) time();
        $signature = $this->sign($timestamp, $payload['nonce'], $body, (string) $peer['shared_key']);

        $challengeId = Database::insert('dy_federation_challenges', [
            'peer_id'            => $peerId,
            'direction'          => 'out',
            'challenger_name'    => $c['name'],
            'defender_name'      => $defenderName,
            'challenger_snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            'status'             => 'pending',
        ]);

        $response = $this->post($peer['base_url'], $body, $timestamp, $payload['nonce'], $signature);
        if ($response === null) {
            Database::execute('UPDATE `dy_federation_challenges` SET status = "failed" WHERE id = ?', [$challengeId]);
            throw new ApiException('无法连接对方站点：' . $peer['base_url']);
        }

        $result = $response['result'] ?? null;
        if (!is_array($result)) {
            Database::execute('UPDATE `dy_federation_challenges` SET status = "failed" WHERE id = ?', [$challengeId]);
            throw new ApiException((string) ($response['error'] ?? '对方站点返回异常'));
        }

        $victory = (bool) ($result['victory'] ?? false);
        Database::execute(
            'UPDATE `dy_federation_challenges` SET status = ?, defender_snapshot = ?, result = ? WHERE id = ?',
            [$victory ? 'won' : 'lost', json_encode($response['defender'] ?? [], JSON_UNESCAPED_UNICODE), json_encode($result, JSON_UNESCAPED_UNICODE), $challengeId]
        );

        return [
            'victory' => $victory,
            'result'  => $result,
            'peer'    => ['name' => $peer['name'], 'base_url' => $peer['base_url']],
            'message' => $victory
                ? '跨服切磋获胜，对面道友拱手认输。'
                : '跨服切磋落败，胜负乃常事。',
        ];
    }

    /** 处理来自其他站点的切磋请求（内部接口）。 */
    public function handleIncoming(array $payload): array
    {
        $challenger = $payload['challenger'] ?? null;
        $defenderName = Util::cleanText((string) ($payload['defender_name'] ?? ''), 20);
        if (!is_array($challenger) || $defenderName === '') {
            throw new ApiException('请求参数不完整', 422);
        }

        $defender = Database::fetch('SELECT * FROM `dy_cultivators` WHERE name = ? LIMIT 1', [$defenderName]);
        if ($defender === null) {
            throw new ApiException('本界没有这位道友', 404);
        }

        $defenderUnit = (new BattleService())->playerUnit($defender);
        $challengerUnit = [
            'id'       => 0,
            'name'     => (string) ($challenger['name'] ?? '异界道友'),
            'realm'    => (string) ($challenger['realm'] ?? ''),
            'element'  => (string) ($challenger['element'] ?? '金'),
            'hp'       => (int) ($challenger['hp'] ?? 100),
            'hp_max'   => (int) ($challenger['hp_max'] ?? 100),
            'qi'       => (int) ($challenger['qi'] ?? 50),
            'qi_max'   => (int) ($challenger['qi_max'] ?? 50),
            'attack'   => (int) ($challenger['attack'] ?? 20),
            'defense'  => (int) ($challenger['defense'] ?? 5),
            'speed'    => (int) ($challenger['speed'] ?? 10),
            'crit'     => (float) ($challenger['crit'] ?? 0.05),
            'dodge'    => (float) ($challenger['dodge'] ?? 0.03),
            'hit'      => (float) ($challenger['hit'] ?? 0.9),
            'skills'   => (array) ($challenger['skills'] ?? []),
            'is_enemy' => true,
            'level'    => (int) ($challenger['level'] ?? 1),
        ];

        $result = Battle::fight($defenderUnit, $challengerUnit, (int) ($payload['seed'] ?? 0) ?: random_int(1, PHP_INT_MAX));

        Database::insert('dy_federation_challenges', [
            'peer_id'             => 0,
            'direction'           => 'in',
            'challenger_name'     => $challengerUnit['name'],
            'defender_name'       => $defender['name'],
            'challenger_snapshot' => json_encode($challenger, JSON_UNESCAPED_UNICODE),
            'defender_snapshot'   => json_encode($this->snapshot($defender), JSON_UNESCAPED_UNICODE),
            'status'              => $result['victory'] ? 'won' : 'lost',
            'result'              => json_encode($result, JSON_UNESCAPED_UNICODE),
        ]);

        Database::insert('dy_battles', [
            'attacker_id'   => $defender['id'],
            'defender_id'   => null,
            'attacker_name' => $defender['name'],
            'defender_name' => $challengerUnit['name'],
            'type'          => 'federation',
            'winner_id'     => $result['victory'] ? $defender['id'] : null,
            'result'        => json_encode($result, JSON_UNESCAPED_UNICODE),
            'report'        => implode("\n", $result['log']),
            'seed'          => $result['seed'],
        ]);

        return [
            'victory'  => $result['victory'],
            'result'   => $result,
            'defender' => $this->snapshot($defender),
        ];
    }

    /** 我的跨服记录。 */
    public function challenges(int $cid): array
    {
        return Database::fetchAll(
            'SELECT c.*, p.name AS peer_name FROM `dy_federation_challenges` c
             LEFT JOIN `dy_federation_peers` p ON p.id = c.peer_id
             WHERE c.challenger_name = (SELECT name FROM `dy_cultivators` WHERE id = ?)
             ORDER BY c.id DESC LIMIT 20',
            [$cid]
        );
    }

    /** @return array<string, mixed> */
    public function snapshot(array $c): array
    {
        $unit = (new BattleService())->playerUnit($c);
        return [
            'name'     => $unit['name'],
            'realm'    => $unit['realm'],
            'element'  => $unit['element'],
            'level'    => $unit['level'] ?? 1,
            'hp'       => $unit['hp_max'],
            'hp_max'   => $unit['hp_max'],
            'qi'       => $unit['qi_max'],
            'qi_max'   => $unit['qi_max'],
            'attack'   => $unit['attack'],
            'defense'  => $unit['defense'],
            'speed'    => $unit['speed'],
            'crit'     => $unit['crit'],
            'dodge'    => $unit['dodge'],
            'hit'      => $unit['hit'],
            'skills'   => $unit['skills'],
        ];
    }

    /** HMAC 签名。 */
    public function sign(string $timestamp, string $nonce, string $body, string $key): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $nonce . '.' . $body, $key);
    }

    /** 校验签名。 */
    public function verify(array $headers, string $body, string $key): bool
    {
        $timestamp = (string) ($headers['x-dy-timestamp'] ?? '');
        $nonce = (string) ($headers['x-dy-nonce'] ?? '');
        $signature = (string) ($headers['x-dy-signature'] ?? '');
        if ($timestamp === '' || $nonce === '' || $signature === '') {
            return false;
        }
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }
        $expected = $this->sign($timestamp, $nonce, $body, $key);
        return hash_equals($expected, $signature);
    }

    private function post(string $baseUrl, string $body, string $timestamp, string $nonce, string $signature): ?array
    {
        $url = rtrim($baseUrl, '/') . '/internal/federation/challenge';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-DY-Timestamp: ' . $timestamp,
                'X-DY-Nonce: ' . $nonce,
                'X-DY-Signature: ' . $signature,
            ],
        ]);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($response === false || $code !== 200) {
            return null;
        }
        $decoded = json_decode((string) $response, true);
        return is_array($decoded) ? $decoded : null;
    }
}
