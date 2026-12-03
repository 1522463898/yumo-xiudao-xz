<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Admin;

use Daoyou\Core\ApiException;
use Daoyou\Core\Config;
use Daoyou\Core\Database;
use Daoyou\Http\Request;
use Daoyou\Services\TradeService;

/** 定时任务（/internal/cron/*，Bearer 鉴权）。 */
final class CronController
{
    private function authorize(Request $request): void
    {
        $secret = Config::string('CRON_SECRET', 'change-me-cron-secret');
        $token = $request->bearer() ?? $request->str('secret');
        if ($token === '' || !hash_equals($secret, $token)) {
            throw new ApiException('定时任务鉴权失败', 401);
        }
    }

    /** 拍卖到期结算。 */
    public function auctionExpire(Request $request): array
    {
        $this->authorize($request);
        $count = (new TradeService())->settleExpired();
        return ['job' => 'auction-expire', 'settled' => $count, 'time' => date('Y-m-d H:i:s')];
    }

    /** 坊市与黑市刷新。 */
    public function marketRefresh(Request $request): array
    {
        $this->authorize($request);
        Database::execute('UPDATE `dy_market_listings` SET status = "expired" WHERE status = "active" AND expires_at <= NOW()');
        Database::execute('UPDATE `dy_black_market` SET status = "expired" WHERE status = "active" AND expires_at <= NOW()');
        $created = (new TradeService())->refreshBlackMarket();
        return ['job' => 'market-refresh', 'created' => $created, 'time' => date('Y-m-d H:i:s')];
    }

    /** 每日重置：塔次数、占卜、每日任务。 */
    public function dailyReset(Request $request): array
    {
        $this->authorize($request);
        $attempts = \Daoyou\Core\Setting::int('tower_daily_attempts', 5);
        Database::execute('UPDATE `dy_cultivators` SET tower_attempts = ? ', [$attempts]);
        Database::execute('UPDATE `dy_cultivators` SET divination_date = NULL, divination_code = ""');
        Database::execute('DELETE FROM `dy_daily_progress` WHERE reset_date < CURDATE()');
        Database::execute('DELETE FROM `dy_sect_task_progress` WHERE reset_date < CURDATE()');
        Database::execute('UPDATE `dy_cultivators` SET daily_task_reset = NULL');
        (new \Daoyou\Services\ContestService())->dailyReset();
        (new \Daoyou\Services\StoryService())->refreshWanderer();
        return ['job' => 'daily-reset', 'time' => date('Y-m-d H:i:s')];
    }

    /** 押注战结算（每 5 分钟）。 */
    public function betSettle(Request $request): array
    {
        $this->authorize($request);
        $count = (new \Daoyou\Services\ContestService())->settleBets();
        return ['job' => 'bet-settle', 'settled' => $count, 'time' => date('Y-m-d H:i:s')];
    }

    /** 排行榜奖励：境界前十名发放灵石。 */
    public function rankRewards(Request $request): array
    {
        $this->authorize($request);
        $top = Database::fetchAll(
            'SELECT id, name FROM `dy_cultivators` ORDER BY realm DESC, stage DESC, exp DESC LIMIT 10'
        );
        $rewards = [1000, 800, 600, 500, 400, 300, 250, 200, 150, 100];
        foreach ($top as $i => $row) {
            $amount = $rewards[$i] ?? 100;
            Database::execute('UPDATE `dy_cultivators` SET spirit_stones = spirit_stones + ? WHERE id = ?', [$amount, $row['id']]);
            Database::insert('dy_mails', [
                'sender_id' => 0,
                'receiver_id' => $row['id'],
                'title' => '排行榜奖励',
                'content' => '你在本界修为榜上名列第 ' . ($i + 1) . ' 位，获得 ' . $amount . ' 灵石。',
            ]);
        }
        return ['job' => 'rank-rewards', 'rewarded' => count($top), 'time' => date('Y-m-d H:i:s')];
    }

    /** 清理过期数据。 */
    public function cleanup(Request $request): array
    {
        $this->authorize($request);
        Database::execute('DELETE FROM `dy_sessions` WHERE expires_at < NOW()');
        Database::execute('DELETE FROM `dy_email_codes` WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)');
        Database::execute('DELETE FROM `dy_market_listings` WHERE status IN ("expired","cancelled") AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)');
        Database::execute('DELETE FROM `dy_black_market` WHERE status = "expired" AND created_at < DATE_SUB(NOW(), INTERVAL 3 DAY)');
        Database::execute('UPDATE `dy_secret_realm_runs` SET status = "expired" WHERE status = "running" AND expires_at < NOW()');
        Database::execute('UPDATE `dy_chat_messages` SET channel = "system" WHERE id IN (SELECT id FROM (SELECT id FROM `dy_chat_messages` WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY) LIMIT 500) t)');
        Database::execute('DELETE FROM `dy_presence` WHERE updated_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
        Database::execute('DELETE FROM `dy_parties` WHERE id NOT IN (SELECT DISTINCT party_id FROM `dy_party_members`)');
        \Daoyou\Services\RumorService::cleanup();
        return ['job' => 'cleanup', 'time' => date('Y-m-d H:i:s')];
    }
}
