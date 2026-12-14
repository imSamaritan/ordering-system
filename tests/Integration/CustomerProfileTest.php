<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\EmailLogRepository;
use App\Services\AuthService;
use App\Services\EmailService;
use DI\ContainerBuilder;
use Dibi\Connection;
use Dotenv\Dotenv;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

final class CustomerProfileTest extends TestCase
{
    private App $app;
    private Connection $db;
    private AuthService $authService;
    /** @var list<int> */
    private array $createdUserIds = [];
    /** @var list<int> */
    private array $demotedSupplierIds = [];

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

        foreach ($this->db->query("SELECT id FROM users WHERE role = 'supplier'")->fetchAll() as $row) {
            $id = (int) $row['id'];
            $this->demotedSupplierIds[] = $id;
            $this->db->query("UPDATE users SET role = 'company' WHERE id = %i", $id);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->createdUserIds as $userId) {
            $this->db->query('DELETE FROM email_logs WHERE user_id = %i', $userId);
            $this->db->query('DELETE FROM users WHERE id = %i', $userId);
        }
        foreach ($this->demotedSupplierIds as $supplierId) {
            $this->db->query("UPDATE users SET role = 'supplier' WHERE id = %i", $supplierId);
        }
    }

    private function createTestUser(string $role, string $password = 'InitialPass123!'): array
    {
        $now = date('Y-m-d H:i:s');
        $suffix = bin2hex(random_bytes(4));
        $email = "phpunit-profile-{$role}-{$suffix}@example.co.za";

        $this->db->query('INSERT INTO users', [
            'role' => $role,
            'company_name' => $role === 'company' ? 'Initial Co' : ($role === 'supplier' ? 'Initial Farms' : null),
            'contact_name' => ucfirst($role) . ' Contact',
            'email' => $email,
            'phone' => '+27 11 555 0001',
            'location' => 'Johannesburg',
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'email_verified_at' => $now,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $id = $this->db->getInsertId();
        $this->createdUserIds[] = $id;

        $token = $this->authService->issueToken([
            'id' => $id,
            'role' => $role,
            'email' => $email,
        ]);

        return ['id' => $id, 'email' => $email, 'role' => $role, 'token' => $token];
    }

    public function testUnauthenticatedProfileRequestsReturn401(): void
    {
        $reqFactory = new ServerRequestFactory();

        $res1 = $this->app->handle($reqFactory->createServerRequest('GET', '/api/v1/profile'));
        $this->assertSame(401, $res1->getStatusCode());

        $res2 = $this->app->handle($reqFactory->createServerRequest('GET', '/api/v1/customer/profile'));
        $this->assertSame(401, $res2->getStatusCode());
    }

    public function testCompanyProfileUpdatePasswordChangeAndPaginatedNotificationHistory(): void
    {
        $reqFactory = new ServerRequestFactory();
        $streamFactory = new StreamFactory();
        $cookieName = $this->authService->getCookieName();

        $company = $this->createTestUser('company', 'OldSecret123!');
        $otherUser = $this->createTestUser('customer', 'OtherSecret123!');

        // Seed 3 email logs for company and 1 for otherUser
        for ($i = 1; $i <= 3; $i++) {
            $this->db->query('INSERT INTO email_logs', [
                'order_id' => null,
                'user_id' => $company['id'],
                'recipient_email' => $company['email'],
                'email_type' => 'order_confirmation',
                'subject' => "Company Email #{$i}",
                'status' => 'sent',
                'error_message' => null,
                'sent_at' => date('Y-m-d H:i:s', time() - (10 - $i) * 60),
            ]);
        }
        $this->db->query('INSERT INTO email_logs', [
            'order_id' => null,
            'user_id' => $otherUser['id'],
            'recipient_email' => $otherUser['email'],
            'email_type' => 'order_confirmation',
            'subject' => 'Other User Secret Email',
            'status' => 'sent',
            'error_message' => null,
            'sent_at' => date('Y-m-d H:i:s'),
        ]);

        // 1. GET /api/v1/profile?page=1&per_page=2
        $getRes = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/profile')
                ->withQueryParams(['page' => '1', 'per_page' => '2'])
                ->withCookieParams([$cookieName => $company['token']])
        );
        $this->assertSame(200, $getRes->getStatusCode());
        $payload = json_decode((string) $getRes->getBody(), true);
        $this->assertTrue($payload['success']);
        $this->assertSame($company['email'], $payload['data']['user']['email']);
        $this->assertCount(2, $payload['data']['notifications']);
        $this->assertSame(3, $payload['data']['pagination']['total']);
        $this->assertSame(2, $payload['data']['pagination']['total_pages']);
        $this->assertSame('Company Email #3', $payload['data']['notifications'][0]['subject']);

        // Page 2 returns the remaining 1 notification and never leaks otherUser's email
        $page2Res = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/profile')
                ->withQueryParams(['page' => '2', 'per_page' => '2'])
                ->withCookieParams([$cookieName => $company['token']])
        );
        $this->assertSame(200, $page2Res->getStatusCode());
        $page2Payload = json_decode((string) $page2Res->getBody(), true);
        $this->assertCount(1, $page2Payload['data']['notifications']);
        $this->assertSame('Company Email #1', $page2Payload['data']['notifications'][0]['subject']);

        // 2. PATCH /api/v1/profile rejects blank company_name for company role
        $badPatch = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', '/api/v1/profile')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $company['token']])
                ->withBody($streamFactory->createStream((string) json_encode([
                    'company_name' => '',
                    'contact_name' => 'Updated Buyer',
                ])))
        );
        $this->assertSame(422, $badPatch->getStatusCode());
        $badPatchPayload = json_decode((string) $badPatch->getBody(), true);
        $this->assertArrayHasKey('company_name', $badPatchPayload['errors']);

        // 3. PATCH /api/v1/profile updates allowed fields and ignores email/role tampering
        $okPatch = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', '/api/v1/profile')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $company['token']])
                ->withBody($streamFactory->createStream((string) json_encode([
                    'company_name' => 'Fresh Valley Kitchen',
                    'contact_name' => 'Thabo Mokoena',
                    'phone' => '+27 11 555 9999',
                    'location' => '42 Rivonia Rd, Sandton',
                    'email' => 'hacked@example.com',
                    'role' => 'supplier',
                ])))
        );
        $this->assertSame(200, $okPatch->getStatusCode());
        $okPatchPayload = json_decode((string) $okPatch->getBody(), true);
        $this->assertSame('Fresh Valley Kitchen', $okPatchPayload['data']['user']['company_name']);
        $this->assertSame('Thabo Mokoena', $okPatchPayload['data']['user']['contact_name']);
        $this->assertSame('+27 11 555 9999', $okPatchPayload['data']['user']['phone']);
        $this->assertSame('42 Rivonia Rd, Sandton', $okPatchPayload['data']['user']['location']);
        $this->assertSame($company['email'], $okPatchPayload['data']['user']['email']);
        $this->assertSame('company', $okPatchPayload['data']['user']['role']);

        // 4. POST /api/v1/profile/change-password rejects wrong current password
        $wrongPass = $this->app->handle(
            $reqFactory->createServerRequest('POST', '/api/v1/profile/change-password')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $company['token']])
                ->withBody($streamFactory->createStream((string) json_encode([
                    'current_password' => 'WrongPassword!',
                    'new_password' => 'NewStrongPass123!',
                    'confirm_password' => 'NewStrongPass123!',
                ])))
        );
        $this->assertSame(422, $wrongPass->getStatusCode());

        // 5. POST /api/v1/profile/change-password succeeds and logs security notification email
        $okPass = $this->app->handle(
            $reqFactory->createServerRequest('POST', '/api/v1/profile/change-password')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $company['token']])
                ->withBody($streamFactory->createStream((string) json_encode([
                    'current_password' => 'OldSecret123!',
                    'new_password' => 'NewStrongPass123!',
                    'confirm_password' => 'NewStrongPass123!',
                ])))
        );
        $this->assertSame(200, $okPass->getStatusCode());
        $okPassPayload = json_decode((string) $okPass->getBody(), true);
        $this->assertTrue($okPassPayload['data']['email_sent']);

        $updatedRow = $this->db->query('SELECT password_hash FROM users WHERE id = %i', $company['id'])->fetch();
        $this->assertNotNull($updatedRow);
        $this->assertTrue(password_verify('NewStrongPass123!', (string) $updatedRow['password_hash']));

        $secEmail = $this->db->query(
            'SELECT email_type, status FROM email_logs WHERE user_id = %i AND email_type = %s ORDER BY id DESC LIMIT 1',
            $company['id'],
            'password_changed'
        )->fetch();
        $this->assertNotNull($secEmail);
        $this->assertSame('sent', (string) $secEmail['status']);
    }

    public function testCustomerAliasAndSupplierAccountProfileSelfService(): void
    {
        $reqFactory = new ServerRequestFactory();
        $streamFactory = new StreamFactory();
        $cookieName = $this->authService->getCookieName();

        $customer = $this->createTestUser('customer', 'CustPass123!');
        $supplier = $this->createTestUser('supplier', 'SuppPass123!');

        // Customer can update profile via /api/v1/customer/profile with empty company_name
        $custPatch = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', '/api/v1/customer/profile')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $customer['token']])
                ->withBody($streamFactory->createStream((string) json_encode([
                    'company_name' => '',
                    'contact_name' => 'Lerato Ndlovu',
                    'phone' => '+27 82 111 2222',
                    'location' => 'Pretoria East',
                ])))
        );
        $this->assertSame(200, $custPatch->getStatusCode());
        $custPayload = json_decode((string) $custPatch->getBody(), true);
        $this->assertNull($custPayload['data']['user']['company_name']);
        $this->assertSame('Lerato Ndlovu', $custPayload['data']['user']['contact_name']);

        // Supplier is blocked from /api/v1/customer/profile (403)
        $suppCustomerRoute = $this->app->handle(
            $reqFactory->createServerRequest('GET', '/api/v1/customer/profile')
                ->withCookieParams([$cookieName => $supplier['token']])
        );
        $this->assertSame(403, $suppCustomerRoute->getStatusCode());

        // Supplier uses /api/v1/profile and /api/v1/profile/change-password successfully
        $suppPatch = $this->app->handle(
            $reqFactory->createServerRequest('PATCH', '/api/v1/profile')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $supplier['token']])
                ->withBody($streamFactory->createStream((string) json_encode([
                    'company_name' => 'Highveld Fresh Produce Wholesale',
                    'contact_name' => 'Sipho Dlamini',
                    'phone' => '+27 11 444 8888',
                    'location' => 'Joburg Market Hall 3',
                ])))
        );
        $this->assertSame(200, $suppPatch->getStatusCode());
        $suppPayload = json_decode((string) $suppPatch->getBody(), true);
        $this->assertSame('Highveld Fresh Produce Wholesale', $suppPayload['data']['user']['company_name']);
        $this->assertSame('supplier', $suppPayload['data']['user']['role']);

        $suppPass = $this->app->handle(
            $reqFactory->createServerRequest('POST', '/api/v1/profile/change-password')
                ->withHeader('Content-Type', 'application/json')
                ->withCookieParams([$cookieName => $supplier['token']])
                ->withBody($streamFactory->createStream((string) json_encode([
                    'current_password' => 'SuppPass123!',
                    'new_password' => 'SuppNewPass456!',
                    'confirm_password' => 'SuppNewPass456!',
                ])))
        );
        $this->assertSame(200, $suppPass->getStatusCode());
        $suppPassPayload = json_decode((string) $suppPass->getBody(), true);
        $this->assertTrue($suppPassPayload['data']['email_sent']);
    }

    public function testEmailServiceAppliesDeliverabilityHardeningHeaders(): void
    {
        $user = $this->createTestUser('customer', 'HeaderPass123!');

        $capturedMailer = null;
        $fakeMailer = new class (true) extends PHPMailer {
            public function send(): bool
            {
                return true;
            }
        };

        $service = new EmailService(
            [
                'host' => 'smtp.example.co.za',
                'port' => 587,
                'encryption' => 'tls',
                'user' => 'no-reply@asamaritan-order-management-sys.co.za',
                'pass' => 'secret',
                'from_email' => 'no-reply@asamaritan-order-management-sys.co.za',
                'from_name' => 'Fresh Produce',
            ],
            new EmailLogRepository($this->db),
            false,
            static function () use ($fakeMailer, &$capturedMailer): PHPMailer {
                $capturedMailer = $fakeMailer;

                return $fakeMailer;
            }
        );

        $result = $service->send(
            $user['id'],
            $user['email'],
            'Test Buyer',
            'password_changed',
            'Password updated for your Fresh Produce account',
            '<p>Your password was updated.</p>',
            'Your password was updated.'
        );

        $this->assertTrue($result['sent']);
        $this->assertNotNull($capturedMailer);
        $this->assertSame('asamaritan-order-management-sys.co.za', $capturedMailer->Hostname);
        $this->assertSame('asamaritan-order-management-sys.co.za', $capturedMailer->Helo);
        $this->assertSame('no-reply@asamaritan-order-management-sys.co.za', $capturedMailer->Sender);
        $this->assertSame(' ', $capturedMailer->XMailer);

        $customHeaders = $capturedMailer->getCustomHeaders();
        $headerMap = [];
        foreach ($customHeaders as $pair) {
            $headerMap[$pair[0]] = $pair[1];
        }

        $this->assertSame('auto-generated', $headerMap['Auto-Submitted'] ?? null);
        $this->assertSame('OOF, AutoReply', $headerMap['X-Auto-Response-Suppress'] ?? null);
    }
}
