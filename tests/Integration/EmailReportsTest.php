<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\EmailLogRepository;
use App\Services\AuthService;
use DI\ContainerBuilder;
use Dibi\Connection;
use Dotenv\Dotenv;
use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

final class EmailReportsTest extends TestCase
{
    private App $app;
    private Connection $db;
    private AuthService $authService;
    private EmailLogRepository $emailLogRepository;

    /** @var list<int> */
    private array $createdUserIds = [];
    /** @var list<int> */
    private array $createdEmailLogIds = [];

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
        $this->emailLogRepository = $container->get(EmailLogRepository::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdEmailLogIds as $logId) {
            $this->db->query('DELETE FROM email_logs WHERE id = %i', $logId);
        }
        foreach ($this->createdUserIds as $userId) {
            $this->db->query('DELETE FROM users WHERE id = %i', $userId);
        }
    }

    public function testSupplierAndCustomerEmailReportsViewsAndApiFilters(): void
    {
        $reqFactory = new ServerRequestFactory();
        $cookieName = $this->authService->getCookieName();
        $suffix = bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');

        // 1. Create a test company buyer
        $buyerEmail = "reports-buyer-{$suffix}@example.co.za";
        $this->db->query('INSERT INTO users', [
            'role' => 'company',
            'company_name' => "Harvest Table {$suffix}",
            'contact_name' => 'Naledi Khumalo',
            'email' => $buyerEmail,
            'phone' => '+27 11 555 0199',
            'location' => 'Sandton, Johannesburg',
            'password_hash' => password_hash('SecretPass123!', PASSWORD_DEFAULT),
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $buyerId = $this->db->getInsertId();
        $this->createdUserIds[] = $buyerId;

        $buyerToken = $this->authService->issueToken([
            'id' => $buyerId,
            'role' => 'company',
            'email' => $buyerEmail,
        ]);

        // Seed 3 email logs for buyer (2 sent, 1 failed)
        $this->createdEmailLogIds[] = $this->emailLogRepository->log(
            $buyerId,
            $buyerEmail,
            'order_confirmation',
            "Order Confirmation #{$suffix}-1",
            'sent'
        );
        $this->createdEmailLogIds[] = $this->emailLogRepository->log(
            $buyerId,
            $buyerEmail,
            'order_status_update',
            "Order Dispatched #{$suffix}-2",
            'sent'
        );
        $this->createdEmailLogIds[] = $this->emailLogRepository->log(
            $buyerId,
            $buyerEmail,
            'password_changed',
            "Security Alert #{$suffix}-3",
            'failed',
            'SMTP timeout'
        );

        // 2. Role enforcement on /supplier/email-reports
        $unauth = $this->app->handle($reqFactory->createServerRequest('GET', '/supplier/email-reports'));
        $this->assertContains($unauth->getStatusCode(), [302, 401]);

        $forbidden = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/supplier/email-reports')
                ->withCookieParams([$cookieName => $buyerToken])
        );
        $this->assertSame(403, $forbidden->getStatusCode());

        // 3. Customer dashboard renders Email Reports tab & panel
        $customerPage = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/dashboard')
                ->withCookieParams([$cookieName => $buyerToken])
        );
        $this->assertSame(200, $customerPage->getStatusCode());
        $customerHtml = (string) $customerPage->getBody();
        $this->assertStringContainsString('data-dashboard-tab="email-reports"', $customerHtml);
        $this->assertStringContainsString('data-email-reports-panel="true"', $customerHtml);
        $this->assertStringContainsString('data-email-reports-callout="true"', $customerHtml);

        // 4. Customer API: all + pagination (per_page=2)
        $page1Res = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/profile/email-reports')
                ->withQueryParams(['status' => 'all', 'page' => '1', 'per_page' => '2'])
                ->withCookieParams([$cookieName => $buyerToken])
        );
        $this->assertSame(200, $page1Res->getStatusCode());
        $page1 = json_decode((string) $page1Res->getBody(), true);
        $this->assertTrue($page1['success']);
        $this->assertSame($buyerEmail, $page1['data']['user']['email']);
        $this->assertSame("Harvest Table {$suffix}", $page1['data']['user']['company_name']);
        $this->assertCount(2, $page1['data']['notifications']);
        $this->assertSame(3, $page1['data']['status_counts']['all']);
        $this->assertSame(2, $page1['data']['status_counts']['sent']);
        $this->assertSame(1, $page1['data']['status_counts']['failed']);
        $this->assertSame(2, $page1['data']['pagination']['total_pages']);

        // 5. Filter by status=failed
        $failedRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/profile/email-reports')
                ->withQueryParams(['status' => 'failed'])
                ->withCookieParams([$cookieName => $buyerToken])
        );
        $this->assertSame(200, $failedRes->getStatusCode());
        $failedData = json_decode((string) $failedRes->getBody(), true)['data'];
        $this->assertCount(1, $failedData['notifications']);
        $this->assertSame('failed', $failedData['notifications'][0]['status']);
        $this->assertSame("Security Alert #{$suffix}-3", $failedData['notifications'][0]['subject']);
        $this->assertSame('SMTP timeout', $failedData['notifications'][0]['error_message']);

        // 6. Search filter + status=sent
        $searchRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/profile/email-reports')
                ->withQueryParams(['status' => 'sent', 'search' => "Dispatched #{$suffix}-2"])
                ->withCookieParams([$cookieName => $buyerToken])
        );
        $this->assertSame(200, $searchRes->getStatusCode());
        $searchData = json_decode((string) $searchRes->getBody(), true)['data'];
        $this->assertCount(1, $searchData['notifications']);
        $this->assertSame("Order Dispatched #{$suffix}-2", $searchData['notifications'][0]['subject']);

        // 7. Invalid status returns 422
        $invalidRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/profile/email-reports')
                ->withQueryParams(['status' => 'bounced'])
                ->withCookieParams([$cookieName => $buyerToken])
        );
        $this->assertSame(422, $invalidRes->getStatusCode());

        // 8. Supplier view & API access
        $supplier = $this->db->query('SELECT * FROM users WHERE role = %s LIMIT 1', 'supplier')->fetch();
        $this->assertNotNull($supplier);
        $supplierId = (int) $supplier['id'];
        $supplierEmail = (string) $supplier['email'];
        $supplierToken = $this->authService->issueToken([
            'id' => $supplierId,
            'role' => 'supplier',
            'email' => $supplierEmail,
        ]);

        $this->createdEmailLogIds[] = $this->emailLogRepository->log(
            $supplierId,
            $supplierEmail,
            'supplier_order_alert',
            "Supplier Alert #{$suffix}",
            'sent'
        );

        $supplierPage = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/supplier/email-reports')
                ->withQueryParams(['status' => 'failed', 'audience' => 'customer'])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $supplierPage->getStatusCode());
        $supplierHtml = (string) $supplierPage->getBody();
        $this->assertStringContainsString("emailReportsPanel('failed', true, true, 'customer')", $supplierHtml);
        $this->assertStringContainsString('data-supplier-tab="email-reports"', $supplierHtml);

        $supplierApiRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/profile/email-reports')
                ->withQueryParams(['search' => "Supplier Alert #{$suffix}"])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $supplierApiRes->getStatusCode());
        $supplierApi = json_decode((string) $supplierApiRes->getBody(), true)['data'];
        $this->assertSame($supplierEmail, $supplierApi['user']['email']);
        $this->assertCount(1, $supplierApi['notifications']);
        $this->assertSame("Supplier Alert #{$suffix}", $supplierApi['notifications'][0]['subject']);
        $this->assertSame('supplier', $supplierApi['notifications'][0]['audience']);
        $this->assertSame(1, $supplierApi['audience_counts']['supplier']);

        // 9. Supplier dual-stream: sees outbound customer order emails, but NEVER customer security emails
        $supplierAllForSuffix = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/profile/email-reports')
                ->withQueryParams(['audience' => 'all', 'search' => $suffix])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $supplierAllForSuffix->getStatusCode());
        $dualData = json_decode((string) $supplierAllForSuffix->getBody(), true)['data'];
        // Expects: 1 supplier_order_alert + 2 customer order emails (order_confirmation, order_status_update),
        // excluding customer's password_changed security email.
        $this->assertSame(3, $dualData['audience_counts']['all']);
        $this->assertSame(1, $dualData['audience_counts']['supplier']);
        $this->assertSame(2, $dualData['audience_counts']['customer']);
        $subjects = array_column($dualData['notifications'], 'subject');
        $this->assertContains("Supplier Alert #{$suffix}", $subjects);
        $this->assertContains("Order Confirmation #{$suffix}-1", $subjects);
        $this->assertContains("Order Dispatched #{$suffix}-2", $subjects);
        $this->assertNotContains("Security Alert #{$suffix}-3", $subjects);

        // 10. Supplier audience=customer filter returns only customer order emails
        $customerStreamRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/profile/email-reports')
                ->withQueryParams(['audience' => 'customer', 'search' => $suffix])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(200, $customerStreamRes->getStatusCode());
        $customerStreamData = json_decode((string) $customerStreamRes->getBody(), true)['data'];
        $this->assertCount(2, $customerStreamData['notifications']);
        $this->assertSame('customer', $customerStreamData['notifications'][0]['audience']);

        // 11. Invalid audience filter returns 422
        $invalidAudienceRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/profile/email-reports')
                ->withQueryParams(['audience' => 'everyone'])
                ->withCookieParams([$cookieName => $supplierToken])
        );
        $this->assertSame(422, $invalidAudienceRes->getStatusCode());
    }
}
