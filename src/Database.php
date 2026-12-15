<?php
declare(strict_types=1);

namespace Panasalud;

use PDO;

final class Database
{
    private static ?PDO $connection = null;

    // DATA-01 · Conexión a MariaDB
    // Reutiliza la conexión PDO en la solicitud. Desactiva la emulación de consultas preparadas
    // y fija UTC para la sesión de base de datos.
    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $host = \app_env('DB_HOST', '127.0.0.1');
        $port = \app_env('DB_PORT', '3306');
        $database = \app_env('DB_NAME', 'cibv_app');
        $charset = 'utf8mb4';
        $dsn = "mysql:host={$host};port={$port};dbname={$database};charset={$charset}";

        self::$connection = new PDO($dsn, \app_env('DB_USER', ''), \app_env('DB_PASSWORD', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

        self::$connection->exec("SET time_zone='+00:00'");
        return self::$connection;
    }
}