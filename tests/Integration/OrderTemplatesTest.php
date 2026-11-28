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

final class OrderTemplatesTest extends TestCase
{
    private App $app;
    private Connection $db;
    private AuthService $authService;
    private ?int $customerAId = null;
    private ?int $customerBId = null;
    /** @var list<int> */
    private array $createdOrderIds = [];
    /** @var list<int> */
    private array $createdProductIds = [];
    /** @var list<int> */
    private array $createdTemplateIds = [];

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
        foreach ($this->createdTemplateIds as $templateId) {
            $this->db->query('DELETE FROM order_templates WHERE id = %i', $templateId);
        }
        foreach ($this->createdOrderIds as $orderId) {
            $this->db->query('DELETE FROM orders WHERE id = %i', $orderId);
        }
        foreach ($this->createdProductIds as $productId) {
            $this->db->query('DELETE FROM products WHERE id = %i', $productId);
        }
        if ($this->customerAId !== null) {
            $this->db->query('DELETE FROM users WHERE id = %i', $this->customerAId);
        }
        if ($this->customerBId !== null) {
            $this->db->query('DELETE FROM users WHERE id = %i', $this->customerBId);
        }
    }

    public function testOrderTemplatesCrudUniqueNamesLivePricingAndLoadValidation(): void
    {
        $reqFactory = new ServerRequestFactory();
        $streamFactory = new StreamFactory();
        $cookieName = $this->authService->getCookieName();

        // 1. Unauthenticated returns 401
        $unauth = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/templates')
        );
        $this->assertSame(401, $unauth->getStatusCode());

        // 2. Supplier role rejected (403)
        $supplier = $this->db->query('SELECT * FROM users WHERE role = %s LIMIT 1', 'supplier')->fetch();
        $this->assertNotNull($supplier);
        $supplierToken = $this->authService->issueToken([
            'id' => (int) $supplier['id'],
            'role' => 'supplier',
            'email' => (string) $supplier['email'],
        ]);

        $supplierRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/templates')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(403, $supplierRes->getStatusCode());

        // 3. Create Customer A (company) and Customer B (customer)
        $now = date('Y-m-d H:i:s');
        $suffix = bin2hex(random_bytes(4));
        $emailA = "phpunit-tpl-a-{$suffix}@example.co.za";
        $emailB = "phpunit-tpl-b-{$suffix}@example.co.za";

        $this->db->query('INSERT INTO users', [
            'role' => 'company',
            'company_name' => 'Kitchen Collective',
            'contact_name' => 'Thabo Mokoena',
            'email' => $emailA,
            'phone' => '+27 82 555 0411',
            'location' => 'Johannesburg',
            'password_hash' => password_hash('TemplatePass#2026', PASSWORD_DEFAULT),
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->customerAId = $this->db->getInsertId();

        $this->db->query('INSERT INTO users', [
            'role' => 'customer',
            'company_name' => null,
            'contact_name' => 'Nomsa Khumalo',
            'email' => $emailB,
            'phone' => '+27 82 555 0422',
            'location' => 'Cape Town',
            'password_hash' => password_hash('TemplatePass#2026', PASSWORD_DEFAULT),
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->customerBId = $this->db->getInsertId();

        $tokenA = $this->authService->issueToken([
            'id' => $this->customerAId,
            'role' => 'company',
            'email' => $emailA,
        ]);
        $tokenB = $this->authService->issueToken([
            'id' => $this->customerBId,
            'role' => 'customer',
            'email' => $emailB,
        ]);

        // Lookup categories & units
        $categoryId = (int) $this->db->query('SELECT id FROM categories ORDER BY id ASC LIMIT 1')->fetchSingle();
        $kgUnitId = (int) $this->db->query('SELECT id FROM units WHERE allow_decimal = 1 LIMIT 1')->fetchSingle();
        $wholeUnitId = (int) $this->db->query('SELECT id FROM units WHERE allow_decimal = 0 LIMIT 1')->fetchSingle();

        // 4. Create 4 test products
        $prodKg = $this->insertTestProduct(
            $categoryId,
            $kgUnitId,
            "SKU-TPL-KG-{$suffix}",
            "tpl-kg-{$suffix}",
            'Template Tomatoes',
            25.00,
            20.00,
            1
        );
        $prodWhole = $this->insertTestProduct(
            $categoryId,
            $wholeUnitId,
            "SKU-TPL-UNIT-{$suffix}",
            "tpl-unit-{$suffix}",
            'Template Eggs Tray',
            90.00,
            10.00,
            1
        );
        $prodLowStock = $this->insertTestProduct(
            $categoryId,
            $kgUnitId,
            "SKU-TPL-LOW-{$suffix}",
            "tpl-low-{$suffix}",
            'Template Baby Spinach',
            40.00,
            1.20,
            1
        );
        $prodInactive = $this->insertTestProduct(
            $categoryId,
            $wholeUnitId,
            "SKU-TPL-OFF-{$suffix}",
            "tpl-off-{$suffix}",
            'Template Seasonal Fig',
            55.00,
            10.00,
            0
        );

        // 5. Reject invalid fractional quantity for whole-unit item (422)
        $badQtyRes = $this->jsonRequest($reqFactory, $streamFactory, 'POST', '/api/v1/customer/templates', $cookieName, $tokenA, [
            'name' => 'Bad Qty List',
            'items' => [
                ['product_id' => $prodWhole, 'quantity' => 1.5],
            ],
        ]);
        $this->assertSame(422, $badQtyRes->getStatusCode());

        // 6. Create template from cart items (201)
        $createRes = $this->jsonRequest($reqFactory, $streamFactory, 'POST', '/api/v1/customer/templates', $cookieName, $tokenA, [
            'name' => 'Weekly Kitchen Order',
            'default_notes' => 'Deliver before 07:30 at kitchen gate',
            'items' => [
                ['product_id' => $prodKg, 'quantity' => 2.5],
                ['product_id' => $prodWhole, 'quantity' => 2],
                ['product_id' => $prodLowStock, 'quantity' => 3.0],
                ['product_id' => $prodInactive, 'quantity' => 1],
            ],
        ]);
        $this->assertSame(201, $createRes->getStatusCode());
        $createBody = json_decode((string) $createRes->getBody(), true);
        $this->assertTrue($createBody['success'] ?? false);
        $templateId = (int) ($createBody['data']['template']['id'] ?? 0);
        $this->assertGreaterThan(0, $templateId);
        $this->createdTemplateIds[] = $templateId;

        // Initial live estimate: (2.5 * 25.00 = 62.50) + (2 * 90.00 = 180.00) + (1.2 adjusted * 40.00 = 48.00) = 290.50
        $this->assertEqualsWithDelta(290.50, (float) $createBody['data']['template']['estimated_total'], 0.01);
        $this->assertSame(2, $createBody['data']['template']['availability']['available_count']);
        $this->assertSame(1, $createBody['data']['template']['availability']['adjusted_count']);
        $this->assertSame(1, $createBody['data']['template']['availability']['unavailable_count']);

        // 7. Enforce unique template name per user (case-insensitive 409)
        $dupRes = $this->jsonRequest($reqFactory, $streamFactory, 'POST', '/api/v1/customer/templates', $cookieName, $tokenA, [
            'name' => 'weekly kitchen order',
            'items' => [
                ['product_id' => $prodKg, 'quantity' => 1.0],
            ],
        ]);
        $this->assertSame(409, $dupRes->getStatusCode());

        // Customer B CAN create a template with the same name
        $otherUserSameNameRes = $this->jsonRequest($reqFactory, $streamFactory, 'POST', '/api/v1/customer/templates', $cookieName, $tokenB, [
            'name' => 'Weekly Kitchen Order',
            'items' => [
                ['product_id' => $prodKg, 'quantity' => 1.0],
            ],
        ]);
        $this->assertSame(201, $otherUserSameNameRes->getStatusCode());
        $otherBody = json_decode((string) $otherUserSameNameRes->getBody(), true);
        $templateBId = (int) ($otherBody['data']['template']['id'] ?? 0);
        $this->createdTemplateIds[] = $templateBId;

        // 8. Live price update check: update product prices in DB and verify GET + POST /load reflect new live prices
        $this->db->query('UPDATE products SET unit_price = %f WHERE id = %i', 35.00, $prodKg);
        $this->db->query('UPDATE products SET unit_price = %f WHERE id = %i', 100.00, $prodWhole);

        $listRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/templates')
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $listRes->getStatusCode());
        $listBody = json_decode((string) $listRes->getBody(), true);
        $listed = $listBody['data']['templates'][0];
        // New live estimate: (2.5 * 35 = 87.50) + (2 * 100 = 200.00) + (1.2 * 40 = 48.00) = 335.50
        $this->assertEqualsWithDelta(335.50, (float) $listed['estimated_total'], 0.01);

        // Load template into cart
        $loadRes = $this->app->handle(
            $reqFactory->createServerRequest('POST', "/api/v1/customer/templates/{$templateId}/load")
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $loadRes->getStatusCode());
        $loadBody = json_decode((string) $loadRes->getBody(), true);
        $loadData = $loadBody['data'];

        $this->assertSame('Weekly Kitchen Order', $loadData['template_name']);
        $this->assertSame('Deliver before 07:30 at kitchen gate', $loadData['default_notes']);
        $this->assertCount(2, $loadData['available']);
        $this->assertCount(1, $loadData['adjusted']);
        $this->assertCount(1, $loadData['unavailable']);
        $this->assertEqualsWithDelta(335.50, (float) $loadData['summary']['estimated_total'], 0.01);

        // Verify Phase 20 category metadata is present on loaded items
        foreach (array_merge($loadData['available'], $loadData['adjusted']) as $loadedItem) {
            $this->assertGreaterThan(0, (int) ($loadedItem['category_id'] ?? 0));
            $this->assertNotSame('', (string) ($loadedItem['category_slug'] ?? ''));
            $this->assertNotSame('', (string) ($loadedItem['category_name'] ?? ''));
        }

        // Verify live unit_price on loaded item
        $loadedById = [];
        foreach ($loadData['available'] as $item) {
            $loadedById[(int) $item['product_id']] = $item;
        }
        $this->assertEqualsWithDelta(35.00, (float) $loadedById[$prodKg]['unit_price'], 0.01);
        $this->assertEqualsWithDelta(100.00, (float) $loadedById[$prodWhole]['unit_price'], 0.01);
        $this->assertEqualsWithDelta(1.20, (float) $loadData['adjusted'][0]['suggested_quantity'], 0.01);

        // 9. Create template from past order_id
        $orderId = $this->insertOrderWithItems($this->customerAId, "ORD-TPL-{$suffix}", [
            ['product_id' => $prodKg, 'name' => 'Template Tomatoes', 'unit' => 'kg', 'price' => 20.00, 'qty' => 1.50],
        ], 'Use loading bay 2');

        $fromOrderRes = $this->jsonRequest($reqFactory, $streamFactory, 'POST', '/api/v1/customer/templates', $cookieName, $tokenA, [
            'name' => 'From Past Order',
            'order_id' => $orderId,
        ]);
        $this->assertSame(201, $fromOrderRes->getStatusCode());
        $fromOrderBody = json_decode((string) $fromOrderRes->getBody(), true);
        $fromOrderTplId = (int) ($fromOrderBody['data']['template']['id'] ?? 0);
        $this->createdTemplateIds[] = $fromOrderTplId;
        $this->assertSame('Use loading bay 2', $fromOrderBody['data']['template']['default_notes']);
        // Must use live price (35.00), not historical order snapshot (20.00)
        $this->assertEqualsWithDelta(52.50, (float) $fromOrderBody['data']['template']['estimated_total'], 0.01);

        // 10. PATCH update template (rename, update notes, adjust qty & remove items)
        // First verify duplicate rename returns 409
        $dupRenameRes = $this->jsonRequest($reqFactory, $streamFactory, 'PATCH', "/api/v1/customer/templates/{$fromOrderTplId}", $cookieName, $tokenA, [
            'name' => 'Weekly Kitchen Order',
        ]);
        $this->assertSame(409, $dupRenameRes->getStatusCode());

        $patchRes = $this->jsonRequest($reqFactory, $streamFactory, 'PATCH', "/api/v1/customer/templates/{$templateId}", $cookieName, $tokenA, [
            'name' => 'Monday Prep Basket',
            'default_notes' => 'Call chef on arrival',
            'items' => [
                ['product_id' => $prodKg, 'quantity' => 4.0],
            ],
        ]);
        $this->assertSame(200, $patchRes->getStatusCode());
        $patchBody = json_decode((string) $patchRes->getBody(), true);
        $this->assertSame('Monday Prep Basket', $patchBody['data']['template']['name']);
        $this->assertSame('Call chef on arrival', $patchBody['data']['template']['default_notes']);
        $this->assertSame(1, $patchBody['data']['template']['item_count']);
        $this->assertEqualsWithDelta(140.00, (float) $patchBody['data']['template']['estimated_total'], 0.01);

        // 11. Cross-user 404 isolation
        $crossPatch = $this->jsonRequest($reqFactory, $streamFactory, 'PATCH', "/api/v1/customer/templates/{$templateId}", $cookieName, $tokenB, [
            'name' => 'Hijacked',
        ]);
        $this->assertSame(404, $crossPatch->getStatusCode());

        $crossLoad = $this->app->handle(
            $reqFactory->createServerRequest('POST', "/api/v1/customer/templates/{$templateId}/load")
                ->withCookieParams([$cookieName => $tokenB])
        );
        $this->assertSame(404, $crossLoad->getStatusCode());

        $crossDelete = $this->app->handle(
            $reqFactory->createServerRequest('DELETE', "/api/v1/customer/templates/{$templateId}")
                ->withCookieParams([$cookieName => $tokenB])
        );
        $this->assertSame(404, $crossDelete->getStatusCode());

        $crossFromOrder = $this->jsonRequest($reqFactory, $streamFactory, 'POST', '/api/v1/customer/templates', $cookieName, $tokenB, [
            'name' => 'Stolen Order Template',
            'order_id' => $orderId,
        ]);
        $this->assertSame(404, $crossFromOrder->getStatusCode());

        // 12. DELETE template and verify cascade
        $deleteRes = $this->app->handle(
            $reqFactory->createServerRequest('DELETE', "/api/v1/customer/templates/{$templateId}")
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $deleteRes->getStatusCode());

        $remainingItems = (int) $this->db->query(
            'SELECT COUNT(*) FROM order_template_items WHERE template_id = %i',
            $templateId
        )->fetchSingle();
        $this->assertSame(0, $remainingItems);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function jsonRequest(
        ServerRequestFactory $reqFactory,
        StreamFactory $streamFactory,
        string $method,
        string $uri,
        string $cookieName,
        string $token,
        array $payload
    ): \Psr\Http\Message\ResponseInterface {
        $request = $reqFactory->createServerRequest($method, $uri)
            ->withCookieParams([$cookieName => $token])
            ->withHeader('Content-Type', 'application/json')
            ->withBody($streamFactory->createStream((string) json_encode($payload)));

        return $this->app->handle($request);
    }

    private function insertTestProduct(
        int $categoryId,
        int $unitId,
        string $sku,
        string $slug,
        string $description,
        float $price,
        float $stock,
        int $isActive
    ): int {
        $now = date('Y-m-d H:i:s');
        $this->db->query('INSERT INTO products', [
            'category_id' => $categoryId,
            'unit_id' => $unitId,
            'sku' => $sku,
            'slug' => $slug,
            'description' => $description,
            'image_path' => null,
            'unit_price' => $price,
            'stock_quantity' => $stock,
            'is_active' => $isActive,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = $this->db->getInsertId();
        $this->createdProductIds[] = $id;

        return $id;
    }

    /**
     * @param list<array{product_id: int, name: string, unit: string, price: float, qty: float}> $items
     */
    private function insertOrderWithItems(int $userId, string $orderNumber, array $items, ?string $notes = null): int
    {
        $now = date('Y-m-d H:i:s');
        $total = 0.0;
        foreach ($items as $item) {
            $total += round($item['price'] * $item['qty'], 2);
        }

        $this->db->query('INSERT INTO orders', [
            'order_number' => $orderNumber,
            'user_id' => $userId,
            'status' => 'delivered',
            'total_amount' => round($total, 2),
            'notes' => $notes,
            'ordered_at' => $now,
            'received_at' => $now,
            'delivered_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $orderId = $this->db->getInsertId();
        $this->createdOrderIds[] = $orderId;

        foreach ($items as $item) {
            $this->db->query('INSERT INTO order_items', [
                'order_id' => $orderId,
                'product_id' => $item['product_id'],
                'product_name_snapshot' => $item['name'],
                'unit_name_snapshot' => $item['unit'],
                'unit_price_snapshot' => $item['price'],
                'quantity' => $item['qty'],
                'line_total' => round($item['price'] * $item['qty'], 2),
            ]);
        }

        return $orderId;
    }
}
