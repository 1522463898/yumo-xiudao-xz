<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Http\Request;
use Daoyou\Services\SecretRealmService;

/** 秘境。 */
final class SecretRealmController
{
    public function index(): array
    {
        $c = Auth::cultivator();
        return [
            'realms' => (new SecretRealmService())->list($c),
            'runs'   => (new SecretRealmService())->runs($c),
        ];
    }

    public function enter(string $id): array
    {
        $c = Auth::cultivator();
        return (new SecretRealmService())->enter($c, (int) $id);
    }

    public function next(string $id): array
    {
        $c = Auth::cultivator();
        return (new SecretRealmService())->next($c, (int) $id);
    }

    public function runs(): array
    {
        $c = Auth::cultivator();
        return ['list' => (new SecretRealmService())->runs($c)];
    }
}
