<?php
declare(strict_types=1);

namespace DonorNexa\Config;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $localConfig = APP_ROOT . '/config/local.php';
        $local = is_file($localConfig) ? require $localConfig : [];
        $host = getenv('DB_HOST') ?: ($local['DB_HOST'] ?? '127.0.0.1');
        $port = getenv('DB_PORT') ?: ($local['DB_PORT'] ?? '3306');
        $name = getenv('DB_NAME') ?: ($local['DB_NAME'] ?? 'donornexa');
        $user = getenv('DB_USER') ?: ($local['DB_USER'] ?? 'root');
        $password = getenv('DB_PASSWORD') ?: ($local['DB_PASSWORD'] ?? '');
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+05:00'",
        ];

        $sslMode = strtolower((string) (getenv('DB_SSL') ?: ($local['DB_SSL'] ?? '')));
        $useSsl = in_array($sslMode, ['1', 'true', 'required'], true)
            || ($sslMode !== '0' && $sslMode !== 'false' && !in_array($host, ['127.0.0.1', 'localhost'], true));
        if ($useSsl) {
            $caCandidates = array_filter([
                getenv('DB_SSL_CA') ?: ($local['DB_SSL_CA'] ?? ''),
                '/etc/ssl/certs/ca-certificates.crt',
                '/etc/pki/tls/certs/ca-bundle.crt',
                '/etc/ssl/cert.pem',
                'C:/xampp/apache/bin/curl-ca-bundle.crt',
            ]);
            foreach ($caCandidates as $caFile) {
                if (is_file($caFile)) {
                    $options[PDO::MYSQL_ATTR_SSL_CA] = $caFile;
                    break;
                }
            }
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        }

        try {
            self::$connection = new PDO($dsn, $user, $password, $options);
        } catch (PDOException $exception) {
            error_log('[DonorNexa] Database connection failed: ' . $exception->getMessage());
            throw new PDOException('The database is temporarily unavailable. Check the local database setup and try again.');
        }

        return self::$connection;
    }
}
