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

final class SupplierOrdersQueueAndBulkStatusTest extends TestCase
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

    public function testSupplierQueueAccessControlFiltersSortingPaginationAndBulkStatus(): void
    {
        $reqFactory = new ServerRequestFactory();
        $streamFactory = new StreamFactory();
        $cookieName = $this->authService->getCookieName();

        // 1. Unauthenticated requests rejected with 401
        $unauthList = $this->app->handle($reqFactory->createServerRequest('GET', '/api/v1/supplier/orders'));
        $this->assertSame(401, $unauthList->getStatusCode());

        $unauthBulk = $this->app->handle($reqFactory->createServerRequest('POST', '/api/v1/supplier/orders/bulk-status'));
        $this->assertSame(401, $unauthBulk->getStatusCode());

        // 2. Create two buyers and verify non-suppliers get 403
        $suffix = bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');

        $buyerAId = $this->insertBuyer("Savanna Kitchen {$suffix}", 'Sipho Mokoena', "savanna-{$suffix}@example.co.za", $now);
        $buyerBId = $this->insertBuyer("Cape Greens Cafe {$suffix}", 'Lindiwe Jacobs', "capegreens-{$suffix}@example.co.za", $now);

        $buyerAToken = $this->authService->issueToken([
            'id' => $buyerAId,
            'role' => 'company',
            'email' => "savanna-{$suffix}@example.co.za",
        ]);

        $forbiddenList = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/orders')
                ->withCookieParams([$cookieName => $buyerAToken])
        );
        $this->assertSame(403, $forbiddenList->getStatusCode());

        $forbiddenBulk = $this->app->handle(
            $reqFactory->createServerRequest('POST', '/api/v1/supplier/orders/bulk-status')
                ->withCookieParams([$cookieName => $buyerAToken])
        );
        $this->assertSame(403, $forbiddenBulk->getStatusCode());

        // 3. Authenticate as seeded supplier
        $supplier = $this->db->query('SELECT * FROM users WHERE role = %s LIMIT 1', 'supplier')->fetch();
        $this->assertNotNull($supplier);
        $supplierToken = $this->authService->issueToken([
            'id' => (int) $supplier['id'],
            'role' => 'supplier',
            'email' => (string) $supplier['email'],
        ]);

        // Fetch two active products for order_items
        $products = $this->db->query('SELECT id, description FROM products WHERE is_active = 1 ORDER BY id ASC LIMIT 2')->fetchAll();
        $this->assertCount(2, $products);
        $prod1Id = (int) $products[0]['id'];
        $prod2Id = (int) $products[1]['id'];

        $today = new \DateTimeImmutable('today');
        $yesterdayStr = $today->modify('-1 day')->format('Y-m-d');
        $todayStr = $today->format('Y-m-d');
        $tomorrowStr = $today->modify('+1 day')->format('Y-m-d');
        $plus5Str = $today->modify('+5 days')->format('Y-m-d');

        // 4. Seed 5 orders across the two buyers with different statuses & delivery dates
        $ordOverdueId = $this->insertOrder(
            $buyerAId,
            "ORD-P26-{$suffix}-1",
            'pending',
            120.00,
            "PO-SAV-{$suffix}-1",
            $yesterdayStr,
            $today->modify('-2 days')->format('Y-m-d') . ' 09:00:00',
            $prod1Id,
            "Heirloom Tomato {$suffix}"
        );
        $ordTodayId = $this->insertOrder(
            $buyerAId,
            "ORD-P26-{$suffix}-2",
            'pending',
            250.00,
            "PO-SAV-{$suffix}-2",
            $todayStr,
            $todayStr . ' 08:30:00',
            $prod2Id,
            "Organic Basil {$suffix}"
        );
        $ordTomorrowId = $this->insertOrder(
            $buyerBId,
            "ORD-P26-{$suffix}-3",
            'received',
            400.00,
            "PO-CAPE-{$suffix}-3",
            $tomorrowStr,
            $todayStr . ' 10:15:00',
            $prod1Id,
            "Sweet Potato {$suffix}"
        );
        $ordDeliveredId = $this->insertOrder(
            $buyerBId,
            "ORD-P26-{$suffix}-4",
            'delivered',
            300.00,
            "PO-CAPE-{$suffix}-4",
            $yesterdayStr,
            $today->modify('-3 days')->format('Y-m-d') . ' 11:00:00',
            $prod2Id,
            "Baby Spinach {$suffix}"
        );
        $ordDeclinedId = $this->insertOrder(
            $buyerAId,
            "ORD-P26-{$suffix}-5",
            'declined',
            999.00,
            "PO-SAV-{$suffix}-5",
            $plus5Str,
            $todayStr . ' 12:00:00',
            $prod1Id,
            "Cancelled Berry {$suffix}"
        );

        // 5. Filter by order_number prefix to isolate our 5 test orders
        $allRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?order_number=ORD-P26-{$suffix}")
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $allRes->getStatusCode());
        $allBody = json_decode((string) $allRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($allBody['success']);
        $this->assertSame(5, $allBody['data']['summary']['count']);
        // Active revenue excludes declined (999.00): 120 + 250 + 400 + 300 = 1070.00
        $this->assertEqualsWithDelta(1070.00, (float) $allBody['data']['summary']['active_revenue'], 0.01);
        $this->assertSame(2, $allBody['data']['status_counts']['pending']);
        $this->assertSame(1, $allBody['data']['status_counts']['received']);
        $this->assertSame(1, $allBody['data']['status_counts']['delivered']);
        $this->assertSame(1, $allBody['data']['status_counts']['declined']);
        // Overdue count only counts open orders (ordOverdueId, NOT ordDeliveredId)
        $this->assertSame(1, $allBody['data']['summary']['overdue_count']);
        $this->assertSame(1, $allBody['data']['summary']['due_today_count']);
        $this->assertSame(1, $allBody['data']['summary']['due_tomorrow_count']);

        // 6. Explicit declined filter includes declined amount in active_revenue
        $declinedRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?order_number=ORD-P26-{$suffix}&status=declined")
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $declinedRes->getStatusCode());
        $declinedBody = json_decode((string) $declinedRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $declinedBody['data']['summary']['count']);
        $this->assertEqualsWithDelta(999.00, (float) $declinedBody['data']['summary']['active_revenue'], 0.01);
        // status_counts still reflects all statuses for the non-status filter
        $this->assertSame(5, $declinedBody['data']['status_counts']['all']);

        // 7. Delivery schedule filters: overdue, due_today, due_tomorrow, upcoming_7d
        $overdueRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?order_number=ORD-P26-{$suffix}&delivery_schedule=overdue")
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $overdueBody = json_decode((string) $overdueRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $overdueBody['data']['orders']);
        $this->assertSame($ordOverdueId, (int) $overdueBody['data']['orders'][0]['id']);

        $dueTodayRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?order_number=ORD-P26-{$suffix}&delivery_schedule=due_today")
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $dueTodayBody = json_decode((string) $dueTodayRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $dueTodayBody['data']['orders']);
        $this->assertSame($ordTodayId, (int) $dueTodayBody['data']['orders'][0]['id']);

        $dueTomorrowRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?order_number=ORD-P26-{$suffix}&delivery_schedule=due_tomorrow")
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $dueTomorrowBody = json_decode((string) $dueTomorrowRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $dueTomorrowBody['data']['orders']);
        $this->assertSame($ordTomorrowId, (int) $dueTomorrowBody['data']['orders'][0]['id']);

        // 8. Buyer search & product search
        $buyerRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?order_number=ORD-P26-{$suffix}&buyer_search=" . rawurlencode("Cape Greens Cafe {$suffix}"))
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $buyerBody = json_decode((string) $buyerRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(2, $buyerBody['data']['orders']);

        $prodRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?order_number=ORD-P26-{$suffix}&product_search=" . rawurlencode("Organic Basil {$suffix}"))
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $prodBody = json_decode((string) $prodRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $prodBody['data']['orders']);
        $this->assertSame($ordTodayId, (int) $prodBody['data']['orders'][0]['id']);

        // 9. Sorting & Pagination
        $pagedRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', "/api/v1/supplier/orders?order_number=ORD-P26-{$suffix}&sort_by=total_amount&sort_dir=asc&page=1&per_page=2")
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $pagedBody = json_decode((string) $pagedRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(2, $pagedBody['data']['orders']);
        $this->assertSame(1, $pagedBody['data']['pagination']['page']);
        $this->assertSame(3, $pagedBody['data']['pagination']['total_pages']);
        $this->assertSame($ordOverdueId, (int) $pagedBody['data']['orders'][0]['id']); // 120.00
        $this->assertSame($ordTodayId, (int) $pagedBody['data']['orders'][1]['id']);   // 250.00

        // 10. Bulk status safety rule: 'declined' MUST be rejected with 422
        $bulkDeclineReq = $reqFactory->createServerRequest('POST', '/api/v1/supplier/orders/bulk-status')
            ->withCookieParams([$cookieName => $supplierToken])
            ->withHeader('Content-Type', 'application/json')
            ->withBody($streamFactory->createStream((string) json_encode([
                'order_ids' => [$ordOverdueId],
                'status' => 'declined',
            ])));
        $bulkDeclineRes = $this->app->handle($bulkDeclineReq);
        $this->assertSame(422, $bulkDeclineRes->getStatusCode());

        // 11. Bulk status validation: empty order_ids rejected with 422
        $bulkEmptyReq = $reqFactory->createServerRequest('POST', '/api/v1/supplier/orders/bulk-status')
            ->withCookieParams([$cookieName => $supplierToken])
            ->withHeader('Content-Type', 'application/json')
            ->withBody($streamFactory->createStream((string) json_encode([
                'order_ids' => [],
                'status' => 'received',
            ])));
        $this->assertSame(422, $this->app->handle($bulkEmptyReq)->getStatusCode());

        // 11b. Bulk status timeout guard: exceeding MAX_BULK_ORDERS (15) rejected with 422
        $bulkTooManyReq = $reqFactory->createServerRequest('POST', '/api/v1/supplier/orders/bulk-status')
            ->withCookieParams([$cookieName => $supplierToken])
            ->withHeader('Content-Type', 'application/json')
            ->withBody($streamFactory->createStream((string) json_encode([
                'order_ids' => range(1, 16),
                'status' => 'received',
            ])));
        $bulkTooManyRes = $this->app->handle($bulkTooManyReq);
        $this->assertSame(422, $bulkTooManyRes->getStatusCode());
        $bulkTooManyBody = json_decode((string) $bulkTooManyRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('15', (string) ($bulkTooManyBody['message'] ?? ''));

        // 12. Bulk status transition under strict linear progression:
        // Only received ($ordTomorrowId) transitions to in_progress (Picking);
        // pending ($ordOverdueId, $ordTodayId) and delivered ($ordDeliveredId) are skipped.
        $bulkValidReq = $reqFactory->createServerRequest('POST', '/api/v1/supplier/orders/bulk-status')
            ->withCookieParams([$cookieName => $supplierToken])
            ->withHeader('Content-Type', 'application/json')
            ->withBody($streamFactory->createStream((string) json_encode([
                'order_ids' => [$ordOverdueId, $ordTodayId, $ordTomorrowId, $ordDeliveredId],
                'status' => 'in_progress',
                'note' => 'Packing morning crates.',
            ])));
        $bulkValidRes = $this->app->handle($bulkValidReq);
        $this->assertSame(200, $bulkValidRes->getStatusCode());
        $bulkBody = json_decode((string) $bulkValidRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($bulkBody['success']);
        $this->assertSame(4, $bulkBody['data']['summary']['requested']);
        $this->assertSame(1, $bulkBody['data']['summary']['updated_count']);
        $this->assertSame(3, $bulkBody['data']['summary']['skipped_count']);
        $this->assertSame($ordTomorrowId, (int) $bulkBody['data']['updated'][0]['id']);

        // Verify DB statuses and audit history notes were persisted
        $updatedStatus = $this->db->query('SELECT status FROM orders WHERE id = %i', $ordTomorrowId)->fetchSingle();
        $this->assertSame('in_progress', $updatedStatus);

        $historyNote = $this->db->query(
            'SELECT note FROM order_status_history WHERE order_id = %i ORDER BY id DESC LIMIT 1',
            $ordTomorrowId
        )->fetchSingle();
        $this->assertSame('Packing morning crates.', $historyNote);

        // 12b. Bulk transition from in_progress (Picking) -> shipping
        $bulkShippingReq = $reqFactory->createServerRequest('POST', '/api/v1/supplier/orders/bulk-status')
            ->withCookieParams([$cookieName => $supplierToken])
            ->withHeader('Content-Type', 'application/json')
            ->withBody($streamFactory->createStream((string) json_encode([
                'order_ids' => [$ordTodayId, $ordTomorrowId],
                'status' => 'shipping',
                'note' => 'Loaded onto morning delivery van.',
            ])));
        $bulkShippingRes = $this->app->handle($bulkShippingReq);
        $this->assertSame(200, $bulkShippingRes->getStatusCode());
        $bulkShippingBody = json_decode((string) $bulkShippingRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $bulkShippingBody['data']['summary']['updated_count']);
        $this->assertSame(1, $bulkShippingBody['data']['summary']['skipped_count']);
        $shippedStatus = $this->db->query('SELECT status FROM orders WHERE id = %i', $ordTomorrowId)->fetchSingle();
        $this->assertSame('shipping', $shippedStatus);

        // 13. Invalid filter parameters return 422
        $invalidFilterRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/orders?delivery_schedule=invalid_preset&sort_by=bad_col')
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(422, $invalidFilterRes->getStatusCode());
    }

    private function insertBuyer(string $companyName, string $contactName, string $email, string $now): int
    {
        $this->db->query('INSERT INTO users', [
            'role' => 'company',
            'company_name' => $companyName,
            'contact_name' => $contactName,
            'email' => $email,
            'phone' => '+27 82 555 0101',
            'location' => 'Johannesburg',
            'password_hash' => password_hash('BuyerPass#2026', PASSWORD_DEFAULT),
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
        string $deliveryDate,
        string $orderedAt,
        int $productId,
        string $productNameSnapshot
    ): int {
        $this->db->query('INSERT INTO orders', [
            'order_number' => $orderNumber,
            'user_id' => $userId,
            'status' => $status,
            'total_amount' => number_format($totalAmount, 2, '.', ''),
            'notes' => null,
            'po_number' => $poNumber,
            'requested_delivery_date' => $deliveryDate,
            'ordered_at' => $orderedAt,
            'received_at' => in_array($status, ['received', 'in_progress', 'delivered'], true) ? $orderedAt : null,
            'delivered_at' => $status === 'delivered' ? $orderedAt : null,
            'cancelled_at' => null,
            'created_at' => $orderedAt,
            'updated_at' => $orderedAt,
        ]);

        $orderId = $this->db->getInsertId();
        $this->createdOrderIds[] = $orderId;

        $this->db->query('INSERT INTO order_items', [
            'order_id' => $orderId,
            'product_id' => $productId,
            'product_name_snapshot' => $productNameSnapshot,
            'unit_name_snapshot' => 'kg',
            'unit_price_snapshot' => number_format($totalAmount, 2, '.', ''),
            'quantity' => '1.00',
            'line_total' => number_format($totalAmount, 2, '.', ''),
        ]);

        return $orderId;
    }
}
