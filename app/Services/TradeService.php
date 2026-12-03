<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Core\Setting;
use Daoyou\Support\Util;

/** 坊市、拍卖行、黑市与声望商店。 */
final class TradeService
{
    /** 系统商店商品。 */
    public function goods(): array
    {
        $rows = Database::fetchAll(
            'SELECT * FROM `dy_items` WHERE base_price > 0 AND type IN ("pill","material","seed","talisman","manual","beast") ORDER BY base_price ASC'
        );
        return array_map(static function (array $row): array {
            $row['props'] = Util::json($row['props'] ?? null);
            $row['type_label'] = ItemService::typeLabel((string) $row['type']);
            return $row;
        }, $rows);
    }

    /** 购买系统商品。 */
    public function buyGoods(array $c, int $itemId, int $quantity): array
    {
        $item = ItemService::find($itemId);
        if ($item === null || (int) $item['base_price'] <= 0) {
            throw new ApiException('坊市中没有这件商品');
        }
        $quantity = max(1, min(99, $quantity));
        $price = (int) $item['base_price'] * $quantity;

        return Database::transaction(function () use ($c, $item, $quantity, $price): array {
            $fresh = Database::fetch('SELECT spirit_stones FROM `dy_cultivators` WHERE id = ? FOR UPDATE', [$c['id']]);
            if ((int) $fresh['spirit_stones'] < $price) {
                throw new ApiException('灵石不足');
            }
            Database::execute('UPDATE `dy_cultivators` SET spirit_stones = spirit_stones - ? WHERE id = ?', [$price, $c['id']]);
            (new CultivatorService())->giveItem((int) $c['id'], (int) $item['id'], $quantity);
            return [
                'message' => '购得「' . $item['name'] . '」×' . $quantity . '，花费 ' . $price . ' 灵石。',
                'stones'  => -$price,
            ];
        });
    }

    /** 玩家寄售列表。 */
    public function listings(int $page = 1, int $size = 20): array
    {
        [$page, $size, $offset] = Util::paging($page, $size);
        $rows = Database::fetchAll(
            'SELECT l.*, it.name, it.type, it.quality, it.props, it.description
             FROM `dy_market_listings` l INNER JOIN `dy_items` it ON it.id = l.item_id
             WHERE l.status = "active" AND l.expires_at > NOW()
             ORDER BY l.created_at DESC LIMIT ' . $size . ' OFFSET ' . $offset
        );
        $total = (int) (Database::value('SELECT COUNT(*) FROM `dy_market_listings` WHERE status = "active" AND expires_at > NOW()') ?? 0);
        return ['list' => $rows, 'total' => $total, 'page' => $page, 'size' => $size];
    }

    /** 上架。 */
    public function listItem(array $c, int $inventoryId, int $quantity, int $unitPrice): array
    {
        $row = Database::fetch(
            'SELECT i.*, it.name, it.stackable FROM `dy_inventory` i INNER JOIN `dy_items` it ON it.id = i.item_id
             WHERE i.id = ? AND i.cultivator_id = ? AND i.slot = ""',
            [$inventoryId, $c['id']]
        );
        if ($row === null) {
            throw new ApiException('背包中没有这件物品');
        }
        $quantity = max(1, min((int) $row['quantity'], $quantity));
        $unitPrice = max(1, $unitPrice);
        $expiresAt = date('Y-m-d H:i:s', time() + 7 * 86400);

        return Database::transaction(function () use ($c, $row, $quantity, $unitPrice, $expiresAt): array {
            (new CultivatorService())->consumeInventory($row, $quantity);
            Database::insert('dy_market_listings', [
                'seller_id'   => $c['id'],
                'seller_name' => $c['name'],
                'item_id'     => $row['item_id'],
                'quantity'    => $quantity,
                'unit_price'  => $unitPrice,
                'status'      => 'active',
                'expires_at'  => $expiresAt,
            ]);
            return ['message' => '已将「' . $row['name'] . '」×' . $quantity . ' 挂上坊市，单价 ' . $unitPrice . ' 灵石。'];
        });
    }

