<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Services\AuthService;
use App\Services\PdfReportService;
use DI\ContainerBuilder;
use Dibi\Connection;
use Dotenv\Dotenv;
use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

final class DeliveryDateAndPoNumberTest extends TestCase
{
    private App $app;
    private Connection $db;
    private AuthService $authService;
    private PdfReportService $pdfReportService;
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
        $this->pdfReportService = $container->get(PdfReportService::class);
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

    public function testPoNumberAndDeliveryDateLifecycleEndToEnd(): void
    {
        $reqFactory = new ServerRequestFactory();
        $streamFactory = new StreamFactory();
        $cookieName = $this->authService->getCookieName();

        // 1. Unauthenticated /details PATCH returns 401
        $unauthDetails = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', '/api/v1/customer/orders/1/details')
        );
        $this->assertSame(401, $unauthDetails->getStatusCode());

        // 2. Supplier role rejected on /details PATCH with 403
        $supplier = $this->db->query('SELECT * FROM users WHERE role = %s LIMIT 1', 'supplier')->fetch();
        $this->assertNotNull($supplier);
        $supplierToken = $this->authService->issueToken([
            'id' => (int) $supplier['id'],
            'role' => 'supplier',
            'email' => (string) $supplier['email'],
        ]);

        $supplierDetails = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', '/api/v1/customer/orders/1/details')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(403, $supplierDetails->getStatusCode());

        // 3. Create two verified buyer accounts and a test product
        $now = date('Y-m-d H:i:s');
        $suffix = bin2hex(random_bytes(4));

        $this->db->query('INSERT INTO users', [
            'role' => 'company',
            'company_name' => 'Harvest Bistro',
            'contact_name' => 'Lindiwe Ndlovu',
            'email' => "phpunit-po-a-{$suffix}@example.co.za",
            'phone' => '+27 82 555 0611',
            'location' => 'Johannesburg',
            'password_hash' => password_hash('PoPass#2026', PASSWORD_DEFAULT),
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->customerAId = $this->db->getInsertId();

        $this->db->query('INSERT INTO users', [
            'role' => 'customer',
            'company_name' => null,
            'contact_name' => 'Other Buyer',
            'email' => "phpunit-po-b-{$suffix}@example.co.za",
            'phone' => '+27 82 555 0612',
            'location' => 'Cape Town',
            'password_hash' => password_hash('PoPass#2026', PASSWORD_DEFAULT),
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->customerBId = $this->db->getInsertId();

        $tokenA = $this->authService->issueToken([
            'id' => $this->customerAId,
            'role' => 'company',
            'email' => "phpunit-po-a-{$suffix}@example.co.za",
        ]);
        $tokenB = $this->authService->issueToken([
            'id' => $this->customerBId,
            'role' => 'customer',
            'email' => "phpunit-po-b-{$suffix}@example.co.za",
        ]);

        $categoryId = (int) $this->db->query('SELECT id FROM categories ORDER BY id ASC LIMIT 1')->fetchSingle();
        $kgUnitId = (int) $this->db->query('SELECT id FROM units WHERE name = %s LIMIT 1', 'kg')->fetchSingle();

        $this->db->query('INSERT INTO products', [
            'category_id' => $categoryId,
            'unit_id' => $kgUnitId,
            'sku' => 'TEST-PO-' . strtoupper($suffix),
            'slug' => 'test-po-product-' . $suffix,
            'description' => 'Test Baby Spinach',
            'image_path' => null,
            'unit_price' => '45.00',
            'stock_quantity' => '50.00',
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = $this->db->getInsertId();
        $this->createdProductIds[] = $productId;

        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $nextWeek = date('Y-m-d', strtotime('+7 days'));

        // 4. Reject past delivery date (422)
        $pastDateRes = $this->app->handle(
            $reqFactory->createServerRequest('POST', '/api/v1/orders')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $tokenA])
                ->withBody($streamFactory->createStream(json_encode([
                    'items' => [['product_id' => $productId, 'quantity' => 1.0]],
                    'requested_delivery_date' => $yesterday,
                ], JSON_THROW_ON_ERROR)))
        );
        $this->assertSame(422, $pastDateRes->getStatusCode());

        // 5. Reject invalid calendar date (422)
        $badDateRes = $this->app->handle(
            $reqFactory->createServerRequest('POST', '/api/v1/orders')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $tokenA])
                ->withBody($streamFactory->createStream(json_encode([
                    'items' => [['product_id' => $productId, 'quantity' => 1.0]],
                    'requested_delivery_date' => '2026-02-31',
                ], JSON_THROW_ON_ERROR)))
        );
        $this->assertSame(422, $badDateRes->getStatusCode());

        // 6. Reject PO # exceeding 64 characters (422)
        $longPoRes = $this->app->handle(
            $reqFactory->createServerRequest('POST', '/api/v1/orders')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $tokenA])
                ->withBody($streamFactory->createStream(json_encode([
                    'items' => [['product_id' => $productId, 'quantity' => 1.0]],
                    'po_number' => str_repeat('P', 65),
                ], JSON_THROW_ON_ERROR)))
        );
        $this->assertSame(422, $longPoRes->getStatusCode());

