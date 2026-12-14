<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Services\AuthService;
use DI\ContainerBuilder;
use Dibi\Connection;
use Dibi\UniqueConstraintViolationException;
use Dotenv\Dotenv;
use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

final class SupplierRegistrationTest extends TestCase
{
    private App $app;
    private Connection $db;
    private AuthService $authService;
    private string $jwtSecret = '';

    /** @var list<int> */
    private array $demotedSupplierIds = [];
    /** @var list<array<string, mixed>> */
    private array $savedSetupTokens = [];
    /** @var list<int> */
    private array $createdUserIds = [];
    /** @var list<int> */
    private array $createdOrderIds = [];

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 2);
        Dotenv::createImmutable($root)->safeLoad();
        $_ENV['MAIL_DRY_RUN'] = 'true';
        $_ENV['APP_DEBUG'] = 'true';
        $_ENV['RATE_LIMIT_ENABLED'] = 'false';

        $containerBuilder = new ContainerBuilder();
        $containerBuilder->addDefinitions(require $root . '/config/container.php');
        $container = $containerBuilder->build();

        AppFactory::setContainer($container);
        $this->app = AppFactory::create();
        (require $root . '/config/middleware.php')($this->app);
        (require $root . '/config/routes.php')($this->app);

        $this->db = $container->get(Connection::class);
        $this->authService = $container->get(AuthService::class);
        /** @var array<string, mixed> $settings */
        $settings = $container->get('settings');
        $this->jwtSecret = (string) ($settings['jwt']['secret'] ?? '');

        // Save and isolate existing supplier_setup_tokens rows
        foreach ($this->db->query('SELECT * FROM supplier_setup_tokens')->fetchAll() as $row) {
            $this->savedSetupTokens[] = $row->toArray();
        }
        $this->db->query('DELETE FROM supplier_setup_tokens');

        // Temporarily demote any pre-existing supplier row(s) so tests run cleanly against uq_users_single_supplier
        foreach ($this->db->query("SELECT id FROM users WHERE role = 'supplier'")->fetchAll() as $row) {
            $id = (int) $row['id'];
            $this->demotedSupplierIds[] = $id;
            $this->db->query("UPDATE users SET role = 'company' WHERE id = %i", $id);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->createdOrderIds as $orderId) {
            $this->db->query('DELETE FROM orders WHERE id = %i', $orderId);
        }

        // Remove any test supplier_setup_tokens before deleting created users
        $this->db->query('DELETE FROM supplier_setup_tokens');

        foreach ($this->createdUserIds as $userId) {
            $this->db->query('DELETE FROM users WHERE id = %i', $userId);
        }
        // Clean up any leftover test supplier rows
        $this->db->query("DELETE FROM users WHERE email LIKE 'phpunit-sup-%@example.co.za'");

        // Restore originally demoted supplier row(s)
        foreach ($this->demotedSupplierIds as $supplierId) {
            $this->db->query("UPDATE users SET role = 'supplier' WHERE id = %i", $supplierId);
        }

        // Restore original setup token rows
        foreach ($this->savedSetupTokens as $tokenRow) {
            $this->db->query('INSERT INTO supplier_setup_tokens', $tokenRow);
        }
    }

    public function testEndToEndBrowserSetupTokenRegistrationTypoRecoveryLockoutAndRouting(): void
    {
        $reqFactory = new ServerRequestFactory();
        $streamFactory = new StreamFactory();
        $suffix = bin2hex(random_bytes(4));

        // 1. Public /register hides Supplier option when no invite token is present
        $publicRegisterRes = $this->app->handle($reqFactory->createServerRequest('GET', '/register'));
        $this->assertSame(200, $publicRegisterRes->getStatusCode());
        $this->assertStringNotContainsString('Primary Supplier Onboarding', (string) $publicRegisterRes->getBody());

        // Direct API supplier registration without invite token returns 403
        $missingTokenRes = $this->postJson('/api/v1/auth/register', [
            'role' => 'supplier',
            'company_name' => 'Unauthorized Supplier',
            'contact_name' => 'Attacker',
            'email' => "phpunit-sup-unauth-{$suffix}@example.co.za",
            'password' => 'StrongPass#2026',
        ]);
        $this->assertSame(403, $missingTokenRes['status']);

        // 2. /setup/supplier rejects wrong secret and issues a DB-backed invite token for valid JWT_SECRET
        $setupPageRes = $this->app->handle($reqFactory->createServerRequest('GET', '/setup/supplier'));
        $this->assertSame(200, $setupPageRes->getStatusCode());
        $this->assertStringContainsString('Primary Supplier Setup', (string) $setupPageRes->getBody());

        $wrongSecretRes = $this->postJson('/api/v1/auth/supplier-setup-token', [
            'setup_secret' => 'wrong-secret-value',
        ]);
        $this->assertSame(403, $wrongSecretRes['status']);
        $this->assertSame(0, (int) $this->db->query('SELECT COUNT(*) FROM supplier_setup_tokens')->fetchSingle());

        $firstTokenRes = $this->postJson('/api/v1/auth/supplier-setup-token', [
            'setup_secret' => $this->jwtSecret,
        ]);
        $this->assertSame(201, $firstTokenRes['status']);
        $firstToken = (string) ($firstTokenRes['body']['data']['invite_token'] ?? '');
        $this->assertGreaterThanOrEqual(48, strlen($firstToken));

        // Issuing a second token revokes the first (keeping both rows in DB)
        $secondTokenRes = $this->postJson('/api/v1/auth/supplier-setup-token', [
            'setup_secret' => $this->jwtSecret,
        ]);
        $this->assertSame(201, $secondTokenRes['status']);
        $activeToken = (string) ($secondTokenRes['body']['data']['invite_token'] ?? '');
        $this->assertNotSame($firstToken, $activeToken);
        $this->assertSame(2, (int) $this->db->query('SELECT COUNT(*) FROM supplier_setup_tokens')->fetchSingle());

        // Revoked token is rejected
        $revokedAttempt = $this->postJson('/api/v1/auth/register', [
            'role' => 'supplier',
            'company_name' => 'Revoked Attempt Co',
            'contact_name' => 'Owner',
            'email' => "phpunit-sup-revoked-{$suffix}@example.co.za",
            'password' => 'StrongPass#2026',
            'supplier_setup_token' => $firstToken,
        ]);
        $this->assertSame(403, $revokedAttempt['status']);

        // /register?supplier_invite=<activeToken> shows Supplier onboarding UI
        $inviteRegisterReq = $reqFactory->createServerRequest('GET', '/register')
            ->withQueryParams(['supplier_invite' => $activeToken]);
        $inviteRegisterRes = $this->app->handle($inviteRegisterReq);
        $this->assertSame(200, $inviteRegisterRes->getStatusCode());
        $this->assertStringContainsString('Primary Supplier Onboarding', (string) $inviteRegisterRes->getBody());

        // 3. First supplier signup with mistyped email, then typo recovery before verification
        $typoEmail = "phpunit-sup-typo-{$suffix}@example.co.za";
        $typoRes = $this->postJson('/api/v1/auth/register', [
            'role' => 'supplier',
            'company_name' => 'Fresh Produce HQ',
            'contact_name' => 'Primary Owner',
            'email' => $typoEmail,
            'password' => 'StrongPass#2026',
            'supplier_setup_token' => $activeToken,
        ]);
        $this->assertSame(201, $typoRes['status']);

        $correctedEmail = "phpunit-sup-real-{$suffix}@example.co.za";
        $correctedRes = $this->postJson('/api/v1/auth/register', [
            'role' => 'supplier',
            'company_name' => 'Fresh Produce HQ',
            'contact_name' => 'Primary Owner',
            'email' => $correctedEmail,
            'password' => 'StrongPass#2026',
            'supplier_setup_token' => $activeToken,
        ]);
        $this->assertSame(201, $correctedRes['status']);
        $supplierId = (int) ($correctedRes['body']['data']['user']['id'] ?? 0);
        $this->assertGreaterThan(0, $supplierId);
        $this->createdUserIds[] = $supplierId;

        // Only 1 supplier row exists, and the typo email was replaced
        $this->assertSame(1, (int) $this->db->query("SELECT COUNT(*) FROM users WHERE role = 'supplier'")->fetchSingle());
        $this->assertNull($this->db->query('SELECT id FROM users WHERE email = %s', $typoEmail)->fetchSingle());

        // 4. Verify supplier email -> marks token used (kept in DB) and permanently locks future signups
        $debugVerifyUrl = (string) ($correctedRes['body']['data']['debug_verify_url'] ?? '');
        $this->assertNotSame('', $debugVerifyUrl);
        parse_str((string) parse_url($debugVerifyUrl, PHP_URL_QUERY), $verifyParams);
        $verifyToken = (string) ($verifyParams['token'] ?? '');
        $this->assertNotSame('', $verifyToken);

        $verifyReq = $reqFactory->createServerRequest('GET', '/api/v1/auth/verify-email')
            ->withQueryParams(['token' => $verifyToken]);
        $verifyRes = $this->app->handle($verifyReq);
        $this->assertSame(200, $verifyRes->getStatusCode());

        // Token row is retained in DB and marked as used
        $activeTokenRow = $this->db->query(
            'SELECT used_at, used_by_user_id FROM supplier_setup_tokens WHERE token_hash = %s',
            hash('sha256', $activeToken)
        )->fetch();
        $this->assertNotNull($activeTokenRow);
        $this->assertNotNull($activeTokenRow['used_at']);
        $this->assertSame($supplierId, (int) $activeTokenRow['used_by_user_id']);

        // Subsequent setup page & token requests & supplier registrations are permanently blocked
        $lockedSetupPage = $this->app->handle($reqFactory->createServerRequest('GET', '/setup/supplier'));
        $this->assertStringContainsString('Supplier Setup Locked', (string) $lockedSetupPage->getBody());

        $lockedTokenIssue = $this->postJson('/api/v1/auth/supplier-setup-token', [
            'setup_secret' => $this->jwtSecret,
        ]);
        $this->assertSame(403, $lockedTokenIssue['status']);

        $secondSupplierAttempt = $this->postJson('/api/v1/auth/register', [
            'role' => 'supplier',
            'company_name' => 'Second Supplier',
            'contact_name' => 'Another Owner',
            'email' => "phpunit-sup-second-{$suffix}@example.co.za",
            'password' => 'StrongPass#2026',
            'supplier_setup_token' => $activeToken,
        ]);
        $this->assertSame(403, $secondSupplierAttempt['status']);

        // 5. DB-level unique constraint blocks direct INSERT of a second supplier
        $constraintTriggered = false;
        try {
            $now = date('Y-m-d H:i:s');
            $this->db->query('INSERT INTO users', [
                'role' => 'supplier',
                'company_name' => 'Direct SQL Supplier',
                'contact_name' => 'Direct Insert',
                'email' => "phpunit-sup-direct-{$suffix}@example.co.za",
                'password_hash' => password_hash('StrongPass#2026', PASSWORD_DEFAULT),
                'email_verified_at' => $now,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            $constraintTriggered = str_contains($e->getMessage(), 'uq_users_single_supplier');
        }
        $this->assertTrue($constraintTriggered, 'Expected uq_users_single_supplier unique constraint violation.');

        // 6. Regular customer registration still works after supplier lock
        $buyerEmail = "phpunit-sup-buyer-{$suffix}@example.co.za";
        $buyerRes = $this->postJson('/api/v1/auth/register', [
            'role' => 'customer',
            'contact_name' => 'Regular Buyer',
            'email' => $buyerEmail,
            'password' => 'StrongPass#2026',
        ]);
        $this->assertSame(201, $buyerRes['status']);
        $buyerId = (int) ($buyerRes['body']['data']['user']['id'] ?? 0);
        $this->createdUserIds[] = $buyerId;

        // Verify buyer and place an order -> alert routes to registered supplier's DB email
        $this->db->query('UPDATE users SET email_verified_at = NOW() WHERE id = %i', $buyerId);
        $buyerRow = $this->db->query('SELECT * FROM users WHERE id = %i', $buyerId)->fetch();
        $this->assertNotNull($buyerRow);
        $buyerJwt = $this->authService->issueToken($buyerRow->toArray());

        $productId = (int) $this->db->query('SELECT id FROM products WHERE is_active = 1 AND stock_quantity >= 10 LIMIT 1')->fetchSingle();
        $this->assertGreaterThan(0, $productId);

        $orderReq = $reqFactory->createServerRequest('POST', '/api/v1/orders')
            ->withHeader('Content-Type', 'application/json')
            ->withCookieParams([$this->authService->getCookieName() => $buyerJwt])
            ->withBody($streamFactory->createStream((string) json_encode([
                'items' => [['product_id' => $productId, 'quantity' => 1]],
            ])));
        $orderRes = $this->app->handle($orderReq);
        $this->assertSame(201, $orderRes->getStatusCode());
        /** @var array{data?: array<string, mixed>} $orderBody */
        $orderBody = json_decode((string) $orderRes->getBody(), true);
        $firstOrderId = (int) ($orderBody['data']['order']['id'] ?? 0);
        $this->createdOrderIds[] = $firstOrderId;
        $this->assertTrue((bool) ($orderBody['data']['emails']['supplier_sent'] ?? false));

        $alertLog = $this->db->query(
            "SELECT recipient_email, status FROM email_logs WHERE order_id = %i AND email_type = 'supplier_order_alert' ORDER BY id DESC LIMIT 1",
            $firstOrderId
        )->fetch();
        $this->assertNotNull($alertLog);
        $this->assertSame($correctedEmail, (string) $alertLog['recipient_email']);
        $this->assertSame('sent', (string) $alertLog['status']);

        // 7. Deactivated supplier -> order succeeds, supplier alert fails loudly (no silent fallback)
        $this->db->query('UPDATE users SET is_active = 0 WHERE id = %i', $supplierId);

        $orderReq2 = $reqFactory->createServerRequest('POST', '/api/v1/orders')
            ->withHeader('Content-Type', 'application/json')
            ->withCookieParams([$this->authService->getCookieName() => $buyerJwt])
            ->withBody($streamFactory->createStream((string) json_encode([
                'items' => [['product_id' => $productId, 'quantity' => 1]],
            ])));
        $orderRes2 = $this->app->handle($orderReq2);
        $this->assertSame(201, $orderRes2->getStatusCode());
        /** @var array{data?: array<string, mixed>} $orderBody2 */
        $orderBody2 = json_decode((string) $orderRes2->getBody(), true);
        $secondOrderId = (int) ($orderBody2['data']['order']['id'] ?? 0);
        $this->createdOrderIds[] = $secondOrderId;
        $this->assertFalse((bool) ($orderBody2['data']['emails']['supplier_sent'] ?? true));

        $failedLog = $this->db->query(
            "SELECT status, error_message FROM email_logs WHERE order_id = %i AND email_type = 'supplier_order_alert' ORDER BY id DESC LIMIT 1",
            $secondOrderId
        )->fetch();
        $this->assertNotNull($failedLog);
        $this->assertSame('failed', (string) $failedLog['status']);
        $this->assertStringContainsString('deactivated', (string) $failedLog['error_message']);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    private function postJson(string $path, array $payload): array
    {
        $reqFactory = new ServerRequestFactory();
        $streamFactory = new StreamFactory();

        $req = $reqFactory->createServerRequest('POST', $path)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($streamFactory->createStream((string) json_encode($payload)));

        $res = $this->app->handle($req);
        $decoded = json_decode((string) $res->getBody(), true);

        return [
            'status' => $res->getStatusCode(),
            'body' => is_array($decoded) ? $decoded : [],
        ];
    }
}
