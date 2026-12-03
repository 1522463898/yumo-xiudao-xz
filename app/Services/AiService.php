<?php

declare(strict_types=1);

namespace Daoyou\Services;

use Daoyou\Core\Config;
use Daoyou\Core\Database;
use Daoyou\Support\Util;

/** AI 能力：DeepSeek / 任意 OpenAI 兼容接口，无 Key 时回退到本地文案。 */
final class AiService
{
    public function enabled(): bool
    {
        return Config::bool('AI_ENABLED', true) && Config::string('AI_API_KEY') !== '';
    }

    /** 生成角色背景。 */
    public function characterBackground(array $c): string
    {
        $prompt = "请为一位修仙世界的新晋修士写一段 120 字左右的出身背景，要求文风克制、有画面感，"
            . "不要出现具体门派名。角色信息：道号{$c['name']}，{$c['gender']}，{$c['spirit_root']}灵根，"
            . "命格「{$c['fate_name']}」，境界{$c['realm_name']}。直接输出正文，不要解释。";
        $text = $this->ask($prompt, 'character', (int) ($c['user_id'] ?? 0));
        if ($text !== null) {
            Database::execute('UPDATE `dy_cultivators` SET ai_background = ? WHERE id = ?', [$text, $c['id']]);
            return $text;
        }
        return $this->localBackground($c);
    }

    /** 突破故事。 */
    public function breakthroughStory(array $c, string $realmName): string
    {
        $prompt = "写一段 80 字以内的修仙突破场景，主角是{$c['name']}，刚突破到{$realmName}。"
            . "要有身体感受与一个细节意象，不要出现门派名。直接输出正文。";
        $text = $this->ask($prompt, 'breakthrough', (int) ($c['user_id'] ?? 0));
        return $text ?? "灵气自百会涌入，周身经脉如春水初融。{$c['name']}睁开眼，窗外的月光比方才亮了几分。";
    }

    /** 物品描述。 */
    public function itemDescription(string $name, string $type): string
    {
        $prompt = "为修仙游戏写一句物品描述，不超过 40 字，物品名「{$name}」，类型「{$type}」。直接输出描述。";
        $text = $this->ask($prompt, 'item', 0);
        return $text ?? "此物灵气内蕴，是修行路上难得的助力。";
    }

    /** 自由对话（后台测试）。 */
    public function chat(string $message, int $userId = 0): string
    {
        return $this->ask($message, 'chat', $userId) ?? 'AI 功能尚未配置，请在 .env 中设置 AI_API_KEY。';
    }

    private function ask(string $prompt, string $purpose, int $userId): ?string
    {
        if (!$this->enabled()) {
            return null;
        }

        $baseUrl = rtrim(Config::string('AI_BASE_URL', 'https://api.deepseek.com'), '/');
        $url = $baseUrl . '/chat/completions';
        $payload = json_encode([
            'model'       => Config::string('AI_MODEL', 'deepseek-chat'),
            'messages'    => [
                ['role' => 'system', 'content' => '你是修仙题材文字游戏的文案助手，文字风格克制、有画面感。'],
                ['role' => 'user', 'content' => $prompt],
            ],
            'temperature' => 0.9,
            'max_tokens'  => 400,
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . Config::string('AI_API_KEY'),
            ],
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $success = $body !== false && $code >= 200 && $code < 300;
        $text = null;
        if ($success) {
            $decoded = json_decode((string) $body, true);
            $text = $decoded['choices'][0]['message']['content'] ?? null;
            $text = is_string($text) ? trim($text) : null;
        }

        Database::insert('dy_ai_logs', [
            'user_id'           => $userId,
            'purpose'           => $purpose,
            'model'             => Config::string('AI_MODEL', 'deepseek-chat'),
            'prompt_tokens'     => (int) ($decoded['usage']['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($decoded['usage']['completion_tokens'] ?? 0),
            'success'           => $text !== null ? 1 : 0,
        ]);

        if ($text === null) {
            Database::insert('dy_ai_logs', [
                'user_id'           => $userId,
                'purpose'           => $purpose . '_error',
                'model'             => Config::string('AI_MODEL', ''),
                'prompt_tokens'     => 0,
                'completion_tokens' => 0,
                'success'           => 0,
            ]);
            return null;
        }

        return $text;
    }

    private function localBackground(array $c): string
    {
        $templates = [
            "{$c['name']}生于山脚下的小村，七岁那年误入一座荒废道观，从此对修仙一事念念不忘。",
            "{$c['name']}本是商贾之家的小儿，一次随船南下时遇见一位御剑的道人，从此动了修行的心思。",
            "{$c['name']}自幼体弱，被父母送上山求道。山上的师父说，这孩子根骨平平，胜在心诚。",
            "{$c['name']}在一场大疫中失去了家人，被路过的游方修士救下，从此跟着对方学习吐纳。",
        ];
        return $templates[array_rand($templates)];
    }
}