        // 7. Allow today's date + PO # at checkout (201)
        $poToday = "PO-TODAY-{$suffix}";
        $order1Res = $this->app->handle(
            $reqFactory->createServerRequest('POST', '/api/v1/orders')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $tokenA])
                ->withBody($streamFactory->createStream(json_encode([
                    'items' => [['product_id' => $productId, 'quantity' => 2.0]],
                    'notes' => 'Deliver to kitchen dock',
                    'po_number' => "  {$poToday}  ",
                    'requested_delivery_date' => $today,
                ], JSON_THROW_ON_ERROR)))
        );
        $this->assertSame(201, $order1Res->getStatusCode());
        $order1Body = json_decode((string) $order1Res->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $order1 = $order1Body['data']['order'];
        $order1Id = (int) $order1['id'];
        $this->createdOrderIds[] = $order1Id;
        $this->assertSame($poToday, $order1['po_number']);
        $this->assertSame($today, $order1['requested_delivery_date']);

        // 8. Second order without PO # or delivery date (201, nulls)
        $order2Res = $this->app->handle(
            $reqFactory->createServerRequest('POST', '/api/v1/orders')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $tokenA])
                ->withBody($streamFactory->createStream(json_encode([
                    'items' => [['product_id' => $productId, 'quantity' => 1.0]],
                ], JSON_THROW_ON_ERROR)))
        );
        $this->assertSame(201, $order2Res->getStatusCode());
        $order2Body = json_decode((string) $order2Res->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $order2Id = (int) $order2Body['data']['order']['id'];
        $this->createdOrderIds[] = $order2Id;
        $this->assertNull($order2Body['data']['order']['po_number']);
        $this->assertNull($order2Body['data']['order']['requested_delivery_date']);

        // 9. Dedicated PO # filter on customer orders & supplier company orders
        $filteredCustRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/orders')
                ->withQueryParams(['po_number' => $poToday])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $filteredCustRes->getStatusCode());
        $filteredCustBody = json_decode((string) $filteredCustRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $filteredCustBody['data']['orders']);
        $this->assertSame($order1Id, (int) $filteredCustBody['data']['orders'][0]['id']);
        $this->assertSame($poToday, $filteredCustBody['data']['filters']['po_number']);

        $filteredSuppRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/companies/{$this->customerAId}/orders")
                ->withQueryParams(['po_number' => $poToday])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $filteredSuppRes->getStatusCode());
        $filteredSuppBody = json_decode((string) $filteredSuppRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $filteredSuppBody['data']['orders']);
        $this->assertSame($poToday, $filteredSuppBody['data']['orders'][0]['po_number']);

        // 10. Cross-user edit attempt returns 404
        $crossUserEdit = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', "/api/v1/customer/orders/{$order1Id}/details")
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $tokenB])
                ->withBody($streamFactory->createStream(json_encode([
                    'po_number' => 'HACKED-PO',
                ], JSON_THROW_ON_ERROR)))
        );
        $this->assertSame(404, $crossUserEdit->getStatusCode());

        // 11. Buyer edits PO #, requested delivery date, and notes while pending (200)
        $updatedPo = "PO-UPDATED-{$suffix}";
        $editPendingRes = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', "/api/v1/customer/orders/{$order1Id}/details")
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $tokenA])
                ->withBody($streamFactory->createStream(json_encode([
                    'po_number' => $updatedPo,
                    'requested_delivery_date' => $nextWeek,
                    'notes' => 'Updated gate instructions',
                ], JSON_THROW_ON_ERROR)))
        );
        $this->assertSame(200, $editPendingRes->getStatusCode());
        $editPendingBody = json_decode((string) $editPendingRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($updatedPo, $editPendingBody['data']['order']['po_number']);
        $this->assertSame($nextWeek, $editPendingBody['data']['order']['requested_delivery_date']);
        $this->assertSame('Updated gate instructions', $editPendingBody['data']['order']['notes']);

        // 12. Supplier transitions order to 'received' -> buyer edit must now fail (422)
        $transitionRes = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', "/api/v1/supplier/orders/{$order1Id}/status")
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $supplierToken])
                ->withBody($streamFactory->createStream(json_encode([
                    'status' => 'received',
                    'note' => 'Order accepted for packing.',
                ], JSON_THROW_ON_ERROR)))
        );
        $this->assertSame(200, $transitionRes->getStatusCode());

        $editAfterReceivedRes = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', "/api/v1/customer/orders/{$order1Id}/details")
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $tokenA])
                ->withBody($streamFactory->createStream(json_encode([
                    'po_number' => 'LATE-PO',
                ], JSON_THROW_ON_ERROR)))
        );
        $this->assertSame(422, $editAfterReceivedRes->getStatusCode());

        // 13. PDF HTML & PDF endpoint include PO # and Requested Delivery Date
        $pdfHtml = $this->pdfReportService->renderCustomerStatementHtml(
            [
                'company_name' => 'Harvest Bistro',
                'contact_name' => 'Lindiwe Ndlovu',
                'email' => "phpunit-po-a-{$suffix}@example.co.za",
            ],
            [$editPendingBody['data']['order']],
            ['po_number' => $updatedPo]
        );
        $this->assertStringContainsString($updatedPo, $pdfHtml);
        $this->assertStringContainsString($nextWeek, $pdfHtml);
        $this->assertStringContainsString('PO # Filter:', $pdfHtml);

        $pdfRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/reports/pdf')
                ->withQueryParams(['po_number' => $updatedPo, 'status' => 'all'])
                ->withCookieParams([$cookieName => $tokenA])
        );
        $this->assertSame(200, $pdfRes->getStatusCode());
        $this->assertSame('application/pdf', $pdfRes->getHeaderLine('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfRes->getBody());
    }
}
