<?php

declare(strict_types=1);

use BeautyVan\Infrastructure\Database;
use BeautyVan\Infrastructure\Environment;

require_once __DIR__ . '/vendor/autoload.php';

Environment::assertMockEnvironment();

return [
    'paths' => [
        'migrations' => ['BeautyVan\Database\Migrations' => __DIR__ . '/database/migrations'],
        'seeds' => ['BeautyVan\Database\Fixtures' => __DIR__ . '/database/fixtures'],
    ],
    'environments' => [
        'default_environment' => 'local',
        'default_migration_table' => 'phinxlog',
        'local' => [
            'adapter' => 'mysql',
            'name' => Environment::required('DB_NAME'),
            'connection' => Database::connect(),
        ],
    ],
    'version_order' => 'creation',
];
