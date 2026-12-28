<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\OrderRepository;
use App\Repositories\UserRepository;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Services\ProductImageUploadService;
use App\Support\ResponseHelper;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;
use Slim\Views\PhpRenderer;

final class SupplierDashboardController
{
    private const VALID_STATUSES = [
        'pending',
        'received',
        'in_progress',
        'shipping',
        'delivered',
        'declined',
        'cancelled',
    ];

    private const VALID_SORT_BY = [
        'ordered_at',
        'requested_delivery_date',
        'delivered_at',
        'cancelled_at',
        'updated_at',
        'total_amount',
        'status',
    ];

    private const VALID_SCOPES = [
        'all',
        'queue',
        'invoices',
    ];

    private const QUEUE_STATUSES = [
        'pending',
        'received',
        'in_progress',
        'shipping',
    ];

    private const INVOICE_STATUSES = [
        'delivered',
        'declined',
        'cancelled',
    ];

    private const VALID_DELIVERY_SCHEDULES = [
        'overdue',
        'due_today',
        'due_tomorrow',
        'upcoming_7d',
    ];

    private const VALID_TIMEFRAMES = [
        '6m',
        '12m',
        'all',
    ];

    private const VALID_STOCK_FILTERS = [
        'all',
        'low_stock',
        'out_of_stock',
    ];

    private const VALID_PRODUCT_SORT_BY = [
        'category',
        'description',
        'unit_price',
        'stock_quantity',
    ];

    private const VALID_BUYER_ROLES = [
        'all',
        'company',
        'customer',
    ];

    private const VALID_BUYER_ACTIVITIES = [
        'all',
        'pending',
        'active',
        'inactive',
    ];

