<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\UserRepository;
use App\Support\OrderNumberGenerator;
use Dibi\Connection;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class OrderService
{
    /** @var array<string, list<string>> */
    public const ALLOWED_TRANSITIONS = [
        'pending' => ['received', 'declined'],
        'received' => ['in_progress', 'declined'],
        'in_progress' => ['shipping', 'declined'],
        'shipping' => ['delivered', 'declined'],
        'delivered' => [],
        'declined' => [],
        'cancelled' => [],
    ];

    /** @var list<string> */
    public const BULK_ALLOWED_TARGET_STATUSES = ['received', 'in_progress', 'shipping', 'delivered'];

    public const MAX_BULK_ORDERS = 15;

    public const MAX_DEADLOCK_RETRIES = 3;

    public function __construct(
        private readonly Connection $db,
        private readonly ProductRepository $productRepository,
        private readonly OrderRepository $orderRepository,
        private readonly EmailService $emailService,
        private readonly string $supplierEmail,
        private readonly string $currencySymbol = 'R',
        private readonly string $appName = 'Produce & Inventory Ordering System',
        private readonly ?UserRepository $userRepository = null,
        private readonly ?LoggerInterface $logger = null
    ) {
    }

    /**
     * Resolves the supplier notification email directly from the primary supplier row in users.
     * Never falls back to .env when a supplier row exists in the database and is deactivated.
     *
     * @return array{ok: bool, user_id?: ?int, email?: string, name?: string, error?: string}
     */
    private function resolveSupplierRecipient(): array
    {
        $supplier = $this->userRepository?->findSupplier();
        if ($supplier !== null) {
            $supplierUserId = (int) ($supplier['id'] ?? 0);

            if ((int) ($supplier['is_active'] ?? 0) !== 1) {
                return [
                    'ok' => false,
                    'user_id' => $supplierUserId > 0 ? $supplierUserId : null,
                    'email' => (string) ($supplier['email'] ?? ''),
                    'error' => 'Primary supplier account is deactivated; supplier notification email was not sent.',
                ];
            }

            $email = trim((string) ($supplier['email'] ?? ''));
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                return [
                    'ok' => false,
                    'user_id' => $supplierUserId > 0 ? $supplierUserId : null,
                    'email' => $email,
                    'error' => 'Primary supplier account has an invalid email address.',
                ];
            }

            $companyName = trim((string) ($supplier['company_name'] ?? ''));
            $contactName = trim((string) ($supplier['contact_name'] ?? ''));
            $displayName = $companyName !== '' ? $companyName : ($contactName !== '' ? $contactName : 'Supplier Team');

            return [
                'ok' => true,
                'user_id' => $supplierUserId > 0 ? $supplierUserId : null,
                'email' => $email,
                'name' => $displayName,
            ];
        }

        $fallbackEmail = trim($this->supplierEmail);
        if ($fallbackEmail !== '' && filter_var($fallbackEmail, FILTER_VALIDATE_EMAIL) !== false) {
            return [
                'ok' => true,
                'user_id' => null,
                'email' => $fallbackEmail,
                'name' => 'Supplier Team',
            ];
        }

        return [
            'ok' => false,
            'user_id' => null,
            'email' => '',
            'error' => 'No active supplier account or fallback SUPPLIER_EMAIL is configured.',
        ];
    }

    public static function canTransition(string $fromStatus, string $toStatus): bool
    {
        $allowed = self::ALLOWED_TRANSITIONS[$fromStatus] ?? [];
        return in_array($toStatus, $allowed, true);
    }

    /**
     * Validates a requested quantity against a product's unit rule using integer-tenth math.
     * Returns quantity in tenths (e.g. 0.3 kg => 3, 2 Unit => 20) or null if invalid.
     */
    public static function parseQuantityTenths(mixed $rawQuantity, bool $allowDecimal): ?int
    {
        if (!is_int($rawQuantity) && !is_float($rawQuantity) && !(is_string($rawQuantity) && is_numeric($rawQuantity))) {
            return null;
        }

        $quantity = (float) $rawQuantity;
        if (!is_finite($quantity) || $quantity <= 0) {
            return null;
        }

        $tenthsFloat = $quantity * 10.0;
        $tenths = (int) round($tenthsFloat);

        // Must be an exact tenth (within floating point tolerance)
        if ($tenths <= 0 || abs($tenthsFloat - $tenths) > 0.0001) {
            return null;
        }

        // Whole-unit products (Unit / Punnet) must be whole integers (multiples of 10 tenths)
        if (!$allowDecimal && ($tenths % 10 !== 0)) {
            return null;
        }

        return $tenths;
    }

    /**
     * @param array<string, mixed> $authUser
     * @param array<string, mixed> $input
     * @return array{
     *   ok: bool,
     *   status: int,
     *   message: string,
     *   errors?: array<string, string>,
     *   order?: array<string, mixed>,
     *   emails?: array{customer_sent: bool, supplier_sent: bool}
     * }
     */
    public function placeOrder(array $authUser, array $input): array
    {
        $rawItems = $input['items'] ?? null;
        if (!is_array($rawItems) || $rawItems === []) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Your cart is empty. Add at least one item before placing an order.',
                'errors' => ['items' => 'At least one order item is required.'],
            ];
        }

        if (count($rawItems) > 100) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'An order cannot exceed 100 line items.',
                'errors' => ['items' => 'Too many items in a single order.'],
            ];
        }

        $notes = isset($input['notes']) ? trim((string) $input['notes']) : '';
        if (mb_strlen($notes) > 1000) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Order notes must not exceed 1000 characters.',
                'errors' => ['notes' => 'Notes must not exceed 1000 characters.'],
            ];
        }

        $poValidation = self::validatePoNumber($input['po_number'] ?? null);
        if (!$poValidation['ok']) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => $poValidation['error'],
                'errors' => ['po_number' => $poValidation['error']],
            ];
        }
        $poNumber = $poValidation['value'];

        $deliveryDateValidation = self::validateRequestedDeliveryDate($input['requested_delivery_date'] ?? null);
        if (!$deliveryDateValidation['ok']) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => $deliveryDateValidation['error'],
                'errors' => ['requested_delivery_date' => $deliveryDateValidation['error']],
            ];
        }
        $requestedDeliveryDate = $deliveryDateValidation['value'];

        // Pre-validate item structure and aggregate duplicate product_ids
        $requestedQuantities = [];
        foreach ($rawItems as $index => $item) {
            if (!is_array($item)) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => 'Invalid item entry in order payload.',
                    'errors' => ["items.{$index}" => 'Each item must be an object with product_id and quantity.'],
                ];
            }

            $productId = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT);
            if ($productId === false || $productId <= 0) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => 'Invalid product ID in order.',
                    'errors' => ["items.{$index}.product_id" => 'A valid product_id is required.'],
                ];
            }

            $rawQty = $item['quantity'] ?? null;
            // Basic tenth check here; strict unit rule is checked once product metadata is loaded
            $tenths = self::parseQuantityTenths($rawQty, true);
            if ($tenths === null || $tenths > 100000) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => 'Invalid quantity supplied for an item.',
                    'errors' => ["items.{$index}.quantity" => 'Quantity must be a positive number in 0.1 increments.'],
                ];
            }

            $requestedQuantities[$productId] = ($requestedQuantities[$productId] ?? 0) + $tenths;
        }

        ksort($requestedQuantities, SORT_NUMERIC);
        $productIds = array_keys($requestedQuantities);
        $userId = (int) $authUser['id'];
        $orderedAt = date('Y-m-d H:i:s');

        $orderId = 0;
        for ($attempt = 1; $attempt <= self::MAX_DEADLOCK_RETRIES; $attempt++) {
            $this->db->begin();
            try {
                $products = $this->productRepository->findByIdsForUpdate($productIds);

                $orderItems = [];
                $totalCents = 0;

                foreach ($requestedQuantities as $productId => $tenths) {
                    $product = $products[$productId] ?? null;
                    if ($product === null || !$product['is_active']) {
                        $this->db->rollback();
                        return [
                            'ok' => false,
                            'status' => 422,
                            'message' => 'One or more products in your cart are unavailable.',
                            'errors' => ["product_{$productId}" => 'Product is unavailable or inactive.'],
                        ];
                    }

                    $allowDecimal = (bool) $product['allow_decimal'];
                    if (!$allowDecimal && ($tenths % 10 !== 0)) {
                        $this->db->rollback();
                        return [
                            'ok' => false,
                            'status' => 422,
                            'message' => sprintf(
                                '%s is sold by %s and must be ordered in whole numbers.',
                                (string) $product['description'],
                                (string) $product['unit_name']
                            ),
                            'errors' => ["product_{$productId}" => 'Whole integer quantity required for this unit.'],
                        ];
                    }

                    $availableTenths = (int) round(((float) $product['stock_quantity']) * 10);
                    if ($tenths > $availableTenths) {
                        $this->db->rollback();
                        return [
                            'ok' => false,
                            'status' => 422,
                            'message' => sprintf(
                                'Insufficient stock for %s (available: %.1f %s).',
                                (string) $product['description'],
                                (float) $product['stock_quantity'],
                                (string) $product['unit_name']
                            ),
                            'errors' => ["product_{$productId}" => 'Requested quantity exceeds available stock.'],
                        ];
                    }

                    $unitPrice = (float) $product['unit_price'];
                    $quantity = $tenths / 10.0;
                    $lineCents = (int) round($unitPrice * $tenths * 10);
                    $lineTotal = $lineCents / 100.0;
                    $totalCents += $lineCents;

                    $orderItems[] = [
                        'product_id' => $productId,
                        'product_name_snapshot' => (string) $product['description'],
                        'unit_name_snapshot' => (string) $product['unit_name'],
                        'unit_price_snapshot' => $unitPrice,
                        'quantity' => $quantity,
                        'line_total' => $lineTotal,
                    ];
                }

                $orderNumber = $this->generateUniqueOrderNumber();
                $totalAmount = $totalCents / 100.0;

                $orderId = $this->orderRepository->createOrderWithItems([
                    'order_number' => $orderNumber,
                    'user_id' => $userId,
                    'status' => 'pending',
                    'total_amount' => $totalAmount,
                    'notes' => $notes !== '' ? $notes : null,
                    'po_number' => $poNumber,
                    'requested_delivery_date' => $requestedDeliveryDate,
                    'ordered_at' => $orderedAt,
                ], $orderItems, $userId);

                foreach ($orderItems as $item) {
                    $this->productRepository->decrementStock($item['product_id'], $item['quantity']);
                }

                $this->db->commit();
                break;
            } catch (Throwable $e) {
                try {
                    $this->db->rollback();
                } catch (Throwable) {
                    // MySQL may have already auto-rolled back a deadlocked transaction.
                }

                if ($attempt < self::MAX_DEADLOCK_RETRIES && self::isRetryableLockException($e)) {
                    usleep(random_int(15000, 45000) * $attempt);
                    continue;
                }

                throw $e;
            }
        }

        $order = $this->orderRepository->findByIdWithItems($orderId);
        if ($order === null) {
            throw new RuntimeException('Failed to load newly created order.');
        }

        $emails = $this->sendOrderEmails($authUser, $order);

        return [
            'ok' => true,
            'status' => 201,
            'message' => sprintf('Order %s placed successfully.', (string) $order['order_number']),
            'order' => $order,
            'emails' => $emails,
        ];
    }

    public static function isRetryableLockException(Throwable $exception): bool
    {
        $current = $exception;
        while ($current !== null) {
            $code = (int) $current->getCode();
            if ($code === 1213 || $code === 1205) {
                return true;
            }

            $message = strtolower($current->getMessage());
            if (
                str_contains($message, 'deadlock found')
                || str_contains($message, 'try restarting transaction')
                || str_contains($message, 'lock wait timeout exceeded')
                || str_contains($message, 'sqlstate[40001]')
            ) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }

    private function generateUniqueOrderNumber(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $candidate = OrderNumberGenerator::generate();
            if (!$this->orderRepository->existsByOrderNumber($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException('Unable to generate a unique order number.');
    }

    /**
     * @param array<string, mixed> $authUser
     * @param array<string, mixed> $order
     * @return array{customer_sent: bool, supplier_sent: bool}
     */
    private function sendOrderEmails(array $authUser, array $order): array
    {
        $orderNumber = (string) $order['order_number'];
        $totalFormatted = $this->currencySymbol . number_format((float) $order['total_amount'], 2);
        $customerName = (string) ($authUser['contact_name'] ?? 'Customer');
        $companyName = (string) ($authUser['company_name'] ?? '');
        $customerEmail = (string) ($authUser['email'] ?? '');
        $userId = (int) $authUser['id'];
        $orderId = (int) $order['id'];

        $rowsHtml = '';
        /** @var list<array<string, mixed>> $items */
        $items = $order['items'] ?? [];
        foreach ($items as $item) {
            $qty = rtrim(rtrim(number_format((float) $item['quantity'], 2, '.', ''), '0'), '.');
            $lineTotal = $this->currencySymbol . number_format((float) $item['line_total'], 2);
            $rowsHtml .= sprintf(
                '<tr><td style="padding:6px 8px;border-bottom:1px solid #e7e5e4;">%s</td><td style="padding:6px 8px;border-bottom:1px solid #e7e5e4;">%s %s</td><td style="padding:6px 8px;border-bottom:1px solid #e7e5e4;text-align:right;">%s</td></tr>',
                htmlspecialchars((string) $item['product_name_snapshot'], ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($qty, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars((string) $item['unit_name_snapshot'], ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($lineTotal, ENT_QUOTES, 'UTF-8')
            );
        }

        $safeOrderNumber = htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8');
        $safeCustomerName = htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8');
        $safeCustomerEmail = htmlspecialchars($customerEmail, ENT_QUOTES, 'UTF-8');
        $safeAppName = htmlspecialchars($this->appName, ENT_QUOTES, 'UTF-8');
        $orderNotes = trim((string) ($order['notes'] ?? ''));
        $notesHtml = '';
        if ($orderNotes !== '') {
            $safeOrderNotes = nl2br(htmlspecialchars($orderNotes, ENT_QUOTES, 'UTF-8'));
            $notesHtml = "<p style=\"background:#f5f5f4;border-left:3px solid #065f46;padding:10px 12px;margin:14px 0;\"><strong>Order Notes:</strong><br>{$safeOrderNotes}</p>";
        }

        $metaBlock = $this->buildOrderReferenceEmailBlock($order);
        $metaHtml = $metaBlock['html'];
        $metaPlain = $metaBlock['plain'];
        $notesHtml = $metaHtml . $notesHtml;

        $customerHtml = <<<HTML
<div style="font-family:Segoe UI,Arial,sans-serif;max-width:600px;margin:0 auto;color:#1c1917;">
  <h2 style="color:#065f46;">Order Confirmation — {$safeOrderNumber}</h2>
  <p>Hi {$safeCustomerName},</p>
  <p>Thank you for your order with <strong>{$safeAppName}</strong>. Your order is now <strong>pending</strong> supplier review.</p>
  <table style="width:100%;border-collapse:collapse;margin:16px 0;font-size:14px;">
    <thead>
      <tr style="background:#f5f5f4;text-align:left;">
        <th style="padding:8px;">Product</th>
        <th style="padding:8px;">Qty</th>
        <th style="padding:8px;text-align:right;">Line Total</th>
      </tr>
    </thead>
    <tbody>{$rowsHtml}</tbody>
  </table>
  {$notesHtml}
  <p style="font-size:16px;font-weight:700;text-align:right;">Total: {$totalFormatted}</p>
</div>
HTML;

        $customerRes = $this->emailService->send(
            $userId,
            $customerEmail,
            $customerName,
            'order_confirmation',
            "Order Confirmed: {$orderNumber}",
            $customerHtml,
            "Order {$orderNumber} confirmed.{$metaPlain} Total: {$totalFormatted}.",
            $orderId
        );

        $buyerLabel = $companyName !== '' ? "{$companyName} ({$customerName})" : $customerName;
        $safeBuyerLabel = htmlspecialchars($buyerLabel, ENT_QUOTES, 'UTF-8');

        $supplierHtml = <<<HTML
<div style="font-family:Segoe UI,Arial,sans-serif;max-width:600px;margin:0 auto;color:#1c1917;">
  <h2 style="color:#065f46;">New Order Received — {$safeOrderNumber}</h2>
  <p>A new order has been placed by <strong>{$safeBuyerLabel}</strong> ({$safeCustomerEmail}).</p>
  <table style="width:100%;border-collapse:collapse;margin:16px 0;font-size:14px;">
    <thead>
      <tr style="background:#f5f5f4;text-align:left;">
        <th style="padding:8px;">Product</th>
        <th style="padding:8px;">Qty</th>
        <th style="padding:8px;text-align:right;">Line Total</th>
      </tr>
    </thead>
    <tbody>{$rowsHtml}</tbody>
  </table>
  {$notesHtml}
  <p style="font-size:16px;font-weight:700;text-align:right;">Order Total: {$totalFormatted}</p>
</div>
HTML;

        $supplierSubject = "New Order {$orderNumber} — {$totalFormatted}";
        $recipient = $this->resolveSupplierRecipient();
        $supplierLogUserId = $recipient['user_id'] ?? $userId;
        if (!$recipient['ok']) {
            $reason = $recipient['error'] ?? 'Unable to resolve supplier notification recipient.';
            $this->logger?->error('[OrderService] Supplier order alert failed: ' . $reason, [
                'order_id' => $orderId,
                'order_number' => $orderNumber,
            ]);
            $this->emailService->recordFailure(
                $supplierLogUserId,
                $recipient['email'] ?? '',
                'supplier_order_alert',
                $supplierSubject,
                $reason,
                $orderId
            );
            $supplierRes = ['sent' => false, 'error' => $reason];
        } else {
            $supplierRes = $this->emailService->send(
                $supplierLogUserId,
                $recipient['email'] ?? '',
                $recipient['name'] ?? 'Supplier Team',
                'supplier_order_alert',
                $supplierSubject,
                $supplierHtml,
                "New order {$orderNumber} from {$buyerLabel}.{$metaPlain} Total: {$totalFormatted}.",
                $orderId
            );
        }

        return [
            'customer_sent' => $customerRes['sent'],
            'supplier_sent' => $supplierRes['sent'],
        ];
    }

    /**
     * Transitions an order's lifecycle status as a supplier, restores stock if declined,
     * records an audit entry in order_status_history, and emails the customer.
     *
     * @return array{
     *   ok: bool,
     *   status: int,
     *   message: string,
     *   errors?: array<string, string>,
     *   order?: array<string, mixed>,
     *   email_sent?: bool
     * }
     */
    public function transitionOrderStatus(
        int $orderId,
        string $newStatus,
        int $supplierUserId,
        ?string $note = null
    ): array {
        $normalizedStatus = strtolower(trim($newStatus));
        $validTargets = ['received', 'in_progress', 'shipping', 'delivered', 'declined'];
        if (!in_array($normalizedStatus, $validTargets, true)) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Invalid target status. Allowed values: received, in_progress, shipping, delivered, declined.',
                'errors' => ['status' => 'Status must be one of: received, in_progress, shipping, delivered, declined.'],
            ];
        }

        $trimmedNote = $note !== null ? trim($note) : '';
        if (mb_strlen($trimmedNote) > 1000) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Status note must not exceed 1000 characters.',
                'errors' => ['note' => 'Note must not exceed 1000 characters.'],
            ];
        }

        $now = date('Y-m-d H:i:s');

        $this->db->begin();
        try {
            $lockedOrder = $this->orderRepository->findByIdForUpdate($orderId);
            if ($lockedOrder === null) {
                $this->db->rollback();
                return [
                    'ok' => false,
                    'status' => 404,
                    'message' => 'Order not found.',
                ];
            }

            $oldStatus = (string) $lockedOrder['status'];
            if (!self::canTransition($oldStatus, $normalizedStatus)) {
                $this->db->rollback();
                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => sprintf(
                        'Cannot transition order from "%s" to "%s".',
                        $oldStatus,
                        $normalizedStatus
                    ),
                    'errors' => ['status' => "Transition from {$oldStatus} to {$normalizedStatus} is not permitted."],
                ];
            }

            $receivedAt = $lockedOrder['received_at'];
            $deliveredAt = $lockedOrder['delivered_at'];

            if (in_array($normalizedStatus, ['received', 'in_progress', 'shipping', 'delivered'], true) && $receivedAt === null) {
                $receivedAt = $now;
            }
            if ($normalizedStatus === 'delivered' && $deliveredAt === null) {
                $deliveredAt = $now;
            }

            $this->orderRepository->updateStatusAndLogHistory(
                $orderId,
                $oldStatus,
                $normalizedStatus,
                $supplierUserId,
                $trimmedNote !== '' ? $trimmedNote : null,
                $receivedAt,
                $deliveredAt,
                $now
            );

            // Restore reserved inventory if the order is declined
            if ($normalizedStatus === 'declined') {
                $items = $this->orderRepository->findItemsByOrderId($orderId);
                foreach ($items as $item) {
                    $this->productRepository->incrementStock(
                        (int) $item['product_id'],
                        (float) $item['quantity']
                    );
                }
            }

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }

        $updatedOrder = $this->orderRepository->findOrderDetailForSupplier($orderId);
        if ($updatedOrder === null) {
            throw new RuntimeException('Failed to reload updated order.');
        }

        $emailSent = $this->sendStatusUpdateEmail($updatedOrder, $oldStatus, $normalizedStatus, $trimmedNote);

        return [
            'ok' => true,
            'status' => 200,
            'message' => sprintf(
                'Order %s updated to %s.',
                (string) $updatedOrder['order_number'],
                self::formatStatusLabel($normalizedStatus)
            ),
            'order' => $updatedOrder,
            'email_sent' => $emailSent,
        ];
    }

    /**
     * Bulk transitions multiple orders to a forward fulfillment status (received, in_progress, shipping, delivered).
     * Declined is intentionally disallowed in bulk mode so each decline receives individual review.
     *
     * @param list<mixed> $rawOrderIds
     * @return array{
     *   ok: bool,
     *   status: int,
     *   message: string,
     *   errors?: array<string, string>,
     *   updated?: list<array{id: int, order_number: string, status: string, email_sent: bool}>,
     *   skipped?: list<array{order_id: int, reason: string}>,
     *   summary?: array{requested: int, updated_count: int, skipped_count: int, emails_sent: int}
     * }
     */
    public function bulkTransitionOrderStatus(
        array $rawOrderIds,
        string $newStatus,
        int $supplierUserId,
        ?string $note = null
    ): array {
        $normalizedStatus = strtolower(trim($newStatus));
        if (!in_array($normalizedStatus, self::BULK_ALLOWED_TARGET_STATUSES, true)) {
            $message = $normalizedStatus === 'declined'
                ? 'Bulk status updates cannot decline orders. Please decline orders individually.'
                : 'Invalid bulk target status. Allowed values: received, in_progress, shipping, delivered.';

            return [
                'ok' => false,
                'status' => 422,
                'message' => $message,
                'errors' => ['status' => $message],
            ];
        }

        $trimmedNote = $note !== null ? trim($note) : '';
        if (mb_strlen($trimmedNote) > 1000) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Status note must not exceed 1000 characters.',
                'errors' => ['note' => 'Note must not exceed 1000 characters.'],
            ];
        }

        $orderIds = [];
        foreach ($rawOrderIds as $rawId) {
            $id = filter_var($rawId, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0) {
                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => 'All order_ids must be valid positive integers.',
                    'errors' => ['order_ids' => 'Invalid order ID in bulk request.'],
                ];
            }
            $orderIds[$id] = $id;
        }
        $uniqueOrderIds = array_values($orderIds);

        if ($uniqueOrderIds === []) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Select at least one order to update.',
                'errors' => ['order_ids' => 'At least one order ID is required.'],
            ];
        }

        if (count($uniqueOrderIds) > self::MAX_BULK_ORDERS) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => sprintf('You can update at most %d orders in a single bulk action.', self::MAX_BULK_ORDERS),
                'errors' => ['order_ids' => sprintf('Maximum %d orders per bulk request.', self::MAX_BULK_ORDERS)],
            ];
        }

        $updated = [];
        $skipped = [];
        $emailsSent = 0;

        foreach ($uniqueOrderIds as $orderId) {
            $result = $this->transitionOrderStatus(
                $orderId,
                $normalizedStatus,
                $supplierUserId,
                $trimmedNote !== '' ? $trimmedNote : null
            );

            if ($result['ok'] && isset($result['order'])) {
                $emailSent = (bool) ($result['email_sent'] ?? false);
                if ($emailSent) {
                    $emailsSent++;
                }
                $updated[] = [
                    'id' => (int) $result['order']['id'],
                    'order_number' => (string) $result['order']['order_number'],
                    'status' => (string) $result['order']['status'],
                    'email_sent' => $emailSent,
                ];
            } else {
                $skipped[] = [
                    'order_id' => $orderId,
                    'reason' => $result['message'],
                ];
            }
        }

        $requestedCount = count($uniqueOrderIds);
        $updatedCount = count($updated);
        $skippedCount = count($skipped);
        $label = self::formatStatusLabel($normalizedStatus);

        if ($updatedCount === 0) {
            $message = sprintf(
                'No orders were updated to %s (%d skipped due to invalid transition or missing order).',
                $label,
                $skippedCount
            );
        } elseif ($skippedCount > 0) {
            $message = sprintf(
                'Updated %d of %d orders to %s (%d skipped).',
                $updatedCount,
                $requestedCount,
                $label,
                $skippedCount
            );
        } else {
            $message = sprintf(
                'Updated %d %s to %s.',
                $updatedCount,
                $updatedCount === 1 ? 'order' : 'orders',
                $label
            );
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => $message,
            'updated' => $updated,
            'skipped' => $skipped,
            'summary' => [
                'requested' => $requestedCount,
                'updated_count' => $updatedCount,
                'skipped_count' => $skippedCount,
                'emails_sent' => $emailsSent,
            ],
        ];
    }

    /**
     * Cancels a customer's own pending order, atomically restores reserved inventory,
     * logs an audit row in order_status_history, and notifies both supplier and customer.
     *
     * @param array<string, mixed> $authUser
     * @return array{
     *   ok: bool,
     *   status: int,
     *   message: string,
     *   errors?: array<string, string>,
     *   order?: array<string, mixed>,
     *   emails?: array{customer_sent: bool, supplier_sent: bool}
     * }
     */
    public function cancelOrderByCustomer(int $orderId, array $authUser, ?string $reason = null): array
    {
        $trimmedReason = $reason !== null ? trim($reason) : '';
        if (mb_strlen($trimmedReason) > 1000) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Cancellation reason must not exceed 1000 characters.',
                'errors' => ['reason' => 'Cancellation reason must not exceed 1000 characters.'],
            ];
        }

        $userId = (int) $authUser['id'];
        $now = date('Y-m-d H:i:s');

        $this->db->begin();
        try {
            $lockedOrder = $this->orderRepository->findByIdForUpdate($orderId);
            if ($lockedOrder === null || (int) $lockedOrder['user_id'] !== $userId) {
                $this->db->rollback();
                return [
                    'ok' => false,
                    'status' => 404,
                    'message' => 'Order not found.',
                ];
            }

            $oldStatus = (string) $lockedOrder['status'];
            if ($oldStatus !== 'pending') {
                $this->db->rollback();
                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => sprintf(
                        'Only pending orders can be cancelled. This order is currently %s.',
                        self::formatStatusLabel($oldStatus)
                    ),
                    'errors' => ['status' => 'Only pending orders can be cancelled.'],
                ];
            }

            $historyNote = $trimmedReason !== '' ? $trimmedReason : 'Cancelled by customer.';

            $this->orderRepository->updateStatusAndLogHistory(
                $orderId,
                $oldStatus,
                'cancelled',
                $userId,
                $historyNote,
                $lockedOrder['received_at'],
                $lockedOrder['delivered_at'],
                $now,
                $now
            );

            $items = $this->orderRepository->findItemsByOrderId($orderId);
            foreach ($items as $item) {
                $this->productRepository->incrementStock(
                    (int) $item['product_id'],
                    (float) $item['quantity']
                );
            }

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }

        $updatedOrder = $this->orderRepository->findCustomerOrderDetail($userId, $orderId);
        if ($updatedOrder === null) {
            throw new RuntimeException('Failed to reload cancelled order.');
        }

        $emails = $this->sendOrderCancelledEmails($authUser, $updatedOrder, $trimmedReason);

        return [
            'ok' => true,
            'status' => 200,
            'message' => sprintf('Order %s has been cancelled.', (string) $updatedOrder['order_number']),
            'order' => $updatedOrder,
            'emails' => $emails,
        ];
    }

    /**
     * Updates delivery notes on a customer's own order while its status is still pending.
     *
     * @param array<string, mixed> $authUser
     * @return array{
     *   ok: bool,
     *   status: int,
     *   message: string,
     *   errors?: array<string, string>,
     *   order?: array<string, mixed>
     * }
     */
    public function updatePendingOrderNotes(int $orderId, array $authUser, ?string $notes): array
    {
        $trimmedNotes = $notes !== null ? trim($notes) : '';
        if (mb_strlen($trimmedNotes) > 1000) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Delivery notes must not exceed 1000 characters.',
                'errors' => ['notes' => 'Notes must not exceed 1000 characters.'],
            ];
        }

        $userId = (int) $authUser['id'];
        $now = date('Y-m-d H:i:s');

        $this->db->begin();
        try {
            $lockedOrder = $this->orderRepository->findByIdForUpdate($orderId);
            if ($lockedOrder === null || (int) $lockedOrder['user_id'] !== $userId) {
                $this->db->rollback();
                return [
                    'ok' => false,
                    'status' => 404,
                    'message' => 'Order not found.',
                ];
            }

            $currentStatus = (string) $lockedOrder['status'];
            if ($currentStatus !== 'pending') {
                $this->db->rollback();
                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => sprintf(
                        'Delivery notes can only be edited while an order is pending. Current status: %s.',
                        self::formatStatusLabel($currentStatus)
                    ),
                    'errors' => ['status' => 'Delivery notes can only be edited on pending orders.'],
                ];
            }

            $this->orderRepository->updateOrderNotes(
                $orderId,
                $trimmedNotes !== '' ? $trimmedNotes : null,
                $now
            );

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }

        $updatedOrder = $this->orderRepository->findCustomerOrderDetail($userId, $orderId);
        if ($updatedOrder === null) {
            throw new RuntimeException('Failed to reload updated order.');
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Delivery notes updated.',
            'order' => $updatedOrder,
        ];
    }

    /**
     * Updates mutable customer fields (notes, PO number, requested delivery date)
     * strictly while the customer's own order is still in 'pending' status.
     *
     * @param array<string, mixed> $authUser
     * @param array<string, mixed> $input
     * @return array{
     *   ok: bool,
     *   status: int,
     *   message: string,
     *   errors?: array<string, string>,
     *   order?: array<string, mixed>
     * }
     */
    public function updatePendingOrderDetails(int $orderId, array $authUser, array $input): array
    {
        $fieldsToUpdate = [];
        $errors = [];

        if (array_key_exists('notes', $input)) {
            $trimmedNotes = $input['notes'] !== null ? trim((string) $input['notes']) : '';
            if (mb_strlen($trimmedNotes) > 1000) {
                $errors['notes'] = 'Notes must not exceed 1000 characters.';
            } else {
                $fieldsToUpdate['notes'] = $trimmedNotes !== '' ? $trimmedNotes : null;
            }
        }

        if (array_key_exists('po_number', $input)) {
            $poValidation = self::validatePoNumber($input['po_number']);
            if (!$poValidation['ok']) {
                $errors['po_number'] = $poValidation['error'];
            } else {
                $fieldsToUpdate['po_number'] = $poValidation['value'];
            }
        }

        if (array_key_exists('requested_delivery_date', $input)) {
            $dateValidation = self::validateRequestedDeliveryDate($input['requested_delivery_date']);
            if (!$dateValidation['ok']) {
                $errors['requested_delivery_date'] = $dateValidation['error'];
            } else {
                $fieldsToUpdate['requested_delivery_date'] = $dateValidation['value'];
            }
        }

        if ($errors !== []) {
            $firstError = reset($errors);
            return [
                'ok' => false,
                'status' => 422,
                'message' => is_string($firstError) ? $firstError : 'Invalid order details.',
                'errors' => $errors,
            ];
        }

        if ($fieldsToUpdate === []) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Provide at least one field to update (notes, po_number, or requested_delivery_date).',
                'errors' => ['details' => 'No editable fields provided.'],
            ];
        }

        $userId = (int) $authUser['id'];
        $now = date('Y-m-d H:i:s');

        $this->db->begin();
        try {
            $lockedOrder = $this->orderRepository->findByIdForUpdate($orderId);
            if ($lockedOrder === null || (int) $lockedOrder['user_id'] !== $userId) {
                $this->db->rollback();
                return [
                    'ok' => false,
                    'status' => 404,
                    'message' => 'Order not found.',
                ];
            }

            $currentStatus = (string) $lockedOrder['status'];
            if ($currentStatus !== 'pending') {
                $this->db->rollback();
                return [
                    'ok' => false,
                    'status' => 422,
                    'message' => sprintf(
                        'Order details can only be edited while an order is pending. Current status: %s.',
                        self::formatStatusLabel($currentStatus)
                    ),
                    'errors' => ['status' => 'Order details can only be edited on pending orders.'],
                ];
            }

            $this->orderRepository->updatePendingOrderDetails($orderId, $fieldsToUpdate, $now);

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }

        $updatedOrder = $this->orderRepository->findCustomerOrderDetail($userId, $orderId);
        if ($updatedOrder === null) {
            throw new RuntimeException('Failed to reload updated order.');
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Order details updated.',
            'order' => $updatedOrder,
        ];
    }

    /**
     * Validates an optional Purchase Order / reference number (max 64 chars).
     *
     * @return array{ok: true, value: ?string}|array{ok: false, error: string}
     */
    public static function validatePoNumber(mixed $raw): array
    {
        if ($raw === null) {
            return ['ok' => true, 'value' => null];
        }

        if (!is_string($raw) && !is_int($raw) && !is_float($raw)) {
            return ['ok' => false, 'error' => 'PO / Reference number must be text.'];
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return ['ok' => true, 'value' => null];
        }

        if (mb_strlen($trimmed) > 64) {
            return ['ok' => false, 'error' => 'PO / Reference number must not exceed 64 characters.'];
        }

        return ['ok' => true, 'value' => $trimmed];
    }

    /**
     * Validates an optional requested delivery date (YYYY-MM-DD, today or later).
     *
     * @return array{ok: true, value: ?string}|array{ok: false, error: string}
     */
    public static function validateRequestedDeliveryDate(mixed $raw, ?string $today = null): array
    {
        if ($raw === null) {
            return ['ok' => true, 'value' => null];
        }

        if (!is_string($raw)) {
            return ['ok' => false, 'error' => 'Requested delivery date must be in YYYY-MM-DD format.'];
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return ['ok' => true, 'value' => null];
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return ['ok' => false, 'error' => 'Requested delivery date must be in YYYY-MM-DD format.'];
        }

        [$year, $month, $day] = array_map('intval', explode('-', $trimmed));
        if (!checkdate($month, $day, $year)) {
            return ['ok' => false, 'error' => 'Requested delivery date is not a valid calendar date.'];
        }

        $referenceToday = $today ?? date('Y-m-d');
        if ($trimmed < $referenceToday) {
            return ['ok' => false, 'error' => 'Requested delivery date cannot be in the past.'];
        }

        return ['ok' => true, 'value' => $trimmed];
    }

    /**
     * Builds optional HTML and plain-text snippets for PO # and Requested Delivery Date in emails.
     *
     * @param array<string, mixed> $order
     * @return array{html: string, plain: string}
     */
    private function buildOrderReferenceEmailBlock(array $order): array
    {
        $poNumber = trim((string) ($order['po_number'] ?? ''));
        $deliveryDate = trim((string) ($order['requested_delivery_date'] ?? ''));

        if ($poNumber === '' && $deliveryDate === '') {
            return ['html' => '', 'plain' => ''];
        }

        $htmlParts = [];
        $plainParts = [];

        if ($poNumber !== '') {
            $safePo = htmlspecialchars($poNumber, ENT_QUOTES, 'UTF-8');
            $htmlParts[] = "<strong>PO / Reference #:</strong> {$safePo}";
            $plainParts[] = "PO #: {$poNumber}";
        }

        if ($deliveryDate !== '') {
            $safeDate = htmlspecialchars($deliveryDate, ENT_QUOTES, 'UTF-8');
            $htmlParts[] = "<strong>Requested Delivery Date:</strong> {$safeDate}";
            $plainParts[] = "Requested Delivery: {$deliveryDate}";
        }

        return [
            'html' => '<p style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:6px;padding:10px 12px;margin:12px 0;font-size:13px;color:#064e3b;">'
                . implode(' &nbsp;&middot;&nbsp; ', $htmlParts)
                . '</p>',
            'plain' => ' ' . implode(' | ', $plainParts) . '.',
        ];
    }

    public static function formatStatusLabel(string $status): string
    {
        return match ($status) {
            'received' => 'Received',
            'in_progress' => 'Picking',
            'shipping' => 'Shipping',
            'delivered' => 'Delivered',
            'declined' => 'Declined',
            'cancelled' => 'Cancelled',
            default => 'Pending',
        };
    }

    /**
     * @param array<string, mixed> $authUser
     * @param array<string, mixed> $order
     * @return array{customer_sent: bool, supplier_sent: bool}
     */
    private function sendOrderCancelledEmails(array $authUser, array $order, string $reason): array
    {
        $orderNumber = (string) $order['order_number'];
        $totalFormatted = $this->currencySymbol . number_format((float) $order['total_amount'], 2);
        $customerName = (string) ($authUser['contact_name'] ?? 'Customer');
        $companyName = (string) ($authUser['company_name'] ?? '');
        $customerEmail = (string) ($authUser['email'] ?? '');
        $userId = (int) $authUser['id'];
        $orderId = (int) $order['id'];

        $safeOrderNumber = htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8');
        $safeCustomerName = htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8');
        $safeCustomerEmail = htmlspecialchars($customerEmail, ENT_QUOTES, 'UTF-8');
        $safeAppName = htmlspecialchars($this->appName, ENT_QUOTES, 'UTF-8');

        $reasonHtml = '';
        if ($reason !== '') {
            $safeReason = nl2br(htmlspecialchars($reason, ENT_QUOTES, 'UTF-8'));
            $reasonHtml = "<p style=\"background:#f5f5f4;border-left:3px solid #64748b;padding:10px 12px;margin:14px 0;\"><strong>Cancellation Reason:</strong><br>{$safeReason}</p>";
        }

        $customerHtml = <<<HTML
<div style="font-family:Segoe UI,Arial,sans-serif;max-width:600px;margin:0 auto;color:#1c1917;">
  <h2 style="color:#475569;">Order Cancelled — {$safeOrderNumber}</h2>
  <p>Hi {$safeCustomerName},</p>
  <p>This confirms that your pending order <strong>{$safeOrderNumber}</strong> with <strong>{$safeAppName}</strong> has been cancelled as requested.</p>
  {$reasonHtml}
  <p style="font-size:14px;color:#57534e;">Cancelled Order Total: <strong>{$totalFormatted}</strong></p>
</div>
HTML;

        $customerPlain = "Hi {$customerName}, your order {$orderNumber} ({$totalFormatted}) has been cancelled."
            . ($reason !== '' ? " Reason: {$reason}" : '');

        $customerRes = $this->emailService->send(
            $userId,
            $customerEmail,
            $customerName,
            'order_cancelled',
            "Order Cancelled: {$orderNumber}",
            $customerHtml,
            $customerPlain,
            $orderId
        );

        $buyerLabel = $companyName !== '' ? "{$companyName} ({$customerName})" : $customerName;
        $safeBuyerLabel = htmlspecialchars($buyerLabel, ENT_QUOTES, 'UTF-8');

        $supplierHtml = <<<HTML
<div style="font-family:Segoe UI,Arial,sans-serif;max-width:600px;margin:0 auto;color:#1c1917;">
  <h2 style="color:#475569;">Order Cancelled by Buyer — {$safeOrderNumber}</h2>
  <p>Pending order <strong>{$safeOrderNumber}</strong> placed by <strong>{$safeBuyerLabel}</strong> ({$safeCustomerEmail}) was cancelled by the buyer. Reserved inventory has been restored automatically.</p>
  {$reasonHtml}
  <p style="font-size:14px;color:#57534e;">Order Total: <strong>{$totalFormatted}</strong></p>
</div>
HTML;

        $supplierPlain = "Order {$orderNumber} from {$buyerLabel} ({$totalFormatted}) was cancelled by the buyer. Reserved stock has been restored."
            . ($reason !== '' ? " Reason: {$reason}" : '');

        $supplierCancelSubject = "Order Cancelled by Buyer: {$orderNumber}";
        $recipient = $this->resolveSupplierRecipient();
        $supplierLogUserId = $recipient['user_id'] ?? $userId;
        if (!$recipient['ok']) {
            $cancelError = $recipient['error'] ?? 'Unable to resolve supplier notification recipient.';
            $this->logger?->error('[OrderService] Supplier cancellation alert failed: ' . $cancelError, [
                'order_id' => $orderId,
                'order_number' => $orderNumber,
            ]);
            $this->emailService->recordFailure(
                $supplierLogUserId,
                $recipient['email'] ?? '',
                'supplier_order_cancelled',
                $supplierCancelSubject,
                $cancelError,
                $orderId
            );
            $supplierRes = ['sent' => false, 'error' => $cancelError];
        } else {
            $supplierRes = $this->emailService->send(
                $supplierLogUserId,
                $recipient['email'] ?? '',
                $recipient['name'] ?? 'Supplier Team',
                'supplier_order_cancelled',
                $supplierCancelSubject,
                $supplierHtml,
                $supplierPlain,
                $orderId
            );
        }

        return [
            'customer_sent' => $customerRes['sent'],
            'supplier_sent' => $supplierRes['sent'],
        ];
    }

    /**
     * @param array<string, mixed> $order
     */
    private function sendStatusUpdateEmail(
        array $order,
        string $oldStatus,
        string $newStatus,
        string $note
    ): bool {
        /** @var array<string, mixed>|null $customer */
        $customer = $order['customer'] ?? null;
        if ($customer === null || empty($customer['email'])) {
            return false;
        }

        $orderNumber = (string) $order['order_number'];
        $statusLabel = self::formatStatusLabel($newStatus);
        $oldLabel = self::formatStatusLabel($oldStatus);
        $totalFormatted = $this->currencySymbol . number_format((float) $order['total_amount'], 2);
        $customerName = (string) ($customer['contact_name'] ?? 'Customer');
        $customerEmail = (string) $customer['email'];
        $customerId = (int) $customer['id'];
        $orderId = (int) $order['id'];

        $safeOrderNumber = htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8');
        $safeCustomerName = htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8');
        $safeAppName = htmlspecialchars($this->appName, ENT_QUOTES, 'UTF-8');
        $safeStatusLabel = htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8');
        $safeOldLabel = htmlspecialchars($oldLabel, ENT_QUOTES, 'UTF-8');

        $accentColor = match ($newStatus) {
            'delivered' => '#065f46',
            'declined' => '#991b1b',
            'shipping' => '#4338ca',
            'in_progress' => '#1d4ed8',
            default => '#92400e',
        };

        $noteHtml = '';
        if ($note !== '') {
            $safeNote = nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8'));
            $noteHtml = "<p style=\"background:#f5f5f4;border-left:3px solid {$accentColor};padding:10px 12px;margin:14px 0;\"><strong>Supplier Note:</strong><br>{$safeNote}</p>";
        }

        $html = <<<HTML
<div style="font-family:Segoe UI,Arial,sans-serif;max-width:600px;margin:0 auto;color:#1c1917;">
  <h2 style="color:{$accentColor};">Order Status Update — {$safeOrderNumber}</h2>
  <p>Hi {$safeCustomerName},</p>
  <p>Your order <strong>{$safeOrderNumber}</strong> with <strong>{$safeAppName}</strong> has been updated from <strong>{$safeOldLabel}</strong> to <strong style="color:{$accentColor};">{$safeStatusLabel}</strong>.</p>
  {$noteHtml}
  <p style="font-size:14px;color:#57534e;">Order Total: <strong>{$totalFormatted}</strong></p>
</div>
HTML;

        $plainText = "Hi {$customerName}, your order {$orderNumber} status changed from {$oldLabel} to {$statusLabel}."
            . ($note !== '' ? " Note: {$note}" : '')
            . " Total: {$totalFormatted}.";

        $res = $this->emailService->send(
            $customerId,
            $customerEmail,
            $customerName,
            'order_status_update',
            "Order {$orderNumber} Update: {$statusLabel}",
            $html,
            $plainText,
            $orderId
        );

        return $res['sent'];
    }
}
