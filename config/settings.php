<?php

declare(strict_types=1);

use App\Support\Timezone;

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

$appEnv = strtolower(trim((string) $env('APP_ENV', 'local')));
$defaultRateLimitEnabled = in_array($appEnv, ['local', 'development', 'testing'], true) ? 'false' : 'true';

return [
    'app' => [
        'name' => (string) $env('APP_NAME', 'Fresh Produce'),
        'env' => $appEnv,
        'debug' => filter_var($env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),
        'url' => rtrim((string) $env('APP_URL', 'http://localhost/projects/ordering-system'), '/'),
        'base_path' => rtrim((string) $env('APP_BASE_PATH', ''), '/'),
        'currency' => (string) $env('APP_CURRENCY', 'ZAR'),
        'currency_symbol' => (string) $env('APP_CURRENCY_SYMBOL', 'R'),
        'timezone' => Timezone::resolve((string) $env('APP_TIMEZONE', Timezone::DEFAULT_TIMEZONE)),
    ],
    'db' => [
        'driver' => 'mysqli',
        'host' => (string) $env('DB_HOST', '127.0.0.1'),
        'port' => (int) $env('DB_PORT', 3306),
        'database' => (string) $env('DB_NAME', 'ordering_system'),
        'username' => (string) $env('DB_USER', 'root'),
        'password' => (string) ($env('DB_PASS', '') ?? ''),
        'charset' => (string) $env('DB_CHARSET', 'utf8mb4'),
    ],
    'jwt' => [
        'secret' => (string) $env('JWT_SECRET', ''),
        'ttl' => (int) $env('JWT_TTL_SECONDS', 86400),
        'cookie_name' => (string) $env('JWT_COOKIE_NAME', 'ordering_auth_token'),
    ],
    'smtp' => [
        'host' => trim((string) $env('SMTP_HOST', '127.0.0.1')),
        'port' => (int) $env('SMTP_PORT', 1025),
        'user' => trim((string) ($env('SMTP_USER', '') ?? '')),
        'pass' => (string) ($env('SMTP_PASS', '') ?? ''),
        'encryption' => strtolower(trim((string) ($env('SMTP_ENCRYPTION', '') ?? ''))),
        'from_email' => trim((string) $env('SMTP_FROM_EMAIL', 'no-reply@ordering-system.local')),
        'from_name' => trim((string) $env('SMTP_FROM_NAME', 'Produce & Inventory Ordering System')),
        'reply_to' => trim((string) ($env('SMTP_REPLY_TO', '') ?? '')),
        'timeout' => (int) $env('SMTP_TIMEOUT', 15),
        'verify_peer' => filter_var($env('SMTP_VERIFY_PEER', 'true'), FILTER_VALIDATE_BOOLEAN),
        'dry_run' => filter_var($env('MAIL_DRY_RUN', 'false'), FILTER_VALIDATE_BOOLEAN),
    ],
    'supplier' => [
        'email' => trim((string) ($env('SUPPLIER_EMAIL', '') ?? '')),
    ],
    'logging' => [
        'path' => (string) $env('LOG_PATH', dirname(__DIR__) . '/storage/logs/app.log'),
        'max_files' => max(1, (int) $env('LOG_MAX_FILES', 14)),
        'level' => strtolower(trim((string) $env('LOG_LEVEL', ''))),
    ],
    'rate_limit' => [
        'enabled' => filter_var($env('RATE_LIMIT_ENABLED', $defaultRateLimitEnabled), FILTER_VALIDATE_BOOLEAN),
        'storage' => strtolower(trim((string) $env('RATE_LIMIT_STORAGE', ''))),
        'cache_dir' => (string) $env('RATE_LIMIT_CACHE_DIR', dirname(__DIR__) . '/storage/cache/rate_limits'),
        'trust_proxy_headers' => filter_var($env('RATE_LIMIT_TRUST_PROXY', 'false'), FILTER_VALIDATE_BOOLEAN),
        'login_limit' => max(1, (int) $env('RATE_LIMIT_LOGIN_MAX', 10)),
        'login_interval' => (string) $env('RATE_LIMIT_LOGIN_INTERVAL', '1 minute'),
        'register_limit' => max(1, (int) $env('RATE_LIMIT_REGISTER_MAX', 5)),
        'register_interval' => (string) $env('RATE_LIMIT_REGISTER_INTERVAL', '15 minutes'),
        'password_reset_limit' => max(1, (int) $env('RATE_LIMIT_PASSWORD_RESET_MAX', 5)),
        'password_reset_interval' => (string) $env('RATE_LIMIT_PASSWORD_RESET_INTERVAL', '15 minutes'),
        'resend_verification_limit' => max(1, (int) $env('RATE_LIMIT_RESEND_VERIFICATION_MAX', 5)),
        'resend_verification_interval' => (string) $env('RATE_LIMIT_RESEND_VERIFICATION_INTERVAL', '15 minutes'),
    ],
];
