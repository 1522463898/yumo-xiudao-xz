<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Core\ApiException;
use Daoyou\Core\Database;
use Daoyou\Domain\GameData;
use Daoyou\Http\Request;
use Daoyou\Services\CultivatorService;

/** 角色、修炼、背包。 */
final class CultivatorController
{
    /** 创建角色。 */
    public function create(Request $request): array
    {
        $user = Auth::requireUser();
        $service = new CultivatorService();
        $cultivator = $service->create((int) $user['id'], $request->body());

        return [
            'cultivator' => $service->fullProfile($cultivator),
            'message' => '道基已立，从此便是我修仙之人。',
        ];
    }

    /** 角色面板。 */
    public function profile(): array
    {
        $c = Auth::cultivator();
        $service = new CultivatorService();
        $profile = $service->fullProfile($c);
        $profile['power'] = (new \Daoyou\Services\BattleService())->power($c);
        $profile['daily_tasks'] = (new \Daoyou\Services\ProgressService())->dailyState($c);
        return $profile;
    }

    /** 打坐。 */
    public function cultivate(Request $request): array
    {
        $c = Auth::cultivator();
        $minutes = $request->int('minutes', 60);
        if ($minutes < 1 || $minutes > 180) {
            throw new ApiException('打坐时长需在 1-180 分钟之间');
        }
        $result = (new CultivatorService())->cultivate($c, $minutes);
        (new \Daoyou\Services\ProgressService())->record((int) $c['id'], 'exp', 1, (int) ($c['sect_id'] ?? 0));
        return $result;
    }

    /** 开始闭关。 */
    public function retreatStart(Request $request): array
    {
        $c = Auth::cultivator();
        return (new CultivatorService())->startRetreat($c, $request->int('hours', 4));
    }

    /** 结束闭关。 */
    public function retreatCollect(): array
    {
        return (new CultivatorService())->collectRetreat(Auth::cultivator());
    }

    /** 突破。 */
    public function breakthrough(): array
    {
        $c = Auth::cultivator();
        return (new CultivatorService())->breakthrough($c);
    }

    /** 分配属性点。 */
    public function allocate(Request $request): array
    {
        $c = Auth::cultivator();
        $body = $request->body();
        unset($body['token']);
        return (new CultivatorService())->allocate($c, $body);
    }

    /** 背包。 */
    public function inventory(): array
    {
        $c = Auth::cultivator();
        $rows = Database::fetchAll(
            'SELECT i.*, it.name, it.type, it.subtype, it.quality, it.level_req, it.base_price,
                    it.props AS base_props, it.description, it.element, it.effect, it.effect_value, it.stackable
             FROM `dy_inventory` i INNER JOIN `dy_items` it ON it.id = i.item_id
             WHERE i.cultivator_id = ? ORDER BY it.type, it.quality DESC, i.id',
            [$c['id']]
        );

        $items = [];
        foreach ($rows as $row) {
            $row['effective_props'] = \Daoyou\Services\ItemService::effectiveProps($row);
            $row['prop_text'] = \Daoyou\Services\ItemService::propText($row['effective_props']);
            $row['type_label'] = \Daoyou\Services\ItemService::typeLabel((string) $row['type']);
            $row['quantity'] = (int) $row['quantity'];
            $row['equipped'] = $row['slot'] !== '';
            $items[] = $row;
        }

        return [
            'items'      => $items,
            'capacity'   => 60,
            'used'       => count($items),
            'techniques' => Database::fetchAll('SELECT * FROM `dy_techniques` ORDER BY id'),
        ];
    }

    /** 装备。 */
    public function equip(Request $request): array
    {
        $c = Auth::cultivator();
        return (new CultivatorService())->equip($c, $request->int('inventory_id'), true);
    }

    /** 卸下。 */
    public function unequip(Request $request): array
    {
        $c = Auth::cultivator();
        return (new CultivatorService())->equip($c, $request->int('inventory_id'), false);
    }

    /** 使用物品。 */
    public function useItem(Request $request): array
    {
        $c = Auth::cultivator();
        return (new CultivatorService())->useItem($c, $request->int('inventory_id'));
    }

    /** 参悟残卷。 */
    public function learnSkill(Request $request): array
    {
        $c = Auth::cultivator();
        return (new CultivatorService())->learnSkill($c, $request->int('inventory_id'));
    }

    /** 每日占卜。 */
    public function divine(): array
    {
        $c = Auth::cultivator();
        return (new CultivatorService())->divine($c);
    }

    /** 修行记录。 */
    public function logs(): array
    {
        $c = Auth::cultivator();
        return [
            'list' => Database::fetchAll(
                'SELECT * FROM `dy_cultivation_logs` WHERE cultivator_id = ? ORDER BY id DESC LIMIT 50',
                [$c['id']]
            ),
        ];
    }

    /** 角色生成选项。 */
    public function options(): array
    {
        return [
            'elements'  => GameData::ELEMENTS,
            'roots'     => GameData::SPIRIT_ROOTS,
            'fates'     => GameData::FATES,
            'techniques' => Database::fetchAll('SELECT id, name, element, quality, description, exp_bonus FROM `dy_techniques` ORDER BY id'),
        ];
    }
}
