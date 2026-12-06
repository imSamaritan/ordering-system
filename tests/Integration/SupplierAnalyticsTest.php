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

final class SupplierAnalyticsTest extends TestCase
{
    private App $app;
    private Connection $db;
    private AuthService $authService;
    /** @var list<int> */
    private array $createdUserIds = [];
    /** @var list<int> */
    private array $createdProductIds = [];
    /** @var list<int> */
    private array $createdOrderIds = [];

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
            $this->db->query('DELETE FROM email_logs WHERE order_id = %i', $orderId);
            $this->db->query('DELETE FROM orders WHERE id = %i', $orderId);
        }
        foreach ($this->createdProductIds as $productId) {
            $this->db->query('DELETE FROM products WHERE id = %i', $productId);
        }
        foreach ($this->createdUserIds as $userId) {
            $this->db->query('DELETE FROM users WHERE id = %i', $userId);
        }
    }

    public function testSupplierAnalyticsEndpointSecurityTimeframesAndAggregations(): void
    {
        $reqFactory = new ServerRequestFactory();
        $cookieName = $this->authService->getCookieName();

        // 1. Unauthenticated request rejected with 401
        $unauthRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/analytics')
        );
        $this->assertSame(401, $unauthRes->getStatusCode());

        // 2. Non-supplier (customer / company) rejected with 403
        $now = date('Y-m-d H:i:s');
        $suffix = bin2hex(random_bytes(4));

        $buyerAId = $this->createBuyer(
            'company',
            "Titan Kitchen {$suffix}",
            'Naledi Dlamini',
            "phpunit-sup-an-a-{$suffix}@example.co.za",
            'Johannesburg',
            $now
        );
        $buyerBId = $this->createBuyer(
            'customer',
            null,
            "Retail Buyer {$suffix}",
            "phpunit-sup-an-b-{$suffix}@example.co.za",
            'Cape Town',
            $now
        );

        $customerToken = $this->authService->issueToken([
            'id' => $buyerAId,
            'role' => 'company',
            'email' => "phpunit-sup-an-a-{$suffix}@example.co.za",
        ]);
        $forbiddenRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/analytics')
                ->withCookieParams([$cookieName => $customerToken])
        );
        $this->assertSame(403, $forbiddenRes->getStatusCode());

        // 3. Supplier auth & invalid timeframe validation
        $supplier = $this->db->query('SELECT * FROM users WHERE role = %s LIMIT 1', 'supplier')->fetch();
        $this->assertNotNull($supplier);
        $supplierToken = $this->authService->issueToken([
            'id' => (int) $supplier['id'],
            'role' => 'supplier',
            'email' => (string) $supplier['email'],
        ]);

        $invalidTfRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/analytics')
                ->withQueryParams(['timeframe' => '99y'])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(422, $invalidTfRes->getStatusCode());
        $invalidTfBody = json_decode((string) $invalidTfRes->getBody(), true);
        $this->assertFalse($invalidTfBody['success']);
        $this->assertArrayHasKey('timeframe', $invalidTfBody['errors']);

        // 4. Insights tab view renders cleanly for supplier
        $viewRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/supplier')
                ->withQueryParams(['tab' => 'insights'])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $viewRes->getStatusCode());
        $viewHtml = (string) $viewRes->getBody();
        $this->assertStringContainsString("supplierDashboardPage('insights')", $viewHtml);
        $this->assertStringContainsString('data-supplier-insights-panel="true"', $viewHtml);

        // 5. Capture baseline analytics before inserting test fixtures
        $baseline6m = $this->fetchAnalytics($reqFactory, $cookieName, $supplierToken, '6m');
        $baselineAll = $this->fetchAnalytics($reqFactory, $cookieName, $supplierToken, 'all');

        // 6. Create test products (one low-stock active, one healthy-stock active, one inactive low-stock)
        $categories = $this->db->query('SELECT id, slug FROM categories ORDER BY id ASC LIMIT 2')->fetchAll();
        $this->assertCount(2, $categories);
        $cat1Id = (int) $categories[0]['id'];
        $cat2Id = (int) $categories[1]['id'];

        $kgUnit = $this->db->query('SELECT id, name FROM units WHERE allow_decimal = 1 LIMIT 1')->fetch();
        $this->assertNotNull($kgUnit);
        $unitId = (int) $kgUnit['id'];
        $unitName = (string) $kgUnit['name'];

        $lowStockProductId = $this->createProduct(
            $cat1Id,
            $unitId,
            "SA-LOW-{$suffix}",
            "sa-low-mango-{$suffix}",
            "Ultra Rare Mango {$suffix}",
            5000.00,
            4.50,
            1,
            $now
        );
        $healthyProductId = $this->createProduct(
            $cat2Id,
            $unitId,
            "SA-OK-{$suffix}",
            "sa-ok-truffle-{$suffix}",
            "Premium Truffle Box {$suffix}",
            8000.00,
            50.00,
            1,
            $now
        );
        $inactiveLowProductId = $this->createProduct(
            $cat1Id,
            $unitId,
            "SA-INACT-{$suffix}",
            "sa-inact-fig-{$suffix}",
            "Inactive Fig {$suffix}",
            1000.00,
            2.00,
            0,
            $now
        );

        // 7. Insert test orders across statuses & dates:
        //    - Delivered (current month, Buyer A): 1 x 8000 + 2 x 5000 = 18000.00
        $deliveredOrderId = $this->createOrder(
            $buyerAId,
            "ORD-SA-DEL-{$suffix}",
            'delivered',
            18000.00,
            $now,
            [
                ['product_id' => $healthyProductId, 'name' => "Premium Truffle Box {$suffix}", 'unit' => $unitName, 'qty' => 1.0, 'price' => 8000.00],
                ['product_id' => $lowStockProductId, 'name' => "Ultra Rare Mango {$suffix}", 'unit' => $unitName, 'qty' => 2.0, 'price' => 5000.00],
            ]
        );
        $this->assertGreaterThan(0, $deliveredOrderId);

        //    - Open / in_progress (current month, Buyer B): 1 x 5000 + 1 x 1000 (inactive product) = 6000.00
        $openOrderId = $this->createOrder(
            $buyerBId,
            "ORD-SA-OPEN-{$suffix}",
            'in_progress',
            6000.00,
            $now,
            [
                ['product_id' => $lowStockProductId, 'name' => "Ultra Rare Mango {$suffix}", 'unit' => $unitName, 'qty' => 1.0, 'price' => 5000.00],
                ['product_id' => $inactiveLowProductId, 'name' => "Inactive Fig {$suffix}", 'unit' => $unitName, 'qty' => 1.0, 'price' => 1000.00],
            ]
        );
        $this->assertGreaterThan(0, $openOrderId);

        //    - Declined (current month, Buyer B): 9999.00 — excluded from active revenue
        $this->createOrder(
            $buyerBId,
            "ORD-SA-DEC-{$suffix}",
            'declined',
            9999.00,
            $now,
            [
                ['product_id' => $healthyProductId, 'name' => "Premium Truffle Box {$suffix}", 'unit' => $unitName, 'qty' => 1.0, 'price' => 9999.00],
            ]
        );

        //    - Cancelled (current month, Buyer B): 7777.00 — excluded from active revenue
        $this->createOrder(
            $buyerBId,
            "ORD-SA-CAN-{$suffix}",
            'cancelled',
            7777.00,
            $now,
            [
                ['product_id' => $healthyProductId, 'name' => "Premium Truffle Box {$suffix}", 'unit' => $unitName, 'qty' => 1.0, 'price' => 7777.00],
            ]
        );

        //    - Historical delivered order (18 months ago, Buyer A): 4000.00 — excluded from 6m/12m, included in all
        $oldDate = (new \DateTimeImmutable('first day of this month 10:00:00'))->modify('-18 months')->format('Y-m-d H:i:s');
        $this->createOrder(
            $buyerAId,
            "ORD-SA-OLD-{$suffix}",
            'delivered',
            4000.00,
            $oldDate,
            [
                ['product_id' => $healthyProductId, 'name' => "Premium Truffle Box {$suffix}", 'unit' => $unitName, 'qty' => 0.5, 'price' => 8000.00],
            ]
        );

        // 8. Verify 6m analytics deltas & structures
        $after6m = $this->fetchAnalytics($reqFactory, $cookieName, $supplierToken, '6m');
        $this->assertSame('6m', $after6m['timeframe']);
        $this->assertCount(6, $after6m['monthly_trend']);

        $this->assertEqualsWithDelta(
            $baseline6m['totals']['active_revenue'] + 24000.00,
            $after6m['totals']['active_revenue'],
            0.01
        );
        $this->assertEqualsWithDelta(
            $baseline6m['totals']['delivered_revenue'] + 18000.00,
            $after6m['totals']['delivered_revenue'],
            0.01
        );
        $this->assertEqualsWithDelta(
            $baseline6m['totals']['open_revenue'] + 6000.00,
            $after6m['totals']['open_revenue'],
            0.01
        );
        $this->assertSame($baseline6m['totals']['active_order_count'] + 2, $after6m['totals']['active_order_count']);
        $this->assertSame($baseline6m['totals']['delivered_order_count'] + 1, $after6m['totals']['delivered_order_count']);
        $this->assertSame($baseline6m['totals']['open_order_count'] + 1, $after6m['totals']['open_order_count']);
        $this->assertSame($baseline6m['totals']['declined_order_count'] + 1, $after6m['totals']['declined_order_count']);
        $this->assertSame($baseline6m['totals']['cancelled_order_count'] + 1, $after6m['totals']['cancelled_order_count']);
        $this->assertSame($baseline6m['totals']['total_order_count'] + 4, $after6m['totals']['total_order_count']);

        $expectedFulfillment = round(($after6m['totals']['delivered_order_count'] / $after6m['totals']['total_order_count']) * 100, 1);
        $expectedCancelDecline = round(
            (($after6m['totals']['declined_order_count'] + $after6m['totals']['cancelled_order_count']) / $after6m['totals']['total_order_count']) * 100,
            1
        );
        $this->assertEqualsWithDelta($expectedFulfillment, $after6m['totals']['fulfillment_rate'], 0.01);
        $this->assertEqualsWithDelta($expectedCancelDecline, $after6m['totals']['cancellation_decline_rate'], 0.01);

        // Top products includes our high-revenue products with live stock
        $topProductIds = array_column($after6m['top_products'], 'product_id');
        $this->assertContains($lowStockProductId, $topProductIds);
        $this->assertContains($healthyProductId, $topProductIds);

        // Top buyers includes Buyer A with display_name = company_name
        $topBuyerMap = [];
        foreach ($after6m['top_buyers'] as $buyerRow) {
            $topBuyerMap[(int) $buyerRow['user_id']] = $buyerRow;
        }
        $this->assertArrayHasKey($buyerAId, $topBuyerMap);
        $this->assertSame("Titan Kitchen {$suffix}", $topBuyerMap[$buyerAId]['display_name']);
        $this->assertEqualsWithDelta(18000.00, $topBuyerMap[$buyerAId]['total_revenue'], 0.01);

        // Low-stock demand includes active low-stock product, excludes healthy-stock and inactive products
        $lowStockIds = array_column($after6m['low_stock_demand'], 'product_id');
        $this->assertContains($lowStockProductId, $lowStockIds);
        $this->assertNotContains($healthyProductId, $lowStockIds);
        $this->assertNotContains($inactiveLowProductId, $lowStockIds);

        // 9. Verify 12m returns 12 monthly buckets
        $after12m = $this->fetchAnalytics($reqFactory, $cookieName, $supplierToken, '12m');
        $this->assertSame('12m', $after12m['timeframe']);
        $this->assertCount(12, $after12m['monthly_trend']);

        // 10. Verify 'all' includes the 18-month-old historical order (+4000.00 delivered)
        $afterAll = $this->fetchAnalytics($reqFactory, $cookieName, $supplierToken, 'all');
        $this->assertSame('all', $afterAll['timeframe']);
        $this->assertEqualsWithDelta(
            $baselineAll['totals']['active_revenue'] + 28000.00,
            $afterAll['totals']['active_revenue'],
            0.01
        );
        $this->assertEqualsWithDelta(
            $baselineAll['totals']['delivered_revenue'] + 22000.00,
            $afterAll['totals']['delivered_revenue'],
            0.01
        );
        $this->assertSame($baselineAll['totals']['total_order_count'] + 5, $afterAll['totals']['total_order_count']);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchAnalytics(
        ServerRequestFactory $reqFactory,
        string $cookieName,
        string $supplierToken,
        string $timeframe
    ): array {
        $res = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/analytics')
                ->withQueryParams(['timeframe' => $timeframe])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $res->getStatusCode());
        $body = json_decode((string) $res->getBody(), true);
        $this->assertTrue($body['success']);

        return $body['data'];
    }

    private function createBuyer(
        string $role,
        ?string $companyName,
        string $contactName,
        string $email,
        string $location,
        string $now
    ): int {
        $this->db->query('INSERT INTO users', [
            'role' => $role,
            'company_name' => $companyName,
            'contact_name' => $contactName,
            'email' => $email,
            'phone' => '+27 82 555 0929',
            'location' => $location,
            'password_hash' => password_hash('SupplierAn#2026', PASSWORD_DEFAULT),
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $this->db->getInsertId();
        $this->createdUserIds[] = $id;

        return $id;
    }

    private function createProduct(
        int $categoryId,
        int $unitId,
        string $sku,
        string $slug,
        string $description,
        float $unitPrice,
        float $stockQuantity,
        int $isActive,
        string $now
    ): int {
        $this->db->query('INSERT INTO products', [
            'category_id' => $categoryId,
            'unit_id' => $unitId,
            'sku' => $sku,
            'slug' => $slug,
            'description' => $description,
            'unit_price' => $unitPrice,
            'stock_quantity' => $stockQuantity,
            'is_active' => $isActive,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $this->db->getInsertId();
        $this->createdProductIds[] = $id;

        return $id;
    }

    /**
     * @param list<array{product_id: int, name: string, unit: string, qty: float, price: float}> $items
     */
    private function createOrder(
        int $userId,
        string $orderNumber,
        string $status,
        float $totalAmount,
        string $orderedAt,
        array $items
    ): int {
        $this->db->query('INSERT INTO orders', [
            'order_number' => $orderNumber,
            'user_id' => $userId,
            'status' => $status,
            'total_amount' => $totalAmount,
            'ordered_at' => $orderedAt,
            'delivered_at' => $status === 'delivered' ? $orderedAt : null,
            'cancelled_at' => $status === 'cancelled' ? $orderedAt : null,
            'updated_at' => $orderedAt,
        ]);
        $orderId = (int) $this->db->getInsertId();
        $this->createdOrderIds[] = $orderId;

        foreach ($items as $item) {
            $this->db->query('INSERT INTO order_items', [
                'order_id' => $orderId,
                'product_id' => $item['product_id'],
                'product_name_snapshot' => $item['name'],
                'unit_name_snapshot' => $item['unit'],
                'unit_price_snapshot' => $item['price'],
                'quantity' => $item['qty'],
                'line_total' => round($item['qty'] * $item['price'], 2),
            ]);
        }

        return $orderId;
    }
}
