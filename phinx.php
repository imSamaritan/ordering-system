<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->safeLoad();

$env = static function (string $key, mixed $default = null): mixed {
    if (array_key_exists($key, $_ENV) && $_ENV[$key] !== '') {
        return $_ENV[$key];
    }
    if (array_key_exists($key, $_SERVER) && $_SERVER[$key] !== '') {
        return $_SERVER[$key];
    }
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return $val;
    }

    return $default;
};

return [
    'paths' => [
        'migrations' => '%%PHINX_CONFIG_DIR%%/database/migrations',
        'seeds' => '%%PHINX_CONFIG_DIR%%/database/seeds',
    ],
    'environments' => [
        'default_migration_table' => 'phinxlog',
        'default_environment' => (string) $env('APP_ENV', 'local'),
        'local' => [
            'adapter' => 'mysql',
            'host' => (string) $env('DB_HOST', '127.0.0.1'),
            'name' => (string) $env('DB_NAME', 'ordering_system'),
            'user' => (string) $env('DB_USER', 'root'),
            'pass' => (string) ($env('DB_PASS', '') ?? ''),
            'port' => (int) $env('DB_PORT', 3306),
            'charset' => (string) $env('DB_CHARSET', 'utf8mb4'),
            'collation' => 'utf8mb4_unicode_ci',
        ],
        'production' => [
            'adapter' => 'mysql',
            'host' => (string) $env('DB_HOST', '127.0.0.1'),
            'name' => (string) $env('DB_NAME', 'ordering_system'),
            'user' => (string) $env('DB_USER', 'root'),
            'pass' => (string) ($env('DB_PASS', '') ?? ''),
            'port' => (int) $env('DB_PORT', 3306),
            'charset' => (string) $env('DB_CHARSET', 'utf8mb4'),
            'collation' => 'utf8mb4_unicode_ci',
        ],
    ],
    'version_order' => 'creation',
];
