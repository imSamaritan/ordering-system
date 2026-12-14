<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\RateLimitMiddleware;
use DI\ContainerBuilder;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response as SlimResponse;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

final class RateLimitAndLoggingTest extends TestCase
{
    public function testRateLimitAllowsWithinQuotaThenReturns429AndLogsWarning(): void
    {
        $testHandler = new TestHandler(Level::Debug);
        $logger = new Logger('test-rate-limit', [$testHandler]);

        $factory = new RateLimiterFactory([
            'id' => 'test_login',
            'policy' => 'fixed_window',
            'limit' => 2,
            'interval' => '1 minute',
        ], new CacheStorage(new ArrayAdapter()));

        $middleware = new RateLimitMiddleware($factory, 'auth_login', true, false, $logger);
        $handler = $this->okHandler();
        $reqFactory = new ServerRequestFactory();

        $req = $reqFactory->createServerRequest('POST', '/api/v1/auth/login', ['REMOTE_ADDR' => '::1']);

        $res1 = $middleware->process($req, $handler);
        $this->assertSame(200, $res1->getStatusCode());
        $this->assertSame('2', $res1->getHeaderLine('X-RateLimit-Limit'));
        $this->assertSame('1', $res1->getHeaderLine('X-RateLimit-Remaining'));

        $res2 = $middleware->process($req, $handler);
        $this->assertSame(200, $res2->getStatusCode());
        $this->assertSame('0', $res2->getHeaderLine('X-RateLimit-Remaining'));

        $res3 = $middleware->process($req, $handler);
        $this->assertSame(429, $res3->getStatusCode());
        $this->assertGreaterThanOrEqual(1, (int) $res3->getHeaderLine('Retry-After'));
        $this->assertSame('0', $res3->getHeaderLine('X-RateLimit-Remaining'));

        $body = json_decode((string) $res3->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertFalse($body['success']);
        $this->assertStringContainsString('Too many requests', (string) $body['message']);

        $this->assertTrue($testHandler->hasWarningThatContains('Rate limit exceeded'));
    }

    public function testRateLimitIsolatesClientsAndRespectsProxyHeaderSetting(): void
    {
        $factory = new RateLimiterFactory([
            'id' => 'test_proxy',
            'policy' => 'fixed_window',
            'limit' => 1,
            'interval' => '1 minute',
        ], new CacheStorage(new ArrayAdapter()));

        $strictMiddleware = new RateLimitMiddleware($factory, 'auth_login', true, false);
        $handler = $this->okHandler();
        $reqFactory = new ServerRequestFactory();

        // Untrusted proxy mode ignores X-Forwarded-For and keys by REMOTE_ADDR
        $reqA = $reqFactory->createServerRequest('POST', '/api/v1/auth/login', ['REMOTE_ADDR' => '10.0.0.1'])
            ->withHeader('X-Forwarded-For', '203.0.113.10');
        $reqB = $reqFactory->createServerRequest('POST', '/api/v1/auth/login', ['REMOTE_ADDR' => '10.0.0.1'])
            ->withHeader('X-Forwarded-For', '203.0.113.11');
        $reqC = $reqFactory->createServerRequest('POST', '/api/v1/auth/login', ['REMOTE_ADDR' => '10.0.0.2']);

        $this->assertSame(200, $strictMiddleware->process($reqA, $handler)->getStatusCode());
        $this->assertSame(429, $strictMiddleware->process($reqB, $handler)->getStatusCode());
        $this->assertSame(200, $strictMiddleware->process($reqC, $handler)->getStatusCode());

        // Trusted proxy mode keys by X-Forwarded-For first IP
        $proxyFactory = new RateLimiterFactory([
            'id' => 'test_proxy_trusted',
            'policy' => 'fixed_window',
            'limit' => 1,
            'interval' => '1 minute',
        ], new CacheStorage(new ArrayAdapter()));
        $proxyMiddleware = new RateLimitMiddleware($proxyFactory, 'auth_login', true, true);

        $this->assertSame(200, $proxyMiddleware->process($reqA, $handler)->getStatusCode());
        $this->assertSame(200, $proxyMiddleware->process($reqB, $handler)->getStatusCode());
    }

    public function testRateLimitDisabledPassesThrough(): void
    {
        $factory = new RateLimiterFactory([
            'id' => 'test_disabled',
            'policy' => 'fixed_window',
            'limit' => 1,
            'interval' => '1 minute',
        ], new CacheStorage(new ArrayAdapter()));

        $middleware = new RateLimitMiddleware($factory, 'auth_login', false);
        $handler = $this->okHandler();
        $req = (new ServerRequestFactory())->createServerRequest('POST', '/api/v1/auth/login', ['REMOTE_ADDR' => '127.0.0.1']);

        $this->assertSame(200, $middleware->process($req, $handler)->getStatusCode());
        $this->assertSame(200, $middleware->process($req, $handler)->getStatusCode());
    }

    public function testContainerResolvesMonologLoggerAndAuthRateLimiters(): void
    {
        $root = dirname(__DIR__, 2);
        $builder = new ContainerBuilder();
        $builder->addDefinitions(require $root . '/config/container.php');
        $container = $builder->build();

        $logger = $container->get(LoggerInterface::class);
        $this->assertInstanceOf(Logger::class, $logger);
        $this->assertSame('Africa/Johannesburg', $logger->getTimezone()->getName());
        $this->assertInstanceOf(RotatingFileHandler::class, $logger->getHandlers()[0] ?? null);

        foreach ([
            'rate_limit.login',
            'rate_limit.register',
            'rate_limit.password_reset',
            'rate_limit.resend_verification',
        ] as $serviceId) {
            $this->assertInstanceOf(RateLimitMiddleware::class, $container->get($serviceId));
        }
    }

    public function testRateLimitDefaultsDisabledInLocalAndEnabledInProduction(): void
    {
        $settingsFile = dirname(__DIR__, 2) . '/config/settings.php';
        $origAppEnv = $_ENV['APP_ENV'] ?? null;
        $origServerAppEnv = $_SERVER['APP_ENV'] ?? null;
        $origRateLimit = $_ENV['RATE_LIMIT_ENABLED'] ?? null;
        $origServerRateLimit = $_SERVER['RATE_LIMIT_ENABLED'] ?? null;

        try {
            unset($_ENV['RATE_LIMIT_ENABLED'], $_SERVER['RATE_LIMIT_ENABLED']);

            $_ENV['APP_ENV'] = 'local';
            $_SERVER['APP_ENV'] = 'local';
            $localSettings = require $settingsFile;
            $this->assertFalse($localSettings['rate_limit']['enabled']);

            $_ENV['APP_ENV'] = 'production';
            $_SERVER['APP_ENV'] = 'production';
            $prodSettings = require $settingsFile;
            $this->assertTrue($prodSettings['rate_limit']['enabled']);

            $_ENV['APP_ENV'] = 'local';
            $_SERVER['APP_ENV'] = 'local';
            $_ENV['RATE_LIMIT_ENABLED'] = 'true';
            $_SERVER['RATE_LIMIT_ENABLED'] = 'true';
            $overrideSettings = require $settingsFile;
            $this->assertTrue($overrideSettings['rate_limit']['enabled']);
        } finally {
            if ($origAppEnv === null) {
                unset($_ENV['APP_ENV']);
            } else {
                $_ENV['APP_ENV'] = $origAppEnv;
            }
            if ($origServerAppEnv === null) {
                unset($_SERVER['APP_ENV']);
            } else {
                $_SERVER['APP_ENV'] = $origServerAppEnv;
            }
            if ($origRateLimit === null) {
                unset($_ENV['RATE_LIMIT_ENABLED']);
            } else {
                $_ENV['RATE_LIMIT_ENABLED'] = $origRateLimit;
            }
            if ($origServerRateLimit === null) {
                unset($_SERVER['RATE_LIMIT_ENABLED']);
            } else {
                $_SERVER['RATE_LIMIT_ENABLED'] = $origServerRateLimit;
            }
        }
    }

    private function okHandler(): RequestHandlerInterface
    {
        return new class () implements RequestHandlerInterface {
            public function handle(Request $request): Response
            {
                return (new SlimResponse())->withStatus(200);
            }
        };
    }
}
