<?php

declare(strict_types=1);

namespace Daoyou\Core;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/** MySQL 8.0 连接与轻量查询封装；DB_DRIVER=sqlite 时走临时 SQLite（仅本机测试）。 */
final class Database
{
    private static ?PDO $pdo = null;
    private static string $driver = '';

    /** 当前驱动：mysql / sqlite。 */
    public static function driver(): string
    {
        return self::$driver !== '' ? self::$driver : strtolower(Config::string('DB_DRIVER', 'mysql'));
    }

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        self::$driver = self::driver();
        if (self::$driver === 'sqlite') {
            $file = Config::string('DB_NAME', BASE_PATH . '/storage/tmp.sqlite');
            if (!str_contains($file, DIRECTORY_SEPARATOR) && !str_contains($file, '/')) {
                $file = BASE_PATH . '/storage/' . $file;
            }
            $dir = dirname($file);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            self::$pdo = new PDO('sqlite:' . $file, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]);
            self::$pdo->exec('PRAGMA journal_mode = WAL');
            return self::$pdo;
        }

        $host = Config::string('DB_HOST', '127.0.0.1');
        $port = Config::string('DB_PORT', '3306');
        $name = Config::string('DB_NAME', 'daoyou');
        $user = Config::string('DB_USER', 'daoyou');
        $pass = Config::string('DB_PASS', 'daoyou');

        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        try {
            self::$pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]);
        } catch (PDOException $e) {
            throw new ApiException('数据库连接失败：' . $e->getMessage(), 500);
        }

        self::$pdo->exec("SET NAMES utf8mb4");
        self::$pdo->exec("SET time_zone = '+08:00'");
        return self::$pdo;
    }

    public static function q(string $sql, array $params = []): PDOStatement
    {
        if (self::driver() === 'sqlite') {
            $sql = SqliteCompat::translate($sql);
        }
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::q($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::q($sql, $params)->fetchAll();
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $value = self::q($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    public static function execute(string $sql, array $params = []): int
    {
        return self::q($sql, $params)->rowCount();
    }

    /** 执行无参数语句（建表等），按驱动做方言转换。 */
    public static function exec(string $sql, bool $schema = false): void
    {
        if (self::driver() === 'sqlite') {
            $sql = $schema ? SqliteCompat::translateSchema($sql) : SqliteCompat::translate($sql);
        }
        self::pdo()->exec($sql);
    }

    public static function insert(string $table, array $data): int
    {
        $columns = array_keys($data);
        $placeholders = array_map(static fn (string $c): string => ":{$c}", $columns);
        $sql = sprintf(
            'INSERT INTO `%s` (`%s`) VALUES (%s)',
            $table,
            implode('`, `', $columns),
            implode(', ', $placeholders)
        );
        self::q($sql, $data);
        return (int) self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        $sets = [];
        foreach (array_keys($data) as $column) {
            $sets[] = "`{$column}` = :{$column}";
        }
        $sql = sprintf('UPDATE `%s` SET %s WHERE %s', $table, implode(', ', $sets), $where);
        return self::execute($sql, $data + $params);
    }

    /** 按主键更新：自动剔除 data 中的 id，避免与 WHERE 条件重名。 */
    public static function updateById(string $table, array $data, int $id): int
    {
        unset($data['id']);
        if ($data === []) {
            return 0;
        }
        $sets = [];
        foreach (array_keys($data) as $column) {
            $sets[] = "`{$column}` = :{$column}";
        }
        $sql = sprintf('UPDATE `%s` SET %s WHERE `id` = :__where_id', $table, implode(', ', $sets));
        return self::execute($sql, $data + ['__where_id' => $id]);
    }

    /** 事务执行，异常自动回滚。 */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $callback($pdo);
        }
        $pdo->beginTransaction();
        try {
            $result = $callback($pdo);
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
