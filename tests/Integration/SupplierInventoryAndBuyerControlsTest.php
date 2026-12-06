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

final class SupplierInventoryAndBuyerControlsTest extends TestCase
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

    public function testSmartInventoryFiltersSortingCsvAndBuyerAccountControls(): void
    {
        $reqFactory = new ServerRequestFactory();
        $streamFactory = new StreamFactory();
        $cookieName = $this->authService->getCookieName();
        $now = date('Y-m-d H:i:s');
        $suffix = bin2hex(random_bytes(4));

        // 1. Unauthenticated requests rejected with 401
        $this->assertSame(
            401,
            $this->app->handle($reqFactory->createServerRequest('GET', '/api/v1/supplier/products/csv'))->getStatusCode()
        );
        $this->assertSame(
            401,
            $this->app->handle($reqFactory->createServerRequest('PATCH', '/api/v1/supplier/companies/1/status'))->getStatusCode()
        );

        // 2. Create test buyers (company + customer) and verify 403 for non-supplier
        $companyBuyerId = $this->createBuyer(
            'company',
            "Alpha Fresh Bistro {$suffix}",
            'Sipho Ndlovu',
            "phpunit-p30-co-{$suffix}@example.co.za",
            'Pretoria',
            $now
        );
        $retailBuyerId = $this->createBuyer(
            'customer',
            null,
            "Zanele Retail {$suffix}",
            "phpunit-p30-ret-{$suffix}@example.co.za",
            'Durban',
            $now
        );

        $buyerToken = $this->authService->issueToken([
            'id' => $companyBuyerId,
            'role' => 'company',
            'email' => "phpunit-p30-co-{$suffix}@example.co.za",
        ]);
        $this->assertSame(
            403,
            $this->app->handle(
                $reqFactory->createServerRequest('GET', '/api/v1/supplier/products/csv')
                    ->withCookieParams([$cookieName => $buyerToken])
            )->getStatusCode()
        );
        $this->assertSame(
            403,
            $this->app->handle(
                $reqFactory->createServerRequest('PATCH', "/api/v1/supplier/companies/{$retailBuyerId}/status")
                    ->withHeader('Content-Type', 'application/json')
                    ->withBody($streamFactory->createStream(json_encode(['is_active' => false]) ?: '{}'))
                    ->withCookieParams([$cookieName => $buyerToken])
            )->getStatusCode()
        );

        // 3. Supplier auth
        $supplier = $this->db->query('SELECT * FROM users WHERE role = %s LIMIT 1', 'supplier')->fetch();
        $this->assertNotNull($supplier);
        $supplierId = (int) $supplier['id'];
        $supplierToken = $this->authService->issueToken([
            'id' => $supplierId,
            'role' => 'supplier',
            'email' => (string) $supplier['email'],
        ]);

        // 4. Create 3 test products with distinct stock levels & prices
        $cat = $this->db->query('SELECT id, slug FROM categories ORDER BY id ASC LIMIT 1')->fetch();
        $this->assertNotNull($cat);
        $catId = (int) $cat['id'];
        $unit = $this->db->query('SELECT id FROM units WHERE allow_decimal = 1 LIMIT 1')->fetch();
        $this->assertNotNull($unit);
        $unitId = (int) $unit['id'];

        $healthyId = $this->createProduct($catId, $unitId, "P30-OK-{$suffix}", "p30-ok-{$suffix}", "P30 Healthy {$suffix}", 15.00, 40.00, $now);
        $lowId = $this->createProduct($catId, $unitId, "P30-LOW-{$suffix}", "p30-low-{$suffix}", "P30 Low {$suffix}", 95.00, 6.00, $now);
        $oosId = $this->createProduct($catId, $unitId, "P30-OOS-{$suffix}", "p30-oos-{$suffix}", "=P30 OOS {$suffix}", 250.00, 0.00, $now);

        // 5. Inventory stock_filter & sorting & out_of_stock KPI
        $invalidInvRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/products')
                ->withQueryParams(['stock_filter' => 'bogus'])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(422, $invalidInvRes->getStatusCode());

        $lowRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/products')
                ->withQueryParams([
                    'search' => $suffix,
                    'stock_filter' => 'low_stock',
                    'sort_by' => 'stock_quantity',
                    'sort_dir' => 'asc',
                ])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $lowRes->getStatusCode());
        $lowBody = json_decode((string) $lowRes->getBody(), true);
        $this->assertTrue($lowBody['success']);
        $this->assertSame(3, $lowBody['data']['summary']['total']);
        $this->assertSame(2, $lowBody['data']['summary']['low_stock']);
        $this->assertSame(1, $lowBody['data']['summary']['out_of_stock']);
        $lowIds = array_column($lowBody['data']['products'], 'id');
        $this->assertSame([$oosId, $lowId], $lowIds);

        $priceSortRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/products')
                ->withQueryParams([
                    'search' => $suffix,
                    'sort_by' => 'unit_price',
                    'sort_dir' => 'desc',
                ])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $priceSortBody = json_decode((string) $priceSortRes->getBody(), true);
        $this->assertSame([$oosId, $lowId, $healthyId], array_column($priceSortBody['data']['products'], 'id'));

        // 6. Quick inline price & stock update via PATCH /api/v1/supplier/products/{id}
        $inlineRes = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', "/api/v1/supplier/products/{$lowId}")
                ->withHeader('Content-Type', 'application/json')
                ->withBody($streamFactory->createStream(json_encode([
                    'unit_price' => 112.50,
                    'stock_quantity' => 25.0,
                ]) ?: '{}'))
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $inlineRes->getStatusCode());
        $inlineBody = json_decode((string) $inlineRes->getBody(), true);
        $this->assertEqualsWithDelta(112.50, (float) $inlineBody['data']['product']['unit_price'], 0.01);
        $this->assertEqualsWithDelta(25.0, (float) $inlineBody['data']['product']['stock_quantity'], 0.01);

        // 7. Inventory CSV export with out_of_stock filter + formula sanitization
        $csvRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/products/csv')
                ->withQueryParams([
                    'search' => $suffix,
                    'stock_filter' => 'out_of_stock',
                ])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $csvRes->getStatusCode());
        $this->assertStringContainsString('text/csv', $csvRes->getHeaderLine('Content-Type'));
        $csvBody = (string) $csvRes->getBody();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvBody);
        $this->assertStringContainsString('SKU,Description,Category,Unit,Unit Price (ZAR),Stock Quantity,Stock Level,Status', $csvBody);
        $this->assertStringContainsString("'=P30 OOS {$suffix}", $csvBody);
        $this->assertStringContainsString('Out of Stock', $csvBody);
        $this->assertStringNotContainsString("P30 Healthy {$suffix}", $csvBody);

        // 8. Buyer account filters, sorting, and active/suspended toggle
        $this->db->query('INSERT INTO orders', [
            'order_number' => "ORD-P30-{$suffix}",
            'user_id' => $companyBuyerId,
            'status' => 'pending',
            'total_amount' => 300.00,
            'ordered_at' => $now,
            'updated_at' => $now,
        ]);
        $this->createdOrderIds[] = (int) $this->db->getInsertId();

        $pendingBuyersRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/companies')
                ->withQueryParams([
                    'search' => $suffix,
                    'role' => 'company',
                    'activity' => 'pending',
                    'sort_by' => 'name',
                ])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $pendingBuyersRes->getStatusCode());
        $pendingBuyersBody = json_decode((string) $pendingBuyersRes->getBody(), true);
        $this->assertSame([$companyBuyerId], array_column($pendingBuyersBody['data']['companies'], 'id'));

        // Suspend retail buyer
        $suspendRes = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', "/api/v1/supplier/companies/{$retailBuyerId}/status")
                ->withHeader('Content-Type', 'application/json')
                ->withBody($streamFactory->createStream(json_encode(['is_active' => false]) ?: '{}'))
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $suspendRes->getStatusCode());
        $suspendBody = json_decode((string) $suspendRes->getBody(), true);
        $this->assertFalse($suspendBody['data']['company']['is_active']);

        // Filter activity=inactive finds suspended buyer
        $inactiveRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/companies')
                ->withQueryParams([
                    'search' => $suffix,
                    'activity' => 'inactive',
                ])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $inactiveBody = json_decode((string) $inactiveRes->getBody(), true);
        $this->assertSame([$retailBuyerId], array_column($inactiveBody['data']['companies'], 'id'));

        // Reactivate retail buyer
        $reactivateRes = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', "/api/v1/supplier/companies/{$retailBuyerId}/status")
                ->withHeader('Content-Type', 'application/json')
                ->withBody($streamFactory->createStream(json_encode(['is_active' => true]) ?: '{}'))
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $reactivateRes->getStatusCode());
        $reactivateBody = json_decode((string) $reactivateRes->getBody(), true);
        $this->assertTrue($reactivateBody['data']['company']['is_active']);

        // Cannot suspend a supplier account (scoped strictly to customer/company -> 404)
        $supplierTargetRes = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', "/api/v1/supplier/companies/{$supplierId}/status")
                ->withHeader('Content-Type', 'application/json')
                ->withBody($streamFactory->createStream(json_encode(['is_active' => false]) ?: '{}'))
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(404, $supplierTargetRes->getStatusCode());

        // Missing is_active returns 422
        $missingFlagRes = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', "/api/v1/supplier/companies/{$retailBuyerId}/status")
                ->withHeader('Content-Type', 'application/json')
                ->withBody($streamFactory->createStream('{}'))
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(422, $missingFlagRes->getStatusCode());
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
            'phone' => '+27 82 555 0930',
            'location' => $location,
            'password_hash' => password_hash('Phase30#2026', PASSWORD_DEFAULT),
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
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $this->db->getInsertId();
        $this->createdProductIds[] = $id;

        return $id;
    }
}
