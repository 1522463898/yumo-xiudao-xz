<?php

declare(strict_types=1);

namespace Daoyou\Core;

/**
 * SQLite 兼容层（仅本机临时测试用，生产仍为 MySQL 8.0）。
 * 把业务代码里的 MySQL 方言改写为 SQLite 可执行的形式：
 *  - NOW()/CURDATE()/DATE_SUB(NOW(), INTERVAL n UNIT) → datetime/date('now','localtime'[,修饰符])
 *  - GREATEST/LEAST → MAX/MIN；RAND() → random()
 *  - 去掉 FOR UPDATE；ON DUPLICATE KEY UPDATE ... VALUES(col) → ON CONFLICT DO UPDATE SET ... excluded.col
 * 建表语句另由 translateSchema() 处理（去 ENGINE/COMMENT/KEY，自增主键改为 INTEGER PRIMARY KEY AUTOINCREMENT）。
 */
final class SqliteCompat
{
    public static function translate(string $sql): string
    {
        $sql = preg_replace('/\s+FOR UPDATE\b/i', '', $sql) ?? $sql;
        $sql = preg_replace_callback(
            '/DATE_SUB\(\s*NOW\(\)\s*,\s*INTERVAL\s+(\d+)\s+(\w+)\s*\)/i',
            static function (array $m): string {
                $unit = strtolower(rtrim($m[2], 's'));
                return "datetime('now','localtime','-{$m[1]} {$unit}')";
            },
            $sql
        ) ?? $sql;
        $sql = preg_replace('/\bNOW\(\)/i', "datetime('now','localtime')", $sql) ?? $sql;
        $sql = preg_replace('/\bCURDATE\(\)/i', "date('now','localtime')", $sql) ?? $sql;
        $sql = preg_replace('/ORDER BY RAND\(\)/i', 'ORDER BY random()', $sql) ?? $sql;
        $sql = preg_replace('/\bRAND\(\)/i', "(abs(random()) / 9223372036854775807.0)", $sql) ?? $sql;
        $sql = preg_replace('/\bGREATEST\(/i', 'MAX(', $sql) ?? $sql;
        $sql = preg_replace('/\bLEAST\(/i', 'MIN(', $sql) ?? $sql;
        if (stripos($sql, 'ON DUPLICATE KEY UPDATE') !== false) {
            $sql = preg_replace('/ON DUPLICATE KEY UPDATE/i', 'ON CONFLICT DO UPDATE SET', $sql) ?? $sql;
            $sql = preg_replace('/VALUES\(\s*`?(\w+)`?\s*\)/i', 'excluded.$1', $sql) ?? $sql;
        }
        return $sql;
    }

    /** 把 MySQL 的 CREATE TABLE 改写为 SQLite 可执行的形式。 */
    public static function translateSchema(string $sql): string
    {
        $sql = preg_replace("/\s+COMMENT\s+'(?:[^'\\\\]|\\\\.|'')*'/i", '', $sql) ?? $sql;
        $sql = preg_replace('/\s+ENGINE\s*=\s*\w+[^;]*$/i', '', $sql) ?? $sql;
        $sql = preg_replace('/\s+ON UPDATE CURRENT_TIMESTAMP/i', '', $sql) ?? $sql;
        $sql = preg_replace('/\bJSON\b/i', 'TEXT', $sql) ?? $sql;
        $sql = preg_replace('/\bFULLTEXT\b/i', '', $sql) ?? $sql;

        // 自增主键：`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT → `id` INTEGER PRIMARY KEY AUTOINCREMENT
        if (preg_match('/`(\w+)`\s+\w+(?:\s+UNSIGNED)?\s+NOT NULL\s+AUTO_INCREMENT/i', $sql, $m) === 1) {
            $pk = $m[1];
            $sql = preg_replace('/`' . $pk . '`\s+\w+(?:\s+UNSIGNED)?\s+NOT NULL\s+AUTO_INCREMENT,?/i', "`{$pk}` INTEGER PRIMARY KEY AUTOINCREMENT,", $sql) ?? $sql;
            $sql = preg_replace('/,\s*PRIMARY KEY\s*\(\s*`?' . $pk . '`?\s*\)/i', '', $sql) ?? $sql;
        }
        $sql = preg_replace('/\bAUTO_INCREMENT\b/i', '', $sql) ?? $sql;

        $sql = preg_replace_callback('/UNIQUE KEY\s+`?(\w+)`?\s*\(([^)]*)\)/i', static fn (array $m): string => 'CONSTRAINT ' . $m[1] . ' UNIQUE (' . $m[2] . ')', $sql) ?? $sql;
        $sql = preg_replace('/,\s*KEY\s+`?\w+`?\s*\([^)]*\)/i', '', $sql) ?? $sql;
        return $sql;
    }
}