    /** 购买寄售商品。 */
    public function buyListing(array $c, int $listingId): array
    {
        return Database::transaction(function () use ($c, $listingId): array {
            $listing = Database::fetch('SELECT * FROM `dy_market_listings` WHERE id = ? FOR UPDATE', [$listingId]);
            if ($listing === null || $listing['status'] !== 'active' || strtotime((string) $listing['expires_at']) < time()) {
                throw new ApiException('这件商品已经下架了');
            }
            if ((int) $listing['seller_id'] === (int) $c['id']) {
                throw new ApiException('不能购买自己寄售的物品');
            }
            $total = (int) $listing['unit_price'] * (int) $listing['quantity'];
            $buyer = Database::fetch('SELECT spirit_stones FROM `dy_cultivators` WHERE id = ? FOR UPDATE', [$c['id']]);
            if ((int) $buyer['spirit_stones'] < $total) {
                throw new ApiException('灵石不足');
            }

            $taxRate = (float) Setting::get('market_tax_rate', '0.03');
            $sellerGain = (int) round($total * (1 - $taxRate));

            Database::execute('UPDATE `dy_cultivators` SET spirit_stones = spirit_stones - ? WHERE id = ?', [$total, $c['id']]);
            Database::execute('UPDATE `dy_cultivators` SET spirit_stones = spirit_stones + ? WHERE id = ?', [$sellerGain, $listing['seller_id']]);
            Database::execute('UPDATE `dy_market_listings` SET status = "sold" WHERE id = ?', [$listingId]);
            (new CultivatorService())->giveItem((int) $c['id'], (int) $listing['item_id'], (int) $listing['quantity']);

            return [
                'message' => '购得「' . ItemService::find((int) $listing['item_id'])['name'] . '」×' . $listing['quantity'] . '，花费 ' . $total . ' 灵石。',
                'stones'  => -$total,
            ];
        });
    }

    /** 撤回寄售。 */
    public function cancelListing(array $c, int $listingId): array
    {
        return Database::transaction(function () use ($c, $listingId): array {
            $listing = Database::fetch('SELECT * FROM `dy_market_listings` WHERE id = ? FOR UPDATE', [$listingId]);
            if ($listing === null || (int) $listing['seller_id'] !== (int) $c['id']) {
                throw new ApiException('这不是你的寄售');
            }
            if ($listing['status'] !== 'active') {
                throw new ApiException('该商品已经售出或下架');
            }
            Database::execute('UPDATE `dy_market_listings` SET status = "cancelled" WHERE id = ?', [$listingId]);
            (new CultivatorService())->giveItem((int) $c['id'], (int) $listing['item_id'], (int) $listing['quantity']);
            return ['message' => '已撤回寄售。'];
        });
    }

    /** 拍卖列表。 */
    public function auctions(int $page = 1, int $size = 20): array
    {
        [$page, $size, $offset] = Util::paging($page, $size);
        $rows = Database::fetchAll(
            'SELECT a.*, it.name, it.type, it.quality, it.description
             FROM `dy_auction_listings` a INNER JOIN `dy_items` it ON it.id = a.item_id
             WHERE a.status = "active" AND a.expires_at > NOW()
             ORDER BY a.created_at DESC LIMIT ' . $size . ' OFFSET ' . $offset
        );
        $total = (int) (Database::value('SELECT COUNT(*) FROM `dy_auction_listings` WHERE status = "active" AND expires_at > NOW()') ?? 0);
        return ['list' => $rows, 'total' => $total, 'page' => $page, 'size' => $size];
    }

