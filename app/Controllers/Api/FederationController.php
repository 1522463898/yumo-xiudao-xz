<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Http\Request;
use Daoyou\Services\FederationService;

/** 跨服站点与切磋。 */
final class FederationController
{
    public function peers(): array
    {
        Auth::requireUser();
        return ['list' => (new FederationService())->peers()];
    }

    public function info(): array
    {
        return ['site' => (new FederationService())->info()];
    }

    public function challenge(Request $request): array
    {
        $c = Auth::cultivator();
        return (new FederationService())->challengeOut($c, $request->int('peer_id'), $request->str('defender_name'));
    }

    public function challenges(): array
    {
        $c = Auth::cultivator();
        return ['list' => (new FederationService())->challenges((int) $c['id'])];
    }

    /** 内部接口：对外提供本站信息（签名校验）。 */
    public function internalInfo(Request $request): array
    {
        $this->verify($request);
        return (new FederationService())->info();
    }

    /** 内部接口：接收跨服切磋（签名校验）。 */
    public function internalChallenge(Request $request): array
    {
        $this->verify($request);
        $payload = $request->body();
        return (new FederationService())->handleIncoming($payload);
    }

    private function verify(Request $request): void
    {
        $body = file_get_contents('php://input') ?: '';
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_X_DY_')) {
                $headers[strtolower(str_replace('HTTP_', '', $key))] = (string) $value;
            }
        }
        $key = \Daoyou\Core\Config::string('FEDERATION_KEY', 'change-me-federation-key');
        if (!(new FederationService())->verify($headers, $body, $key)) {
            throw new ApiException('签名校验失败', 401);
        }
    }
}
