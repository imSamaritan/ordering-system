<?php

declare(strict_types=1);

use App\Controllers\AccountProfileController;
use App\Controllers\AuthController;
use App\Controllers\CatalogController;
use App\Controllers\CustomerDashboardController;
use App\Controllers\OrderController;
use App\Controllers\OrderTemplateController;
use App\Controllers\ReportController;
use App\Controllers\SupplierDashboardController;
use App\Middleware\JwtCookieAuthMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Repositories\EmailLogRepository;
use App\Repositories\EmailVerificationRepository;
use App\Repositories\OrderRepository;
use App\Repositories\OrderTemplateRepository;
use App\Repositories\PasswordResetRepository;
use App\Repositories\ProductRepository;
use App\Repositories\SupplierSetupTokenRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\EmailService;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Services\PasswordResetService;
use App\Services\PdfReportService;
use App\Services\ProductImageUploadService;
use App\Services\VerificationService;
use App\Support\Timezone;
use App\Support\ViewRenderer;
use Dibi\Connection;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Slim\Views\PhpRenderer;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

return [
    'settings' => static function (): array {
        /** @var array<string, mixed> $settings */
        $settings = require __DIR__ . '/settings.php';
        /** @var array<string, mixed> $app */
        $app = is_array($settings['app'] ?? null) ? $settings['app'] : [];
        Timezone::apply(is_string($app['timezone'] ?? null) ? $app['timezone'] : Timezone::DEFAULT_TIMEZONE);

        return $settings;
    },

    LoggerInterface::class => static function (ContainerInterface $container): LoggerInterface {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');
        /** @var array<string, mixed> $app */
        $app = is_array($settings['app'] ?? null) ? $settings['app'] : [];
        /** @var array<string, mixed> $logging */
        $logging = is_array($settings['logging'] ?? null) ? $settings['logging'] : [];

        $debug = (bool) ($app['debug'] ?? false);
        $timezone = Timezone::resolve(is_string($app['timezone'] ?? null) ? $app['timezone'] : Timezone::DEFAULT_TIMEZONE);
        $logPath = is_string($logging['path'] ?? null) && $logging['path'] !== ''
            ? $logging['path']
            : dirname(__DIR__) . '/storage/logs/app.log';
        $maxFiles = max(1, (int) ($logging['max_files'] ?? 14));
        $configuredLevel = is_string($logging['level'] ?? null) ? trim($logging['level']) : '';

        $level = $debug ? Level::Debug : Level::Warning;
        if ($configuredLevel !== '') {
            try {
                $level = Level::fromName($configuredLevel);
            } catch (ValueError) {
                // Keep default level if LOG_LEVEL is invalid.
            }
        }

        $logger = new Logger('ordering-system', [], [], new DateTimeZone($timezone));
        $logger->pushHandler(new RotatingFileHandler($logPath, $maxFiles, $level));

        return $logger;
    },

    StorageInterface::class => static function (ContainerInterface $container): StorageInterface {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');
        /** @var array<string, mixed> $app */
        $app = is_array($settings['app'] ?? null) ? $settings['app'] : [];
        /** @var array<string, mixed> $rateLimit */
        $rateLimit = is_array($settings['rate_limit'] ?? null) ? $settings['rate_limit'] : [];

        $configuredStorage = is_string($rateLimit['storage'] ?? null) ? strtolower(trim($rateLimit['storage'])) : '';
        $isTesting = defined('PHPUNIT_COMPOSER_INSTALL')
            || (($app['env'] ?? '') === 'testing');

        if ($configuredStorage === 'array' || ($configuredStorage === '' && $isTesting)) {
            return new CacheStorage(new ArrayAdapter());
        }

        $cacheDir = is_string($rateLimit['cache_dir'] ?? null) && $rateLimit['cache_dir'] !== ''
            ? $rateLimit['cache_dir']
            : dirname(__DIR__) . '/storage/cache/rate_limits';

        return new CacheStorage(new FilesystemAdapter('rate_limit', 0, $cacheDir));
    },

    'rate_limit.login' => static function (ContainerInterface $container): RateLimitMiddleware {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');
        /** @var array<string, mixed> $rl */
        $rl = is_array($settings['rate_limit'] ?? null) ? $settings['rate_limit'] : [];

        $factory = new RateLimiterFactory([
            'id' => 'auth_login',
            'policy' => 'fixed_window',
            'limit' => max(1, (int) ($rl['login_limit'] ?? 10)),
            'interval' => is_string($rl['login_interval'] ?? null) ? $rl['login_interval'] : '1 minute',
        ], $container->get(StorageInterface::class));

        return new RateLimitMiddleware(
            $factory,
            'auth_login',
            (bool) ($rl['enabled'] ?? true),
            (bool) ($rl['trust_proxy_headers'] ?? false),
            $container->get(LoggerInterface::class)
        );
    },

    'rate_limit.register' => static function (ContainerInterface $container): RateLimitMiddleware {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');
        /** @var array<string, mixed> $rl */
        $rl = is_array($settings['rate_limit'] ?? null) ? $settings['rate_limit'] : [];

        $factory = new RateLimiterFactory([
            'id' => 'auth_register',
            'policy' => 'fixed_window',
            'limit' => max(1, (int) ($rl['register_limit'] ?? 5)),
            'interval' => is_string($rl['register_interval'] ?? null) ? $rl['register_interval'] : '15 minutes',
        ], $container->get(StorageInterface::class));

        return new RateLimitMiddleware(
            $factory,
            'auth_register',
            (bool) ($rl['enabled'] ?? true),
            (bool) ($rl['trust_proxy_headers'] ?? false),
            $container->get(LoggerInterface::class)
        );
    },

    'rate_limit.password_reset' => static function (ContainerInterface $container): RateLimitMiddleware {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');
        /** @var array<string, mixed> $rl */
        $rl = is_array($settings['rate_limit'] ?? null) ? $settings['rate_limit'] : [];

        $factory = new RateLimiterFactory([
            'id' => 'auth_password_reset',
            'policy' => 'fixed_window',
            'limit' => max(1, (int) ($rl['password_reset_limit'] ?? 5)),
            'interval' => is_string($rl['password_reset_interval'] ?? null) ? $rl['password_reset_interval'] : '15 minutes',
        ], $container->get(StorageInterface::class));

        return new RateLimitMiddleware(
            $factory,
            'auth_password_reset',
            (bool) ($rl['enabled'] ?? true),
            (bool) ($rl['trust_proxy_headers'] ?? false),
            $container->get(LoggerInterface::class)
        );
    },

    'rate_limit.resend_verification' => static function (ContainerInterface $container): RateLimitMiddleware {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');
        /** @var array<string, mixed> $rl */
        $rl = is_array($settings['rate_limit'] ?? null) ? $settings['rate_limit'] : [];

        $factory = new RateLimiterFactory([
            'id' => 'auth_resend_verification',
            'policy' => 'fixed_window',
            'limit' => max(1, (int) ($rl['resend_verification_limit'] ?? 5)),
            'interval' => is_string($rl['resend_verification_interval'] ?? null) ? $rl['resend_verification_interval'] : '15 minutes',
        ], $container->get(StorageInterface::class));

        return new RateLimitMiddleware(
            $factory,
            'auth_resend_verification',
            (bool) ($rl['enabled'] ?? true),
            (bool) ($rl['trust_proxy_headers'] ?? false),
            $container->get(LoggerInterface::class)
        );
    },

    Connection::class => static function (ContainerInterface $container): Connection {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');
        /** @var array<string, mixed> $db */
        $db = $settings['db'];
        /** @var array<string, mixed> $app */
        $app = is_array($settings['app'] ?? null) ? $settings['app'] : [];
        $timezone = Timezone::resolve(is_string($app['timezone'] ?? null) ? $app['timezone'] : Timezone::DEFAULT_TIMEZONE);

        return new Connection([
            'driver' => $db['driver'],
            'host' => $db['host'],
            'port' => $db['port'],
            'database' => $db['database'],
            'username' => $db['username'],
            'password' => $db['password'],
            'charset' => $db['charset'],
            'timezone' => Timezone::mysqlOffset($timezone),
            'lazy' => true,
        ]);
    },

    PhpRenderer::class => static function (ContainerInterface $container): PhpRenderer {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');
        /** @var array<string, mixed> $app */
        $app = $settings['app'];

        $renderer = new ViewRenderer(dirname(__DIR__) . '/templates/', [
            'appName' => (string) $app['name'],
            'basePath' => (string) $app['base_path'],
            'currency' => (string) $app['currency'],
            'currencySymbol' => (string) $app['currency_symbol'],
        ]);
        $renderer->setLayout('layouts/base.php');

        return $renderer;
    },

    UserRepository::class => static fn (ContainerInterface $c): UserRepository => new UserRepository(
        $c->get(Connection::class)
    ),

    EmailVerificationRepository::class => static fn (ContainerInterface $c): EmailVerificationRepository => new EmailVerificationRepository(
        $c->get(Connection::class)
    ),

    PasswordResetRepository::class => static fn (ContainerInterface $c): PasswordResetRepository => new PasswordResetRepository(
        $c->get(Connection::class)
    ),

    SupplierSetupTokenRepository::class => static fn (ContainerInterface $c): SupplierSetupTokenRepository => new SupplierSetupTokenRepository(
        $c->get(Connection::class)
    ),

    EmailLogRepository::class => static fn (ContainerInterface $c): EmailLogRepository => new EmailLogRepository(
        $c->get(Connection::class)
    ),

    EmailService::class => static function (ContainerInterface $container): EmailService {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');
        $smtp = (array) ($settings['smtp'] ?? []);
        $dryRun = (bool) ($smtp['dry_run'] ?? false);

        return new EmailService(
            $smtp,
            $container->get(EmailLogRepository::class),
            $dryRun
        );
    },

    VerificationService::class => static function (ContainerInterface $container): VerificationService {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');

        return new VerificationService(
            $container->get(EmailVerificationRepository::class),
            $container->get(UserRepository::class),
            $container->get(EmailService::class),
            (string) ($settings['app']['url'] ?? 'http://localhost/projects/ordering-system'),
            (string) ($settings['app']['name'] ?? 'Produce & Inventory Ordering System'),
            $container->get(SupplierSetupTokenRepository::class)
        );
    },

    PasswordResetService::class => static function (ContainerInterface $container): PasswordResetService {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');

        return new PasswordResetService(
            $container->get(Connection::class),
            $container->get(PasswordResetRepository::class),
            $container->get(UserRepository::class),
            $container->get(EmailService::class),
            (string) ($settings['app']['url'] ?? 'http://localhost/projects/ordering-system'),
            (string) ($settings['app']['name'] ?? 'Produce & Inventory Ordering System'),
            (bool) ($settings['app']['debug'] ?? false)
        );
    },

    AuthService::class => static function (ContainerInterface $container): AuthService {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');
        /** @var array<string, mixed> $jwt */
        $jwt = $settings['jwt'];

        return new AuthService(
            $container->get(UserRepository::class),
            $container->get(VerificationService::class),
            (string) ($jwt['secret'] ?? ''),
            (int) ($jwt['ttl'] ?? 86400),
            (string) ($jwt['cookie_name'] ?? 'ordering_auth_token'),
            (bool) ($settings['app']['debug'] ?? false),
            $container->get(SupplierSetupTokenRepository::class)
        );
    },

    JwtCookieAuthMiddleware::class => static function (ContainerInterface $container): JwtCookieAuthMiddleware {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');

        return new JwtCookieAuthMiddleware(
            $container->get(AuthService::class),
            $container->get(UserRepository::class),
            (string) ($settings['app']['base_path'] ?? '')
        );
    },

    AuthController::class => static fn (ContainerInterface $c): AuthController => new AuthController(
        $c->get(AuthService::class),
        $c->get(VerificationService::class),
        $c->get(PasswordResetService::class),
        $c->get(PhpRenderer::class)
    ),

    ProductRepository::class => static fn (ContainerInterface $c): ProductRepository => new ProductRepository(
        $c->get(Connection::class)
    ),

    OrderRepository::class => static fn (ContainerInterface $c): OrderRepository => new OrderRepository(
        $c->get(Connection::class)
    ),

    OrderTemplateRepository::class => static fn (ContainerInterface $c): OrderTemplateRepository => new OrderTemplateRepository(
        $c->get(Connection::class)
    ),

    OrderTemplateController::class => static fn (ContainerInterface $c): OrderTemplateController => new OrderTemplateController(
        $c->get(OrderTemplateRepository::class),
        $c->get(OrderRepository::class),
        $c->get(ProductRepository::class)
    ),

    OrderService::class => static function (ContainerInterface $container): OrderService {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');

        return new OrderService(
            $container->get(Connection::class),
            $container->get(ProductRepository::class),
            $container->get(OrderRepository::class),
            $container->get(EmailService::class),
            (string) ($settings['supplier']['email'] ?? ''),
            (string) ($settings['app']['currency_symbol'] ?? 'R'),
            (string) ($settings['app']['name'] ?? 'Produce & Inventory Ordering System'),
            $container->get(UserRepository::class),
            $container->get(LoggerInterface::class)
        );
    },

    CatalogController::class => static fn (ContainerInterface $c): CatalogController => new CatalogController(
        $c->get(ProductRepository::class)
    ),

    OrderController::class => static fn (ContainerInterface $c): OrderController => new OrderController(
        $c->get(OrderService::class)
    ),

    PdfReportService::class => static function (ContainerInterface $container): PdfReportService {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');

        return new PdfReportService(
            (string) ($settings['app']['name'] ?? 'Produce & Inventory Ordering System'),
            (string) ($settings['app']['currency_symbol'] ?? 'R'),
            (string) ($settings['app']['currency'] ?? 'ZAR'),
            (string) ($settings['app']['timezone'] ?? Timezone::DEFAULT_TIMEZONE)
        );
    },

    CustomerDashboardController::class => static fn (ContainerInterface $c): CustomerDashboardController => new CustomerDashboardController(
        $c->get(OrderRepository::class),
        $c->get(ProductRepository::class),
        $c->get(OrderService::class),
        $c->get(PhpRenderer::class)
    ),

    ReportController::class => static fn (ContainerInterface $c): ReportController => new ReportController(
        $c->get(OrderRepository::class),
        $c->get(PdfReportService::class),
        $c->get(UserRepository::class),
        $c->get(ProductRepository::class)
    ),

    InventoryService::class => static fn (ContainerInterface $c): InventoryService => new InventoryService(
        $c->get(ProductRepository::class)
    ),

    ProductImageUploadService::class => static fn (): ProductImageUploadService => new ProductImageUploadService(
        dirname(__DIR__) . '/public/assets/images/products',
        'assets/images/products'
    ),

    SupplierDashboardController::class => static fn (ContainerInterface $c): SupplierDashboardController => new SupplierDashboardController(
        $c->get(UserRepository::class),
        $c->get(OrderRepository::class),
        $c->get(OrderService::class),
        $c->get(InventoryService::class),
        $c->get(ProductImageUploadService::class),
        $c->get(PhpRenderer::class)
    ),

    AccountProfileController::class => static function (ContainerInterface $container): AccountProfileController {
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');

        return new AccountProfileController(
            $container->get(UserRepository::class),
            $container->get(EmailLogRepository::class),
            $container->get(EmailService::class),
            (string) ($settings['app']['url'] ?? 'http://localhost/projects/ordering-system'),
            (string) ($settings['app']['name'] ?? 'Produce & Inventory Ordering System'),
            (string) ($settings['app']['timezone'] ?? Timezone::DEFAULT_TIMEZONE)
        );
    },
];
