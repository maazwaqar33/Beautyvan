<?php

declare(strict_types=1);

namespace BeautyVan\Infrastructure;

use PDO;
use Pdo\Mysql;

final class Database
{
    public static function connect(): PDO
    {
        return new PDO(
            sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                Environment::required('DB_HOST'),
                Environment::required('DB_PORT'),
                Environment::required('DB_NAME'),
            ),
            Environment::required('DB_USER'),
            Environment::required('DB_PASSWORD'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                Mysql::ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
            ],
        );
    }
}
