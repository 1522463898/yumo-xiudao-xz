<?php

declare(strict_types=1);

/**
 * 安装脚本：建表 + 写入种子数据 + 可选创建管理员。
 *
 * 用法：
 *   php bin/install.php
 *   php bin/install.php --admin=admin@example.com --password=yourpassword
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use Daoyou\Core\Config;
use Daoyou\Core\Database;

$opts = getopt('', ['admin::', 'password::']);

/**
 * 按分号切分 SQL，忽略引号内的分号。
 */
function splitSql(string $sql): array
{
    $statements = [];
    $buffer = '';
    $inString = null;
    $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $char = $sql[$i];
        if ($inString !== null) {
            $buffer .= $char;
            if ($char === '\\' && $i + 1 < $len) {
                $buffer .= $sql[++$i];
                continue;
            }
            if ($char === $inString) {
                $inString = null;
            }
            continue;
        }
        if ($char === "'" || $char === '"') {
            $inString = $char;
            $buffer .= $char;
            continue;
        }
        if ($char === '-' && $i + 1 < $len && $sql[$i + 1] === '-') {
            $next = strpos($sql, "\n", $i);
            $i = $next === false ? $len : $next;
            continue;
        }
        if ($char === ';') {
            $buffer = trim($buffer);
            if ($buffer !== '') {
                $statements[] = $buffer;
            }
            $buffer = '';
            continue;
        }
        $buffer .= $char;
    }
    $buffer = trim($buffer);
    if ($buffer !== '') {
        $statements[] = $buffer;
    }
    return $statements;
}

function runSqlFile(string $file): int
{
    if (!is_file($file)) {
        fwrite(STDERR, "找不到文件：{$file}\n");
        exit(1);
    }
    $sql = (string) file_get_contents($file);
    $count = 0;
    foreach (splitSql($sql) as $statement) {
        if (preg_match('/^(SET|CREATE DATABASE|USE)\b/i', $statement)) {
            continue;
        }
        try {
            Database::exec($statement, str_starts_with(strtoupper($statement), 'CREATE TABLE'));
            $count++;
        } catch (PDOException $e) {
            $code = $e->errorInfo[1] ?? 0;
            if (in_array((int) $code, [1007, 1050], true)) {
                continue;
            }
            fwrite(STDERR, "SQL 执行失败：{$e->getMessage()}\n语句：" . mb_substr($statement, 0, 200) . "\n");
            exit(1);
        }
    }
    return $count;
}

try {
    Database::pdo();
} catch (Throwable $e) {
    fwrite(STDERR, "数据库连接失败：" . $e->getMessage() . "\n");
    fwrite(STDERR, "请先复制 .env.example 为 .env 并填写数据库信息。\n");
    exit(1);
}

echo "开始安装「域魔修道·XZ · PHP 版」\n";
if (Database::driver() === 'sqlite') {
    echo "数据库：临时 SQLite（" . Config::string('DB_NAME', BASE_PATH . '/storage/tmp.sqlite') . "）\n";
} else {
    echo "数据库：" . Config::string('DB_HOST') . ':' . Config::string('DB_PORT') . '/' . Config::string('DB_NAME') . "\n";
}

$tables = runSqlFile(BASE_PATH . '/database/schema.sql');
echo "已创建数据表（{$tables} 条语句）\n";

$seeds = runSqlFile(BASE_PATH . '/database/seed.sql');
echo "已写入种子数据（{$seeds} 条语句）\n";

$admin = $opts['admin'] ?? null;
$password = $opts['password'] ?? null;
if (is_string($admin) && $admin !== '' && is_string($password) && $password !== '') {
    $email = strtolower($admin);
    $exists = Database::fetch('SELECT id FROM `dy_users` WHERE email = ?', [$email]);
    if ($exists === null) {
        Database::insert('dy_users', [
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'nickname' => '界主',
            'is_admin' => 1,
            'email_verified_at' => date('Y-m-d H:i:s'),
        ]);
        echo "已创建管理员账号：{$email}\n";
    } else {
        Database::execute('UPDATE `dy_users` SET is_admin = 1 WHERE id = ?', [$exists['id']]);
        echo "已将 {$email} 提升为管理员\n";
    }
}

echo "\n安装完成。\n";
echo "启动：php -S 0.0.0.0:8080 -t public public/index.php\n";
echo "或使用：docker compose up -d\n";
