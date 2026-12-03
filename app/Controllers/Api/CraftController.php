<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Core\ApiException;
use Daoyou\Http\Request;
use Daoyou\Services\CraftService;
use Daoyou\Services\ProgressService;

/** 炼丹与炼器。 */
final class CraftController
{
    public function formulas(): array
    {
        Auth::requireUser();
        $service = new CraftService();
        $c = Auth::maybeCultivator();
        return [
            'formulas' => $service->formulas(),
            'mastery'  => $c ? $service->mastery((int) $c['id'], 'alchemy') : null,
        ];
    }

    public function blueprints(): array
    {
        Auth::requireUser();
        $service = new CraftService();
        $c = Auth::maybeCultivator();
        return [
            'blueprints' => $service->blueprints(),
            'mastery'    => $c ? $service->mastery((int) $c['id'], 'forge') : null,
        ];
    }

    public function brew(Request $request): array
    {
        $c = Auth::cultivator();
        return (new CraftService())->brew($c, $request->int('formula_id'));
    }

    public function forge(Request $request): array
    {
        $c = Auth::cultivator();
        return (new CraftService())->forge($c, $request->int('blueprint_id'));
    }
}
