<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        $db = Config::db();
        $dsn = self::dsn($db, true);
        try {
            self::$pdo = self::connect($dsn, $db['user'], $db['pass']);
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed. Check .env credentials and that MySQL is running.', 0, $e);
        }
        return self::$pdo;
    }

    public static function server(): PDO
    {
        $db = Config::db();
        try {
            return self::connect(self::dsn($db, false), $db['user'], $db['pass']);
        } catch (PDOException $e) {
            throw new RuntimeException('Could not connect to MySQL. Check DB_HOST, DB_USER, and DB_PASS.', 0, $e);
        }
    }

    /** @param array<string, string> $db */
    private static function dsn(array $db, bool $withName): string
    {
        if ($db['socket'] !== '') {
            $dsn = 'mysql:unix_socket=' . $db['socket'] . ';charset=utf8mb4';
        } else {
            $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $db['host'], $db['port']);
        }
        if ($withName) {
            $dsn .= ';dbname=' . $db['name'];
        }
        return $dsn;
    }

    private static function connect(string $dsn, string $user, string $pass): PDO
    {
        return new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    /** @param array<int|string, mixed> $params */
    public static function all(string $sql, array $params = []): array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @param array<int|string, mixed> $params */
    public static function one(string $sql, array $params = []): ?array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<int|string, mixed> $params */
    public static function exec(string $sql, array $params = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /** @param array<int|string, mixed> $params */
    public static function insert(string $sql, array $params = []): int
    {
        self::exec($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
