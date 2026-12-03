<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Admin;

use Daoyou\Auth\Auth;
use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Http\Request;
use Daoyou\Services\CultivatorService;
use Daoyou\Services\FederationService;
use Daoyou\Support\Util;

/** 后台管理。 */
final class AdminController
{
    public function dashboard(): array
    {
        Auth::requireAdmin();
        return [
            'users'         => (int) (Database::value('SELECT COUNT(*) FROM `dy_users`') ?? 0),
            'cultivators'   => (int) (Database::value('SELECT COUNT(*) FROM `dy_cultivators`') ?? 0),
            'battles'       => (int) (Database::value('SELECT COUNT(*) FROM `dy_battles`') ?? 0),
            'online_today'  => (int) (Database::value('SELECT COUNT(*) FROM `dy_cultivators` WHERE last_active_at >= CURDATE()') ?? 0),
            'mails'         => (int) (Database::value('SELECT COUNT(*) FROM `dy_mails`') ?? 0),
            'sponsors'      => (float) (Database::value('SELECT COALESCE(SUM(amount), 0) FROM `dy_sponsors`') ?? 0),
            'ai_calls'      => (int) (Database::value('SELECT COUNT(*) FROM `dy_ai_logs`') ?? 0),
            'recent_battles' => Database::fetchAll('SELECT id, type, attacker_name, defender_name, created_at FROM `dy_battles` ORDER BY id DESC LIMIT 10'),
        ];
    }

    public function players(Request $request): array
    {
        Auth::requireAdmin();
        $keyword = $request->str('keyword');
        $sql = 'SELECT c.id, c.name, c.realm, c.stage, c.exp, c.spirit_stones, c.wins, c.tower_best, c.sect_id, c.created_at, u.email
                FROM `dy_cultivators` c INNER JOIN `dy_users` u ON u.id = c.user_id';
        $params = [];
        if ($keyword !== '') {
            $sql .= ' WHERE c.name LIKE ? OR u.email LIKE ?';
            $params[] = '%' . $keyword . '%';
            $params[] = '%' . $keyword . '%';
        }
        $sql .= ' ORDER BY c.id DESC LIMIT 100';
        return ['list' => Database::fetchAll($sql, $params)];
    }

    public function updatePlayer(string $id, Request $request): array
    {
        Auth::requireAdmin();
        $c = Database::fetch('SELECT * FROM `dy_cultivators` WHERE id = ?', [(int) $id]);
        if ($c === null) {
            throw new ApiException('角色不存在');
        }
        $allowed = ['realm', 'stage', 'exp', 'spirit_stones', 'reputation', 'sect_contribution', 'wins', 'tower_best'];
        $updates = [];
        foreach ($allowed as $field) {
            if ($request->input($field) !== null) {
                $updates[$field] = $request->int($field);
            }
        }
        if (isset($updates['realm'])) {
            $updates['realm'] = max(0, min(8, $updates['realm']));
        }
        if (isset($updates['stage'])) {
            $updates['stage'] = max(0, min(3, $updates['stage']));
        }
        if ($updates !== []) {
            Database::updateById('dy_cultivators', $updates, (int) $id);
        }
        return ['message' => '角色数据已更新。'];
    }

    public function grantItem(string $id, Request $request): array
    {
        Auth::requireAdmin();
        $itemId = $request->int('item_id');
        $quantity = $request->int('quantity', 1);
        $item = Database::fetch('SELECT * FROM `dy_items` WHERE id = ?', [$itemId]);
        if ($item === null) {
            throw new ApiException('物品不存在');
        }
        (new CultivatorService())->giveItem((int) $id, $itemId, max(1, $quantity));
        return ['message' => '已发放「' . $item['name'] . '」×' . $quantity];
    }

    public function grantStones(string $id, Request $request): array
    {
        Auth::requireAdmin();
        (new CultivatorService())->gainStones((int) $id, $request->int('amount', 0));
        return ['message' => '灵石已发放。'];
    }

    public function announcements(): array
    {
        Auth::requireAdmin();
        return ['list' => Database::fetchAll('SELECT * FROM `dy_announcements` ORDER BY id DESC')];
    }

    public function saveAnnouncement(Request $request): array
    {
        Auth::requireAdmin();
        $title = Util::cleanText($request->str('title'), 60);
        $content = Util::cleanText($request->str('content'), 2000);
        if ($title === '' || $content === '') {
            throw new ApiException('标题与内容不能为空');
        }
        Database::insert('dy_announcements', [
            'title' => $title,
            'content' => $content,
            'enabled' => $request->bool('enabled', true) ? 1 : 0,
        ]);
        return ['message' => '公告已发布。'];
    }

    public function redeemCodes(): array
    {
        Auth::requireAdmin();
        return ['list' => Database::fetchAll('SELECT * FROM `dy_redeem_codes` ORDER BY id DESC')];
    }

