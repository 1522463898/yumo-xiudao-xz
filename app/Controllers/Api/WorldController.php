<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Http\Request;
use Daoyou\Services\StoryService;

/** 世界：主线、传闻、图鉴、百晓、云游商人、地图传送、在线动态。 */
final class WorldController
{
    public function story(Request $request): array
    {
        $c = Auth::cultivator();
        \Daoyou\Services\HookService::sync($c);
        return (new StoryService())->chapters($c);
    }

    public function storyFight(string $id): array
    {
        $c = Auth::cultivator();
        return (new StoryService())->fight($c, (int) $id);
    }

    public function storyClaim(string $id): array
    {
        $c = Auth::cultivator();
        return (new StoryService())->claim($c, (int) $id);
    }

    public function rumors(Request $request): array
    {
        Auth::requireUser();
        return ['list' => (new StoryService())->rumors($request->str('kind', 'all'), $request->int('after_id'))];
    }

    public function library(Request $request): array
    {
        $c = Auth::cultivator();
        return (new StoryService())->library($c);
    }

    public function identify(Request $request): array
    {
        $c = Auth::cultivator();
        return (new StoryService())->identify($c, $request->int('item_id'));
    }

    public function baixiao(Request $request): array
    {
        Auth::requireUser();
        return (new StoryService())->baixiao($request->str('category', 'term'), $request->str('keyword'));
    }

    public function wanderer(Request $request): array
    {
        $c = Auth::cultivator();
        return (new StoryService())->wanderer($c);
    }

    public function wandererBuy(Request $request): array
    {
        $c = Auth::cultivator();
        return (new StoryService())->buyFromWanderer($c, $request->int('goods_id'), $request->int('quantity', 1));
    }

    public function map(Request $request): array
    {
        $c = Auth::cultivator();
        return (new StoryService())->map($c);
    }

    public function transfer(Request $request): array
    {
        $c = Auth::cultivator();
        return (new StoryService())->transfer($c, $request->str('area'));
    }

    public function presence(Request $request): array
    {
        $c = Auth::cultivator();
        (new StoryService())->presence($c, $request->str('scene'));
        return ['ok' => true];
    }

    public function online(Request $request): array
    {
        Auth::requireUser();
        $rows = \Daoyou\Core\Database::fetchAll(
            'SELECT p.area, p.scene, p.updated_at, c.name, c.realm, c.stage FROM `dy_presence` p INNER JOIN `dy_cultivators` c ON c.id = p.cultivator_id
             WHERE p.updated_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE) ORDER BY p.updated_at DESC LIMIT 50'
        );
        return ['list' => $rows, 'count' => count($rows)];
    }
}
