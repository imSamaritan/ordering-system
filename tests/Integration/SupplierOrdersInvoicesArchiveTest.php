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

final class SupplierOrdersInvoicesArchiveTest extends TestCase
{
    private App $app;
    private Connection $db;
    private AuthService $authService;

    /** @var list<int> */
    private array $createdUserIds = [];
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
            $this->db->query('DELETE FROM orders WHERE id = %i', $orderId);
        }
        foreach ($this->createdUserIds as $userId) {
            $this->db->query('DELETE FROM users WHERE id = %i', $userId);
        }
    }

    public function testInvoicesWebRouteAndApiScopesQueueVsInvoices(): void
    {
        $reqFactory = new ServerRequestFactory();
        $cookieName = $this->authService->getCookieName();

        $suffix = bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');

        // 1. Seed a buyer and verify role isolation on /supplier/orders/invoices
        $buyerId = $this->insertBuyer("Karoo Fresh {$suffix}", 'Thabo Ndlovu', "karoo-{$suffix}@example.co.za", $now);
        $buyerToken = $this->authService->issueToken([
            'id' => $buyerId,
            'role' => 'company',
            'email' => "karoo-{$suffix}@example.co.za",
        ]);

        $unauthPage = $this->app->handle($reqFactory->createServerRequest('GET', '/supplier/orders/invoices'));
        $this->assertContains($unauthPage->getStatusCode(), [302, 401]);

        $forbiddenPage = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/supplier/orders/invoices')
                ->withCookieParams([$cookieName => $buyerToken])
        );
        $this->assertSame(403, $forbiddenPage->getStatusCode());

        // 2. Authenticate as seeded supplier and verify web route + tab persistence
        $supplier = $this->db->query('SELECT * FROM users WHERE role = %s LIMIT 1', 'supplier')->fetch();
        $this->assertNotNull($supplier);
        $supplierToken = $this->authService->issueToken([
            'id' => (int) $supplier['id'],
            'role' => 'supplier',
            'email' => (string) $supplier['email'],
        ]);

        $defaultInvoicesPage = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/supplier/orders/invoices')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $defaultInvoicesPage->getStatusCode());
        $defaultHtml = (string) $defaultInvoicesPage->getBody();
        $this->assertStringContainsString("supplierInvoicesPage('delivered')", $defaultHtml);
        $this->assertStringContainsString('pages/supplierInvoices.js', $defaultHtml);

        $declinedTabPage = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/supplier/orders/invoices?tab=declined')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $declinedTabPage->getStatusCode());
        $this->assertStringContainsString("supplierInvoicesPage('declined')", (string) $declinedTabPage->getBody());

        $cancelledTabPage = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/supplier/orders/invoices?tab=cancelled')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $cancelledTabPage->getStatusCode());
        $this->assertStringContainsString("supplierInvoicesPage('cancelled')", (string) $cancelledTabPage->getBody());

        $invalidTabPage = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/supplier/orders/invoices?tab=unknown')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $invalidTabPage->getStatusCode());
        $this->assertStringContainsString("supplierInvoicesPage('delivered')", (string) $invalidTabPage->getBody());

        // 3. Seed 6 orders across all 6 lifecycle statuses
        $product = $this->db->query('SELECT id FROM products WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetch();
        $this->assertNotNull($product);
        $productId = (int) $product['id'];

        $today = new \DateTimeImmutable('today');
        $todayStr = $today->format('Y-m-d');

        $this->insertOrder($buyerId, "ORD-P31-{$suffix}-1", 'pending', 100.00, "PO-P31-{$suffix}-1", $todayStr . ' 08:00:00', null, null, $productId, "Red Apple {$suffix}");
        $this->insertOrder($buyerId, "ORD-P31-{$suffix}-2", 'received', 150.00, "PO-P31-{$suffix}-2", $todayStr . ' 09:00:00', null, null, $productId, "Red Apple {$suffix}");
        $this->insertOrder($buyerId, "ORD-P31-{$suffix}-3", 'in_progress', 200.00, "PO-P31-{$suffix}-3", $todayStr . ' 10:00:00', null, null, $productId, "Red Apple {$suffix}");
        $this->insertOrder($buyerId, "ORD-P31-{$suffix}-4", 'delivered', 300.00, "PO-P31-{$suffix}-4", $todayStr . ' 11:00:00', $todayStr . ' 14:00:00', null, $productId, "Green Pear {$suffix}");
        $this->insertOrder($buyerId, "ORD-P31-{$suffix}-5", 'declined', 400.00, "PO-P31-{$suffix}-5", $todayStr . ' 12:00:00', null, null, $productId, "Sweet Melon {$suffix}");
        $this->insertOrder($buyerId, "ORD-P31-{$suffix}-6", 'cancelled', 500.00, "PO-P31-{$suffix}-6", $todayStr . ' 13:00:00', null, $todayStr . ' 13:30:00', $productId, "Fresh Mint {$suffix}");

        // 4. scope=queue returns ONLY pending, received, in_progress
        $queueRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?scope=queue&order_number=ORD-P31-{$suffix}")
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $queueRes->getStatusCode());
        $queueBody = json_decode((string) $queueRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('queue', $queueBody['data']['filters']['scope']);
        $this->assertSame(3, $queueBody['data']['summary']['count']);
        $this->assertSame(3, $queueBody['data']['status_counts']['all']);
        $this->assertSame(1, $queueBody['data']['status_counts']['pending']);
        $this->assertSame(1, $queueBody['data']['status_counts']['received']);
        $this->assertSame(1, $queueBody['data']['status_counts']['in_progress']);
        $this->assertSame(0, $queueBody['data']['status_counts']['delivered']);
        $this->assertSame(0, $queueBody['data']['status_counts']['declined']);
        $this->assertSame(0, $queueBody['data']['status_counts']['cancelled']);
        $this->assertEqualsWithDelta(450.00, (float) $queueBody['data']['summary']['active_revenue'], 0.01);

        // 5. scope=invoices&status=delivered returns delivered rows + counts for all 3 archive tabs
        $deliveredRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?scope=invoices&status=delivered&order_number=ORD-P31-{$suffix}&sort_by=delivered_at&sort_dir=desc&page=1&per_page=15")
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $deliveredRes->getStatusCode());
        $deliveredBody = json_decode((string) $deliveredRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('invoices', $deliveredBody['data']['filters']['scope']);
        $this->assertSame(1, $deliveredBody['data']['summary']['count']);
        $this->assertEqualsWithDelta(300.00, (float) $deliveredBody['data']['summary']['active_revenue'], 0.01);
        $this->assertSame(3, $deliveredBody['data']['status_counts']['all']);
        $this->assertSame(1, $deliveredBody['data']['status_counts']['delivered']);
        $this->assertSame(1, $deliveredBody['data']['status_counts']['declined']);
        $this->assertSame(1, $deliveredBody['data']['status_counts']['cancelled']);
        $this->assertSame(0, $deliveredBody['data']['status_counts']['pending']);
        $this->assertCount(1, $deliveredBody['data']['orders']);
        $this->assertSame("ORD-P31-{$suffix}-4", $deliveredBody['data']['orders'][0]['order_number']);
        $this->assertNotNull($deliveredBody['data']['orders'][0]['delivered_at']);

        // 6. scope=invoices&status=declined returns declined order and includes its value
        $declinedRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?scope=invoices&status=declined&order_number=ORD-P31-{$suffix}&sort_by=updated_at&sort_dir=desc&page=1&per_page=15")
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $declinedRes->getStatusCode());
        $declinedBody = json_decode((string) $declinedRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $declinedBody['data']['summary']['count']);
        $this->assertEqualsWithDelta(400.00, (float) $declinedBody['data']['summary']['active_revenue'], 0.01);
        $this->assertSame("ORD-P31-{$suffix}-5", $declinedBody['data']['orders'][0]['order_number']);

        // 7. scope=invoices&status=cancelled returns cancelled order and includes its value
        $cancelledRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?scope=invoices&status=cancelled&order_number=ORD-P31-{$suffix}&sort_by=cancelled_at&sort_dir=desc&page=1&per_page=15")
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $cancelledRes->getStatusCode());
        $cancelledBody = json_decode((string) $cancelledRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $cancelledBody['data']['summary']['count']);
        $this->assertEqualsWithDelta(500.00, (float) $cancelledBody['data']['summary']['active_revenue'], 0.01);
        $this->assertSame("ORD-P31-{$suffix}-6", $cancelledBody['data']['orders'][0]['order_number']);
        $this->assertNotNull($cancelledBody['data']['orders'][0]['cancelled_at']);

        // 8. Invalid scope returns 422
        $invalidScopeRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/orders?scope=invalid')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(422, $invalidScopeRes->getStatusCode());
    }

    private function insertBuyer(string $companyName, string $contactName, string $email, string $now): int
    {
        $this->db->query('INSERT INTO users', [
            'role' => 'company',
            'company_name' => $companyName,
            'contact_name' => $contactName,
            'email' => $email,
            'phone' => '0821234567',
            'location' => 'Johannesburg',
            'password_hash' => password_hash('TestPass123!', PASSWORD_BCRYPT),
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $id = $this->db->getInsertId();
        $this->createdUserIds[] = $id;

        return $id;
    }

    private function insertOrder(
        int $userId,
        string $orderNumber,
        string $status,
        float $totalAmount,
        string $poNumber,
        string $orderedAt,
        ?string $deliveredAt,
        ?string $cancelledAt,
        int $productId,
        string $productName
    ): int {
        $this->db->query('INSERT INTO orders', [
            'order_number' => $orderNumber,
            'user_id' => $userId,
            'status' => $status,
            'total_amount' => number_format($totalAmount, 2, '.', ''),
            'notes' => null,
            'po_number' => $poNumber,
            'requested_delivery_date' => null,
            'ordered_at' => $orderedAt,
            'received_at' => in_array($status, ['received', 'in_progress', 'delivered'], true) ? $orderedAt : null,
            'delivered_at' => $deliveredAt,
            'cancelled_at' => $cancelledAt,
            'created_at' => $orderedAt,
            'updated_at' => $deliveredAt ?? $cancelledAt ?? $orderedAt,
        ]);

        $orderId = $this->db->getInsertId();
        $this->createdOrderIds[] = $orderId;

        $this->db->query('INSERT INTO order_items', [
            'order_id' => $orderId,
            'product_id' => $productId,
            'product_name_snapshot' => $productName,
            'unit_name_snapshot' => 'kg',
            'unit_price_snapshot' => number_format($totalAmount, 2, '.', ''),
            'quantity' => '1.00',
            'line_total' => number_format($totalAmount, 2, '.', ''),
        ]);

        return $orderId;
    }
}
