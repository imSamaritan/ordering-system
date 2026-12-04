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

final class CustomerAnalyticsAndCsvTest extends TestCase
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
        if ($this->customerAId !== null) {
            $this->db->query('DELETE FROM users WHERE id = %i', $this->customerAId);
        }
        if ($this->customerBId !== null) {
            $this->db->query('DELETE FROM users WHERE id = %i', $this->customerBId);
        }
    }

    public function testAnalyticsPaginationSearchSortingAndCsvExport(): void
    {
        $reqFactory = new ServerRequestFactory();
        $cookieName = $this->authService->getCookieName();

        // 1. Unauthenticated requests rejected with 401
        $this->assertSame(
            401,
            $this->app->handle($reqFactory->createServerRequest('GET', '/api/v1/customer/analytics'))->getStatusCode()
        );
        $this->assertSame(
            401,
            $this->app->handle($reqFactory->createServerRequest('GET', '/api/v1/customer/reports/csv'))->getStatusCode()
        );

        // 2. Supplier role rejected with 403
        $supplier = $this->db->query('SELECT * FROM users WHERE role = %s LIMIT 1', 'supplier')->fetch();
        $this->assertNotNull($supplier);
        $supplierToken = $this->authService->issueToken([
            'id' => (int) $supplier['id'],
            'role' => 'supplier',
            'email' => (string) $supplier['email'],
        ]);

        $this->assertSame(
            403,
            $this->app->handle(
                $reqFactory->createServerRequest('GET', '/api/v1/customer/analytics')
                    ->withCookieParams([$cookieName => $supplierToken])
            )->getStatusCode()
        );
        $this->assertSame(
            403,
            $this->app->handle(
                $reqFactory->createServerRequest('GET', '/api/v1/customer/reports/csv')
                    ->withCookieParams([$cookieName => $supplierToken])
            )->getStatusCode()
        );

        // 3. Create two verified buyers and two test products across different categories
        $now = date('Y-m-d H:i:s');
        $suffix = bin2hex(random_bytes(4));

        $this->db->query('INSERT INTO users', [
            'role' => 'company',
            'company_name' => 'Green Kitchen Co',
            'contact_name' => 'Thabo Mokoena',
            'email' => "phpunit-analytics-a-{$suffix}@example.co.za",
            'phone' => '+27 82 555 0711',
            'location' => 'Cape Town',
            'password_hash' => password_hash('Analytics#2026', PASSWORD_DEFAULT),
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->customerAId = (int) $this->db->getInsertId();

        $this->db->query('INSERT INTO users', [
            'role' => 'customer',
            'company_name' => null,
            'contact_name' => 'Other Buyer',
            'email' => "phpunit-analytics-b-{$suffix}@example.co.za",
            'phone' => '+27 82 555 0712',
            'location' => 'Durban',
            'password_hash' => password_hash('Analytics#2026', PASSWORD_DEFAULT),
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->customerBId = (int) $this->db->getInsertId();

        $tokenA = $this->authService->issueToken([
            'id' => $this->customerAId,
            'role' => 'company',
            'email' => "phpunit-analytics-a-{$suffix}@example.co.za",
        ]);
        $tokenB = $this->authService->issueToken([
            'id' => $this->customerBId,
            'role' => 'customer',
            'email' => "phpunit-analytics-b-{$suffix}@example.co.za",
        ]);

        $categories = $this->db->query('SELECT id, slug FROM categories ORDER BY id ASC LIMIT 2')->fetchAll();
        $this->assertCount(2, $categories);
        $cat1Id = (int) $categories[0]['id'];
        $cat2Id = (int) $categories[1]['id'];
        $kgUnit = $this->db->query('SELECT id FROM units WHERE allow_decimal = 1 LIMIT 1')->fetch();
        $this->assertNotNull($kgUnit);
        $unitId = (int) $kgUnit['id'];

        $this->db->query('INSERT INTO products', [
            'category_id' => $cat1Id,
            'unit_id' => $unitId,
            'sku' => "AN-1-{$suffix}",
            'slug' => "an-mango-{$suffix}",
            'description' => "Golden Mango {$suffix}",
            'image_path' => null,
            'unit_price' => 50.00,
            'stock_quantity' => 100.00,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $prod1Id = (int) $this->db->getInsertId();
        $this->createdProductIds[] = $prod1Id;

        $this->db->query('INSERT INTO products', [
            'category_id' => $cat2Id,
            'unit_id' => $unitId,
            'sku' => "AN-2-{$suffix}",
            'slug' => "an-basil-{$suffix}",
            'description' => "Sweet Basil {$suffix}",
            'image_path' => null,
            'unit_price' => 25.00,
            'stock_quantity' => 100.00,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $prod2Id = (int) $this->db->getInsertId();
        $this->createdProductIds[] = $prod2Id;

        // Seed 4 orders for Customer A:
        // Order 1: delivered, 300.00 (Golden Mango x4 = 200, Sweet Basil x4 = 100), formula-like PO & comma note
        $order1Id = $this->insertOrder($this->customerAId, "ORD-AN1-{$suffix}", 'delivered', 300.00, '=SUM(A1:A2)', 'Gate 4, "North" entrance', $now);
        $this->insertOrderItem($order1Id, $prod1Id, "Golden Mango {$suffix}", 'kg', 50.00, 4.0, 200.00);
        $this->insertOrderItem($order1Id, $prod2Id, "Sweet Basil {$suffix}", 'kg', 25.00, 4.0, 100.00);

        // Order 2: pending (open), 150.00 (Golden Mango x3 = 150)
        $order2Id = $this->insertOrder($this->customerAId, "ORD-AN2-{$suffix}", 'pending', 150.00, 'PO-OPEN-2', 'Morning drop', date('Y-m-d H:i:s', strtotime('-1 day')));
        $this->insertOrderItem($order2Id, $prod1Id, "Golden Mango {$suffix}", 'kg', 50.00, 3.0, 150.00);

        // Order 3: declined, 500.00 (should be excluded from analytics)
        $order3Id = $this->insertOrder($this->customerAId, "ORD-AN3-{$suffix}", 'declined', 500.00, 'PO-DEC-3', null, date('Y-m-d H:i:s', strtotime('-2 days')));
        $this->insertOrderItem($order3Id, $prod2Id, "Sweet Basil {$suffix}", 'kg', 25.00, 20.0, 500.00);

        // Order 4: cancelled, 400.00 (should be excluded from analytics)
        $order4Id = $this->insertOrder($this->customerAId, "ORD-AN4-{$suffix}", 'cancelled', 400.00, 'PO-CAN-4', null, date('Y-m-d H:i:s', strtotime('-3 days')));
        $this->insertOrderItem($order4Id, $prod2Id, "Sweet Basil {$suffix}", 'kg', 25.00, 16.0, 400.00);

        // 4. Validation errors return 422
        $badAnalytics = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/analytics')
                ->withQueryParams(['timeframe' => '3y'])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(422, $badAnalytics->getStatusCode());

        $badSort = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/orders')
                ->withQueryParams(['sort_by' => 'invalid_col'])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(422, $badSort->getStatusCode());

        $badCsvDetail = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/reports/csv')
                ->withQueryParams(['detail' => 'unknown'])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(422, $badCsvDetail->getStatusCode());

        // 5. Test product_search, sorting, and pagination on GET /api/v1/customer/orders
        $searchResp = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/orders')
                ->withQueryParams(['product_search' => "Golden Mango {$suffix}"])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $searchResp->getStatusCode());
        $searchBody = json_decode((string) $searchResp->getBody(), true);
        $this->assertCount(2, $searchBody['data']['orders']);
        // Order 1 has 2 items; product_search EXISTS must not shrink item_count to 1
        $order1Row = null;
        foreach ($searchBody['data']['orders'] as $row) {
            if ((int) $row['id'] === $order1Id) {
                $order1Row = $row;
            }
        }
        $this->assertNotNull($order1Row);
        $this->assertSame(2, (int) $order1Row['item_count']);

        // Pagination + sort_by=total_amount DESC (4 orders total -> 2 per page)
        $page1Resp = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/orders')
                ->withQueryParams([
                    'sort_by' => 'total_amount',
                    'sort_dir' => 'desc',
                    'page' => '1',
                    'per_page' => '2',
                ])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $page1Resp->getStatusCode());
        $page1Body = json_decode((string) $page1Resp->getBody(), true);
        $this->assertCount(2, $page1Body['data']['orders']);
        $this->assertSame(500.0, (float) $page1Body['data']['orders'][0]['total_amount']);
        $this->assertSame(400.0, (float) $page1Body['data']['orders'][1]['total_amount']);
        // Summary reflects ALL 4 matching orders, not just page 1
        $this->assertSame(4, (int) $page1Body['data']['summary']['count']);
        $this->assertSame(450.0, (float) $page1Body['data']['summary']['total_spend']);
        $this->assertSame(2, (int) $page1Body['data']['pagination']['total_pages']);
        $this->assertSame(4, (int) $page1Body['data']['pagination']['total']);
        $this->assertTrue((bool) $page1Body['data']['pagination']['paginated']);
        $this->assertSame(4, (int) $page1Body['data']['status_counts']['all']);
        $this->assertSame(1, (int) $page1Body['data']['status_counts']['open']);
        $this->assertSame(1, (int) $page1Body['data']['status_counts']['delivered']);
        $this->assertSame(1, (int) $page1Body['data']['status_counts']['declined']);
        $this->assertSame(1, (int) $page1Body['data']['status_counts']['cancelled']);

        // Status filter status=open returns only open orders while preserving status_counts across all statuses
        $openOrdersResp = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/orders')
                ->withQueryParams(['status' => 'open', 'page' => '1', 'per_page' => '10'])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $openOrdersResp->getStatusCode());
        $openOrdersBody = json_decode((string) $openOrdersResp->getBody(), true);
        $this->assertCount(1, $openOrdersBody['data']['orders']);
        $this->assertSame('pending', $openOrdersBody['data']['orders'][0]['status']);
        $this->assertSame(4, (int) $openOrdersBody['data']['status_counts']['all']);
        $this->assertSame(1, (int) $openOrdersBody['data']['status_counts']['open']);
        $this->assertSame(1, (int) $openOrdersBody['data']['status_counts']['delivered']);

        // CSV export also supports status=open
        $openCsvResp = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/reports/csv')
                ->withQueryParams(['status' => 'open', 'detail' => 'summary'])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $openCsvResp->getStatusCode());
        $openCsvBody = (string) $openCsvResp->getBody();
        $this->assertStringContainsString("ORD-AN2-{$suffix}", $openCsvBody);
        $this->assertStringNotContainsString("ORD-AN1-{$suffix}", $openCsvBody);

        // 6. Test GET /api/v1/customer/analytics (6m, 12m, all + tenant isolation)
        $analytics6m = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/analytics')
                ->withQueryParams(['timeframe' => '6m'])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $analytics6m->getStatusCode());
        $anBody = json_decode((string) $analytics6m->getBody(), true);
        $anData = $anBody['data'];

        $this->assertSame('6m', $anData['timeframe']);
        $this->assertCount(6, $anData['monthly_trend']);
        // Declined (500) & Cancelled (400) excluded: active = 300 (delivered) + 150 (open) = 450
        $this->assertSame(450.0, (float) $anData['totals']['total_spend']);
        $this->assertSame(300.0, (float) $anData['totals']['delivered_spend']);
        $this->assertSame(150.0, (float) $anData['totals']['open_spend']);
        $this->assertSame(2, (int) $anData['totals']['order_count']);
        $this->assertSame(225.0, (float) $anData['totals']['average_order_value']);

        // Top products ranked by ZAR spend: Golden Mango (350.00) #1, Sweet Basil (100.00) #2
        $this->assertCount(2, $anData['top_products']);
        $this->assertSame($prod1Id, (int) $anData['top_products'][0]['product_id']);
        $this->assertSame(350.0, (float) $anData['top_products'][0]['total_spend']);
        $this->assertSame(2, (int) $anData['top_products'][0]['order_count']);
        $this->assertTrue((bool) $anData['top_products'][0]['can_add_to_cart']);
        $this->assertSame($prod2Id, (int) $anData['top_products'][1]['product_id']);
        $this->assertSame(100.0, (float) $anData['top_products'][1]['total_spend']);

        // 12m returns 12 monthly buckets
        $analytics12m = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/analytics')
                ->withQueryParams(['timeframe' => '12m'])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $analytics12m->getStatusCode());
        $an12Data = json_decode((string) $analytics12m->getBody(), true)['data'];
        $this->assertCount(12, $an12Data['monthly_trend']);

        // Tenant isolation: Customer B sees zero active orders
        $analyticsB = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/analytics')
                ->withCookieParams([$cookieName => $tokenB])
        );
        $this->assertSame(200, $analyticsB->getStatusCode());
        $anBData = json_decode((string) $analyticsB->getBody(), true)['data'];
        $this->assertSame(0.0, (float) $anBData['totals']['total_spend']);
        $this->assertSame([], $anBData['top_products']);

        // 7. Test CSV export (summary + formula sanitization + RFC 4180 quoting + line-item detail)
        $csvSummaryResp = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/reports/csv')
                ->withQueryParams(['order_ids' => (string) $order1Id])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $csvSummaryResp->getStatusCode());
        $this->assertStringContainsString('text/csv', $csvSummaryResp->getHeaderLine('Content-Type'));
        $csvSummary = (string) $csvSummaryResp->getBody();
        // UTF-8 BOM present
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvSummary);
        // Formula injection sanitized on PO #
        $this->assertStringContainsString("'=SUM(A1:A2)", $csvSummary);
        // RFC 4180 escaped quotes & comma field
        $this->assertStringContainsString('"Gate 4, ""North"" entrance"', $csvSummary);
        $this->assertStringContainsString("\r\n", $csvSummary);

        $csvItemsResp = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/reports/csv')
                ->withQueryParams(['detail' => 'items', 'order_ids' => (string) $order1Id])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $csvItemsResp->getStatusCode());
        $csvItems = (string) $csvItemsResp->getBody();
        $this->assertStringContainsString('Product,Unit,Quantity,Unit Price (ZAR),Line Total (ZAR),Order Total (ZAR)', $csvItems);
        $this->assertStringContainsString("Golden Mango {$suffix}", $csvItems);
        $this->assertStringContainsString("Sweet Basil {$suffix}", $csvItems);
    }

    private function insertOrder(
        int $userId,
        string $orderNumber,
        string $status,
        float $totalAmount,
        ?string $poNumber,
        ?string $notes,
        string $orderedAt
    ): int {
        $this->db->query('INSERT INTO orders', [
            'order_number' => $orderNumber,
            'user_id' => $userId,
            'status' => $status,
            'total_amount' => $totalAmount,
            'notes' => $notes,
            'po_number' => $poNumber,
            'requested_delivery_date' => null,
            'ordered_at' => $orderedAt,
            'received_at' => $status === 'delivered' ? $orderedAt : null,
            'delivered_at' => $status === 'delivered' ? $orderedAt : null,
            'cancelled_at' => $status === 'cancelled' ? $orderedAt : null,
        ]);
        $id = (int) $this->db->getInsertId();
        $this->createdOrderIds[] = $id;
        return $id;
    }

    private function insertOrderItem(
        int $orderId,
        int $productId,
        string $name,
        string $unitName,
        float $unitPrice,
        float $quantity,
        float $lineTotal
    ): void {
        $this->db->query('INSERT INTO order_items', [
            'order_id' => $orderId,
            'product_id' => $productId,
            'product_name_snapshot' => $name,
            'unit_name_snapshot' => $unitName,
            'unit_price_snapshot' => $unitPrice,
            'quantity' => $quantity,
            'line_total' => $lineTotal,
        ]);
    }
}
