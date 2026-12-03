<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Http\Request;
use Daoyou\Services\SectService;

/** 宗门。 */
final class SectController
{
    public function index(): array
    {
        Auth::requireUser();
        $c = Auth::maybeCultivator();
        return [
            'list' => (new SectService())->list(),
            'mine' => $c ? (new \Daoyou\Services\CultivatorService())->sect($c) : null,
            'rank' => $c ? (new SectService())->rankInfo($c) : null,
        ];
    }

    public function show(string $id): array
    {
        $c = Auth::cultivator();
        return ['sect' => (new SectService())->detail($c, (int) $id)];
    }

    public function join(string $id): array
    {
        $c = Auth::cultivator();
        return (new SectService())->join($c, (int) $id);
    }

    public function leave(): array
    {
        $c = Auth::cultivator();
        return (new SectService())->leave($c);
    }

    public function claimTask(string $id): array
    {
        $c = Auth::cultivator();
        return (new SectService())->claimTask($c, (int) $id);
    }

    public function buy(string $id): array
    {
        $c = Auth::cultivator();
        return (new SectService())->buy($c, (int) $id);
    }

    public function promote(): array
    {
        $c = Auth::cultivator();
        return (new SectService())->promote($c);
    }
}
