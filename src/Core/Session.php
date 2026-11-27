<?php
declare(strict_types=1);

namespace DonorNexa\Core;

use DonorNexa\Config\Database;
use PDO;
use SessionHandlerInterface;

final class Session
{
    private static bool $handlerRegistered = false;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (getenv('VERCEL') && !self::$handlerRegistered) {
            require_once APP_ROOT . '/config/database.php';
            session_set_save_handler(self::createDatabaseHandler(), true);
            self::$handlerRegistered = true;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        $https = function_exists('is_https_request')
            ? is_https_request()
            : (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
    }

    private static function createDatabaseHandler(): SessionHandlerInterface
    {
        return new class implements SessionHandlerInterface {
            private const TTL_SECONDS = 86400;

            public function open(string $path, string $name): bool
            {
                return true;
            }

            public function close(): bool
            {
                return true;
            }

            public function read(string $id): string|false
            {
                try {
                    $stmt = Database::connection()->prepare(
                        'SELECT payload FROM php_sessions WHERE id = :id AND expires_at >= :now LIMIT 1'
                    );
                    $stmt->execute(['id' => $id, 'now' => time()]);
                    $payload = $stmt->fetchColumn();
                    return is_string($payload) ? $payload : '';
                } catch (\Throwable) {
                    return '';
                }
            }

            public function write(string $id, string $data): bool
            {
                try {
                    $stmt = Database::connection()->prepare(
                        'INSERT INTO php_sessions (id, payload, expires_at)
                         VALUES (:id, :payload, :expires_at)
                         ON DUPLICATE KEY UPDATE payload = VALUES(payload), expires_at = VALUES(expires_at)'
                    );
                    $stmt->bindValue('id', $id, PDO::PARAM_STR);
                    $stmt->bindValue('payload', $data, PDO::PARAM_LOB);
                    $stmt->bindValue('expires_at', time() + self::TTL_SECONDS, PDO::PARAM_INT);
                    return $stmt->execute();
                } catch (\Throwable) {
                    return false;
                }
            }

            public function destroy(string $id): bool
            {
                try {
                    $stmt = Database::connection()->prepare('DELETE FROM php_sessions WHERE id = :id');
                    return $stmt->execute(['id' => $id]);
                } catch (\Throwable) {
                    return false;
                }
            }

            public function gc(int $max_lifetime): int|false
            {
                try {
                    $stmt = Database::connection()->prepare('DELETE FROM php_sessions WHERE expires_at < :now');
                    $stmt->execute(['now' => time()]);
                    return $stmt->rowCount();
                } catch (\Throwable) {
                    return false;
                }
            }
        };
    }
}
