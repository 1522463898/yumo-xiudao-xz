<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Core\Database;
use Daoyou\Http\Request;
use Daoyou\Services\MiscService;
use Daoyou\Services\ProgressService;
use Daoyou\Services\RankService;

/** 灵田、灵兽、功德、兑换码、成就、排行、公告。 */
final class MiscController
{
    public function spiritField(): array
    {
        $c = Auth::cultivator();
        return ['plots' => (new MiscService())->spiritField($c)];
    }

    public function plant(Request $request): array
    {
        $c = Auth::cultivator();
        return (new MiscService())->plant($c, $request->int('plot', 0), $request->int('seed_item_id', 24));
    }

    public function harvest(string $id): array
    {
        $c = Auth::cultivator();
        return (new MiscService())->harvest($c, (int) $id);
    }

    public function beasts(): array
    {
        $c = Auth::cultivator();
        return ['list' => (new MiscService())->beasts($c)];
    }

    public function captureBeast(): array
    {
        $c = Auth::cultivator();
        return (new MiscService())->capture($c);
    }

    public function feedBeast(string $id): array
    {
        $c = Auth::cultivator();
        return (new MiscService())->feedBeast($c, (int) $id);
    }

    public function activeBeast(string $id): array
    {
        $c = Auth::cultivator();
        return (new MiscService())->setActiveBeast($c, (int) $id);
    }

    public function sponsors(): array
    {
        return ['list' => (new MiscService())->sponsors()];
    }

    public function sponsor(Request $request): array
    {
        return (new MiscService())->addSponsor(
            $request->str('name'),
            $request->float('amount', 0),
            $request->str('message')
        );
    }

    public function redeem(Request $request): array
    {
        $c = Auth::cultivator();
        return (new MiscService())->redeem($c, $request->str('code'));
    }

    public function announcements(): array
    {
        return ['list' => (new MiscService())->announcements()];
    }

    public function feedback(Request $request): array
    {
        $c = Auth::cultivator();
        return (new MiscService())->feedback((int) $c['id'], $request->str('content'), $request->str('contact'));
    }

    public function settings(): array
    {
        return [
            'site_name' => \Daoyou\Core\Setting::get('site_name', '域魔修道·XZ'),
            'register_open' => \Daoyou\Core\Setting::bool('register_open', true),
            'maintenance' => \Daoyou\Core\Setting::bool('maintenance', false),
            'ai_enabled' => \Daoyou\Core\Setting::bool('ai_enabled', true),
        ];
    }

    public function achievements(): array
    {
        $c = Auth::cultivator();
        return ['list' => (new ProgressService())->achievements($c)];
    }

    public function claimAchievement(string $id): array
    {
        $c = Auth::cultivator();
        return (new ProgressService())->claimAchievement($c, (int) $id);
    }

    public function dailyTasks(): array
    {
        $c = Auth::cultivator();
        return ['list' => (new ProgressService())->dailyState($c)];
    }

    public function claimDaily(string $id): array
    {
        $c = Auth::cultivator();
        return (new ProgressService())->claimDaily($c, (int) $id);
    }

    public function rankings(Request $request): array
    {
        return (new RankService())->board($request->str('type', 'realm'), $request->int('page', 1), $request->int('size', 50));
    }

    public function myRank(): array
    {
        $c = Auth::cultivator();
        return (new RankService())->mine($c);
    }

    public function items(): array
    {
        Auth::requireUser();
        return [
            'list' => Database::fetchAll('SELECT id, name, type, quality, base_price FROM `dy_items` ORDER BY id'),
        ];
    }

    public function map(): array
    {
        return ['areas' => \Daoyou\Domain\GameData::AREAS];
    }
}
