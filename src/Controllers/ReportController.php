<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\UserRepository;
use App\Services\PdfReportService;
use App\Support\ResponseHelper;
use App\Support\Timezone;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class ReportController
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

    private const PACKING_SLIP_ALLOWED_STATUSES = [
        'pending',
        'received',
        'in_progress',
        'shipping',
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

    private const VALID_SUPPLIER_SCOPES = [
        'all',
        'queue',
        'invoices',
    ];

    private const VALID_DELIVERY_SCHEDULES = [
        'overdue',
        'due_today',
        'due_tomorrow',
        'upcoming_7d',
    ];

    private const VALID_SUPPLIER_SORT_BY = [
        'ordered_at',
        'requested_delivery_date',
        'delivered_at',
        'cancelled_at',
        'updated_at',
        'total_amount',
        'status',
    ];

    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly PdfReportService $pdfReportService,
        private readonly ?UserRepository $userRepository = null,
        private readonly ?ProductRepository $productRepository = null
    ) {
    }

    public function customerStatementPdf(Request $request, Response $response): Response
    {
        /** @var array<string, mixed>|null $authUser */
        $authUser = $request->getAttribute('auth_user');
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $query = $request->getQueryParams();
        $dateFrom = isset($query['date_from']) ? trim((string) $query['date_from']) : '';
        $dateTo = isset($query['date_to']) ? trim((string) $query['date_to']) : '';
        $orderNumber = isset($query['order_number']) ? trim((string) $query['order_number']) : '';
        $poNumber = isset($query['po_number']) ? trim((string) $query['po_number']) : '';
        $productSearch = isset($query['product_search']) ? trim((string) $query['product_search']) : '';
        $statusParam = isset($query['status']) ? strtolower(trim((string) $query['status'])) : '';
        $orderIdsRaw = isset($query['order_ids']) ? trim((string) $query['order_ids']) : '';

        $errors = [];
        if ($dateFrom !== '' && !$this->isValidDate($dateFrom)) {
            $errors['date_from'] = 'Start date must be in YYYY-MM-DD format.';
        }
        if ($dateTo !== '' && !$this->isValidDate($dateTo)) {
            $errors['date_to'] = 'End date must be in YYYY-MM-DD format.';
        }
        if ($dateFrom !== '' && $dateTo !== '' && $errors === [] && $dateFrom > $dateTo) {
            $errors['date_range'] = 'Start date cannot be later than end date.';
        }

        $orderIds = [];
        if ($orderIdsRaw !== '') {
            foreach (explode(',', $orderIdsRaw) as $part) {
                $trimmed = trim($part);
                if ($trimmed === '') {
                    continue;
                }
                if (!ctype_digit($trimmed) || (int) $trimmed <= 0) {
                    $errors['order_ids'] = 'order_ids must be a comma-separated list of positive integers.';
                    break;
                }
                $orderIds[] = (int) $trimmed;
            }
            $orderIds = array_values(array_unique($orderIds));
        }

        $statuses = [];
        $scopeLabel = 'Complete / Delivered & Declined';
        $title = 'Customer Order Statement (Complete / Delivered & Declined)';

        if ($orderIds !== []) {
            $scopeLabel = 'Selected Invoices (' . count($orderIds) . ')';
            $title = 'Customer Selected Invoices Statement';
            if ($statusParam !== '' && $statusParam !== 'all') {
                if ($statusParam === 'open') {
                    $statuses = ['pending', 'received', 'in_progress', 'shipping'];
                } elseif ($statusParam === 'complete_and_declined' || $statusParam === 'delivered_and_declined') {
                    $statuses = ['delivered', 'declined'];
                } elseif (in_array($statusParam, self::VALID_STATUSES, true)) {
                    $statuses = [$statusParam];
                } else {
                    $errors['status'] = 'Invalid order status filter.';
                }
            }
        } elseif ($statusParam === '' || $statusParam === 'complete_and_declined' || $statusParam === 'delivered_and_declined') {
            // Default PDF statement scope per blueprint: Complete (Delivered) & Declined
            $statuses = ['delivered', 'declined'];
            $scopeLabel = 'Complete / Delivered & Declined';
        } elseif ($statusParam === 'open') {
            $statuses = ['pending', 'received', 'in_progress', 'shipping'];
            $scopeLabel = 'Open Orders (Pending, Received, Picking & Shipping)';
            $title = 'Customer Order Statement (Open Orders)';
        } elseif ($statusParam === 'all') {
            $statuses = [];
            $scopeLabel = 'All Order Statuses';
            $title = 'Customer Order Statement (All Orders)';
        } elseif (in_array($statusParam, self::VALID_STATUSES, true)) {
            $statuses = [$statusParam];
            $scopeLabel = ucfirst(str_replace('_', ' ', $statusParam));
            $title = "Customer Order Statement ({$scopeLabel})";
        } else {
            $errors['status'] = 'Invalid order status filter.';
        }

        if ($errors !== []) {
            return ResponseHelper::error($response, 'Invalid report filter parameters.', 422, $errors);
        }

        $orders = $this->orderRepository->findCustomerOrders(
            (int) $authUser['id'],
            [
                'date_from' => $dateFrom !== '' ? $dateFrom : null,
                'date_to' => $dateTo !== '' ? $dateTo : null,
                'order_number' => $orderNumber !== '' ? $orderNumber : null,
                'po_number' => $poNumber !== '' ? $poNumber : null,
                'product_search' => $productSearch !== '' ? $productSearch : null,
                'statuses' => $statuses,
                'order_ids' => $orderIds,
            ],
            true
        );

        $pdfBinary = $this->pdfReportService->generateCustomerStatementPdf($authUser, $orders, [
            'title' => $title,
            'scope_label' => $scopeLabel,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'order_number' => $orderNumber,
            'po_number' => $poNumber,
            'generated_at' => date('Y-m-d H:i') . ' ' . Timezone::label(date_default_timezone_get()),
        ]);

        $filename = 'order-statement-' . date('Ymd-His') . '.pdf';
        $response->getBody()->write($pdfBinary);

        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('Content-Length', (string) strlen($pdfBinary))
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->withStatus(200);
    }

    public function customerStatementCsv(Request $request, Response $response): Response
    {
        /** @var array<string, mixed>|null $authUser */
        $authUser = $request->getAttribute('auth_user');
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $query = $request->getQueryParams();
        $dateFrom = isset($query['date_from']) ? trim((string) $query['date_from']) : '';
        $dateTo = isset($query['date_to']) ? trim((string) $query['date_to']) : '';
        $orderNumber = isset($query['order_number']) ? trim((string) $query['order_number']) : '';
        $poNumber = isset($query['po_number']) ? trim((string) $query['po_number']) : '';
        $productSearch = isset($query['product_search']) ? trim((string) $query['product_search']) : '';
        $statusParam = isset($query['status']) ? strtolower(trim((string) $query['status'])) : 'all';
        $orderIdsRaw = isset($query['order_ids']) ? trim((string) $query['order_ids']) : '';
        $detailMode = isset($query['detail']) && trim((string) $query['detail']) !== ''
            ? strtolower(trim((string) $query['detail']))
            : 'summary';
        $sortBy = isset($query['sort_by']) && trim((string) $query['sort_by']) !== ''
            ? strtolower(trim((string) $query['sort_by']))
            : 'ordered_at';
        $sortDir = isset($query['sort_dir']) && trim((string) $query['sort_dir']) !== ''
            ? strtolower(trim((string) $query['sort_dir']))
            : 'desc';

        $errors = [];
        if ($dateFrom !== '' && !$this->isValidDate($dateFrom)) {
            $errors['date_from'] = 'Start date must be in YYYY-MM-DD format.';
        }
        if ($dateTo !== '' && !$this->isValidDate($dateTo)) {
            $errors['date_to'] = 'End date must be in YYYY-MM-DD format.';
        }
        if ($dateFrom !== '' && $dateTo !== '' && $errors === [] && $dateFrom > $dateTo) {
            $errors['date_range'] = 'Start date cannot be later than end date.';
        }
        if (!in_array($detailMode, ['summary', 'items'], true)) {
            $errors['detail'] = 'Invalid detail mode. Allowed: summary, items.';
        }
        if (!in_array($sortBy, ['ordered_at', 'total_amount', 'status'], true)) {
            $errors['sort_by'] = 'Invalid sort column.';
        }
        if (!in_array($sortDir, ['asc', 'desc'], true)) {
            $errors['sort_dir'] = 'Invalid sort direction.';
        }

        $orderIds = [];
        if ($orderIdsRaw !== '') {
            foreach (explode(',', $orderIdsRaw) as $part) {
                $trimmed = trim($part);
                if ($trimmed === '') {
                    continue;
                }
                if (!ctype_digit($trimmed) || (int) $trimmed <= 0) {
                    $errors['order_ids'] = 'order_ids must be a comma-separated list of positive integers.';
                    break;
                }
                $orderIds[] = (int) $trimmed;
            }
            $orderIds = array_values(array_unique($orderIds));
        }

        $statuses = [];
        if ($statusParam !== '' && $statusParam !== 'all') {
            if ($statusParam === 'open') {
                $statuses = ['pending', 'received', 'in_progress', 'shipping'];
            } elseif ($statusParam === 'complete_and_declined' || $statusParam === 'delivered_and_declined') {
                $statuses = ['delivered', 'declined'];
            } elseif (in_array($statusParam, self::VALID_STATUSES, true)) {
                $statuses = [$statusParam];
            } else {
                $errors['status'] = 'Invalid order status filter.';
            }
        }

        if ($errors !== []) {
            return ResponseHelper::error($response, 'Invalid report filter parameters.', 422, $errors);
        }

        $includeItems = $detailMode === 'items';
        $orders = $this->orderRepository->findCustomerOrders(
            (int) $authUser['id'],
            [
                'date_from' => $dateFrom !== '' ? $dateFrom : null,
                'date_to' => $dateTo !== '' ? $dateTo : null,
                'order_number' => $orderNumber !== '' ? $orderNumber : null,
                'po_number' => $poNumber !== '' ? $poNumber : null,
                'product_search' => $productSearch !== '' ? $productSearch : null,
                'statuses' => $statuses,
                'order_ids' => $orderIds,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            $includeItems
        );

        $rows = [];
        if ($includeItems) {
            $rows[] = [
                'Order #',
                'Order Date',
                'PO #',
                'Requested Delivery Date',
                'Status',
                'Product',
                'Unit',
                'Quantity',
                'Unit Price (ZAR)',
                'Line Total (ZAR)',
                'Order Total (ZAR)',
            ];

            foreach ($orders as $order) {
                $statusLabel = $this->formatStatusLabel((string) ($order['status'] ?? 'pending'));
                $orderNumberCell = (string) ($order['order_number'] ?? '');
                $orderedAtCell = (string) ($order['ordered_at'] ?? '');
                $poCell = (string) ($order['po_number'] ?? '');
                $deliveryCell = (string) ($order['requested_delivery_date'] ?? '');
                $orderTotalCell = number_format((float) ($order['total_amount'] ?? 0), 2, '.', '');

                /** @var list<array<string, mixed>> $items */
                $items = is_array($order['items'] ?? null) ? $order['items'] : [];
                if ($items === []) {
                    $rows[] = [
                        $this->sanitizeCsvText($orderNumberCell),
                        $orderedAtCell,
                        $this->sanitizeCsvText($poCell),
                        $deliveryCell,
                        $statusLabel,
                        '',
                        '',
                        '0',
                        '0.00',
                        '0.00',
                        $orderTotalCell,
                    ];
                    continue;
                }

                foreach ($items as $item) {
                    $rows[] = [
                        $this->sanitizeCsvText($orderNumberCell),
                        $orderedAtCell,
                        $this->sanitizeCsvText($poCell),
                        $deliveryCell,
                        $statusLabel,
                        $this->sanitizeCsvText((string) ($item['product_name_snapshot'] ?? '')),
                        $this->sanitizeCsvText((string) ($item['unit_name_snapshot'] ?? '')),
                        rtrim(rtrim(number_format((float) ($item['quantity'] ?? 0), 2, '.', ''), '0'), '.'),
                        number_format((float) ($item['unit_price_snapshot'] ?? 0), 2, '.', ''),
                        number_format((float) ($item['line_total'] ?? 0), 2, '.', ''),
                        $orderTotalCell,
                    ];
                }
            }
        } else {
            $rows[] = [
                'Order #',
                'Order Date',
                'PO #',
                'Requested Delivery Date',
                'Status',
                'Items',
                'Total (ZAR)',
                'Delivery Notes',
            ];

            foreach ($orders as $order) {
                $rows[] = [
                    $this->sanitizeCsvText((string) ($order['order_number'] ?? '')),
                    (string) ($order['ordered_at'] ?? ''),
                    $this->sanitizeCsvText((string) ($order['po_number'] ?? '')),
                    (string) ($order['requested_delivery_date'] ?? ''),
                    $this->formatStatusLabel((string) ($order['status'] ?? 'pending')),
                    (string) ((int) ($order['item_count'] ?? 0)),
                    number_format((float) ($order['total_amount'] ?? 0), 2, '.', ''),
                    $this->sanitizeCsvText((string) ($order['notes'] ?? '')),
                ];
            }
        }

        $csvContent = "\xEF\xBB\xBF" . $this->encodeCsvRows($rows);
        $suffix = $includeItems ? 'items' : 'summary';
        $filename = "orders-{$suffix}-" . date('Ymd-His') . '.csv';

        $response->getBody()->write($csvContent);

        return $response
            ->withHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('Content-Length', (string) strlen($csvContent))
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->withStatus(200);
    }

    /**
     * Generates a blind warehouse Packing Slip PDF for an open supplier order
     * (Pending, Received, or In Progress only; no prices shown).
     *
     * @param array<string, string> $args
     */
    public function supplierPackingSlipPdf(Request $request, Response $response, array $args): Response
    {
        $orderId = (int) ($args['id'] ?? 0);
        if ($orderId <= 0) {
            return ResponseHelper::error($response, 'Invalid order ID.', 400);
        }

        $order = $this->orderRepository->findOrderDetailForSupplier($orderId);
        if ($order === null) {
            return ResponseHelper::error($response, 'Order not found.', 404);
        }

        $status = (string) ($order['status'] ?? '');
        if (!in_array($status, self::PACKING_SLIP_ALLOWED_STATUSES, true)) {
            return ResponseHelper::error(
                $response,
                'Packing slips are only available for open orders (Pending, Received, or In Progress).',
                422
            );
        }

        $pdfBytes = $this->pdfReportService->generatePackingSlipPdf($order);
        $rawOrderNumber = (string) ($order['order_number'] ?? ('order-' . $orderId));
        $safeOrderNumber = preg_replace('/[^A-Za-z0-9\-_]/', '-', $rawOrderNumber) ?: ('order-' . $orderId);
        $filename = 'packing-slip-' . $safeOrderNumber . '.pdf';

        $response->getBody()->write($pdfBytes);

        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('Content-Length', (string) strlen($pdfBytes))
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->withStatus(200);
    }

    /**
     * Exports supplier orders as RFC 4180 CSV (UTF-8 BOM + formula sanitization).
     * Supports detail=summary|items|picklist across active filters, order_ids, or buyer_id.
     */
    public function supplierReportsCsv(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $detailMode = isset($query['detail']) && trim((string) $query['detail']) !== ''
            ? strtolower(trim((string) $query['detail']))
            : 'summary';

        $parsed = $this->parseSupplierReportFilters($query, $detailMode === 'picklist');
        $errors = $parsed['errors'];

        if (!in_array($detailMode, ['summary', 'items', 'picklist'], true)) {
            $errors['detail'] = 'Invalid detail mode. Allowed: summary, items, picklist.';
        }

        if ($errors !== []) {
            return ResponseHelper::error($response, 'Invalid report filter parameters.', 422, $errors);
        }

        /** @var int|null $buyerId */
        $buyerId = $parsed['buyer_id'];
        if ($buyerId !== null && $this->userRepository !== null) {
            $buyer = $this->userRepository->findById($buyerId);
            if ($buyer === null || (string) ($buyer['role'] ?? '') === 'supplier') {
                return ResponseHelper::error($response, 'Buyer account not found.', 404);
            }
        }

        $orders = $parsed['disjoint_statuses']
            ? []
            : $this->orderRepository->findOrdersForSupplier(
                $buyerId,
                $parsed['repo_filters'],
                $detailMode === 'items'
            );

        $rows = [];
        if ($detailMode === 'picklist') {
            $matchedOrderIds = array_values(array_map(
                static fn (array $order): int => (int) ($order['id'] ?? 0),
                $orders
            ));
            $pickItems = $this->orderRepository->aggregatePickListForOrders($matchedOrderIds);

            $rows[] = [
                'Category',
                'Product',
                'Unit',
                'Total Quantity',
                'Order Count',
                'Order Numbers',
            ];

            foreach ($pickItems as $item) {
                $qtyStr = rtrim(rtrim(number_format((float) $item['total_quantity'], 2, '.', ''), '0'), '.');
                if ($qtyStr === '' || $qtyStr === '-0') {
                    $qtyStr = '0';
                }

                $rows[] = [
                    $this->sanitizeCsvText($item['category_name']),
                    $this->sanitizeCsvText($item['product_name']),
                    $this->sanitizeCsvText($item['unit_name']),
                    $qtyStr,
                    (string) $item['order_count'],
                    $this->sanitizeCsvText($item['order_numbers']),
                ];
            }
        } elseif ($detailMode === 'items') {
            $rows[] = [
                'Order #',
                'Buyer / Company',
                'Order Date',
                'PO #',
                'Requested Delivery Date',
                'Status',
                'Product',
                'Unit',
                'Quantity',
                'Unit Price (ZAR)',
                'Line Total (ZAR)',
                'Order Total (ZAR)',
            ];

            foreach ($orders as $order) {
                $buyerName = $this->formatOrderBuyerName($order);
                $statusLabel = $this->formatStatusLabel((string) ($order['status'] ?? 'pending'));
                $orderNumberCell = (string) ($order['order_number'] ?? '');
                $orderedAtCell = (string) ($order['ordered_at'] ?? '');
                $poCell = (string) ($order['po_number'] ?? '');
                $deliveryCell = (string) ($order['requested_delivery_date'] ?? '');
                $orderTotalCell = number_format((float) ($order['total_amount'] ?? 0), 2, '.', '');

                /** @var list<array<string, mixed>> $items */
                $items = is_array($order['items'] ?? null) ? $order['items'] : [];
                if ($items === []) {
                    $rows[] = [
                        $this->sanitizeCsvText($orderNumberCell),
                        $this->sanitizeCsvText($buyerName),
                        $orderedAtCell,
                        $this->sanitizeCsvText($poCell),
                        $deliveryCell,
                        $statusLabel,
                        '',
                        '',
                        '0',
                        '0.00',
                        '0.00',
                        $orderTotalCell,
                    ];
                    continue;
                }

                foreach ($items as $item) {
                    $qtyStr = rtrim(rtrim(number_format((float) ($item['quantity'] ?? 0), 2, '.', ''), '0'), '.');
                    if ($qtyStr === '' || $qtyStr === '-0') {
                        $qtyStr = '0';
                    }

                    $rows[] = [
                        $this->sanitizeCsvText($orderNumberCell),
                        $this->sanitizeCsvText($buyerName),
                        $orderedAtCell,
                        $this->sanitizeCsvText($poCell),
                        $deliveryCell,
                        $statusLabel,
                        $this->sanitizeCsvText((string) ($item['product_name_snapshot'] ?? '')),
                        $this->sanitizeCsvText((string) ($item['unit_name_snapshot'] ?? '')),
                        $qtyStr,
                        number_format((float) ($item['unit_price_snapshot'] ?? 0), 2, '.', ''),
                        number_format((float) ($item['line_total'] ?? 0), 2, '.', ''),
                        $orderTotalCell,
                    ];
                }
            }
        } else {
            $rows[] = [
                'Order #',
                'Buyer / Company',
                'Contact Name',
                'Buyer Email',
                'Order Date',
                'PO #',
                'Requested Delivery Date',
                'Status',
                'Items',
                'Total (ZAR)',
                'Delivery Notes',
            ];

            foreach ($orders as $order) {
                /** @var array<string, mixed> $customer */
                $customer = is_array($order['customer'] ?? null) ? $order['customer'] : [];
                $buyerName = $this->formatOrderBuyerName($order);
                $contactName = (string) ($customer['contact_name'] ?? '');
                $buyerEmail = (string) ($customer['email'] ?? '');

                $rows[] = [
                    $this->sanitizeCsvText((string) ($order['order_number'] ?? '')),
                    $this->sanitizeCsvText($buyerName),
                    $this->sanitizeCsvText($contactName),
                    $this->sanitizeCsvText($buyerEmail),
                    (string) ($order['ordered_at'] ?? ''),
                    $this->sanitizeCsvText((string) ($order['po_number'] ?? '')),
                    (string) ($order['requested_delivery_date'] ?? ''),
                    $this->formatStatusLabel((string) ($order['status'] ?? 'pending')),
                    (string) ((int) ($order['item_count'] ?? 0)),
                    number_format((float) ($order['total_amount'] ?? 0), 2, '.', ''),
                    $this->sanitizeCsvText((string) ($order['notes'] ?? '')),
                ];
            }
        }

        $csvContent = "\xEF\xBB\xBF" . $this->encodeCsvRows($rows);
        $prefix = $buyerId !== null ? "buyer-{$buyerId}-orders" : 'supplier-orders';
        $filename = $detailMode === 'picklist'
            ? 'supplier-picking-list-' . date('Ymd-His') . '.csv'
            : "{$prefix}-{$detailMode}-" . date('Ymd-His') . '.csv';

        $response->getBody()->write($csvContent);

        return $response
            ->withHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('Content-Length', (string) strlen($csvContent))
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->withStatus(200);
    }

    /**
     * Generates a supplier PDF report:
     * - mode=statement: multi-buyer sales ledger or single-buyer account statement
     * - mode=picklist: consolidated blind warehouse picking sheet grouped by Category
     */
    public function supplierReportsPdf(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        $mode = isset($query['mode']) && trim((string) $query['mode']) !== ''
            ? strtolower(trim((string) $query['mode']))
            : 'statement';

        $parsed = $this->parseSupplierReportFilters($query, $mode === 'picklist');
        $errors = $parsed['errors'];

        if (!in_array($mode, ['statement', 'picklist'], true)) {
            $errors['mode'] = 'Invalid PDF report mode. Allowed: statement, picklist.';
        }

        if ($errors !== []) {
            return ResponseHelper::error($response, 'Invalid report filter parameters.', 422, $errors);
        }

        /** @var int|null $buyerId */
        $buyerId = $parsed['buyer_id'];
        $buyer = null;
        if ($buyerId !== null && $this->userRepository !== null) {
            $buyer = $this->userRepository->findById($buyerId);
            if ($buyer === null || (string) ($buyer['role'] ?? '') === 'supplier') {
                return ResponseHelper::error($response, 'Buyer account not found.', 404);
            }
        }

        $orders = $parsed['disjoint_statuses']
            ? []
            : $this->orderRepository->findOrdersForSupplier(
                $buyerId,
                $parsed['repo_filters'],
                $mode === 'statement'
            );

        $generatedAt = date('Y-m-d H:i') . ' ' . Timezone::label(date_default_timezone_get());

        if ($mode === 'picklist') {
            $matchedOrderIds = array_values(array_map(
                static fn (array $order): int => (int) ($order['id'] ?? 0),
                $orders
            ));
            $pickItems = $this->orderRepository->aggregatePickListForOrders($matchedOrderIds);

            $pdfBytes = $this->pdfReportService->generatePickingListPdf($pickItems, [
                'title' => 'Consolidated Warehouse Picking List',
                'scope_label' => $parsed['scope_label'],
                'order_count' => count($orders),
                'date_from' => $parsed['meta']['date_from'],
                'date_to' => $parsed['meta']['date_to'],
                'delivery_schedule_label' => $parsed['meta']['delivery_schedule_label'],
                'generated_at' => $generatedAt,
            ]);
            $filename = 'supplier-picking-list-' . date('Ymd-His') . '.pdf';
        } else {
            $title = $buyer !== null
                ? 'Buyer Account Statement'
                : 'Supplier Sales Ledger Statement';

            $pdfBytes = $this->pdfReportService->generateSupplierStatementPdf($orders, [
                'title' => $title,
                'scope_label' => $parsed['scope_label'],
                'buyer' => $buyer,
                'date_from' => $parsed['meta']['date_from'],
                'date_to' => $parsed['meta']['date_to'],
                'delivery_schedule_label' => $parsed['meta']['delivery_schedule_label'],
                'order_number' => $parsed['meta']['order_number'],
                'po_number' => $parsed['meta']['po_number'],
                'buyer_search' => $parsed['meta']['buyer_search'],
                'generated_at' => $generatedAt,
            ]);

            if ($buyer !== null) {
                $rawName = trim((string) ($buyer['company_name'] ?? $buyer['contact_name'] ?? ('buyer-' . $buyerId)));
                $safeName = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $rawName), '-'));
                if ($safeName === '') {
                    $safeName = 'buyer-' . $buyerId;
                }
                $filename = 'buyer-statement-' . $safeName . '-' . date('Ymd-His') . '.pdf';
            } else {
                $filename = 'supplier-statement-' . date('Ymd-His') . '.pdf';
            }
        }

        $response->getBody()->write($pdfBytes);

        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('Content-Length', (string) strlen($pdfBytes))
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->withStatus(200);
    }

    /**
     * Parses and validates shared query parameters for supplier CSV and PDF reports.
     *
     * @param array<string, mixed> $query
     * @return array{
     *   errors: array<string, string>,
     *   buyer_id: ?int,
     *   disjoint_statuses: bool,
     *   scope_label: string,
     *   repo_filters: array<string, mixed>,
     *   meta: array{
     *     date_from: string,
     *     date_to: string,
     *     delivery_schedule_label: string,
     *     order_number: string,
     *     po_number: string,
     *     buyer_search: string
     *   }
     * }
     */
    private function parseSupplierReportFilters(array $query, bool $defaultOpenWhenUnscoped): array
    {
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
        $orderIdsRaw = isset($query['order_ids']) ? trim((string) $query['order_ids']) : '';
        $sortBy = isset($query['sort_by']) && trim((string) $query['sort_by']) !== ''
            ? strtolower(trim((string) $query['sort_by']))
            : 'ordered_at';
        $sortDir = isset($query['sort_dir']) && trim((string) $query['sort_dir']) !== ''
            ? strtolower(trim((string) $query['sort_dir']))
            : 'desc';

        $errors = [];

        $scopeStatuses = [];
        if (!in_array($scopeParam, self::VALID_SUPPLIER_SCOPES, true)) {
            $errors['scope'] = 'Invalid scope filter. Allowed: all, queue, invoices.';
        } elseif ($scopeParam === 'queue') {
            $scopeStatuses = self::QUEUE_STATUSES;
        } elseif ($scopeParam === 'invoices') {
            $scopeStatuses = self::INVOICE_STATUSES;
        }

        $statusStatuses = [];
        if ($statusParam !== '' && $statusParam !== 'all') {
            if ($statusParam === 'open') {
                $statusStatuses = self::QUEUE_STATUSES;
            } elseif ($statusParam === 'complete_and_declined' || $statusParam === 'delivered_and_declined') {
                $statusStatuses = ['delivered', 'declined'];
            } elseif (in_array($statusParam, self::VALID_STATUSES, true)) {
                $statusStatuses = [$statusParam];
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

        $orderIds = [];
        if ($orderIdsRaw !== '') {
            foreach (explode(',', $orderIdsRaw) as $part) {
                $trimmed = trim($part);
                if ($trimmed === '') {
                    continue;
                }
                if (!ctype_digit($trimmed) || (int) $trimmed <= 0) {
                    $errors['order_ids'] = 'order_ids must be a comma-separated list of positive integers.';
                    break;
                }
                $orderIds[] = (int) $trimmed;
            }
            $orderIds = array_values(array_unique($orderIds));
        }

        if (!in_array($sortBy, self::VALID_SUPPLIER_SORT_BY, true)) {
            $errors['sort_by'] = 'Invalid sort column.';
        }
        if (!in_array($sortDir, ['asc', 'desc'], true)) {
            $errors['sort_dir'] = 'Invalid sort direction.';
        }

        $disjointStatuses = false;
        $effectiveStatuses = [];
        if ($scopeStatuses !== [] && $statusStatuses !== []) {
            $effectiveStatuses = array_values(array_intersect($scopeStatuses, $statusStatuses));
            if ($effectiveStatuses === []) {
                $disjointStatuses = true;
            }
        } elseif ($statusStatuses !== []) {
            $effectiveStatuses = $statusStatuses;
        } elseif ($scopeStatuses !== []) {
            $effectiveStatuses = $scopeStatuses;
        } elseif ($defaultOpenWhenUnscoped && $orderIds === []) {
            $effectiveStatuses = self::QUEUE_STATUSES;
        }

        $scopeLabel = 'All Orders';
        if ($orderIds !== []) {
            $scopeLabel = 'Selected Orders (' . count($orderIds) . ')';
        } elseif ($statusParam !== '' && $statusParam !== 'all') {
            $scopeLabel = match ($statusParam) {
                'open' => 'Open Orders (Pending, Received & In Progress)',
                'complete_and_declined', 'delivered_and_declined' => 'Delivered & Declined',
                default => $this->formatStatusLabel($statusParam),
            };
        } elseif ($scopeParam === 'queue' || ($defaultOpenWhenUnscoped && $effectiveStatuses === self::QUEUE_STATUSES)) {
            $scopeLabel = 'Open Fulfillment Queue (Pending, Received & In Progress)';
        } elseif ($scopeParam === 'invoices') {
            $scopeLabel = 'Finalized Invoices (Delivered, Declined & Cancelled)';
        }

        $deliveryScheduleLabel = match ($effectiveDeliverySchedule) {
            'overdue' => 'Overdue Deliveries',
            'due_today' => 'Due Today',
            'due_tomorrow' => 'Due Tomorrow',
            'upcoming_7d' => 'Next 7 Days',
            default => '',
        };

        return [
            'errors' => $errors,
            'buyer_id' => $buyerId,
            'disjoint_statuses' => $disjointStatuses,
            'scope_label' => $scopeLabel,
            'repo_filters' => [
                'date_from' => $dateFrom !== '' ? $dateFrom : null,
                'date_to' => $dateTo !== '' ? $dateTo : null,
                'delivery_date_from' => $deliveryDateFrom !== '' ? $deliveryDateFrom : null,
                'delivery_date_to' => $deliveryDateTo !== '' ? $deliveryDateTo : null,
                'delivery_schedule' => $effectiveDeliverySchedule,
                'buyer_search' => $buyerSearch !== '' ? $buyerSearch : null,
                'order_number' => $orderNumber !== '' ? $orderNumber : null,
                'po_number' => $poNumber !== '' ? $poNumber : null,
                'product_search' => $productSearch !== '' ? $productSearch : null,
                'statuses' => $effectiveStatuses,
                'order_ids' => $orderIds,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'meta' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'delivery_schedule_label' => $deliveryScheduleLabel,
                'order_number' => $orderNumber,
                'po_number' => $poNumber,
                'buyer_search' => $buyerSearch,
            ],
        ];
    }

    /**
     * Streams an RFC 4180 Inventory Catalog CSV for the supplier portal,
     * honoring active category, status, stock_filter, search, and sort parameters.
     */
    public function supplierProductsCsv(Request $request, Response $response): Response
    {
        if ($this->productRepository === null) {
            return ResponseHelper::error($response, 'Inventory repository is unavailable.', 500);
        }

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
        if (!in_array($stockFilter, ['all', 'low_stock', 'out_of_stock'], true)) {
            $errors['stock_filter'] = 'Invalid stock filter. Allowed: all, low_stock, out_of_stock.';
        }
        if (!in_array($sortBy, ['category', 'description', 'unit_price', 'stock_quantity'], true)) {
            $errors['sort_by'] = 'Invalid sort column. Allowed: category, description, unit_price, stock_quantity.';
        }
        if (!in_array($sortDir, ['asc', 'desc'], true)) {
            $errors['sort_dir'] = 'Invalid sort direction. Allowed: asc, desc.';
        }
        if ($errors !== []) {
            return ResponseHelper::error($response, 'Invalid inventory CSV filter parameters.', 422, $errors);
        }

        $products = $this->productRepository->findAllProductsForSupplier(
            $category,
            $search,
            $status,
            $stockFilter,
            $sortBy,
            $sortDir
        );

        /** @var list<list<string>> $rows */
        $rows = [[
            'SKU',
            'Description',
            'Category',
            'Unit',
            'Unit Price (ZAR)',
            'Stock Quantity',
            'Stock Level',
            'Status',
        ]];

        foreach ($products as $product) {
            $qty = (float) ($product['stock_quantity'] ?? 0);
            $allowDecimal = (bool) ($product['allow_decimal'] ?? false);
            $qtyText = $allowDecimal ? number_format($qty, 1, '.', '') : (string) ((int) round($qty));
            $stockLevel = $qty <= 0.0 ? 'Out of Stock' : ($qty <= 10.0 ? 'Low Stock' : 'In Stock');

            $rows[] = [
                $this->sanitizeCsvText((string) ($product['sku'] ?? '')),
                $this->sanitizeCsvText((string) ($product['description'] ?? '')),
                $this->sanitizeCsvText((string) ($product['category_name'] ?? '')),
                $this->sanitizeCsvText((string) ($product['unit_name'] ?? 'Unit')),
                number_format((float) ($product['unit_price'] ?? 0), 2, '.', ''),
                $qtyText,
                $stockLevel,
                (bool) ($product['is_active'] ?? false) ? 'Active' : 'Inactive',
            ];
        }

        $csvBody = "\xEF\xBB\xBF" . $this->encodeCsvRows($rows);
        $filename = 'inventory-catalog-' . date('Y-m-d') . '.csv';

        $response->getBody()->write($csvBody);

        return $response
            ->withStatus(200)
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * @param array<string, mixed> $order
     */
    private function formatOrderBuyerName(array $order): string
    {
        /** @var array<string, mixed> $customer */
        $customer = is_array($order['customer'] ?? null) ? $order['customer'] : [];
        $companyName = trim((string) ($customer['company_name'] ?? ''));
        $contactName = trim((string) ($customer['contact_name'] ?? 'Customer'));

        if ($companyName !== '' && strcasecmp($companyName, $contactName) !== 0) {
            return "{$companyName} ({$contactName})";
        }

        return $companyName !== '' ? $companyName : $contactName;
    }

    /**
     * Encodes rows into RFC 4180 CSV with CRLF line endings.
     *
     * @param list<list<string>> $rows
     */
    private function encodeCsvRows(array $rows): string
    {
        $lines = [];
        foreach ($rows as $row) {
            $encodedFields = [];
            foreach ($row as $field) {
                $needsQuotes = strpbrk($field, ",\"\r\n") !== false;
                if ($needsQuotes) {
                    $encodedFields[] = '"' . str_replace('"', '""', $field) . '"';
                } else {
                    $encodedFields[] = $field;
                }
            }
            $lines[] = implode(',', $encodedFields);
        }

        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Neutralizes spreadsheet formula-injection prefixes on free-text CSV fields.
     */
    private function sanitizeCsvText(string $value): string
    {
        $trimmedLeading = ltrim($value, ' ');
        if ($trimmedLeading === '') {
            return $value;
        }

        $firstChar = $trimmedLeading[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($trimmedLeading)) {
            return "'" . $value;
        }

        return $value;
    }

    private function formatStatusLabel(string $status): string
    {
        return match ($status) {
            'in_progress' => 'Picking',
            'shipping' => 'Shipping',
            default => ucfirst($status),
        };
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
