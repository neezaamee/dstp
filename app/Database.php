<?php

namespace App;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $pdo = null;

    /**
     * Get the singleton PDO instance.
     *
     * @return PDO
     */
    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $host = $_ENV['DB_HOST'] ?? 'localhost';
            $user = $_ENV['DB_USERNAME'] ?? 'root';
            $pass = $_ENV['DB_PASSWORD'] ?? '';
            $db   = $_ENV['DB_DATABASE'] ?? 'dstp';
            $port = $_ENV['DB_PORT'] ?? '3306';

            $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];

            try {
                self::$pdo = new PDO($dsn, $user, $pass, $options);
                self::$pdo->exec("SET time_zone = '+05:00'");
            } catch (PDOException $e) {
                error_log("Database PDO Connection Error: " . $e->getMessage());
                throw $e;
            }
        }

        return self::$pdo;
    }
}
