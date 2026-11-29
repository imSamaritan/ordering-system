<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Support\Timezone;
use DI\ContainerBuilder;
use Dibi\Connection;
use Dotenv\Dotenv;
use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

final class TimezoneSyncTest extends TestCase
{
    private App $app;
    private Connection $db;
    private string $originalTimezone;

    protected function setUp(): void
    {
        $this->originalTimezone = date_default_timezone_get();

        $root = dirname(__DIR__, 2);
        Dotenv::createImmutable($root)->safeLoad();

        $containerBuilder = new ContainerBuilder();
        $containerBuilder->addDefinitions(require $root . '/config/container.php');
        $container = $containerBuilder->build();

        AppFactory::setContainer($container);
        $this->app = AppFactory::create();
        (require $root . '/config/middleware.php')($this->app);
        (require $root . '/config/routes.php')($this->app);

        $this->db = $container->get(Connection::class);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->originalTimezone);
    }

    public function testPhpAndMysqlSessionTimezonesAreSynchronizedToConfiguredTimezone(): void
    {
        $this->assertSame(Timezone::DEFAULT_TIMEZONE, date_default_timezone_get());

        $row = $this->db->query(
            'SELECT @@session.time_zone AS session_tz, NOW() AS db_now'
        )->fetch();

        $this->assertNotNull($row);
        $this->assertSame(
            Timezone::mysqlOffset(Timezone::DEFAULT_TIMEZONE),
            (string) $row['session_tz']
        );

        $phpTs = time();
        $dbNowRaw = $row['db_now'];
        $dbTs = $dbNowRaw instanceof \DateTimeInterface
            ? $dbNowRaw->getTimestamp()
            : strtotime((string) $dbNowRaw);

        $this->assertIsInt($dbTs);
        $this->assertLessThanOrEqual(
            5,
            abs($phpTs - $dbTs),
            'MySQL NOW() and PHP time() must agree within 5 seconds in the active timezone.'
        );
    }

    public function testHealthEndpointReportsActiveTimezone(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/api/v1/health');
        $response = $this->app->handle($request);

        $this->assertSame(200, $response->getStatusCode());

        /** @var array{success: bool, data: array<string, mixed>} $body */
        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($body['success']);
        $this->assertSame('ok', $body['data']['status']);
        $this->assertSame('ok', $body['data']['database']);
        $this->assertSame(Timezone::DEFAULT_TIMEZONE, $body['data']['timezone']);
    }
}
