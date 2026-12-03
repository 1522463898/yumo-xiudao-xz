<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Http\Request;
use Daoyou\Services\ProgressionService;
use Daoyou\Services\StaminaService;

/** 修行进阶：气力、炼体、客栈、属性重置、洗髓、命格重塑、顿悟、藏经阁抽取。 */
final class ProgressionController
{
    public function stamina(Request $request): array
    {
        $c = Auth::cultivator();
        $stamina = new StaminaService();
        return [
            'current' => $stamina->current($c),
            'max'     => $stamina->max($c),
            'next_in' => $stamina->nextIn($c),
            'costs'   => StaminaService::COSTS,
        ];
    }

    public function body(Request $request): array
    {
        $c = Auth::cultivator();
        return ['status' => (new ProgressionService())->bodyStatus($c)];
    }

    public function trainBody(Request $request): array
    {
        $c = Auth::cultivator();
        return (new ProgressionService())->trainBody($c, $request->str('track'));
    }

    public function inn(Request $request): array
    {
        $c = Auth::cultivator();
        return (new ProgressionService())->innRest($c);
    }

    public function resetAttributes(Request $request): array
    {
        $c = Auth::cultivator();
        return (new ProgressionService())->resetAttributes($c);
    }

    public function marrowWash(Request $request): array
    {
        $c = Auth::cultivator();
        return (new ProgressionService())->marrowWash($c);
    }

    public function reshapeFate(Request $request): array
    {
        $c = Auth::cultivator();
        return (new ProgressionService())->reshapeFate($c);
    }

    public function enlighten(Request $request): array
    {
        $c = Auth::cultivator();
        return (new ProgressionService())->enlighten($c);
    }

    public function enlightenments(Request $request): array
    {
        $c = Auth::cultivator();
        return ['list' => (new ProgressionService())->enlightenments((int) $c['id'])];
    }

    public function manualDraw(Request $request): array
    {
        $c = Auth::cultivator();
        return (new ProgressionService())->manualDraw($c);
    }
}
