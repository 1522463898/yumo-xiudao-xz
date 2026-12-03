<?php

declare(strict_types=1);

/**
 * 域魔修道·XZ · PHP 版 启动引导
 *
 * 由三个上游项目（Daoyou-master / daoyou-master2 / Daoyou-Yanji）
 * 合并、以 PHP 8.2 + MySQL 8.0 重写的文字修仙游戏。
 */

define('BASE_PATH', dirname(__DIR__));
define('APP_START', microtime(true));

// ---------- 读取 .env ----------
(function (): void {
    $file = BASE_PATH . '/.env';
    if (!is_file($file)) {
        return;
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $eq = strpos($line, '=');
        if ($eq === false) {
            continue;
        }
        $key   = trim(substr($line, 0, $eq));
        $value = trim(substr($line, $eq + 1));
        if (strlen($value) >= 2) {
            $first = $value[0];
            $last  = substr($value, -1);
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $value = substr($value, 1, -1);
            }
        }
        if (getenv($key) === false) {
            putenv("{$key}={$value}");
        }
        if (!isset($_ENV[$key])) {
            $_ENV[$key] = $value;
        }
    }
})();

// ---------- 自动加载 ----------
spl_autoload_register(static function (string $class): void {
    $prefix = 'Daoyou\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $path     = BASE_PATH . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

// ---------- 时区与错误处理 ----------
date_default_timezone_set('Asia/Shanghai');

if (\Daoyou\Core\Config::bool('APP_DEBUG', false)) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
}

set_exception_handler(static function (Throwable $e): void {
    if ($e instanceof \Daoyou\Core\ApiException) {
        \Daoyou\Http\Response::json(['error' => $e->getMessage()] + $e->extra(), $e->getStatus());
    }
    $debug = \Daoyou\Core\Config::bool('APP_DEBUG', false);
    \Daoyou\Http\Response::json([
        'error' => $debug ? $e->getMessage() : '服务器开小差了，请稍后再试',
        'detail' => $debug ? [
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString(),
        ] : null,
    ], 500);
});

set_error_handler(static function (int $no, string $msg, string $file = '', int $line = 0): bool {
    if (!(error_reporting() & $no)) {
        return false;
    }
    throw new ErrorException($msg, 0, $no, $file, $line);
});
