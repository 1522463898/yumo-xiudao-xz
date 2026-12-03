<?php

declare(strict_types=1);

/**
 * 域魔修道·XZ · PHP 版 入口
 *
 * - /api/*      游戏 API
 * - /internal/* 内部接口（cron / 跨服）
 * - /           前端单页应用
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use Daoyou\Controllers\Admin\AdminController;
use Daoyou\Controllers\Admin\CronController;
use Daoyou\Controllers\Api\AiController;
use Daoyou\Controllers\Api\AuthController;
use Daoyou\Controllers\Api\BattleController;
use Daoyou\Controllers\Api\ContestController;
use Daoyou\Controllers\Api\CraftController;
use Daoyou\Controllers\Api\CultivatorController;
use Daoyou\Controllers\Api\FederationController;
use Daoyou\Controllers\Api\HuntController;
use Daoyou\Controllers\Api\MiscController;
use Daoyou\Controllers\Api\ProgressionController;
use Daoyou\Controllers\Api\SecretRealmController;
use Daoyou\Controllers\Api\SectController;
use Daoyou\Controllers\Api\SocialController;
use Daoyou\Controllers\Api\TradeController;
use Daoyou\Controllers\Api\WorldController;
use Daoyou\Http\Request;
use Daoyou\Http\Response;
use Daoyou\Http\Router;

$request = new Request();

// ---------- CORS ----------
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-DY-Timestamp, X-DY-Nonce, X-DY-Signature');
    header('Vary: Origin');
}
if ($request->method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ---------- 静态资源（php -S 内置服务器） ----------
if (PHP_SAPI === 'cli-server') {
    $file = dirname(__DIR__) . '/public' . $request->path;
    if ($request->path !== '/' && is_file($file)) {
        return false;
    }
}

// ---------- 前端入口 ----------
if ($request->path === '/' || $request->path === '/index.html' || $request->path === '/index.php') {
    $html = dirname(__DIR__) . '/public/index.html';
    if (is_file($html)) {
        Response::html((string) file_get_contents($html));
    }
    Response::html('<h1>域魔修道·XZ</h1><p>前端文件缺失。</p>', 500);
}

// ---------- 路由 ----------
$router = new Router();

// 健康检查
$router->get('/api/health-check', static function (): array {
    try {
        Daoyou\Core\Database::value('SELECT 1');
        $db = 'ok';
    } catch (Throwable $e) {
        $db = 'error: ' . $e->getMessage();
    }
    return ['status' => 'ok', 'database' => $db, 'time' => date('Y-m-d H:i:s'), 'version' => '1.0.0'];
});

// 认证
$router->post('/api/auth/register', [AuthController::class, 'register']);
$router->post('/api/auth/login', [AuthController::class, 'login']);
$router->post('/api/auth/logout', [AuthController::class, 'logout']);
$router->get('/api/auth/me', [AuthController::class, 'me']);
$router->post('/api/auth/send-code', [AuthController::class, 'sendCode']);
$router->post('/api/auth/reset-password', [AuthController::class, 'resetPassword']);

// 角色
$router->post('/api/cultivator/create', [CultivatorController::class, 'create']);
$router->get('/api/cultivator/profile', [CultivatorController::class, 'profile']);
$router->post('/api/cultivator/cultivate', [CultivatorController::class, 'cultivate']);
$router->post('/api/cultivator/retreat/start', [CultivatorController::class, 'retreatStart']);
$router->post('/api/cultivator/retreat/collect', [CultivatorController::class, 'retreatCollect']);
$router->post('/api/cultivator/breakthrough', [CultivatorController::class, 'breakthrough']);
$router->post('/api/cultivator/allocate', [CultivatorController::class, 'allocate']);
$router->get('/api/cultivator/inventory', [CultivatorController::class, 'inventory']);
$router->post('/api/cultivator/equip', [CultivatorController::class, 'equip']);
$router->post('/api/cultivator/unequip', [CultivatorController::class, 'unequip']);
$router->post('/api/cultivator/use-item', [CultivatorController::class, 'useItem']);
$router->post('/api/cultivator/learn-skill', [CultivatorController::class, 'learnSkill']);
$router->post('/api/cultivator/divine', [CultivatorController::class, 'divine']);
$router->get('/api/cultivator/logs', [CultivatorController::class, 'logs']);
$router->get('/api/cultivator/options', [CultivatorController::class, 'options']);

// 战斗
$router->post('/api/battle/pve', [BattleController::class, 'pve']);
$router->post('/api/battle/arena', [BattleController::class, 'arena']);
$router->post('/api/battle/tower', [BattleController::class, 'tower']);
$router->get('/api/battle/records', [BattleController::class, 'records']);
$router->get('/api/battle/records/{id}', [BattleController::class, 'record']);
$router->get('/api/battle/search', [BattleController::class, 'search']);
$router->post('/api/battle/simulate', [BattleController::class, 'simulate']);

// 炼丹 / 炼器
$router->get('/api/alchemy/formulas', [CraftController::class, 'formulas']);
$router->post('/api/alchemy/brew', [CraftController::class, 'brew']);
$router->get('/api/forge/blueprints', [CraftController::class, 'blueprints']);
$router->post('/api/forge/craft', [CraftController::class, 'forge']);

// 坊市 / 拍卖 / 黑市 / 声望
$router->get('/api/market/goods', [TradeController::class, 'goods']);
$router->post('/api/market/buy', [TradeController::class, 'buyGoods']);
$router->get('/api/market/listings', [TradeController::class, 'listings']);
$router->post('/api/market/sell', [TradeController::class, 'sell']);
$router->post('/api/market/listings/{id}/buy', [TradeController::class, 'buyListing']);
$router->post('/api/market/listings/{id}/cancel', [TradeController::class, 'cancelListing']);
$router->get('/api/auction/listings', [TradeController::class, 'auctions']);
$router->post('/api/auction/create', [TradeController::class, 'createAuction']);
$router->post('/api/auction/{id}/bid', [TradeController::class, 'bid']);
$router->post('/api/auction/{id}/buyout', [TradeController::class, 'buyout']);
$router->get('/api/trade/mine', [TradeController::class, 'mine']);
$router->get('/api/black-market', [TradeController::class, 'blackMarket']);
$router->post('/api/black-market/{id}/buy', [TradeController::class, 'buyBlackMarket']);
$router->get('/api/reputation-shop', [TradeController::class, 'reputationShop']);
$router->post('/api/reputation-shop/{id}/buy', [TradeController::class, 'buyReputation']);

// 宗门
$router->get('/api/sects', [SectController::class, 'index']);
$router->get('/api/sects/{id}', [SectController::class, 'show']);
$router->post('/api/sects/{id}/join', [SectController::class, 'join']);
$router->post('/api/sects/leave', [SectController::class, 'leave']);
$router->post('/api/sects/tasks/{id}/claim', [SectController::class, 'claimTask']);
$router->post('/api/sects/shop/{id}/buy', [SectController::class, 'buy']);
$router->post('/api/sects/promote', [SectController::class, 'promote']);

// 秘境
$router->get('/api/secret-realms', [SecretRealmController::class, 'index']);
$router->post('/api/secret-realms/{id}/enter', [SecretRealmController::class, 'enter']);
$router->post('/api/secret-realms/runs/{id}/next', [SecretRealmController::class, 'next']);
$router->get('/api/secret-realms/runs', [SecretRealmController::class, 'runs']);

// 社交
$router->get('/api/chat', [SocialController::class, 'chat']);
$router->post('/api/chat', [SocialController::class, 'sendChat']);
$router->get('/api/mails', [SocialController::class, 'mails']);
$router->post('/api/mails/{id}/read', [SocialController::class, 'readMail']);
$router->post('/api/mails/send', [SocialController::class, 'sendMail']);
$router->get('/api/friends', [SocialController::class, 'friends']);
$router->post('/api/friends/{id}/add', [SocialController::class, 'addFriend']);
$router->post('/api/friends/requests/{id}/accept', [SocialController::class, 'acceptFriend']);
$router->get('/api/mentorships', [SocialController::class, 'mentors']);
$router->post('/api/mentorships/bind', [SocialController::class, 'bindMentor']);
$router->get('/api/journals', [SocialController::class, 'journals']);
$router->post('/api/journals', [SocialController::class, 'writeJournal']);

// 灵田 / 灵兽 / 功德 / 兑换 / 成就 / 排行
$router->get('/api/spirit-field', [MiscController::class, 'spiritField']);
$router->post('/api/spirit-field/plant', [MiscController::class, 'plant']);
$router->post('/api/spirit-field/{id}/harvest', [MiscController::class, 'harvest']);
$router->get('/api/beasts', [MiscController::class, 'beasts']);
$router->post('/api/beasts/capture', [MiscController::class, 'captureBeast']);
$router->post('/api/beasts/{id}/feed', [MiscController::class, 'feedBeast']);
$router->post('/api/beasts/{id}/active', [MiscController::class, 'activeBeast']);
$router->get('/api/sponsors', [MiscController::class, 'sponsors']);
$router->post('/api/sponsors', [MiscController::class, 'sponsor']);
$router->post('/api/redeem', [MiscController::class, 'redeem']);
$router->get('/api/announcements', [MiscController::class, 'announcements']);
$router->post('/api/feedback', [MiscController::class, 'feedback']);
$router->get('/api/settings', [MiscController::class, 'settings']);
$router->get('/api/achievements', [MiscController::class, 'achievements']);
$router->post('/api/achievements/{id}/claim', [MiscController::class, 'claimAchievement']);
$router->get('/api/daily-tasks', [MiscController::class, 'dailyTasks']);
$router->post('/api/daily-tasks/{id}/claim', [MiscController::class, 'claimDaily']);
$router->get('/api/rankings', [MiscController::class, 'rankings']);
$router->get('/api/rankings/mine', [MiscController::class, 'myRank']);
$router->get('/api/world/map', [MiscController::class, 'map']);
$router->get('/api/items', [MiscController::class, 'items']);

// AI
$router->get('/api/ai/status', [AiController::class, 'status']);
$router->post('/api/ai/background', [AiController::class, 'background']);
$router->post('/api/ai/story', [AiController::class, 'story']);
$router->post('/api/ai/item', [AiController::class, 'item']);
$router->post('/api/ai/chat', [AiController::class, 'chat']);

// ---------- 第二期：三个上游项目并集补齐 ----------
// 修行进阶：气力 / 炼体 / 客栈 / 重置 / 洗髓 / 命格 / 顿悟 / 藏经阁
$router->get('/api/progression/stamina', [ProgressionController::class, 'stamina']);
$router->get('/api/progression/body', [ProgressionController::class, 'body']);
$router->post('/api/progression/body/train', [ProgressionController::class, 'trainBody']);
$router->post('/api/progression/inn', [ProgressionController::class, 'inn']);
$router->post('/api/progression/reset-attributes', [ProgressionController::class, 'resetAttributes']);
$router->post('/api/progression/marrow-wash', [ProgressionController::class, 'marrowWash']);
$router->post('/api/progression/reshape-fate', [ProgressionController::class, 'reshapeFate']);
$router->post('/api/progression/enlighten', [ProgressionController::class, 'enlighten']);
$router->get('/api/progression/enlightenments', [ProgressionController::class, 'enlightenments']);
$router->post('/api/progression/manual-draw', [ProgressionController::class, 'manualDraw']);

// 围猎 / 魔潮 / 组队
$router->get('/api/hunts', [HuntController::class, 'bosses']);
$router->post('/api/hunts/{id}/attack', [HuntController::class, 'attack']);
$router->get('/api/invasion', [HuntController::class, 'invasion']);
$router->post('/api/invasion/exorcise', [HuntController::class, 'exorcise']);
$router->get('/api/parties', [HuntController::class, 'parties']);
$router->get('/api/parties/mine', [HuntController::class, 'myParty']);
$router->post('/api/parties', [HuntController::class, 'createParty']);
$router->post('/api/parties/{id}/join', [HuntController::class, 'joinParty']);
$router->post('/api/parties/leave', [HuntController::class, 'leaveParty']);

// 主线 / 传闻 / 图鉴 / 百晓 / 云游商人 / 地图
$router->get('/api/story', [WorldController::class, 'story']);
$router->post('/api/story/{id}/fight', [WorldController::class, 'storyFight']);
$router->post('/api/story/{id}/claim', [WorldController::class, 'storyClaim']);
$router->get('/api/rumors', [WorldController::class, 'rumors']);
$router->get('/api/library', [WorldController::class, 'library']);
$router->post('/api/library/identify', [WorldController::class, 'identify']);
$router->get('/api/baixiao', [WorldController::class, 'baixiao']);
$router->get('/api/wanderer', [WorldController::class, 'wanderer']);
$router->post('/api/wanderer/{id}/buy', [WorldController::class, 'wandererBuy']);
$router->get('/api/world/areas', [WorldController::class, 'map']);
$router->post('/api/world/transfer', [WorldController::class, 'transfer']);
$router->post('/api/presence', [WorldController::class, 'presence']);
$router->get('/api/presence/online', [WorldController::class, 'online']);

// 丹药大赛 / 押注战 / 铭刻
$router->get('/api/alchemy-contest', [ContestController::class, 'contest']);
$router->post('/api/alchemy-contest/submit', [ContestController::class, 'submit']);
$router->get('/api/bet-battles', [ContestController::class, 'bets']);
$router->post('/api/bet-battles/bet', [ContestController::class, 'bet']);
$router->get('/api/inscriptions/materials', [ContestController::class, 'inscriptionMaterials']);
$router->post('/api/inscriptions', [ContestController::class, 'inscribe']);
$router->get('/api/inscriptions/logs', [ContestController::class, 'inscriptionLogs']);
$router->get('/api/battle/opponents', [BattleController::class, 'opponents']);

// 跨服
$router->get('/api/federation/peers', [FederationController::class, 'peers']);
$router->get('/api/federation/info', [FederationController::class, 'info']);
$router->post('/api/federation/challenge', [FederationController::class, 'challenge']);
$router->get('/api/federation/challenges', [FederationController::class, 'challenges']);
$router->get('/internal/federation/info', [FederationController::class, 'internalInfo']);
$router->post('/internal/federation/challenge', [FederationController::class, 'internalChallenge']);

// 后台
$router->get('/api/admin/dashboard', [AdminController::class, 'dashboard']);
$router->get('/api/admin/players', [AdminController::class, 'players']);
$router->post('/api/admin/players/{id}', [AdminController::class, 'updatePlayer']);
$router->post('/api/admin/players/{id}/grant-item', [AdminController::class, 'grantItem']);
$router->post('/api/admin/players/{id}/grant-stones', [AdminController::class, 'grantStones']);
$router->get('/api/admin/announcements', [AdminController::class, 'announcements']);
$router->post('/api/admin/announcements', [AdminController::class, 'saveAnnouncement']);
$router->get('/api/admin/redeem-codes', [AdminController::class, 'redeemCodes']);
$router->post('/api/admin/redeem-codes', [AdminController::class, 'createRedeemCode']);
$router->get('/api/admin/secret-realms', [AdminController::class, 'secretRealms']);
$router->post('/api/admin/secret-realms', [AdminController::class, 'saveSecretRealm']);
$router->get('/api/admin/battles', [AdminController::class, 'battles']);
$router->get('/api/admin/ai-logs', [AdminController::class, 'aiLogs']);
$router->get('/api/admin/settings', [AdminController::class, 'settings']);
$router->post('/api/admin/settings', [AdminController::class, 'saveSettings']);
$router->post('/api/admin/broadcast', [AdminController::class, 'broadcast']);
$router->get('/api/admin/feedbacks', [AdminController::class, 'feedbacks']);
$router->get('/api/admin/peers', [AdminController::class, 'peers']);
$router->post('/api/admin/peers', [AdminController::class, 'savePeer']);

// 定时任务
$router->get('/internal/cron/auction-expire', [CronController::class, 'auctionExpire']);
$router->get('/internal/cron/market-refresh', [CronController::class, 'marketRefresh']);
$router->get('/internal/cron/daily-reset', [CronController::class, 'dailyReset']);
$router->get('/internal/cron/bet-settle', [CronController::class, 'betSettle']);
$router->get('/internal/cron/rank-rewards', [CronController::class, 'rankRewards']);
$router->get('/internal/cron/cleanup', [CronController::class, 'cleanup']);

// ---------- 执行 ----------
$result = $router->dispatch($request->method, $request->path);
Response::json($result, 200);