    /** 上拍。 */
    public function createAuction(array $c, int $inventoryId, int $quantity, int $startPrice, int $buyoutPrice): array
    {
        $row = Database::fetch(
            'SELECT i.*, it.name FROM `dy_inventory` i INNER JOIN `dy_items` it ON it.id = i.item_id
             WHERE i.id = ? AND i.cultivator_id = ? AND i.slot = ""',
            [$inventoryId, $c['id']]
        );
        if ($row === null) {
            throw new ApiException('背包中没有这件物品');
        }
        $quantity = max(1, min((int) $row['quantity'], $quantity));
        $startPrice = max(1, $startPrice);
        $buyoutPrice = max(0, $buyoutPrice);
        if ($buyoutPrice > 0 && $buyoutPrice <= $startPrice) {
            throw new ApiException('一口价必须高于起拍价');
        }
        $expiresAt = date('Y-m-d H:i:s', time() + 3 * 86400);

        return Database::transaction(function () use ($c, $row, $quantity, $startPrice, $buyoutPrice, $expiresAt): array {
            (new CultivatorService())->consumeInventory($row, $quantity);
            Database::insert('dy_auction_listings', [
                'seller_id'      => $c['id'],
                'seller_name'    => $c['name'],
                'item_id'        => $row['item_id'],
                'quantity'       => $quantity,
                'start_price'    => $startPrice,
                'buyout_price'   => $buyoutPrice,
                'current_price'  => $startPrice,
                'status'         => 'active',
                'expires_at'     => $expiresAt,
            ]);
            return ['message' => '「' . $row['name'] . '」已送上拍卖台，三日后落槌。'];
        });
    }

    /** 出价。 */
    public function bid(array $c, int $auctionId, int $amount): array
    {
        return Database::transaction(function () use ($c, $auctionId, $amount): array {
            $auction = Database::fetch('SELECT * FROM `dy_auction_listings` WHERE id = ? FOR UPDATE', [$auctionId]);
            if ($auction === null || $auction['status'] !== 'active' || strtotime((string) $auction['expires_at']) < time()) {
                throw new ApiException('这场拍卖已经结束');
            }
            if ((int) $auction['seller_id'] === (int) $c['id']) {
                throw new ApiException('不能竞拍自己的拍品');
            }
            $amount = max(1, $amount);
            if ($amount <= (int) $auction['current_price']) {
                throw new ApiException('出价必须高于当前价格 ' . $auction['current_price'] . ' 灵石');
            }
            if ((int) $auction['buyout_price'] > 0 && $amount >= (int) $auction['buyout_price']) {
                return $this->settleBuyout($c, $auction, (int) $auction['buyout_price']);
            }

            $buyer = Database::fetch('SELECT spirit_stones FROM `dy_cultivators` WHERE id = ? FOR UPDATE', [$c['id']]);
            if ((int) $buyer['spirit_stones'] < $amount) {
                throw new ApiException('灵石不足');
            }

            // 退回上一位出价者
            if (!empty($auction['highest_bidder_id'])) {
                Database::execute(
                    'UPDATE `dy_cultivators` SET spirit_stones = spirit_stones + ? WHERE id = ?',
                    [(int) $auction['current_price'], $auction['highest_bidder_id']]
                );
            }

            Database::execute('UPDATE `dy_cultivators` SET spirit_stones = spirit_stones - ? WHERE id = ?', [$amount, $c['id']]);
            Database::execute(
                'UPDATE `dy_auction_listings` SET current_price = ?, highest_bidder_id = ?, highest_bidder_name = ? WHERE id = ?',
                [$amount, $c['id'], $c['name'], $auctionId]
            );
            Database::insert('dy_auction_bids', [
                'auction_id'  => $auctionId,
                'bidder_id'   => $c['id'],
                'bidder_name' => $c['name'],
                'amount'      => $amount,
            ]);

            return ['message' => '出价成功，当前价格 ' . $amount . ' 灵石。', 'stones' => -$amount];
        });
    }

    /** 一口价。 */
    public function buyout(array $c, int $auctionId): array
    {
        return Database::transaction(function () use ($c, $auctionId): array {
            $auction = Database::fetch('SELECT * FROM `dy_auction_listings` WHERE id = ? FOR UPDATE', [$auctionId]);
            if ($auction === null || $auction['status'] !== 'active') {
                throw new ApiException('这场拍卖已经结束');
            }
            if ((int) $auction['buyout_price'] <= 0) {
                throw new ApiException('这件拍品没有设置一口价');
            }
            if ((int) $auction['seller_id'] === (int) $c['id']) {
                throw new ApiException('不能买下自己的拍品');
            }
            return $this->settleBuyout($c, $auction, (int) $auction['buyout_price']);
        });
    }