    public function createRedeemCode(Request $request): array
    {
        Auth::requireAdmin();
        $code = $request->str('code');
        if ($code === '') {
            $code = 'DY' . strtoupper(bin2hex(random_bytes(4)));
        }
        if (Database::fetch('SELECT id FROM `dy_redeem_codes` WHERE code = ?', [$code]) !== null) {
            throw new ApiException('兑换码已存在');
        }
        $rewards = $request->input('rewards', []);
        if (!is_array($rewards)) {
            throw new ApiException('奖励格式不正确');
        }
        Database::insert('dy_redeem_codes', [
            'code' => $code,
            'rewards' => json_encode($rewards, JSON_UNESCAPED_UNICODE),
            'max_uses' => $request->int('max_uses', 1),
            'expires_at' => $request->str('expires_at') ?: null,
            'enabled' => 1,
        ]);
        return ['message' => '兑换码已创建：' . $code];
    }

    public function secretRealms(): array
    {
        Auth::requireAdmin();
        return ['list' => Database::fetchAll('SELECT * FROM `dy_secret_realms` ORDER BY id')];
    }

    public function saveSecretRealm(Request $request): array
    {
        Auth::requireAdmin();
        $data = [
            'code' => $request->str('code'),
            'name' => $request->str('name'),
            'level_req' => $request->int('level_req', 0),
            'guards' => $request->input('guards', '[]'),
            'boss' => $request->input('boss', '{}'),
            'rewards' => $request->input('rewards', '{}'),
            'cooldown_hours' => $request->int('cooldown_hours', 24),
            'enabled' => $request->bool('enabled', true) ? 1 : 0,
            'description' => $request->str('description'),
        ];
        foreach (['guards', 'boss', 'rewards'] as $field) {
            if (is_array($data[$field])) {
                $data[$field] = json_encode($data[$field], JSON_UNESCAPED_UNICODE);
            }
        }
        if ($data['code'] === '' || $data['name'] === '') {
            throw new ApiException('秘境标识与名称不能为空');
        }
        $id = $request->int('id', 0);
        if ($id > 0) {
            Database::updateById('dy_secret_realms', $data, $id);
            return ['message' => '秘境配置已更新。'];
        }
        Database::insert('dy_secret_realms', $data);
        return ['message' => '秘境已创建。'];
    }

    public function battles(Request $request): array
    {
        Auth::requireAdmin();
        return [
            'list' => Database::fetchAll(
                'SELECT id, type, attacker_name, defender_name, created_at FROM `dy_battles` ORDER BY id DESC LIMIT 100'
            ),
        ];
    }

    public function aiLogs(Request $request): array
    {
        Auth::requireAdmin();
        return [
            'list' => Database::fetchAll('SELECT * FROM `dy_ai_logs` ORDER BY id DESC LIMIT 100'),
            'total' => (int) (Database::value('SELECT COUNT(*) FROM `dy_ai_logs`') ?? 0),
        ];
    }

    public function settings(): array
    {
        Auth::requireAdmin();
        return ['settings' => \Daoyou\Core\Setting::all()];
    }

    public function saveSettings(Request $request): array
    {
        Auth::requireAdmin();
        $settings = $request->input('settings', []);
        if (!is_array($settings)) {
            throw new ApiException('设置格式不正确');
        }
        foreach ($settings as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            \Daoyou\Core\Setting::set($key, is_scalar($value) ? (string) $value : json_encode($value));
        }
        return ['message' => '设置已保存。'];
    }

    public function broadcast(Request $request): array
    {
        Auth::requireAdmin();
        $title = Util::cleanText($request->str('title'), 60);
        $content = Util::cleanText($request->str('content'), 2000);
        if ($title === '' || $content === '') {
            throw new ApiException('标题与内容不能为空');
        }
        $ids = Database::fetchAll('SELECT id FROM `dy_cultivators`');
        foreach ($ids as $row) {
            Database::insert('dy_mails', [
                'sender_id' => 0,
                'receiver_id' => $row['id'],
                'title' => $title,
                'content' => $content,
            ]);
        }
        return ['message' => '全服邮件已发送，共 ' . count($ids) . ' 封。'];
    }

    public function feedbacks(): array
    {
        Auth::requireAdmin();
        return ['list' => Database::fetchAll('SELECT * FROM `dy_feedbacks` ORDER BY id DESC LIMIT 100')];
    }

    public function peers(): array
    {
        Auth::requireAdmin();
        return ['list' => (new FederationService())->peers()];
    }

    public function savePeer(Request $request): array
    {
        Auth::requireAdmin();
        $data = [
            'name' => $request->str('name'),
            'base_url' => $request->str('base_url'),
            'shared_key' => $request->str('shared_key'),
            'enabled' => $request->bool('enabled', true) ? 1 : 0,
            'trusted' => $request->bool('trusted', false) ? 1 : 0,
        ];
        if ($data['name'] === '' || $data['base_url'] === '') {
            throw new ApiException('站点名与地址不能为空');
        }
        $id = $request->int('id', 0);
        if ($id > 0) {
            Database::updateById('dy_federation_peers', $data, $id);
            return ['message' => '跨服站点已更新。'];
        }
        Database::insert('dy_federation_peers', $data);
        return ['message' => '跨服站点已添加。'];
    }
}
