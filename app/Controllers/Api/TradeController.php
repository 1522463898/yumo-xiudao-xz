<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Core\ApiException;
use Daoyou\Http\Request;
use Daoyou\Services\TradeService;

/** 坊市、拍卖、黑市、声望商店。 */
final class TradeController
{
    public function goods(): array
    {
        Auth::requireUser();
        return ['list' => (new TradeService())->goods()];
    }

    public function buyGoods(Request $request): array
    {
        $c = Auth::cultivator();
        return (new TradeService())->buyGoods($c, $request->int('item_id'), $request->int('quantity', 1));
    }

    public function listings(Request $request): array
    {
        Auth::requireUser();
        return (new TradeService())->listings($request->int('page', 1), $request->int('size', 20));
    }

    public function sell(Request $request): array
    {
        $c = Auth::cultivator();
        return (new TradeService())->listItem(
            $c,
            $request->int('inventory_id'),
            $request->int('quantity', 1),
            $request->int('unit_price', 1)
        );
    }

    public function buyListing(string $id): array
    {
        $c = Auth::cultivator();
        return (new TradeService())->buyListing($c, (int) $id);
    }

    public function cancelListing(string $id): array
    {
        $c = Auth::cultivator();
        return (new TradeService())->cancelListing($c, (int) $id);
    }

    public function auctions(Request $request): array
    {
        Auth::requireUser();
        return (new TradeService())->auctions($request->int('page', 1), $request->int('size', 20));
    }

    public function createAuction(Request $request): array
    {
        $c = Auth::cultivator();
        return (new TradeService())->createAuction(
            $c,
            $request->int('inventory_id'),
            $request->int('quantity', 1),
            $request->int('start_price', 1),
            $request->int('buyout_price', 0)
        );
    }

    public function bid(string $id, Request $request): array
    {
        $c = Auth::cultivator();
        return (new TradeService())->bid($c, (int) $id, $request->int('amount', 0));
    }

    public function buyout(string $id): array
    {
        $c = Auth::cultivator();
        return (new TradeService())->buyout($c, (int) $id);
    }

    public function mine(): array
    {
        $c = Auth::cultivator();
        return (new TradeService())->myListings((int) $c['id']);
    }

    public function blackMarket(): array
    {
        Auth::requireUser();
        return ['list' => (new TradeService())->blackMarket()];
    }

    public function buyBlackMarket(string $id): array
    {
        $c = Auth::cultivator();
        return (new TradeService())->buyBlackMarket($c, (int) $id);
    }

    public function reputationShop(): array
    {
        Auth::requireUser();
        return ['list' => (new TradeService())->reputationShop()];
    }

    public function buyReputation(string $id): array
    {
        $c = Auth::cultivator();
        return (new TradeService())->buyReputation($c, (int) $id);
    }
}
