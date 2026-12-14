<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Services\AuthService;
use DI\ContainerBuilder;
use Dibi\Connection;
use Dotenv\Dotenv;
use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

final class LiveSyncEndpointsTest extends TestCase
{
    private App $app;
    private Connection $db;
    private AuthService $authService;

    /** @var list<int> */
    private array $createdUserIds = [];
    /** @var list<int> */
    private array $createdOrderIds = [];
    /** @var list<int> */
    private array $createdProductIds = [];

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 2);
        Dotenv::createImmutable($root)->safeLoad();
        $_ENV['MAIL_DRY_RUN'] = 'true';

        $containerBuilder = new ContainerBuilder();
        $containerBuilder->addDefinitions(require $root . '/config/container.php');
        $container = $containerBuilder->build();

        AppFactory::setContainer($container);
        $this->app = AppFactory::create();
        (require $root . '/config/middleware.php')($this->app);
        (require $root . '/config/routes.php')($this->app);

        $this->db = $container->get(Connection::class);
        $this->authService = $container->get(AuthService::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdOrderIds as $orderId) {
            $this->db->query('DELETE FROM orders WHERE id = %i', $orderId);
        }
        foreach ($this->createdProductIds as $productId) {
            $this->db->query('DELETE FROM products WHERE id = %i', $productId);
        }
        foreach ($this->createdUserIds as $userId) {
            $this->db->query('DELETE FROM users WHERE id = %i', $userId);
        }
    }

    public function testSyncEndpointsEnforceAuthAndDetectOrderAndInventoryChanges(): void
    {
        $reqFactory = new ServerRequestFactory();
        $streamFactory = new StreamFactory();
        $cookieName = $this->authService->getCookieName();

        // 1. Unauthenticated requests rejected with 401
        $this->assertSame(401, $this->app->handle($reqFactory->createServerRequest('GET', '/api/v1/supplier/sync'))->getStatusCode());
        $this->assertSame(401, $this->app->handle($reqFactory->createServerRequest('GET', '/api/v1/customer/orders/sync'))->getStatusCode());

        $suffix = bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');

        $buyerAId = $this->insertUser('company', "Sync Kitchen A {$suffix}", 'Naledi Khumalo', "sync-a-{$suffix}@example.co.za", $now);
        $buyerBId = $this->insertUser('customer', null, 'Thabo Molefe', "sync-b-{$suffix}@example.co.za", $now);
        $supplierId = $this->insertUser('supplier', 'Fresh Produce Supplier', 'Supplier Admin', "sync-sup-{$suffix}@example.co.za", $now);

        $buyerAToken = $this->authService->issueToken(['id' => $buyerAId, 'role' => 'company', 'email' => "sync-a-{$suffix}@example.co.za"]);
        $buyerBToken = $this->authService->issueToken(['id' => $buyerBId, 'role' => 'customer', 'email' => "sync-b-{$suffix}@example.co.za"]);
        $supplierToken = $this->authService->issueToken(['id' => $supplierId, 'role' => 'supplier', 'email' => "sync-sup-{$suffix}@example.co.za"]);

        // 2. Role isolation (403)
        $this->assertSame(
            403,
            $this->app->handle(
                $reqFactory->createServerRequest('GET', '/api/v1/supplier/sync')
                    ->withCookieParams([$cookieName => $buyerAToken])
            )->getStatusCode()
        );
        $this->assertSame(
            403,
            $this->app->handle(
                $reqFactory->createServerRequest('GET', '/api/v1/customer/orders/sync')
                    ->withCookieParams([$cookieName => $supplierToken])
            )->getStatusCode()
        );

        // 3. Initial baselines + Cache-Control header
        $supRes1 = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/sync')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $supRes1->getStatusCode());
        $this->assertStringContainsString('no-store', $supRes1->getHeaderLine('Cache-Control'));
        /** @var array{success: bool, data: array<string, mixed>} $supBody1 */
        $supBody1 = json_decode((string) $supRes1->getBody(), true);
        $this->assertTrue($supBody1['success']);

        $custARes1 = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/orders/sync')
                ->withCookieParams([$cookieName => $buyerAToken])
        );
        $this->assertSame(200, $custARes1->getStatusCode());
        $this->assertStringContainsString('no-store', $custARes1->getHeaderLine('Cache-Control'));
        /** @var array{success: bool, data: array<string, mixed>} $custABody1 */
        $custABody1 = json_decode((string) $custARes1->getBody(), true);

        $custBRes1 = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/orders/sync')
                ->withCookieParams([$cookieName => $buyerBToken])
        );
        /** @var array{success: bool, data: array<string, mixed>} $custBBody1 */
        $custBBody1 = json_decode((string) $custBRes1->getBody(), true);

        // 4. Create a product to place an order against
        $categoryId = (int) $this->db->query('SELECT id FROM categories ORDER BY id ASC LIMIT 1')->fetchSingle();
        $unitId = (int) $this->db->query('SELECT id FROM units ORDER BY id ASC LIMIT 1')->fetchSingle();

        $this->db->query('INSERT INTO products', [
            'category_id' => $categoryId,
            'unit_id' => $unitId,
            'sku' => 'SYNC-' . strtoupper($suffix),
            'slug' => 'sync-product-' . $suffix,
            'description' => 'Sync Test Tomatoes ' . $suffix,
            'unit_price' => '25.00',
            'stock_quantity' => '100.00',
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = (int) $this->db->getInsertId();
        $this->createdProductIds[] = $productId;

        // Supplier inventory_version should change immediately after product insert
        $supRes2 = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/sync')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        /** @var array{data: array<string, mixed>} $supBody2 */
        $supBody2 = json_decode((string) $supRes2->getBody(), true);
        $this->assertNotSame($supBody1['data']['inventory_version'], $supBody2['data']['inventory_version']);
        $this->assertSame($supBody1['data']['orders_version'], $supBody2['data']['orders_version']);

        // 5. Buyer A places an order -> Supplier orders_version & inventory_version + Buyer A version change; Buyer B unchanged
        $placeReq = $reqFactory->createServerRequest('POST', '/api/v1/orders')
            ->withCookieParams([$cookieName => $buyerAToken])
            ->withHeader('Content-Type', 'application/json')
            ->withBody($streamFactory->createStream((string) json_encode([
                'items' => [['product_id' => $productId, 'quantity' => 2]],
                'notes' => 'Deliver before 8am',
            ])));
        $placeRes = $this->app->handle($placeReq);
        $this->assertSame(201, $placeRes->getStatusCode());
        /** @var array{data: array{order: array{id: int, order_number: string}}} $placeBody */
        $placeBody = json_decode((string) $placeRes->getBody(), true);
        $orderId = $placeBody['data']['order']['id'];
        $this->createdOrderIds[] = $orderId;

        $supRes3 = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/sync')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        /** @var array{data: array<string, mixed>} $supBody3 */
        $supBody3 = json_decode((string) $supRes3->getBody(), true);
        $this->assertNotSame($supBody2['data']['orders_version'], $supBody3['data']['orders_version']);
        $this->assertNotSame($supBody2['data']['inventory_version'], $supBody3['data']['inventory_version']);
        $this->assertSame($orderId, $supBody3['data']['latest_event']['order_id']);
        $this->assertSame('pending', $supBody3['data']['latest_event']['new_status']);

        $custARes2 = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/orders/sync')
                ->withCookieParams([$cookieName => $buyerAToken])
        );
        /** @var array{data: array<string, mixed>} $custABody2 */
        $custABody2 = json_decode((string) $custARes2->getBody(), true);
        $this->assertNotSame($custABody1['data']['version'], $custABody2['data']['version']);
        $this->assertSame(1, $custABody2['data']['total_orders']);

        $custBRes2 = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/orders/sync')
                ->withCookieParams([$cookieName => $buyerBToken])
        );
        /** @var array{data: array<string, mixed>} $custBBody2 */
        $custBBody2 = json_decode((string) $custBRes2->getBody(), true);
        $this->assertSame($custBBody1['data']['version'], $custBBody2['data']['version']);

        // 6. Supplier transitions order to 'received' -> Customer A version updates with latest_event.new_status === 'received'
        $statusReq = $reqFactory->createServerRequest('PATCH', "/api/v1/supplier/orders/{$orderId}/status")
            ->withCookieParams([$cookieName => $supplierToken])
            ->withHeader('Content-Type', 'application/json')
            ->withBody($streamFactory->createStream((string) json_encode([
                'status' => 'received',
                'note' => 'Packing now',
            ])));
        $statusRes = $this->app->handle($statusReq);
        $this->assertSame(200, $statusRes->getStatusCode());

        $custARes3 = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/orders/sync')
                ->withCookieParams([$cookieName => $buyerAToken])
        );
        /** @var array{data: array<string, mixed>} $custABody3 */
        $custABody3 = json_decode((string) $custARes3->getBody(), true);
        $this->assertNotSame($custABody2['data']['version'], $custABody3['data']['version']);
        $this->assertSame('received', $custABody3['data']['latest_event']['new_status']);
        $this->assertSame('pending', $custABody3['data']['latest_event']['old_status']);
    }

    private function insertUser(string $role, ?string $companyName, string $contactName, string $email, string $now): int
    {
        if ($role === 'supplier') {
            $existingId = $this->db->query("SELECT id FROM users WHERE role = 'supplier' LIMIT 1")->fetchSingle();
            if ($existingId !== false && $existingId !== null) {
                return (int) $existingId;
            }
        }

        $this->db->query('INSERT INTO users', [
            'role' => $role,
            'company_name' => $companyName,
            'contact_name' => $contactName,
            'email' => $email,
            'phone' => '0821112222',
            'location' => 'Johannesburg',
            'password_hash' => password_hash('Secret123!', PASSWORD_BCRYPT),
            'is_active' => 1,
            'email_verified_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $id = (int) $this->db->getInsertId();
        $this->createdUserIds[] = $id;
        return $id;
    }
}
