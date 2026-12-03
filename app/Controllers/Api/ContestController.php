<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Http\Request;
use Daoyou\Services\ContestService;

/** 丹药大赛、押注战与铭刻。 */
final class ContestController
{
    public function contest(Request $request): array
    {
        $c = Auth::cultivator();
        return (new ContestService())->contest($c);
    }

    public function submit(Request $request): array
    {
        $c = Auth::cultivator();
        return (new ContestService())->submit($c);
    }

    public function bets(Request $request): array
    {
        $c = Auth::cultivator();
        return ['list' => (new ContestService())->betBattles($c)];
    }

    public function bet(Request $request): array
    {
        $c = Auth::cultivator();
        return (new ContestService())->bet($c, $request->int('battle_id'), $request->str('side'), $request->int('amount'));
    }

    public function inscriptionMaterials(Request $request): array
    {
        $c = Auth::cultivator();
        return ['list' => (new ContestService())->inscriptionMaterials($c)];
    }

    public function inscribe(Request $request): array
    {
        $c = Auth::cultivator();
        return (new ContestService())->inscribe($c, $request->int('inventory_id'), $request->int('material_item_id'));
    }

    public function inscriptionLogs(Request $request): array
    {
        $c = Auth::cultivator();
        return ['list' => (new ContestService())->inscriptionLogs((int) $c['id'])];
    }
}
