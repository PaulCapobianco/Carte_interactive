<?php
// site_carte_interactive_refacto/src/App/Support/ThrottleStore.php
declare(strict_types=1);

namespace App\Support;

use PDO;
use App\Core\Database;

final class ThrottleStore
{
    private const TABLE = 'security_throttle';
    private static bool $tableEnsured = false;
    private static int $lastCleanup = 0;

    private static function ensureTable(PDO $pdo): void
    {
        if (self::$tableEnsured) {
            return;
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
            `t_hash` CHAR(40) NOT NULL,
            `bucket` INT NOT NULL,
            `window_sec` INT NOT NULL,
            `counter` INT NOT NULL DEFAULT 0,
            `expires_at` INT NOT NULL,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`t_hash`, `bucket`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        self::$tableEnsured = true;
    }

    private static function connection(): PDO
    {
        $pdo = Database::getConnection();
        if (!$pdo instanceof PDO) {
            throw new \RuntimeException('Database connection unavailable for throttle store.');
        }
        return $pdo;
    }

    private static function hashKey(string $key, int $window): string
    {
        return \sha1($key . '|w:' . $window);
    }

    public static function increment(string $key, int $window): void
    {
        $pdo = self::connection();
        self::ensureTable($pdo);

        $bucket = (int) \floor(\time() / $window);
        $hash   = self::hashKey($key, $window);
        $expires = ($bucket + 1) * $window;

        $stmt = $pdo->prepare("INSERT INTO `" . self::TABLE . "` (t_hash, bucket, window_sec, counter, expires_at)
            VALUES (:hash, :bucket, :window_sec, 1, :expires_insert)
            ON DUPLICATE KEY UPDATE counter = counter + 1, window_sec = VALUES(window_sec), expires_at = :expires_update, updated_at = CURRENT_TIMESTAMP");
        $stmt->execute([
            ':hash'           => $hash,
            ':bucket'         => $bucket,
            ':window_sec'     => $window,
            ':expires_insert' => $expires,
            ':expires_update' => $expires,
        ]);

        self::cleanup($pdo);
    }

    public static function count(string $key, int $window): int
    {
        $pdo = self::connection();
        self::ensureTable($pdo);

        $bucket = (int) \floor(\time() / $window);
        $hash   = self::hashKey($key, $window);

        $stmt = $pdo->prepare("SELECT counter FROM `" . self::TABLE . "` WHERE t_hash = :hash AND bucket = :bucket");
        $stmt->execute([
            ':hash'   => $hash,
            ':bucket' => $bucket,
        ]);

        $value = $stmt->fetchColumn();
        self::cleanup($pdo);

        return $value !== false ? (int) $value : 0;
    }

    public static function reset(string $key, int $window): void
    {
        $pdo = self::connection();
        self::ensureTable($pdo);

        $bucket = (int) \floor(\time() / $window);
        $hash   = self::hashKey($key, $window);

        $stmt = $pdo->prepare("DELETE FROM `" . self::TABLE . "` WHERE t_hash = :hash AND bucket = :bucket");
        $stmt->execute([
            ':hash'   => $hash,
            ':bucket' => $bucket,
        ]);
    }

    private static function cleanup(PDO $pdo): void
    {
        $now = \time();
        if (self::$lastCleanup && ($now - self::$lastCleanup) < 1800) {
            return;
        }

        self::$lastCleanup = $now;
        $stmt = $pdo->prepare("DELETE FROM `" . self::TABLE . "` WHERE expires_at < :limit");
        $stmt->execute([':limit' => $now]);
    }
}
