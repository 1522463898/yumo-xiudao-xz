<?php

declare(strict_types=1);

namespace Daoyou\Support;

/** 通用工具函数（通过 helpers.php 暴露少量全局函数）。 */
final class Util
{
    /** @return array<string, mixed> */
    public static function json(string|null $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    public static function today(): string
    {
        return date('Y-m-d');
    }

    public static function random(int $min, int $max): int
    {
        return random_int($min, $max);
    }

    /** 带权重的随机抽取。 */
    public static function pickWeighted(array $items): mixed
    {
        $total = 0;
        foreach ($items as $item) {
            $total += (float) ($item['weight'] ?? 1);
        }
        if ($total <= 0) {
            return $items[0] ?? null;
        }
        $roll = mt_rand() / mt_getrandmax() * $total;
        $sum = 0.0;
        foreach ($items as $item) {
            $sum += (float) ($item['weight'] ?? 1);
            if ($roll <= $sum) {
                return $item;
            }
        }
        return $items[array_key_last($items)] ?? null;
    }

    public static function clamp(float|int $value, float|int $min, float|int $max): float|int
    {
        return max($min, min($max, $value));
    }

    /** 数字缩写：1.2万、3.4亿。 */
    public static function shortNumber(float|int $number): string
    {
        $number = (float) $number;
        if ($number >= 100000000) {
            return rtrim(rtrim(number_format($number / 100000000, 2), '0'), '.') . '亿';
        }
        if ($number >= 10000) {
            return rtrim(rtrim(number_format($number / 10000, 2), '0'), '.') . '万';
        }
        return (string) (int) $number;
    }

    /** 文本截断（按字符）。 */
    public static function truncate(string $text, int $length): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        return mb_substr($text, 0, $length) . '…';
    }

    /** 过滤敏感词与控制字符。 */
    public static function cleanText(string $text, int $maxLength = 500): string
    {
        $text = trim(strip_tags($text));
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? '';
        return mb_substr($text, 0, $maxLength);
    }

    /** 分页参数。 */
    public static function paging(int $page, int $size): array
    {
        $page = max(1, $page);
        $size = max(1, min(100, $size));
        return [$page, $size, ($page - 1) * $size];
    }
}
