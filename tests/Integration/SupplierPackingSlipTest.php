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

final class SupplierPackingSlipTest extends TestCase
{
    private App $app;
    private Connection $db;
    private AuthService $authService;
    private PdfReportService $pdfReportService;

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
        $this->pdfReportService = $container->get(PdfReportService::class);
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

    public function testPackingSlipAccessControlStatusRulesAndBlindPdfOutput(): void
    {
        $reqFactory = new ServerRequestFactory();
        $cookieName = $this->authService->getCookieName();
        $suffix = bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');

        $buyerId = $this->insertUser(
            'company',
            "Harvest Bistro {$suffix}",
            'Nomsa Dlamini',
            "bistro-{$suffix}@example.co.za",
            $now
        );
        $supplierId = $this->insertUser(
            'supplier',
            "Fresh Produce Depot {$suffix}",
            'Warehouse Lead',
            "supplier-{$suffix}@example.co.za",
            $now
        );

        $buyerToken = $this->authService->issueToken([
            'id' => $buyerId,
            'role' => 'company',
            'email' => "bistro-{$suffix}@example.co.za",
        ]);
        $supplierToken = $this->authService->issueToken([
            'id' => $supplierId,
            'role' => 'supplier',
            'email' => "supplier-{$suffix}@example.co.za",
        ]);

        $productId = (int) $this->db->query('SELECT id FROM products ORDER BY id ASC LIMIT 1')->fetchSingle();
        $this->assertGreaterThan(0, $productId);

        $pendingOrderId = $this->insertOrder($buyerId, "ORD-P27-P-{$suffix}", 'pending', "PO-P27-{$suffix}", '2026-12-10', $productId, $now);
        $receivedOrderId = $this->insertOrder($buyerId, "ORD-P27-R-{$suffix}", 'received', null, null, $productId, $now);
        $inProgressOrderId = $this->insertOrder($buyerId, "ORD-P27-I-{$suffix}", 'in_progress', null, '2026-12-11', $productId, $now);
        $deliveredOrderId = $this->insertOrder($buyerId, "ORD-P27-D-{$suffix}", 'delivered', null, null, $productId, $now);
        $declinedOrderId = $this->insertOrder($buyerId, "ORD-P27-X-{$suffix}", 'declined', null, null, $productId, $now);
        $cancelledOrderId = $this->insertOrder($buyerId, "ORD-P27-C-{$suffix}", 'cancelled', null, null, $productId, $now);

        // 1. Unauthenticated -> 401
        $unauth = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders/{$pendingOrderId}/packing-slip")
        );
        $this->assertSame(401, $unauth->getStatusCode());

