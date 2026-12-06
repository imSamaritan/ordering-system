<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\OrderRepository;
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
        'delivered',
        'declined',
        'cancelled',
    ];

    private const PACKING_SLIP_ALLOWED_STATUSES = [
        'pending',
        'received',
        'in_progress',
    ];

    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly PdfReportService $pdfReportService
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
                    $statuses = ['pending', 'received', 'in_progress'];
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
            $statuses = ['pending', 'received', 'in_progress'];
            $scopeLabel = 'Open Orders (Pending, Received & In Progress)';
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
                $statuses = ['pending', 'received', 'in_progress'];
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
            'in_progress' => 'In Progress',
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
