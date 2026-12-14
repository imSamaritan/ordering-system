<?php

declare(strict_types=1);

use App\Controllers\AccountProfileController;
use App\Controllers\AuthController;
use App\Controllers\CatalogController;
use App\Controllers\CustomerDashboardController;
use App\Controllers\OrderController;
use App\Controllers\OrderTemplateController;
use App\Controllers\ReportController;
use App\Controllers\SupplierDashboardController;
use App\Middleware\JwtCookieAuthMiddleware;
use App\Middleware\RoleMiddleware;
use App\Support\ResponseHelper;
use App\Support\Timezone;
use Dibi\Connection;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Slim\Views\PhpRenderer;

return static function (App $app): void {
    $container = $app->getContainer();
    if ($container === null) {
        throw new RuntimeException('DI container is not configured on the Slim application.');
    }

    $app->get('/', function (Request $request, Response $response) use ($container): Response {
        /** @var PhpRenderer $view */
        $view = $container->get(PhpRenderer::class);

        return $view->render($response, 'home.php', [
            'title' => 'Fresh Produce Storefront',
            'pageScript' => 'pages/storefront.js',
        ]);
    });

    // Auth web views
    $app->get('/login', [AuthController::class, 'showLogin']);
    $app->get('/register', [AuthController::class, 'showRegister']);
    $app->get('/setup/supplier', [AuthController::class, 'showSupplierSetup']);
    $app->get('/verify-email', [AuthController::class, 'showVerifyEmail']);
    $app->get('/forgot-password', [AuthController::class, 'showForgotPassword']);
    $app->get('/reset-password', [AuthController::class, 'showResetPassword']);

    // Customer / Company Dashboard web view
    $app->get('/dashboard', [CustomerDashboardController::class, 'showDashboard'])
        ->add(new RoleMiddleware('customer', 'company'))
        ->add(JwtCookieAuthMiddleware::class);

    // Supplier Dashboard, Orders Invoices Archive, Email Reports & Inventory web views
    $app->get('/supplier', [SupplierDashboardController::class, 'showDashboard'])
        ->add(new RoleMiddleware('supplier'))
        ->add(JwtCookieAuthMiddleware::class);
    $app->get('/supplier/orders/invoices', [SupplierDashboardController::class, 'showInvoices'])
        ->add(new RoleMiddleware('supplier'))
        ->add(JwtCookieAuthMiddleware::class);
    $app->get('/supplier/email-reports', [SupplierDashboardController::class, 'showEmailReports'])
        ->add(new RoleMiddleware('supplier'))
        ->add(JwtCookieAuthMiddleware::class);
    $app->get('/supplier/inventory', [SupplierDashboardController::class, 'showInventory'])
        ->add(new RoleMiddleware('supplier'))
        ->add(JwtCookieAuthMiddleware::class);

    $app->group('/api/v1', function (RouteCollectorProxy $group) use ($container): void {
        $group->get('/health', function (Request $request, Response $response) use ($container): Response {
            /** @var array<string, mixed> $settings */
            $settings = $container->get('settings');
            /** @var Connection $db */
            $db = $container->get(Connection::class);

            $dbStatus = 'ok';
            try {
                $db->query('SELECT 1')->fetchSingle();
            } catch (Throwable) {
                $dbStatus = 'error';
            }

            return ResponseHelper::json($response, [
                'status' => $dbStatus === 'ok' ? 'ok' : 'degraded',
                'database' => $dbStatus,
                'currency' => $settings['app']['currency'] ?? 'ZAR',
                'currency_symbol' => $settings['app']['currency_symbol'] ?? 'R',
                'timezone' => $settings['app']['timezone'] ?? Timezone::DEFAULT_TIMEZONE,
            ]);
        });

        // Public Auth API endpoints
        $group->get('/auth/session', [AuthController::class, 'session']);
        $group->post('/auth/supplier-setup-token', [AuthController::class, 'createSupplierSetupToken'])
            ->add('rate_limit.register');
        $group->post('/auth/register', [AuthController::class, 'register'])
            ->add('rate_limit.register');
        $group->get('/auth/verify-email', [AuthController::class, 'verifyEmailApi']);
        $group->post('/auth/resend-verification', [AuthController::class, 'resendVerification'])
            ->add('rate_limit.resend_verification');
        $group->post('/auth/login', [AuthController::class, 'login'])
            ->add('rate_limit.login');
        $group->post('/auth/logout', [AuthController::class, 'logout']);
        $group->post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])
            ->add('rate_limit.password_reset');
        $group->post('/auth/reset-password', [AuthController::class, 'resetPassword']);

        // Authenticated Auth API endpoints
        $group->get('/auth/me', [AuthController::class, 'me'])
            ->add(JwtCookieAuthMiddleware::class);

        // Authenticated Account Profile, Password & Email Reports (all roles: customer, company, supplier)
        $group->group('/profile', function (RouteCollectorProxy $profile): void {
            $profile->get('', [AccountProfileController::class, 'show']);
            $profile->get('/email-reports', [AccountProfileController::class, 'emailReports']);
            $profile->patch('', [AccountProfileController::class, 'updateProfile']);
            $profile->post('/change-password', [AccountProfileController::class, 'changePassword']);
        })
            ->add(JwtCookieAuthMiddleware::class);

        // Public Storefront Catalog API endpoints
        $group->get('/categories', [CatalogController::class, 'categories']);
        $group->get('/products', [CatalogController::class, 'products']);

        // Customer / Company Order Placement
        $group->post('/orders', [OrderController::class, 'create'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);

        // Customer / Company Dashboard, Analytics & Statements (PDF / CSV)
        $group->get('/customer/orders/sync', [CustomerDashboardController::class, 'sync'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);
        $group->get('/customer/orders', [CustomerDashboardController::class, 'orders'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);
        $group->get('/customer/analytics', [CustomerDashboardController::class, 'analytics'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);
        $group->get('/customer/orders/{id:[0-9]+}', [CustomerDashboardController::class, 'orderDetail'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);
        $group->get('/customer/orders/{id:[0-9]+}/reorder', [CustomerDashboardController::class, 'reorderPreview'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);
        $group->post('/customer/orders/{id:[0-9]+}/cancel', [CustomerDashboardController::class, 'cancelOrder'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);
        $group->patch('/customer/orders/{id:[0-9]+}/notes', [CustomerDashboardController::class, 'updateOrderNotes'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);
        $group->patch('/customer/orders/{id:[0-9]+}/details', [CustomerDashboardController::class, 'updateOrderDetails'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);
        $group->get('/customer/reports/pdf', [ReportController::class, 'customerStatementPdf'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);
        $group->get('/customer/reports/csv', [ReportController::class, 'customerStatementCsv'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);

        // Customer / Company Profile & Password aliases (Phase 18 spec compatibility)
        $group->get('/customer/profile', [AccountProfileController::class, 'show'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);
        $group->patch('/customer/profile', [AccountProfileController::class, 'updateProfile'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);
        $group->post('/customer/change-password', [AccountProfileController::class, 'changePassword'])
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);

        // Customer / Company Saved Order Templates (Standing Lists)
        $group->group('/customer/templates', function (RouteCollectorProxy $templates): void {
            $templates->get('', [OrderTemplateController::class, 'index']);
            $templates->post('', [OrderTemplateController::class, 'create']);
            $templates->patch('/{id:[0-9]+}', [OrderTemplateController::class, 'update']);
            $templates->delete('/{id:[0-9]+}', [OrderTemplateController::class, 'delete']);
            $templates->post('/{id:[0-9]+}/load', [OrderTemplateController::class, 'load']);
        })
            ->add(new RoleMiddleware('customer', 'company'))
            ->add(JwtCookieAuthMiddleware::class);

        // Supplier Portal & Inventory CRUD API endpoints
        $group->group('/supplier', function (RouteCollectorProxy $supplier): void {
            $supplier->get('/sync', [SupplierDashboardController::class, 'sync']);
            $supplier->get('/analytics', [SupplierDashboardController::class, 'analytics']);
            $supplier->get('/orders', [SupplierDashboardController::class, 'orders']);
            $supplier->post('/orders/bulk-status', [SupplierDashboardController::class, 'bulkUpdateOrderStatus']);
            $supplier->get('/companies', [SupplierDashboardController::class, 'companies']);
            $supplier->patch('/companies/{id:[0-9]+}/status', [SupplierDashboardController::class, 'updateCompanyStatus']);
            $supplier->get('/companies/{id:[0-9]+}/orders', [SupplierDashboardController::class, 'companyOrders']);
            $supplier->get('/orders/{id:[0-9]+}', [SupplierDashboardController::class, 'orderDetail']);
            $supplier->get('/orders/{id:[0-9]+}/packing-slip', [ReportController::class, 'supplierPackingSlipPdf']);
            $supplier->get('/reports/csv', [ReportController::class, 'supplierReportsCsv']);
            $supplier->get('/reports/pdf', [ReportController::class, 'supplierReportsPdf']);
            $supplier->patch('/orders/{id:[0-9]+}/status', [SupplierDashboardController::class, 'updateOrderStatus']);

            $supplier->get('/products', [SupplierDashboardController::class, 'products']);
            $supplier->get('/products/csv', [ReportController::class, 'supplierProductsCsv']);
            $supplier->post('/products', [SupplierDashboardController::class, 'createProduct']);
            $supplier->post('/products/image', [SupplierDashboardController::class, 'uploadProductImage']);
            $supplier->patch('/products/{id:[0-9]+}', [SupplierDashboardController::class, 'updateProduct']);
            $supplier->delete('/products/{id:[0-9]+}', [SupplierDashboardController::class, 'deleteProduct']);
        })
            ->add(new RoleMiddleware('supplier'))
            ->add(JwtCookieAuthMiddleware::class);
    });
};