        // 2. Non-supplier -> 403
        $forbidden = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders/{$pendingOrderId}/packing-slip")
                ->withCookieParams([$cookieName => $buyerToken])
        );
        $this->assertSame(403, $forbidden->getStatusCode());

        // 3. Unknown order -> 404
        $notFound = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/orders/999999999/packing-slip')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(404, $notFound->getStatusCode());

        // 4. Open statuses (pending, received, in_progress) -> 200 PDF
        foreach ([
            [$pendingOrderId, "ORD-P27-P-{$suffix}"],
            [$receivedOrderId, "ORD-P27-R-{$suffix}"],
            [$inProgressOrderId, "ORD-P27-I-{$suffix}"],
        ] as [$orderId, $orderNumber]) {
            $res = $this->app->handle(
                $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders/{$orderId}/packing-slip")
                    ->withCookieParams([$cookieName => $supplierToken])
            );
            $this->assertSame(200, $res->getStatusCode());
            $this->assertSame('application/pdf', $res->getHeaderLine('Content-Type'));
            $this->assertStringContainsString("packing-slip-{$orderNumber}.pdf", $res->getHeaderLine('Content-Disposition'));

            $body = (string) $res->getBody();
            $this->assertStringStartsWith('%PDF-', $body);
            $this->assertGreaterThan(500, strlen($body));
        }

        // 5. Final-stage statuses (delivered, declined, cancelled) -> 422
        foreach ([$deliveredOrderId, $declinedOrderId, $cancelledOrderId] as $finalOrderId) {
            $res = $this->app->handle(
                $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders/{$finalOrderId}/packing-slip")
                    ->withCookieParams([$cookieName => $supplierToken])
            );
            $this->assertSame(422, $res->getStatusCode());
        }

        // 6. Verify blind packing slip HTML omits prices and includes required warehouse fields
        $html = $this->pdfReportService->renderPackingSlipHtml([
            'order_number' => "ORD-P27-P-{$suffix}",
            'status' => 'in_progress',
            'po_number' => "PO-P27-{$suffix}",
            'requested_delivery_date' => '2026-12-10',
            'total_amount' => 456.78,
            'notes' => 'Deliver to kitchen loading bay.',
            'customer' => [
                'company_name' => "Harvest Bistro {$suffix}",
                'contact_name' => 'Nomsa Dlamini',
            ],
            'items' => [
                [
                    'product_name_snapshot' => 'Roma Tomatoes',
                    'unit_name_snapshot' => 'Kg',
                    'quantity' => 2.5,
                    'unit_price_snapshot' => 49.99,
                    'line_total' => 124.98,
                ],
                [
                    'product_name_snapshot' => 'Blueberries',
                    'unit_name_snapshot' => 'Punnet',
                    'quantity' => 3.0,
                    'unit_price_snapshot' => 110.60,
                    'line_total' => 331.80,
                ],
            ],
        ]);

        $this->assertStringContainsString("Harvest Bistro {$suffix}", $html);
        $this->assertStringContainsString('Nomsa Dlamini', $html);
        $this->assertStringContainsString("ORD-P27-P-{$suffix}", $html);
        $this->assertStringContainsString("PO-P27-{$suffix}", $html);
        $this->assertStringContainsString('2026-12-10', $html);
        $this->assertStringContainsString('Roma Tomatoes', $html);
        $this->assertStringContainsString('2.5 Kg', $html);
        $this->assertStringContainsString('Blueberries', $html);
        $this->assertStringContainsString('3 Punnet', $html);
        $this->assertStringContainsString('class="pick-box"', $html);
        $this->assertStringContainsString('Deliver to kitchen loading bay.', $html);

        // Strictly no prices or currency totals anywhere on the blind packing slip
        $this->assertStringNotContainsString('49.99', $html);
        $this->assertStringNotContainsString('124.98', $html);
        $this->assertStringNotContainsString('110.60', $html);
        $this->assertStringNotContainsString('331.80', $html);
        $this->assertStringNotContainsString('456.78', $html);
        $this->assertStringNotContainsString('Unit Price', $html);
        $this->assertStringNotContainsString('Line Total', $html);
    }

    private function insertUser(string $role, string $companyName, string $contactName, string $email, string $now): int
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
            'password_hash' => password_hash('SecretPass123!', PASSWORD_BCRYPT),
            'phone' => '+27 21 555 0100',
            'location' => 'Cape Town',
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $userId = (int) $this->db->getInsertId();
        $this->createdUserIds[] = $userId;

        return $userId;
    }

    private function insertOrder(
        int $userId,
        string $orderNumber,
        string $status,
        ?string $poNumber,
        ?string $requestedDeliveryDate,
        int $productId,
        string $now
    ): int {
        $this->db->query('INSERT INTO orders', [
            'order_number' => $orderNumber,
            'user_id' => $userId,
            'status' => $status,
            'total_amount' => 125.00,
            'notes' => 'Test packing slip order',
            'po_number' => $poNumber,
            'requested_delivery_date' => $requestedDeliveryDate,
            'ordered_at' => $now,
            'received_at' => in_array($status, ['received', 'in_progress', 'delivered'], true) ? $now : null,
            'delivered_at' => $status === 'delivered' ? $now : null,
            'cancelled_at' => $status === 'cancelled' ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $orderId = (int) $this->db->getInsertId();
        $this->createdOrderIds[] = $orderId;

        $this->db->query('INSERT INTO order_items', [
            'order_id' => $orderId,
            'product_id' => $productId,
            'product_name_snapshot' => 'Baby Spinach',
            'unit_name_snapshot' => 'Punnet',
            'unit_price_snapshot' => 25.00,
            'quantity' => 5.00,
            'line_total' => 125.00,
        ]);

        return $orderId;
    }
}