    private const VALID_BUYER_SORT_BY = [
        'orders',
        'spend',
        'name',
        'last_ordered',
        'pending',
    ];

    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly OrderRepository $orderRepository,
        private readonly OrderService $orderService,
        private readonly InventoryService $inventoryService,
        private readonly ProductImageUploadService $productImageUploadService,
        private readonly PhpRenderer $view
    ) {
    }

    public function showDashboard(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $rawTab = isset($query['tab']) ? strtolower(trim((string) $query['tab'])) : 'orders';
        $initialTab = in_array($rawTab, ['orders', 'companies', 'insights', 'inventory', 'profile'], true)
            ? $rawTab
            : 'orders';

        return $this->view->render($response, 'supplier/dashboard.php', [
            'title' => 'Supplier Portal',
            'pageScript' => 'pages/supplierDashboard.js',
            'initialTab' => $initialTab,
            'authUser' => $request->getAttribute('auth_user'),
        ]);
    }

    public function showInvoices(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $rawTab = isset($query['tab']) ? strtolower(trim((string) $query['tab'])) : 'delivered';
        $initialInvoiceTab = in_array($rawTab, self::INVOICE_STATUSES, true)
            ? $rawTab
            : 'delivered';

        return $this->view->render($response, 'supplier/invoices.php', [
            'title' => 'Supplier Orders Invoices',
            'pageScript' => 'pages/supplierInvoices.js',
            'initialInvoiceTab' => $initialInvoiceTab,
            'authUser' => $request->getAttribute('auth_user'),
        ]);
    }

    public function showEmailReports(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $rawStatus = isset($query['status']) ? strtolower(trim((string) $query['status'])) : 'all';
        $initialEmailStatus = in_array($rawStatus, ['all', 'sent', 'failed'], true)
            ? $rawStatus
            : 'all';
        $rawAudience = isset($query['audience']) ? strtolower(trim((string) $query['audience'])) : 'all';
        $initialEmailAudience = in_array($rawAudience, ['all', 'supplier', 'customer'], true)
            ? $rawAudience
            : 'all';

        return $this->view->render($response, 'supplier/email_reports.php', [
            'title' => 'Supplier Email Reports',
            'pageScript' => 'pages/supplierEmailReports.js',
            'initialEmailStatus' => $initialEmailStatus,
            'initialEmailAudience' => $initialEmailAudience,
            'authUser' => $request->getAttribute('auth_user'),
        ]);
    }

    public function showInventory(Request $request, Response $response): Response
    {
        return $this->view->render($response, 'supplier/dashboard.php', [
            'title' => 'Supplier Inventory Management',
            'pageScript' => 'pages/supplierDashboard.js',
            'initialTab' => 'inventory',
            'authUser' => $request->getAttribute('auth_user'),
        ]);
    }

    public function sync(Request $request, Response $response): Response
    {
        $state = $this->orderRepository->getSupplierSyncState();

        return ResponseHelper::json($response, $state)
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function analytics(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $timeframe = isset($query['timeframe']) && trim((string) $query['timeframe']) !== ''
            ? strtolower(trim((string) $query['timeframe']))
            : '6m';

        if (!in_array($timeframe, self::VALID_TIMEFRAMES, true)) {
            return ResponseHelper::error($response, 'Invalid timeframe parameter.', 422, [
                'timeframe' => 'Timeframe must be one of: 6m, 12m, all.',
            ]);
        }

        $analytics = $this->orderRepository->getSupplierAnalytics($timeframe);

        return ResponseHelper::json($response, $analytics);
    }

    public function orders(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $scopeParam = isset($query['scope']) && trim((string) $query['scope']) !== ''
            ? strtolower(trim((string) $query['scope']))
            : 'all';
        $statusParam = isset($query['status']) ? strtolower(trim((string) $query['status'])) : 'all';
        $deliverySchedule = isset($query['delivery_schedule']) ? strtolower(trim((string) $query['delivery_schedule'])) : 'all';
        $dateFrom = isset($query['date_from']) ? trim((string) $query['date_from']) : '';
        $dateTo = isset($query['date_to']) ? trim((string) $query['date_to']) : '';
        $deliveryDateFrom = isset($query['delivery_date_from']) ? trim((string) $query['delivery_date_from']) : '';
        $deliveryDateTo = isset($query['delivery_date_to']) ? trim((string) $query['delivery_date_to']) : '';
        $buyerSearch = isset($query['buyer_search']) ? trim((string) $query['buyer_search']) : '';
        $orderNumber = isset($query['order_number']) ? trim((string) $query['order_number']) : '';
        $poNumber = isset($query['po_number']) ? trim((string) $query['po_number']) : '';
        $productSearch = isset($query['product_search']) ? trim((string) $query['product_search']) : '';
        $buyerIdRaw = isset($query['buyer_id']) ? trim((string) $query['buyer_id']) : '';
        $sortBy = isset($query['sort_by']) && trim((string) $query['sort_by']) !== ''
            ? strtolower(trim((string) $query['sort_by']))
            : 'ordered_at';
        $sortDir = isset($query['sort_dir']) && trim((string) $query['sort_dir']) !== ''
            ? strtolower(trim((string) $query['sort_dir']))
            : 'desc';
        $pageRaw = isset($query['page']) ? trim((string) $query['page']) : '';
        $perPageRaw = isset($query['per_page']) ? trim((string) $query['per_page']) : '';

        $errors = [];

        $scopeStatuses = [];
        if (!in_array($scopeParam, self::VALID_SCOPES, true)) {
            $errors['scope'] = 'Invalid scope filter. Allowed: all, queue, invoices.';
        } elseif ($scopeParam === 'queue') {
            $scopeStatuses = self::QUEUE_STATUSES;
        } elseif ($scopeParam === 'invoices') {
            $scopeStatuses = self::INVOICE_STATUSES;
        }

        $statuses = [];
        if ($statusParam !== '' && $statusParam !== 'all') {
            if ($statusParam === 'open') {
                $statuses = self::QUEUE_STATUSES;
            } elseif (in_array($statusParam, self::VALID_STATUSES, true)) {
                $statuses = [$statusParam];
            } else {
                $errors['status'] = 'Invalid order status filter.';
            }
        }

        $effectiveDeliverySchedule = null;
        if ($deliverySchedule !== '' && $deliverySchedule !== 'all') {
            if (in_array($deliverySchedule, self::VALID_DELIVERY_SCHEDULES, true)) {
                $effectiveDeliverySchedule = $deliverySchedule;
            } else {
                $errors['delivery_schedule'] = 'Invalid delivery schedule filter. Allowed: overdue, due_today, due_tomorrow, upcoming_7d.';
            }
        }

        if ($dateFrom !== '' && !$this->isValidDate($dateFrom)) {
            $errors['date_from'] = 'Start date must be in YYYY-MM-DD format.';
        }
        if ($dateTo !== '' && !$this->isValidDate($dateTo)) {
            $errors['date_to'] = 'End date must be in YYYY-MM-DD format.';
        }
        if ($dateFrom !== '' && $dateTo !== '' && !isset($errors['date_from'], $errors['date_to']) && $dateFrom > $dateTo) {
            $errors['date_range'] = 'Start date cannot be later than end date.';
        }

        if ($deliveryDateFrom !== '' && !$this->isValidDate($deliveryDateFrom)) {
            $errors['delivery_date_from'] = 'Delivery start date must be in YYYY-MM-DD format.';
        }
        if ($deliveryDateTo !== '' && !$this->isValidDate($deliveryDateTo)) {
            $errors['delivery_date_to'] = 'Delivery end date must be in YYYY-MM-DD format.';
        }
        if (
            $deliveryDateFrom !== ''
            && $deliveryDateTo !== ''
            && !isset($errors['delivery_date_from'], $errors['delivery_date_to'])
            && $deliveryDateFrom > $deliveryDateTo
        ) {
            $errors['delivery_date_range'] = 'Delivery start date cannot be later than delivery end date.';
        }

        $buyerId = null;
        if ($buyerIdRaw !== '') {
            if (!ctype_digit($buyerIdRaw) || (int) $buyerIdRaw < 1) {
                $errors['buyer_id'] = 'Buyer ID must be a positive integer.';
            } else {
                $buyerId = (int) $buyerIdRaw;
            }
        }

        if (!in_array($sortBy, self::VALID_SORT_BY, true)) {
            $errors['sort_by'] = 'Invalid sort column. Allowed: ordered_at, requested_delivery_date, delivered_at, cancelled_at, updated_at, total_amount, status.';
        }
        if (!in_array($sortDir, ['asc', 'desc'], true)) {
            $errors['sort_dir'] = 'Invalid sort direction. Allowed: asc, desc.';
        }

        $isPaginated = $pageRaw !== '' || $perPageRaw !== '';
        $page = 1;
        $perPage = 15;
        if ($pageRaw !== '') {
            if (!ctype_digit($pageRaw) || (int) $pageRaw < 1) {
                $errors['page'] = 'Page must be a positive integer.';
            } else {
                $page = (int) $pageRaw;
            }
        }
        if ($perPageRaw !== '') {
            if (!ctype_digit($perPageRaw) || (int) $perPageRaw < 1 || (int) $perPageRaw > 100) {
                $errors['per_page'] = 'Per page must be an integer between 1 and 100.';
            } else {
                $perPage = (int) $perPageRaw;
            }
        }

        if ($errors !== []) {
            return ResponseHelper::error($response, 'Invalid filter parameters.', 422, $errors);
        }

        $baseOrders = $this->orderRepository->findOrdersForSupplier($buyerId, [
            'statuses' => $scopeStatuses,
            'date_from' => $dateFrom !== '' ? $dateFrom : null,
            'date_to' => $dateTo !== '' ? $dateTo : null,
            'delivery_date_from' => $deliveryDateFrom !== '' ? $deliveryDateFrom : null,
            'delivery_date_to' => $deliveryDateTo !== '' ? $deliveryDateTo : null,
            'delivery_schedule' => $effectiveDeliverySchedule,
            'buyer_search' => $buyerSearch !== '' ? $buyerSearch : null,
            'order_number' => $orderNumber !== '' ? $orderNumber : null,
            'po_number' => $poNumber !== '' ? $poNumber : null,
            'product_search' => $productSearch !== '' ? $productSearch : null,
            'sort_by' => $sortBy,
            'sort_dir' => $sortDir,
        ]);

        $statusCounts = [
            'all' => count($baseOrders),
            'pending' => 0,
            'received' => 0,
            'in_progress' => 0,
            'shipping' => 0,
            'delivered' => 0,
            'declined' => 0,
            'cancelled' => 0,
        ];

        $matchedOrders = [];
        foreach ($baseOrders as $order) {
            $st = (string) $order['status'];
            if (array_key_exists($st, $statusCounts)) {
                $statusCounts[$st]++;
            }
            if ($statuses === [] || in_array($st, $statuses, true)) {
                $matchedOrders[] = $order;
            }
        }

        $today = new \DateTimeImmutable('today');
        $todayStr = $today->format('Y-m-d');
        $tomorrowStr = $today->modify('+1 day')->format('Y-m-d');
        $plus7Str = $today->modify('+7 days')->format('Y-m-d');

        $activeRevenueCents = 0;
        $deliveredRevenueCents = 0;
        $pendingCount = 0;
        $receivedCount = 0;
        $inProgressCount = 0;
        $shippingCount = 0;
        $deliveredCount = 0;
        $declinedCount = 0;
        $cancelledCount = 0;
        $overdueCount = 0;
        $dueTodayCount = 0;
        $dueTomorrowCount = 0;
        $upcoming7dCount = 0;

        $includeExcludedInTotal = in_array($statusParam, ['declined', 'cancelled'], true);

        foreach ($matchedOrders as $order) {
            $status = (string) $order['status'];
            $amountCents = (int) round(((float) $order['total_amount']) * 100);
            $isExcludedStatus = in_array($status, ['declined', 'cancelled'], true);
            $isOpenStatus = in_array($status, ['pending', 'received', 'in_progress', 'shipping'], true);

            if ($includeExcludedInTotal || !$isExcludedStatus) {
                $activeRevenueCents += $amountCents;
            }

            switch ($status) {
                case 'delivered':
                    $deliveredCount++;
                    $deliveredRevenueCents += $amountCents;
                    break;
                case 'declined':
                    $declinedCount++;
                    break;
                case 'cancelled':
                    $cancelledCount++;
                    break;
                case 'received':
                    $receivedCount++;
                    break;
                case 'in_progress':
                    $inProgressCount++;
                    break;
                case 'shipping':
                    $shippingCount++;
                    break;
                default:
                    $pendingCount++;
                    break;
            }

            $deliveryDate = isset($order['requested_delivery_date']) && is_string($order['requested_delivery_date'])
                ? $order['requested_delivery_date']
                : null;
            if ($deliveryDate !== null && $deliveryDate !== '') {
                if ($isOpenStatus && $deliveryDate < $todayStr) {
                    $overdueCount++;
                }
                if ($deliveryDate === $todayStr) {
                    $dueTodayCount++;
                }
                if ($deliveryDate === $tomorrowStr) {
                    $dueTomorrowCount++;
                }
                if ($deliveryDate >= $todayStr && $deliveryDate <= $plus7Str) {
                    $upcoming7dCount++;
                }
            }
        }

        $totalMatches = count($matchedOrders);
        if ($isPaginated) {
            $totalPages = $totalMatches > 0 ? (int) ceil($totalMatches / $perPage) : 0;
            $effectivePage = $totalPages > 0 ? min($page, $totalPages) : 1;
            $offset = ($effectivePage - 1) * $perPage;
            $pagedOrders = array_slice($matchedOrders, $offset, $perPage);
            $pagination = [
                'page' => $effectivePage,
                'per_page' => $perPage,
                'total' => $totalMatches,
                'total_pages' => $totalPages,
                'paginated' => true,
            ];
        } else {
            $pagedOrders = $matchedOrders;
            $pagination = [
                'page' => 1,
                'per_page' => $totalMatches,
                'total' => $totalMatches,
                'total_pages' => $totalMatches > 0 ? 1 : 0,
                'paginated' => false,
            ];
        }

        return ResponseHelper::json($response, [
            'orders' => $pagedOrders,
            'summary' => [
                'count' => $totalMatches,
                'active_revenue' => round($activeRevenueCents / 100, 2),
                'delivered_revenue' => round($deliveredRevenueCents / 100, 2),
                'pending_count' => $pendingCount,
                'received_count' => $receivedCount,
                'in_progress_count' => $inProgressCount,
                'shipping_count' => $shippingCount,
                'delivered_count' => $deliveredCount,
                'declined_count' => $declinedCount,
                'cancelled_count' => $cancelledCount,
                'overdue_count' => $overdueCount,
                'due_today_count' => $dueTodayCount,
                'due_tomorrow_count' => $dueTomorrowCount,
                'upcoming_7d_count' => $upcoming7dCount,
            ],
            'status_counts' => $statusCounts,
            'pagination' => $pagination,
            'filters' => [
                'scope' => $scopeParam,
                'status' => $statusParam !== '' ? $statusParam : 'all',
                'delivery_schedule' => $effectiveDeliverySchedule ?? 'all',
                'date_from' => $dateFrom !== '' ? $dateFrom : null,
                'date_to' => $dateTo !== '' ? $dateTo : null,
                'delivery_date_from' => $deliveryDateFrom !== '' ? $deliveryDateFrom : null,
                'delivery_date_to' => $deliveryDateTo !== '' ? $deliveryDateTo : null,
                'buyer_search' => $buyerSearch !== '' ? $buyerSearch : null,
                'order_number' => $orderNumber !== '' ? $orderNumber : null,
                'po_number' => $poNumber !== '' ? $poNumber : null,
                'product_search' => $productSearch !== '' ? $productSearch : null,
                'buyer_id' => $buyerId,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
        ]);
    }

    public function bulkUpdateOrderStatus(Request $request, Response $response): Response
    {
        /** @var array<string, mixed>|null $authUser */
        $authUser = $request->getAttribute('auth_user');
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $body = $this->parseJsonBody($request);
        $rawOrderIds = isset($body['order_ids']) && is_array($body['order_ids'])
            ? array_values($body['order_ids'])
            : [];
        $newStatus = isset($body['status']) ? (string) $body['status'] : '';
        $note = isset($body['note']) ? (string) $body['note'] : null;

        $result = $this->orderService->bulkTransitionOrderStatus(
            $rawOrderIds,
            $newStatus,
            (int) $authUser['id'],
            $note
        );

        if (!$result['ok']) {
            return ResponseHelper::error(
                $response,
                $result['message'],
                $result['status'],
                $result['errors'] ?? []
            );
        }

        return ResponseHelper::json($response, [
            'message' => $result['message'],
            'updated' => $result['updated'] ?? [],
            'skipped' => $result['skipped'] ?? [],
            'summary' => $result['summary'] ?? [],
        ], $result['status']);
    }

    public function companies(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $search = isset($query['search']) ? trim((string) $query['search']) : null;
        $role = isset($query['role']) && trim((string) $query['role']) !== ''
            ? strtolower(trim((string) $query['role']))
            : 'all';
        $activity = isset($query['activity']) && trim((string) $query['activity']) !== ''
            ? strtolower(trim((string) $query['activity']))
            : 'all';
        $sortBy = isset($query['sort_by']) && trim((string) $query['sort_by']) !== ''
            ? strtolower(trim((string) $query['sort_by']))
            : 'orders';
        $sortDir = isset($query['sort_dir']) && trim((string) $query['sort_dir']) !== ''
            ? strtolower(trim((string) $query['sort_dir']))
            : ($sortBy === 'name' ? 'asc' : 'desc');

        $errors = [];
        if (!in_array($role, self::VALID_BUYER_ROLES, true)) {
            $errors['role'] = 'Invalid role filter. Allowed: all, company, customer.';
        }
        if (!in_array($activity, self::VALID_BUYER_ACTIVITIES, true)) {
            $errors['activity'] = 'Invalid activity filter. Allowed: all, pending, active, inactive.';
        }
        if (!in_array($sortBy, self::VALID_BUYER_SORT_BY, true)) {
            $errors['sort_by'] = 'Invalid sort column. Allowed: orders, spend, name, last_ordered, pending.';
        }
        if (!in_array($sortDir, ['asc', 'desc'], true)) {
            $errors['sort_dir'] = 'Invalid sort direction. Allowed: asc, desc.';
        }
        if ($errors !== []) {
            return ResponseHelper::error($response, 'Invalid buyer filter parameters.', 422, $errors);
        }

        $companies = $this->userRepository->findBuyerAccountsWithOrderStats(
            $search,
            $role,
            $activity,
            $sortBy,
            $sortDir
        );

        $totalOrders = 0;
        $pendingOrders = 0;
        $inProgressOrders = 0;
        $deliveredOrders = 0;
        $totalRevenueCents = 0;
        $activeCompanies = 0;
        $suspendedCompanies = 0;

        foreach ($companies as $company) {
            $totalOrders += (int) $company['total_orders'];
            $pendingOrders += (int) $company['pending_orders'];
            $inProgressOrders += (int) $company['received_orders'] + (int) $company['in_progress_orders'] + (int) ($company['shipping_orders'] ?? 0);
            $deliveredOrders += (int) $company['delivered_orders'];
            $totalRevenueCents += (int) round(((float) $company['total_spend']) * 100);
            if ($company['is_active']) {
                $activeCompanies++;
            } else {
                $suspendedCompanies++;
            }
        }

        return ResponseHelper::json($response, [
            'companies' => $companies,
            'summary' => [
                'total_companies' => count($companies),
                'active_companies' => $activeCompanies,
                'suspended_companies' => $suspendedCompanies,
                'total_orders' => $totalOrders,
                'pending_orders' => $pendingOrders,
                'in_progress_orders' => $inProgressOrders,
                'delivered_orders' => $deliveredOrders,
                'total_revenue' => round($totalRevenueCents / 100, 2),
            ],
        ]);
    }

    /**
     * @param array<string, string> $args
     */
    public function updateCompanyStatus(Request $request, Response $response, array $args): Response
    {
        $companyId = (int) ($args['id'] ?? 0);
        if ($companyId <= 0) {
            return ResponseHelper::error($response, 'Invalid buyer account ID.', 400);
        }

        $body = $this->parseJsonBody($request);
        if (!array_key_exists('is_active', $body)) {
            return ResponseHelper::error($response, 'Account active status is required.', 422, [
                'is_active' => 'Provide a boolean is_active flag.',
            ]);
        }

        $isActive = filter_var($body['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($isActive === null) {
            return ResponseHelper::error($response, 'Invalid account active status.', 422, [
                'is_active' => 'is_active must be true or false.',
            ]);
        }

        $updated = $this->userRepository->setUserActiveStatus($companyId, $isActive);
        if (!$updated) {
            return ResponseHelper::error($response, 'Buyer account not found.', 404);
        }

        $company = $this->userRepository->findBuyerWithOrderStats($companyId);
        $displayName = is_array($company) ? (string) ($company['display_name'] ?? 'Buyer account') : 'Buyer account';

        return ResponseHelper::json($response, [
            'message' => sprintf(
                '%s has been %s.',
                $displayName,
                $isActive ? 'reactivated' : 'suspended'
            ),
            'company' => $company,
        ]);
    }

    /**
     * @param array<string, string> $args
     */
    public function companyOrders(Request $request, Response $response, array $args): Response
    {
        $companyId = (int) ($args['id'] ?? 0);
        if ($companyId <= 0) {
            return ResponseHelper::error($response, 'Invalid company ID.', 400);
        }

        $company = $this->userRepository->findBuyerWithOrderStats($companyId);
        if ($company === null) {
            return ResponseHelper::error($response, 'Company account not found.', 404);
        }

        $query = $request->getQueryParams();
        $statusParam = isset($query['status']) ? strtolower(trim((string) $query['status'])) : 'all';
        $orderNumber = isset($query['order_number']) ? trim((string) $query['order_number']) : '';
        $poNumber = isset($query['po_number']) ? trim((string) $query['po_number']) : '';
        $dateFrom = isset($query['date_from']) ? trim((string) $query['date_from']) : '';
        $dateTo = isset($query['date_to']) ? trim((string) $query['date_to']) : '';

        $errors = [];
        $statuses = [];
        if ($statusParam !== '' && $statusParam !== 'all') {
            if (in_array($statusParam, self::VALID_STATUSES, true)) {
                $statuses = [$statusParam];
            } else {
                $errors['status'] = 'Invalid order status filter.';
            }
        }
        if ($dateFrom !== '' && !$this->isValidDate($dateFrom)) {
            $errors['date_from'] = 'Start date must be in YYYY-MM-DD format.';
        }
        if ($dateTo !== '' && !$this->isValidDate($dateTo)) {
            $errors['date_to'] = 'End date must be in YYYY-MM-DD format.';
        }
        if ($dateFrom !== '' && $dateTo !== '' && $errors === [] && $dateFrom > $dateTo) {
            $errors['date_range'] = 'Start date cannot be later than end date.';
        }

        if ($errors !== []) {
            return ResponseHelper::error($response, 'Invalid filter parameters.', 422, $errors);
        }

        $orders = $this->orderRepository->findOrdersForSupplier($companyId, [
            'statuses' => $statuses,
            'order_number' => $orderNumber !== '' ? $orderNumber : null,
            'po_number' => $poNumber !== '' ? $poNumber : null,
            'date_from' => $dateFrom !== '' ? $dateFrom : null,
            'date_to' => $dateTo !== '' ? $dateTo : null,
        ]);

        return ResponseHelper::json($response, [
            'company' => $company,
            'orders' => $orders,
        ]);
    }

    /**
     * @param array<string, string> $args
     */
    public function orderDetail(Request $request, Response $response, array $args): Response
    {
        $orderId = (int) ($args['id'] ?? 0);
        if ($orderId <= 0) {
            return ResponseHelper::error($response, 'Invalid order ID.', 400);
        }

        $order = $this->orderRepository->findOrderDetailForSupplier($orderId);
        if ($order === null) {
            return ResponseHelper::error($response, 'Order not found.', 404);
        }

        return ResponseHelper::json($response, [
            'order' => $order,
        ]);
    }

    /**
     * @param array<string, string> $args
     */
    public function updateOrderStatus(Request $request, Response $response, array $args): Response
    {
        /** @var array<string, mixed>|null $authUser */
        $authUser = $request->getAttribute('auth_user');
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $orderId = (int) ($args['id'] ?? 0);
        if ($orderId <= 0) {
            return ResponseHelper::error($response, 'Invalid order ID.', 400);
        }

        $body = $this->parseJsonBody($request);
        $newStatus = isset($body['status']) ? (string) $body['status'] : '';
        $note = isset($body['note']) ? (string) $body['note'] : null;

        $result = $this->orderService->transitionOrderStatus(
            $orderId,
            $newStatus,
            (int) $authUser['id'],
            $note
        );

        if (!$result['ok']) {
            return ResponseHelper::error(
                $response,
                $result['message'],
                $result['status'],
                $result['errors'] ?? []
            );
        }

        return ResponseHelper::json($response, [
            'message' => $result['message'],
            'order' => $result['order'],
            'email_sent' => $result['email_sent'] ?? false,
        ], $result['status']);
    }

    public function products(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $category = isset($query['category']) ? (string) $query['category'] : null;
        $search = isset($query['search']) ? (string) $query['search'] : null;
        $status = isset($query['status']) ? (string) $query['status'] : null;
        $stockFilter = isset($query['stock_filter']) && trim((string) $query['stock_filter']) !== ''
            ? strtolower(trim((string) $query['stock_filter']))
            : 'all';
        $sortBy = isset($query['sort_by']) && trim((string) $query['sort_by']) !== ''
            ? strtolower(trim((string) $query['sort_by']))
            : 'category';
        $sortDir = isset($query['sort_dir']) && trim((string) $query['sort_dir']) !== ''
            ? strtolower(trim((string) $query['sort_dir']))
            : 'asc';

        $errors = [];
        if (!in_array($stockFilter, self::VALID_STOCK_FILTERS, true)) {
            $errors['stock_filter'] = 'Invalid stock filter. Allowed: all, low_stock, out_of_stock.';
        }
        if (!in_array($sortBy, self::VALID_PRODUCT_SORT_BY, true)) {
            $errors['sort_by'] = 'Invalid sort column. Allowed: category, description, unit_price, stock_quantity.';
        }
        if (!in_array($sortDir, ['asc', 'desc'], true)) {
            $errors['sort_dir'] = 'Invalid sort direction. Allowed: asc, desc.';
        }
        if ($errors !== []) {
            return ResponseHelper::error($response, 'Invalid inventory filter parameters.', 422, $errors);
        }

        $data = $this->inventoryService->listInventory(
            $category,
            $search,
            $status,
            $stockFilter,
            $sortBy,
            $sortDir
        );

        return ResponseHelper::json($response, $data);
    }

    public function createProduct(Request $request, Response $response): Response
    {
        $body = $this->parseJsonBody($request);
        $result = $this->inventoryService->createProduct($body);

        if (!$result['ok']) {
            return ResponseHelper::error(
                $response,
                $result['message'],
                $result['status'],
                $result['errors'] ?? []
            );
        }

        return ResponseHelper::json($response, [
            'message' => $result['message'],
            'product' => $result['product'],
        ], $result['status']);
    }

    public function uploadProductImage(Request $request, Response $response): Response
    {
        $uploadedFiles = $request->getUploadedFiles();
        $imageFile = $uploadedFiles['image'] ?? null;

        if (!$imageFile instanceof UploadedFileInterface) {
            return ResponseHelper::error(
                $response,
                'Please select an image file to upload.',
                422,
                ['image' => 'Please select an image file to upload.']
            );
        }

        $parsedBody = $request->getParsedBody();
        $nameHint = null;
        if (is_array($parsedBody)) {
            $rawHint = $parsedBody['name'] ?? $parsedBody['description'] ?? null;
            if (is_string($rawHint) && trim($rawHint) !== '') {
                $nameHint = trim($rawHint);
            }
        }

        $result = $this->productImageUploadService->upload($imageFile, $nameHint);

        if (!$result['ok']) {
            return ResponseHelper::error(
                $response,
                $result['message'],
                $result['status'],
                $result['errors'] ?? []
            );
        }

        return ResponseHelper::json($response, [
            'message' => $result['message'],
            'image_path' => $result['image_path'] ?? '',
            'filename' => $result['filename'] ?? '',
            'mime_type' => $result['mime_type'] ?? '',
            'size' => $result['size'] ?? 0,
            'width' => $result['width'] ?? 0,
            'height' => $result['height'] ?? 0,
        ], $result['status']);
    }

    /**
     * @param array<string, string> $args
     */
    public function updateProduct(Request $request, Response $response, array $args): Response
    {
        $productId = (int) ($args['id'] ?? 0);
        if ($productId <= 0) {
            return ResponseHelper::error($response, 'Invalid product ID.', 400);
        }

        $body = $this->parseJsonBody($request);
        $result = $this->inventoryService->updateProduct($productId, $body);

        if (!$result['ok']) {
            return ResponseHelper::error(
                $response,
                $result['message'],
                $result['status'],
                $result['errors'] ?? []
            );
        }

        return ResponseHelper::json($response, [
            'message' => $result['message'],
            'product' => $result['product'],
        ], $result['status']);
    }

    /**
     * @param array<string, string> $args
     */
    public function deleteProduct(Request $request, Response $response, array $args): Response
    {
        $productId = (int) ($args['id'] ?? 0);
        if ($productId <= 0) {
            return ResponseHelper::error($response, 'Invalid product ID.', 400);
        }

        $result = $this->inventoryService->deleteProduct($productId);

        if (!$result['ok']) {
            return ResponseHelper::error($response, $result['message'], $result['status']);
        }

        $payload = [
            'message' => $result['message'],
            'action' => $result['action'] ?? 'deleted',
        ];
        if (isset($result['product'])) {
            $payload['product'] = $result['product'];
        }
        if (isset($result['deleted_id'])) {
            $payload['deleted_id'] = $result['deleted_id'];
        }

        return ResponseHelper::json($response, $payload, $result['status']);
    }

    /**
     * @return array<string, mixed>
     */
    private function parseJsonBody(Request $request): array
    {
        $parsed = $request->getParsedBody();
        if (is_array($parsed)) {
            return $parsed;
        }

        $raw = (string) $request->getBody();
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function isValidDate(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));
        return checkdate($month, $day, $year);
    }
}