    private function settleBuyout(array $c, array $auction, int $price): array
    {
        $buyer = Database::fetch('SELECT spirit_stones FROM `dy_cultivators` WHERE id = ? FOR UPDATE', [$c['id']]);
        if ((int) $buyer['spirit_stones'] < $price) {
            throw new ApiException('灵石不足');
        }
        if (!empty($auction['highest_bidder_id'])) {
            Database::execute(
                'UPDATE `dy_cultivators` SET spirit_stones = spirit_stones + ? WHERE id = ?',
                [(int) $auction['current_price'], $auction['highest_bidder_id']]
            );
        }
        $taxRate = (float) Setting::get('auction_tax_rate', '0.05');
        $sellerGain = (int) round($price * (1 - $taxRate));
        Database::execute('UPDATE `dy_cultivators` SET spirit_stones = spirit_stones - ? WHERE id = ?', [$price, $c['id']]);
        Database::execute('UPDATE `dy_cultivators` SET spirit_stones = spirit_stones + ? WHERE id = ?', [$sellerGain, $auction['seller_id']]);
        Database::execute('UPDATE `dy_auction_listings` SET status = "sold", current_price = ?, highest_bidder_id = ?, highest_bidder_name = ?, settled_at = NOW() WHERE id = ?', [
            $price, $c['id'], $c['name'], $auction['id'],
        ]);
        (new CultivatorService())->giveItem((int) $c['id'], (int) $auction['item_id'], (int) $auction['quantity']);

        return ['message' => '以 ' . $price . ' 灵石拍得「' . ItemService::find((int) $auction['item_id'])['name'] . '」。', 'stones' => -$price];
    }

    /** 拍卖到期结算（cron）。 */
    public function settleExpired(): int
    {
        $expired = Database::fetchAll(
            'SELECT * FROM `dy_auction_listings` WHERE status = "active" AND expires_at <= NOW() LIMIT 100'
        );
        foreach ($expired as $auction) {
            Database::transaction(function () use ($auction): void {
                $taxRate = (float) Setting::get('auction_tax_rate', '0.05');
                if (!empty($auction['highest_bidder_id'])) {
                    $sellerGain = (int) round((int) $auction['current_price'] * (1 - $taxRate));
                    Database::execute('UPDATE `dy_cultivators` SET spirit_stones = spirit_stones + ? WHERE id = ?', [$sellerGain, $auction['seller_id']]);
                    (new CultivatorService())->giveItem((int) $auction['highest_bidder_id'], (int) $auction['item_id'], (int) $auction['quantity']);
                    Database::execute(
                        'INSERT INTO `dy_mails` (sender_id, receiver_id, title, content, attachments, is_read) VALUES (0, ?, ?, ?, ?, 0)',
                        [
                            $auction['highest_bidder_id'],
                            '拍卖成交',
                            sprintf('你在拍卖行以 %d 灵石拍得「%s」×%d。', $auction['current_price'], ItemService::find((int) $auction['item_id'])['name'] ?? '', $auction['quantity']),
                            json_encode([['item_id' => (int) $auction['item_id'], 'quantity' => (int) $auction['quantity']]], JSON_UNESCAPED_UNICODE),
                        ]
                    );
                } else {
                    (new CultivatorService())->giveItem((int) $auction['seller_id'], (int) $auction['item_id'], (int) $auction['quantity']);
                }
                Database::execute('UPDATE `dy_auction_listings` SET status = "settled", settled_at = NOW() WHERE id = ?', [$auction['id']]);
            });
        }
        return count($expired);
    }

    /** 黑市：定时刷新。 */
    public function refreshBlackMarket(): int
    {
        Database::execute('UPDATE `dy_black_market` SET status = "expired" WHERE status = "active"');
        $items = Database::fetchAll(
            'SELECT * FROM `dy_items` WHERE type IN ("pill","material","talisman","manual","accessory") AND base_price > 0 ORDER BY RAND() LIMIT 8'
        );
        $aliases = ['无名散修', '戴斗笠的汉子', '黑袍人', '卖药的老妪', '断刀客', '守夜人'];
        foreach ($items as $item) {
            $price = (int) round((int) $item['base_price'] * random_int(60, 95) / 100);
            Database::insert('dy_black_market', [
                'item_id'      => $item['id'],
                'quantity'     => random_int(1, 3),
                'price'        => max(1, $price),
                'seller_alias' => $aliases[array_rand($aliases)],
                'status'       => 'active',
                'expires_at'   => date('Y-m-d H:i:s', time() + 6 * 3600),
            ]);
        }
        return count($items);
    }

