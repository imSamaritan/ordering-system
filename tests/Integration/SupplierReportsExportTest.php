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

final class SupplierReportsExportTest extends TestCase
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

    public function testSupplierCsvAndPdfExportsAccessValidationAggregationAndRendering(): void
    {
        $reqFactory = new ServerRequestFactory();
        $cookieName = $this->authService->getCookieName();
        $suffix = bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');

        $buyerAId = $this->insertUser(
            'company',
            "Greenhouse Cafe {$suffix}",
            'Lerato Mokoena',
            "greenhouse-{$suffix}@example.co.za",
            $now
        );
        $buyerBId = $this->insertUser(
            'customer',
            null,
            "Thabo Ndlovu {$suffix}",
            "thabo-{$suffix}@example.co.za",
            $now
        );
        $supplierId = $this->insertUser(
            'supplier',
            "Fresh Produce Depot {$suffix}",
            'Ops Manager',
            "supplier-p28-{$suffix}@example.co.za",
            $now
        );

        $buyerToken = $this->authService->issueToken([
            'id' => $buyerAId,
            'role' => 'company',
            'email' => "greenhouse-{$suffix}@example.co.za",
        ]);
        $supplierToken = $this->authService->issueToken([
            'id' => $supplierId,
            'role' => 'supplier',
            'email' => "supplier-p28-{$suffix}@example.co.za",
        ]);

        $products = $this->db->query(
            'SELECT p.id, p.description, c.name AS category_name
             FROM products p
             INNER JOIN categories c ON c.id = p.category_id
             ORDER BY p.id ASC
             LIMIT 2'
        )->fetchAll();
        $this->assertCount(2, $products);

        $prod1Id = (int) $products[0]['id'];
        $prod2Id = (int) $products[1]['id'];
        $prod1Name = "Organic Tomatoes {$suffix}";
        $prod2Name = "Baby Spinach {$suffix}";

        // Two open orders across two buyers sharing Product 1 + formula injection test in notes
        $openOrderA = $this->insertOrder(
            $buyerAId,
            "ORD-P28-OPENA-{$suffix}",
            'pending',
            "=PO-{$suffix}",
            '2026-12-10',
            '=CMD|calc',
            [
                ['product_id' => $prod1Id, 'name' => $prod1Name, 'unit' => 'Kg', 'qty' => 4.5, 'price' => 30.00],
                ['product_id' => $prod2Id, 'name' => $prod2Name, 'unit' => 'Punnet', 'qty' => 3, 'price' => 25.00],
            ],
            $now
        );
        $openOrderB = $this->insertOrder(
            $buyerBId,
            "ORD-P28-OPENB-{$suffix}",
            'in_progress',
            "PO-B-{$suffix}",
            '2026-12-11',
            'Morning drop-off',
            [
                ['product_id' => $prod1Id, 'name' => $prod1Name, 'unit' => 'Kg', 'qty' => 2.5, 'price' => 30.00],
            ],
            $now
        );
        // Finalized delivered order for Buyer A (should appear in invoices archive & buyer statement, not open picklist)
        $deliveredOrderA = $this->insertOrder(
            $buyerAId,
            "ORD-P28-DELA-{$suffix}",
            'delivered',
            "PO-DEL-{$suffix}",
            '2026-12-08',
            'Delivered cleanly',
            [
                ['product_id' => $prod1Id, 'name' => $prod1Name, 'unit' => 'Kg', 'qty' => 10, 'price' => 30.00],
            ],
            $now
        );

        // 1. Access control: 401 unauthenticated, 403 non-supplier
        foreach (['/api/v1/supplier/reports/csv', '/api/v1/supplier/reports/pdf'] as $endpoint) {
            $unauth = $this->app->handle($reqFactory->createServerRequest('GET', $endpoint));
            $this->assertSame(401, $unauth->getStatusCode());

            $forbidden = $this->app->handle(
                $reqFactory->createServerRequest('GET', $endpoint)
                    ->withCookieParams([$cookieName => $buyerToken])
            );
            $this->assertSame(403, $forbidden->getStatusCode());
        }

        // 2. Validation errors (422) & unknown buyer (404)
        $badDetail = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/reports/csv')
                ->withQueryParams(['detail' => 'bogus'])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(422, $badDetail->getStatusCode());

        $badMode = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/reports/pdf')
                ->withQueryParams(['mode' => 'bogus'])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(422, $badMode->getStatusCode());

        $badRange = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/reports/csv')
                ->withQueryParams(['date_from' => '2026-12-15', 'date_to' => '2026-12-01'])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(422, $badRange->getStatusCode());

        $unknownBuyer = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/reports/pdf')
                ->withQueryParams(['mode' => 'statement', 'buyer_id' => '999999999'])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(404, $unknownBuyer->getStatusCode());

        // 3. CSV Summary scoped by selected order_ids + formula sanitization + UTF-8 BOM & CRLF
        $summaryCsvRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/reports/csv')
                ->withQueryParams([
                    'detail' => 'summary',
                    'order_ids' => "{$openOrderA},{$openOrderB}",
                ])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $summaryCsvRes->getStatusCode());
        $this->assertStringContainsString('text/csv', $summaryCsvRes->getHeaderLine('Content-Type'));
        $summaryCsv = (string) $summaryCsvRes->getBody();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $summaryCsv);
        $this->assertStringContainsString("\r\n", $summaryCsv);
        $this->assertStringContainsString("ORD-P28-OPENA-{$suffix}", $summaryCsv);
        $this->assertStringContainsString("ORD-P28-OPENB-{$suffix}", $summaryCsv);
        $this->assertStringNotContainsString("ORD-P28-DELA-{$suffix}", $summaryCsv);
        // Formula injection cells neutralized with leading apostrophe
        $this->assertStringContainsString("'=PO-{$suffix}", $summaryCsv);
        $this->assertStringContainsString("'=CMD|calc", $summaryCsv);

        // 4. CSV Line Items scoped to Invoices Archive (scope=invoices&status=delivered&buyer_id=buyerAId)
        $itemsCsvRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/reports/csv')
                ->withQueryParams([
                    'detail' => 'items',
                    'scope' => 'invoices',
                    'status' => 'delivered',
                    'buyer_id' => (string) $buyerAId,
                ])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $itemsCsvRes->getStatusCode());
        $itemsCsv = (string) $itemsCsvRes->getBody();
        $this->assertStringContainsString("ORD-P28-DELA-{$suffix}", $itemsCsv);
        $this->assertStringContainsString($prod1Name, $itemsCsv);
        $this->assertStringNotContainsString("ORD-P28-OPENA-{$suffix}", $itemsCsv);

        // 5. CSV Picking List aggregates quantities across open orders (4.5 + 2.5 = 7 Kg across 2 orders)
        $pickCsvRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/reports/csv')
                ->withQueryParams([
                    'detail' => 'picklist',
                    'scope' => 'queue',
                    'order_ids' => "{$openOrderA},{$openOrderB}",
                ])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $pickCsvRes->getStatusCode());
        $this->assertStringContainsString('supplier-picking-list-', $pickCsvRes->getHeaderLine('Content-Disposition'));
        $pickCsv = (string) $pickCsvRes->getBody();
        $this->assertStringContainsString('Category,Product,Unit,Total Quantity,Order Count,Order Numbers', $pickCsv);
        $this->assertStringContainsString("{$prod1Name},Kg,7,2,", $pickCsv);
        $this->assertStringContainsString("{$prod2Name},Punnet,3,1,", $pickCsv);

        // 6. PDF Single-Buyer Account Statement
        $buyerPdfRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/reports/pdf')
                ->withQueryParams([
                    'mode' => 'statement',
                    'buyer_id' => (string) $buyerAId,
                ])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $buyerPdfRes->getStatusCode());
        $this->assertSame('application/pdf', $buyerPdfRes->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('buyer-statement-', $buyerPdfRes->getHeaderLine('Content-Disposition'));
        $buyerPdfBytes = (string) $buyerPdfRes->getBody();
        $this->assertStringStartsWith('%PDF-', $buyerPdfBytes);
        $this->assertGreaterThan(500, strlen($buyerPdfBytes));

        // 7. PDF Consolidated Warehouse Picking List
        $pickPdfRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/supplier/reports/pdf')
                ->withQueryParams([
                    'mode' => 'picklist',
                    'scope' => 'queue',
                    'order_ids' => "{$openOrderA},{$openOrderB}",
                ])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $pickPdfRes->getStatusCode());
        $this->assertSame('application/pdf', $pickPdfRes->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('supplier-picking-list-', $pickPdfRes->getHeaderLine('Content-Disposition'));
        $pickPdfBytes = (string) $pickPdfRes->getBody();
        $this->assertStringStartsWith('%PDF-', $pickPdfBytes);
        $this->assertGreaterThan(500, strlen($pickPdfBytes));

        // 8. HTML renderer verification: Picking List is blind (no prices) & grouped by Category
        $pickHtml = $this->pdfReportService->renderPickingListHtml([
            [
                'category_name' => 'Vegetables',
                'product_name' => $prod1Name,
                'unit_name' => 'Kg',
                'total_quantity' => 7.0,
                'order_count' => 2,
                'order_numbers' => "ORD-P28-OPENA-{$suffix}, ORD-P28-OPENB-{$suffix}",
            ],
        ], [
            'order_count' => 2,
            'scope_label' => 'Selected Orders (2)',
        ]);
        $this->assertStringContainsString('Consolidated Warehouse Picking List', $pickHtml);
        $this->assertStringContainsString('Vegetables', $pickHtml);
        $this->assertStringContainsString('7 Kg', $pickHtml);
        $this->assertStringContainsString('2 orders', $pickHtml);
        $this->assertStringContainsString('pick-box', $pickHtml);
        $this->assertStringNotContainsString('Unit Price', $pickHtml);
        $this->assertStringNotContainsString('Line Total', $pickHtml);
        $this->assertStringNotContainsString('ZAR', $pickHtml);

        // 9. HTML renderer verification: Supplier Statement shows Active Revenue excluding declined/cancelled
        $stmtHtml = $this->pdfReportService->renderSupplierStatementHtml([
            [
                'order_number' => "ORD-P28-DELA-{$suffix}",
                'status' => 'delivered',
                'ordered_at' => $now,
                'po_number' => "PO-DEL-{$suffix}",
                'requested_delivery_date' => '2026-12-08',
                'total_amount' => 300.00,
                'customer' => [
                    'company_name' => "Greenhouse Cafe {$suffix}",
                    'contact_name' => 'Lerato Mokoena',
                ],
                'items' => [
                    [
                        'product_name_snapshot' => $prod1Name,
                        'unit_name_snapshot' => 'Kg',
                        'quantity' => 10,
                        'unit_price_snapshot' => 30.00,
                        'line_total' => 300.00,
                    ],
                ],
            ],
            [
                'order_number' => "ORD-P28-DEC-{$suffix}",
                'status' => 'declined',
                'ordered_at' => $now,
                'po_number' => null,
                'requested_delivery_date' => null,
                'total_amount' => 999.00,
                'customer' => [
                    'company_name' => "Greenhouse Cafe {$suffix}",
                    'contact_name' => 'Lerato Mokoena',
                ],
                'items' => [],
            ],
        ], [
            'buyer' => [
                'company_name' => "Greenhouse Cafe {$suffix}",
                'contact_name' => 'Lerato Mokoena',
                'email' => "greenhouse-{$suffix}@example.co.za",
                'phone' => '0115551234',
                'location' => 'Johannesburg',
            ],
        ]);
        $this->assertStringContainsString('Buyer Account Details', $stmtHtml);
        $this->assertStringContainsString("Greenhouse Cafe {$suffix}", $stmtHtml);
        $this->assertStringContainsString('R300.00', $stmtHtml);
        $this->assertStringContainsString('R999.00', $stmtHtml);
        $this->assertStringContainsString('1 active orders', $stmtHtml);
        $this->assertStringContainsString('1 excluded', $stmtHtml);
    }

    private function insertUser(
        string $role,
        ?string $companyName,
        string $contactName,
        string $email,
        string $now
    ): int {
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
            'phone' => '0110002828',
            'location' => 'Johannesburg',
            'password_hash' => password_hash('Secret123!', PASSWORD_BCRYPT),
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $id = $this->db->getInsertId();
        $this->createdUserIds[] = $id;

        return $id;
    }

    /**
     * @param list<array{product_id: int, name: string, unit: string, qty: float|int, price: float}> $items
     */
    private function insertOrder(
        int $userId,
        string $orderNumber,
        string $status,
        ?string $poNumber,
        ?string $requestedDeliveryDate,
        ?string $notes,
        array $items,
        string $now
    ): int {
        $totalAmount = 0.0;
        foreach ($items as $item) {
            $totalAmount += ((float) $item['qty']) * ((float) $item['price']);
        }

        $this->db->query('INSERT INTO orders', [
            'order_number' => $orderNumber,
            'user_id' => $userId,
            'status' => $status,
            'total_amount' => round($totalAmount, 2),
            'notes' => $notes,
            'po_number' => $poNumber,
            'requested_delivery_date' => $requestedDeliveryDate,
            'ordered_at' => $now,
            'delivered_at' => $status === 'delivered' ? $now : null,
            'cancelled_at' => $status === 'cancelled' ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $orderId = $this->db->getInsertId();
        $this->createdOrderIds[] = $orderId;

        foreach ($items as $item) {
            $lineTotal = round(((float) $item['qty']) * ((float) $item['price']), 2);
            $this->db->query('INSERT INTO order_items', [
                'order_id' => $orderId,
                'product_id' => $item['product_id'],
                'product_name_snapshot' => $item['name'],
                'unit_name_snapshot' => $item['unit'],
                'unit_price_snapshot' => $item['price'],
                'quantity' => $item['qty'],
                'line_total' => $lineTotal,
            ]);
        }

        return $orderId;
    }
}
