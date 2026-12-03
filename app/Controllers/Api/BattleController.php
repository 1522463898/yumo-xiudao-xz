<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Core\ApiException;
use Daoyou\Http\Request;
use Daoyou\Services\BattleService;

/** 战斗接口。 */
final class BattleController
{
    public function pve(Request $request): array
    {
        $c = Auth::cultivator();
        return (new BattleService())->pve($c, $request->str('area'));
    }

    public function arena(Request $request): array
    {
        $c = Auth::cultivator();
        return (new BattleService())->arena($c, $request->int('opponent_id'));
    }

    public function tower(Request $request): array
    {
        $c = Auth::cultivator();
        return (new BattleService())->tower($c, $request->int('floor'));
    }

    public function records(Request $request): array
    {
        $c = Auth::cultivator();
        return (new BattleService())->records((int) $c['id'], $request->int('page', 1), $request->int('size', 20));
    }

    public function record(string $id): array
    {
        $c = Auth::cultivator();
        return (new BattleService())->record((int) $c['id'], (int) $id);
    }

    public function search(Request $request): array
    {
        Auth::requireUser();
        return ['list' => (new BattleService())->search($request->str('keyword'))];
    }

    public function opponents(Request $request): array
    {
        $c = Auth::cultivator();
        return (new BattleService())->opponents($c, $request->int('limit', 10));
    }

    public function simulate(Request $request): array
    {
        $user = Auth::requireUser();
        if ((int) $user['is_admin'] !== 1) {
            throw new ApiException('需要管理员权限', 403);
        }
        $left = $request->input('left', []);
        $right = $request->input('right', []);
        if (!is_array($left) || !is_array($right)) {
            throw new ApiException('参数格式不正确');
        }
        $result = \Daoyou\Domain\Battle::fight($left, $right, $request->int('seed', 0));
        return ['result' => $result];
    }
}
