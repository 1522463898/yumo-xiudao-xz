<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Http\Request;
use Daoyou\Services\HuntService;

/** 围猎、魔潮入侵与组队。 */
final class HuntController
{
    public function bosses(Request $request): array
    {
        $c = Auth::cultivator();
        return ['list' => (new HuntService())->bosses($c), 'attacks_left' => (int) $c['hunt_attacks']];
    }

    public function attack(string $id): array
    {
        $c = Auth::cultivator();
        return (new HuntService())->attack($c, (int) $id);
    }

    public function invasion(Request $request): array
    {
        $c = Auth::cultivator();
        return (new HuntService())->invasion($c);
    }

    public function exorcise(Request $request): array
    {
        $c = Auth::cultivator();
        return (new HuntService())->exorcise($c);
    }

    public function parties(Request $request): array
    {
        Auth::requireUser();
        return ['list' => (new HuntService())->parties($request->str('purpose'))];
    }

    public function myParty(Request $request): array
    {
        $c = Auth::cultivator();
        return ['party' => (new HuntService())->myParty($c)];
    }

    public function createParty(Request $request): array
    {
        $c = Auth::cultivator();
        return ['party' => (new HuntService())->createParty($c, $request->str('name'), $request->str('purpose', 'hunt')), 'message' => '队伍已组建。'];
    }

    public function joinParty(string $id): array
    {
        $c = Auth::cultivator();
        return ['party' => (new HuntService())->joinParty($c, (int) $id), 'message' => '已加入队伍。'];
    }

    public function leaveParty(Request $request): array
    {
        $c = Auth::cultivator();
        return (new HuntService())->leaveParty($c);
    }
}
