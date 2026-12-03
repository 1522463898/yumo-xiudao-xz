<?php

declare(strict_types=1);

namespace Daoyou\Controllers\Api;

use Daoyou\Auth\Auth;
use Daoyou\Http\Request;
use Daoyou\Services\AiService;

/** AI 文案生成。 */
final class AiController
{
    public function status(): array
    {
        Auth::requireUser();
        $ai = new AiService();
        return [
            'enabled' => $ai->enabled(),
            'model'   => \Daoyou\Core\Config::string('AI_MODEL', 'deepseek-chat'),
        ];
    }

    public function background(): array
    {
        $c = Auth::cultivator();
        $profile = (new \Daoyou\Services\CultivatorService())->fullProfile($c);
        $text = (new AiService())->characterBackground($profile['cultivator']);
        return ['background' => $text];
    }

    public function story(Request $request): array
    {
        $c = Auth::cultivator();
        $realm = $request->str('realm', '新的境界');
        return ['story' => (new AiService())->breakthroughStory($c, $realm)];
    }

    public function item(Request $request): array
    {
        Auth::requireUser();
        $name = $request->str('name', '无名之物');
        $type = $request->str('type', '材料');
        return ['description' => (new AiService())->itemDescription($name, $type)];
    }

    public function chat(Request $request): array
    {
        $user = Auth::requireUser();
        $message = $request->str('message');
        if ($message === '') {
            throw new \Daoyou\Core\ApiException('请输入内容');
        }
        return ['reply' => (new AiService())->chat($message, (int) $user['id'])];
    }
}