    /** @return array<int, array<string, mixed>> */
    public function blackMarket(): array
    {
        if ((int) (Database::value('SELECT COUNT(*) FROM `dy_black_market` WHERE status = "active"') ?? 0) === 0) {
            $this->refreshBlackMarket();
        }
        return Database::fetchAll(
            'SELECT b.*, it.name, it.type, it.quality, it.description FROM `dy_black_market` b
             INNER JOIN `dy_items` it ON it.id = b.item_id
             WHERE b.status = "active" AND b.expires_at > NOW() ORDER BY b.id DESC'
        );
    }

    public function buyBlackMarket(array $c, int $listingId): array
    {
        (new StaminaService())->spend($c, 'black_market_entry');
        return Database::transaction(function () use ($c, $listingId): array {
            $row = Database::fetch('SELECT * FROM `dy_black_market` WHERE id = ? FOR UPDATE', [$listingId]);
            if ($row === null || $row['status'] !== 'active') {
                throw new ApiException('这批货已经被买走了');
            }
            $total = (int) $row['price'] * (int) $row['quantity'];
            $buyer = Database::fetch('SELECT spirit_stones FROM `dy_cultivators` WHERE id = ? FOR UPDATE', [$c['id']]);
            if ((int) $buyer['spirit_stones'] < $total) {
                throw new ApiException('灵石不足');
            }
            Database::execute('UPDATE `dy_cultivators` SET spirit_stones = spirit_stones - ? WHERE id = ?', [$total, $c['id']]);
            Database::execute('UPDATE `dy_black_market` SET status = "sold" WHERE id = ?', [$listingId]);
            (new CultivatorService())->giveItem((int) $c['id'], (int) $row['item_id'], (int) $row['quantity']);
            return [
                'message' => '从 ' . $row['seller_alias'] . ' 手中购得「' . ItemService::find((int) $row['item_id'])['name'] . '」×' . $row['quantity'] . '，花费 ' . $total . ' 灵石。',
                'stones'  => -$total,
            ];
        });
    }

    /** 声望商店。 */
    public function reputationShop(): array
    {
        return Database::fetchAll(
            'SELECT r.*, it.name, it.type, it.quality, it.description FROM `dy_reputation_shop` r
             INNER JOIN `dy_items` it ON it.id = r.item_id ORDER BY r.cost ASC'
        );
    }

    public function buyReputation(array $c, int $shopId): array
    {
        return Database::transaction(function () use ($c, $shopId): array {
            $row = Database::fetch('SELECT * FROM `dy_reputation_shop` WHERE id = ? FOR UPDATE', [$shopId]);
            if ($row === null) {
                throw new ApiException('声望商店中没有这件商品');
            }
            if ((int) $c['reputation'] < (int) $row['cost']) {
                throw new ApiException('声望不足，需要 ' . $row['cost'] . ' 点');
            }
            Database::execute('UPDATE `dy_cultivators` SET reputation = reputation - ? WHERE id = ?', [(int) $row['cost'], $c['id']]);
            (new CultivatorService())->giveItem((int) $c['id'], (int) $row['item_id'], 1);
            return ['message' => '以 ' . $row['cost'] . ' 点声望换得「' . ItemService::find((int) $row['item_id'])['name'] . '」。'];
        });
    }

    /** 我的寄售与拍卖。 */
    public function myListings(int $cid): array
    {
        return [
            'market' => Database::fetchAll(
                'SELECT l.*, it.name FROM `dy_market_listings` l INNER JOIN `dy_items` it ON it.id = l.item_id
                 WHERE l.seller_id = ? AND l.status = "active" ORDER BY l.created_at DESC',
                [$cid]
            ),
            'auction' => Database::fetchAll(
                'SELECT a.*, it.name FROM `dy_auction_listings` a INNER JOIN `dy_items` it ON it.id = a.item_id
                 WHERE a.seller_id = ? AND a.status = "active" ORDER BY a.created_at DESC',
                [$cid]
            ),
        ];
    }
}
