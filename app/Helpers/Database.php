<?php
declare(strict_types=1);

namespace App\Helpers;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    public static function settings(string $environment): array
    {
        $load = require dirname(__DIR__, 2) . '/config/database.php';
        return $load($environment);
    }

    public static function connect(#[\SensitiveParameter] array $settings, bool $selectSchema = true): PDO
    {
        if (!extension_loaded('pdo_mysql')) {
            throw new RuntimeException('Driver PDO MySQL belum tersedia.');
        }

        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $settings['host'], $settings['port']);
        if ($selectSchema) {
            $dsn .= ';dbname=' . $settings['schema'];
        }

        try {
            $pdo = new PDO($dsn, $settings['user'], $settings['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
                PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            ]);
            $pdo->exec("SET SESSION time_zone = '+07:00', SESSION foreign_key_checks = 1");
            $pdo->exec("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,"
                . "NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        } catch (PDOException) {
            throw new RuntimeException('Koneksi PDO MySQL gagal. Periksa konfigurasi dan layanan MySQL.');
        }

        return $pdo;
    }

    public static function settingsForLocalTools(string $environment): array
    {
        if (!in_array($environment, ['local', 'test'], true)) {
            throw new RuntimeException('Perintah database ini hanya tersedia untuk local dan test.');
        }

        $settings = self::settings($environment);
        if ($environment === 'local' && $settings['schema'] !== 'total_motor_service_2') {
            throw new RuntimeException('Perintah local memerlukan skema total_motor_service_2.');
        }

        return $settings;
    }
}
