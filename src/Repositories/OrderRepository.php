<?php

declare(strict_types=1);

namespace App\Repositories;

use DateTimeInterface;
use Dibi\Connection;

final class OrderRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function existsByOrderNumber(string $orderNumber): bool
    {
        $id = $this->db->query(
            'SELECT id FROM orders WHERE order_number = %s LIMIT 1',
            $orderNumber
        )->fetchSingle();

        return $id !== false && $id !== null;
    }

    /**
     * Inserts the order header, immutable order_items snapshots, and initial status history entry.
     * Caller should manage the surrounding transaction.
     *
     * @param array{
     *   order_number: string,
     *   user_id: int,
     *   status: string,
     *   total_amount: float,
     *   notes: ?string,
     *   po_number?: ?string,
     *   requested_delivery_date?: ?string,
     *   ordered_at: string
     * } $orderData
     * @param list<array{
     *   product_id: int,
     *   product_name_snapshot: string,
     *   unit_name_snapshot: string,
     *   unit_price_snapshot: float,
     *   quantity: float,
     *   line_total: float
     * }> $items
     */
    public function createOrderWithItems(array $orderData, array $items, int $changedByUserId): int
    {
        $now = $orderData['ordered_at'];

        $this->db->query('INSERT INTO orders', [
            'order_number' => $orderData['order_number'],
            'user_id' => $orderData['user_id'],
            'status' => $orderData['status'],
            'total_amount' => number_format($orderData['total_amount'], 2, '.', ''),
            'notes' => $orderData['notes'],
            'po_number' => $orderData['po_number'] ?? null,
            'requested_delivery_date' => $orderData['requested_delivery_date'] ?? null,
            'ordered_at' => $now,
            'received_at' => null,
            'delivered_at' => null,
            'cancelled_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $orderId = $this->db->getInsertId();

        foreach ($items as $item) {
            $this->db->query('INSERT INTO order_items', [
                'order_id' => $orderId,
                'product_id' => $item['product_id'],
                'product_name_snapshot' => $item['product_name_snapshot'],
                'unit_name_snapshot' => $item['unit_name_snapshot'],
                'unit_price_snapshot' => number_format($item['unit_price_snapshot'], 2, '.', ''),
                'quantity' => number_format($item['quantity'], 2, '.', ''),
                'line_total' => number_format($item['line_total'], 2, '.', ''),
            ]);
        }

        $this->db->query('INSERT INTO order_status_history', [
            'order_id' => $orderId,
            'old_status' => null,
            'new_status' => $orderData['status'],
            'changed_by_user_id' => $changedByUserId,
            'note' => 'Order placed by customer.',
            'changed_at' => $now,
        ]);

        return $orderId;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByIdWithItems(int $orderId): ?array
    {
        $orderRow = $this->db->query('SELECT * FROM orders WHERE id = %i', $orderId)->fetch();
        if (!$orderRow) {
            return null;
        }

        $order = $this->normalizeOrderRow($orderRow->toArray());

        $itemRows = $this->db->query(
            'SELECT * FROM order_items WHERE order_id = %i ORDER BY id ASC',
            $orderId
        )->fetchAll();

        $items = [];
        foreach ($itemRows as $itemRow) {
            $data = $itemRow->toArray();
            $items[] = [
                'id' => (int) $data['id'],
                'product_id' => (int) $data['product_id'],
                'product_name_snapshot' => (string) $data['product_name_snapshot'],
                'unit_name_snapshot' => (string) $data['unit_name_snapshot'],
                'unit_price_snapshot' => round((float) $data['unit_price_snapshot'], 2),
                'quantity' => round((float) $data['quantity'], 2),
                'line_total' => round((float) $data['line_total'], 2),
            ];
        }

        $order['items'] = $items;

        return $order;
    }

    /**
     * Finds orders belonging to a specific customer/company with optional filters.
     *
     * @param array{
     *   date_from?: ?string,
     *   date_to?: ?string,
     *   order_number?: ?string,
     *   po_number?: ?string,
     *   product_search?: ?string,
     *   statuses?: list<string>,
     *   order_ids?: list<int>,
     *   sort_by?: ?string,
     *   sort_dir?: ?string
     * } $filters
     * @return list<array<string, mixed>>
     */
    public function findCustomerOrders(int $userId, array $filters = [], bool $includeItems = false): array
    {
        $conditions = [];
        $args = [$userId];

        if (!empty($filters['date_from'])) {
            $conditions[] = 'o.ordered_at >= %s';
            $args[] = $filters['date_from'] . ' 00:00:00';
        }

        if (!empty($filters['date_to'])) {
            $conditions[] = 'o.ordered_at <= %s';
            $args[] = $filters['date_to'] . ' 23:59:59';
        }

        if (!empty($filters['order_number'])) {
            $conditions[] = 'o.order_number LIKE %~like~';
            $args[] = $filters['order_number'];
        }

        if (!empty($filters['po_number'])) {
            $conditions[] = 'o.po_number LIKE %~like~';
            $args[] = $filters['po_number'];
        }

        if (!empty($filters['product_search'])) {
            $conditions[] = 'EXISTS (SELECT 1 FROM order_items oi_search WHERE oi_search.order_id = o.id AND oi_search.product_name_snapshot LIKE %~like~)';
            $args[] = $filters['product_search'];
        }

        if (!empty($filters['statuses'])) {
            $conditions[] = 'o.status IN %in';
            $args[] = $filters['statuses'];
        }

        if (!empty($filters['order_ids'])) {
            $conditions[] = 'o.id IN %in';
            $args[] = $filters['order_ids'];
        }

        $sortMap = [
            'ordered_at' => 'o.ordered_at',
            'total_amount' => 'o.total_amount',
            'status' => 'o.status',
        ];
        $sortByKey = isset($filters['sort_by']) ? strtolower(trim((string) $filters['sort_by'])) : 'ordered_at';
        $sortColumn = $sortMap[$sortByKey] ?? 'o.ordered_at';
        $sortDir = (isset($filters['sort_dir']) && strtolower(trim((string) $filters['sort_dir'])) === 'asc')
            ? 'ASC'
            : 'DESC';

        $sql = 'SELECT o.*, COUNT(oi.id) AS item_count
                FROM orders o
                LEFT JOIN order_items oi ON oi.order_id = o.id
                WHERE o.user_id = %i';

        if ($conditions !== []) {
            $sql .= ' AND ' . implode(' AND ', $conditions);
        }

        $sql .= " GROUP BY o.id ORDER BY {$sortColumn} {$sortDir}, o.id {$sortDir}";

        $rows = $this->db->query($sql, ...$args)->fetchAll();

        $orders = [];
        $orderIds = [];
        foreach ($rows as $row) {
            $data = $row->toArray();
            $order = $this->normalizeOrderRow($data);
            $order['item_count'] = (int) ($data['item_count'] ?? 0);
            if ($includeItems) {
                $order['items'] = [];
            }
            $orders[] = $order;
            $orderIds[] = $order['id'];
        }

        if ($includeItems && $orderIds !== []) {
            $itemRows = $this->db->query(
                'SELECT * FROM order_items WHERE order_id IN %in ORDER BY order_id ASC, id ASC',
                $orderIds
            )->fetchAll();

            /** @var array<int, list<array<string, mixed>>> $itemsByOrder */
            $itemsByOrder = [];
            foreach ($itemRows as $itemRow) {
                $itemData = $itemRow->toArray();
                $oid = (int) $itemData['order_id'];
                $itemsByOrder[$oid][] = $this->normalizeOrderItemRow($itemData);
            }

            foreach ($orders as &$order) {
                $order['items'] = $itemsByOrder[(int) $order['id']] ?? [];
            }
            unset($order);
        }

        return $orders;
    }

    /**
     * Returns a single customer order with its items and status history, strictly scoped to $userId.
     *
     * @return array<string, mixed>|null
     */
    public function findCustomerOrderDetail(int $userId, int $orderId): ?array
    {
        $orderRow = $this->db->query(
            'SELECT * FROM orders WHERE id = %i AND user_id = %i LIMIT 1',
            $orderId,
            $userId
        )->fetch();

        if (!$orderRow) {
            return null;
        }

        $order = $this->normalizeOrderRow($orderRow->toArray());

        $itemRows = $this->db->query(
            'SELECT * FROM order_items WHERE order_id = %i ORDER BY id ASC',
            $orderId
        )->fetchAll();

        $items = [];
        foreach ($itemRows as $itemRow) {
            $items[] = $this->normalizeOrderItemRow($itemRow->toArray());
        }
        $order['items'] = $items;
        $order['item_count'] = count($items);

        $historyRows = $this->db->query(
            'SELECT h.id, h.old_status, h.new_status, h.note, h.changed_at, u.contact_name AS changed_by_name, u.role AS changed_by_role
             FROM order_status_history h
             LEFT JOIN users u ON u.id = h.changed_by_user_id
             WHERE h.order_id = %i
             ORDER BY h.changed_at ASC, h.id ASC',
            $orderId
        )->fetchAll();

        $history = [];
        foreach ($historyRows as $historyRow) {
            $h = $historyRow->toArray();
            $history[] = [
                'id' => (int) $h['id'],
                'old_status' => $h['old_status'] !== null ? (string) $h['old_status'] : null,
                'new_status' => (string) $h['new_status'],
                'note' => $h['note'] !== null ? (string) $h['note'] : null,
                'changed_at' => $this->formatDateTime($h['changed_at'] ?? null),
                'changed_by_name' => $h['changed_by_name'] !== null ? (string) $h['changed_by_name'] : null,
                'changed_by_role' => $h['changed_by_role'] !== null ? (string) $h['changed_by_role'] : null,
            ];
        }
        $order['status_history'] = $history;

        return $order;
    }

    /**
     * Lists orders for the supplier portal, optionally scoped to a specific buyer account.
     *
     * @param array{
     *   date_from?: ?string,
     *   date_to?: ?string,
     *   delivery_date_from?: ?string,
     *   delivery_date_to?: ?string,
     *   delivery_schedule?: ?string,
     *   order_number?: ?string,
     *   po_number?: ?string,
     *   buyer_search?: ?string,
     *   product_search?: ?string,
     *   statuses?: list<string>,
     *   order_ids?: list<int>,
     *   sort_by?: ?string,
     *   sort_dir?: ?string
     * } $filters
     * @return list<array<string, mixed>>
     */
    public function findOrdersForSupplier(?int $userId = null, array $filters = [], bool $includeItems = false): array
    {
        $conditions = [];
        $args = [];

        if ($userId !== null) {
            $conditions[] = 'o.user_id = %i';
            $args[] = $userId;
        }

        if (!empty($filters['date_from'])) {
            $conditions[] = 'o.ordered_at >= %s';
            $args[] = $filters['date_from'] . ' 00:00:00';
        }

        if (!empty($filters['date_to'])) {
            $conditions[] = 'o.ordered_at <= %s';
            $args[] = $filters['date_to'] . ' 23:59:59';
        }

        if (!empty($filters['delivery_date_from'])) {
            $conditions[] = 'o.requested_delivery_date >= %s';
            $args[] = $filters['delivery_date_from'];
        }

        if (!empty($filters['delivery_date_to'])) {
            $conditions[] = 'o.requested_delivery_date <= %s';
            $args[] = $filters['delivery_date_to'];
        }

        if (!empty($filters['delivery_schedule'])) {
            $schedule = strtolower(trim((string) $filters['delivery_schedule']));
            $today = new \DateTimeImmutable('today');
            $todayStr = $today->format('Y-m-d');

            if ($schedule === 'overdue') {
                $conditions[] = 'o.requested_delivery_date IS NOT NULL AND o.requested_delivery_date < %s AND o.status IN %in';
                $args[] = $todayStr;
                $args[] = ['pending', 'received', 'in_progress', 'shipping'];
            } elseif ($schedule === 'due_today') {
                $conditions[] = 'o.requested_delivery_date = %s';
                $args[] = $todayStr;
            } elseif ($schedule === 'due_tomorrow') {
                $conditions[] = 'o.requested_delivery_date = %s';
                $args[] = $today->modify('+1 day')->format('Y-m-d');
            } elseif ($schedule === 'upcoming_7d') {
                $conditions[] = 'o.requested_delivery_date >= %s AND o.requested_delivery_date <= %s';
                $args[] = $todayStr;
                $args[] = $today->modify('+7 days')->format('Y-m-d');
            }
        }

        if (!empty($filters['order_number'])) {
            $conditions[] = 'o.order_number LIKE %~like~';
            $args[] = $filters['order_number'];
        }

        if (!empty($filters['po_number'])) {
            $conditions[] = 'o.po_number LIKE %~like~';
            $args[] = $filters['po_number'];
        }

        if (!empty($filters['buyer_search'])) {
            $buyerSearch = $filters['buyer_search'];
            $conditions[] = '(u.company_name LIKE %~like~ OR u.contact_name LIKE %~like~ OR u.email LIKE %~like~)';
            $args[] = $buyerSearch;
            $args[] = $buyerSearch;
            $args[] = $buyerSearch;
        }

        if (!empty($filters['product_search'])) {
            $conditions[] = 'EXISTS (SELECT 1 FROM order_items oi_search WHERE oi_search.order_id = o.id AND oi_search.product_name_snapshot LIKE %~like~)';
            $args[] = $filters['product_search'];
        }

        if (!empty($filters['statuses'])) {
            $conditions[] = 'o.status IN %in';
            $args[] = $filters['statuses'];
        }

        if (!empty($filters['order_ids'])) {
            $conditions[] = 'o.id IN %in';
            $args[] = $filters['order_ids'];
        }

        $sortByKey = isset($filters['sort_by']) ? strtolower(trim((string) $filters['sort_by'])) : 'ordered_at';
        $sortDir = (isset($filters['sort_dir']) && strtolower(trim((string) $filters['sort_dir'])) === 'asc')
            ? 'ASC'
            : 'DESC';

        $orderByClause = match ($sortByKey) {
            'requested_delivery_date' => "(o.requested_delivery_date IS NULL) ASC, o.requested_delivery_date {$sortDir}, o.id {$sortDir}",
            'delivered_at' => "(o.delivered_at IS NULL) ASC, o.delivered_at {$sortDir}, o.id {$sortDir}",
            'cancelled_at' => "(o.cancelled_at IS NULL) ASC, o.cancelled_at {$sortDir}, o.id {$sortDir}",
            'updated_at' => "o.updated_at {$sortDir}, o.id {$sortDir}",
            'total_amount' => "o.total_amount {$sortDir}, o.id {$sortDir}",
            'status' => "o.status {$sortDir}, o.id {$sortDir}",
            default => "o.ordered_at {$sortDir}, o.id {$sortDir}",
        };

        $sql = 'SELECT
                    o.*,
                    u.company_name AS customer_company_name,
                    u.contact_name AS customer_contact_name,
                    u.email AS customer_email,
                    u.phone AS customer_phone,
                    u.location AS customer_location,
                    COUNT(oi.id) AS item_count
                FROM orders o
                INNER JOIN users u ON u.id = o.user_id
                LEFT JOIN order_items oi ON oi.order_id = o.id';

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= " GROUP BY o.id, u.company_name, u.contact_name, u.email, u.phone, u.location
                  ORDER BY {$orderByClause}";

        $rows = $this->db->query($sql, ...$args)->fetchAll();

        $orders = [];
        $orderIds = [];
        foreach ($rows as $row) {
            $data = $row->toArray();
            $order = $this->normalizeOrderRow($data);
            $order['item_count'] = (int) ($data['item_count'] ?? 0);
            $order['customer'] = [
                'id' => (int) $data['user_id'],
                'company_name' => $data['customer_company_name'] !== null ? (string) $data['customer_company_name'] : null,
                'contact_name' => (string) $data['customer_contact_name'],
                'email' => (string) $data['customer_email'],
                'phone' => $data['customer_phone'] !== null ? (string) $data['customer_phone'] : null,
                'location' => $data['customer_location'] !== null ? (string) $data['customer_location'] : null,
            ];
            if ($includeItems) {
                $order['items'] = [];
            }
            $orders[] = $order;
            $orderIds[] = $order['id'];
        }

        if ($includeItems && $orderIds !== []) {
            $itemRows = $this->db->query(
                'SELECT * FROM order_items WHERE order_id IN %in ORDER BY order_id ASC, id ASC',
                $orderIds
            )->fetchAll();

            /** @var array<int, list<array<string, mixed>>> $itemsByOrder */
            $itemsByOrder = [];
            foreach ($itemRows as $itemRow) {
                $itemData = $itemRow->toArray();
                $oid = (int) $itemData['order_id'];
                $itemsByOrder[$oid][] = $this->normalizeOrderItemRow($itemData);
            }

            foreach ($orders as &$order) {
                $order['items'] = $itemsByOrder[(int) $order['id']] ?? [];
            }
            unset($order);
        }

        return $orders;
    }

    /**
     * Aggregates line items across a set of orders into a warehouse picking list
     * grouped by category, product snapshot name, and unit snapshot name.
     *
     * @param list<int> $orderIds
     * @return list<array{
     *   category_name: string,
     *   product_name: string,
     *   unit_name: string,
     *   total_quantity: float,
     *   order_count: int,
     *   order_numbers: string
     * }>
     */
    public function aggregatePickListForOrders(array $orderIds): array
    {
        $normalizedIds = array_values(array_unique(array_filter(
            array_map('intval', $orderIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($normalizedIds === []) {
            return [];
        }

        $rows = $this->db->query(
            "SELECT
                COALESCE(c.name, 'Other') AS category_name,
                oi.product_name_snapshot AS product_name,
                oi.unit_name_snapshot AS unit_name,
                ROUND(SUM(oi.quantity), 2) AS total_quantity,
                COUNT(DISTINCT oi.order_id) AS order_count,
                GROUP_CONCAT(DISTINCT o.order_number ORDER BY o.order_number ASC SEPARATOR ', ') AS order_numbers
             FROM order_items oi
             INNER JOIN orders o ON o.id = oi.order_id
             LEFT JOIN products p ON p.id = oi.product_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE oi.order_id IN %in
             GROUP BY COALESCE(c.name, 'Other'), oi.product_name_snapshot, oi.unit_name_snapshot
             ORDER BY category_name ASC, product_name ASC, unit_name ASC",
            $normalizedIds
        )->fetchAll();

        $pickItems = [];
        foreach ($rows as $row) {
            $data = $row->toArray();
            $pickItems[] = [
                'category_name' => (string) ($data['category_name'] ?? 'Other'),
                'product_name' => (string) ($data['product_name'] ?? ''),
                'unit_name' => (string) ($data['unit_name'] ?? ''),
                'total_quantity' => round((float) ($data['total_quantity'] ?? 0), 2),
                'order_count' => (int) ($data['order_count'] ?? 0),
                'order_numbers' => (string) ($data['order_numbers'] ?? ''),
            ];
        }

        return $pickItems;
    }

    /**
     * Returns full order details (customer, line items, status history) for supplier review.
     *
     * @return array<string, mixed>|null
     */
    public function findOrderDetailForSupplier(int $orderId): ?array
    {
        $orderRow = $this->db->query(
            'SELECT
                o.*,
                u.company_name AS customer_company_name,
                u.contact_name AS customer_contact_name,
                u.email AS customer_email,
                u.phone AS customer_phone,
                u.location AS customer_location
             FROM orders o
             INNER JOIN users u ON u.id = o.user_id
             WHERE o.id = %i
             LIMIT 1',
            $orderId
        )->fetch();

        if (!$orderRow) {
            return null;
        }

        $data = $orderRow->toArray();
        $order = $this->normalizeOrderRow($data);
        $order['customer'] = [
            'id' => (int) $data['user_id'],
            'company_name' => $data['customer_company_name'] !== null ? (string) $data['customer_company_name'] : null,
            'contact_name' => (string) $data['customer_contact_name'],
            'email' => (string) $data['customer_email'],
            'phone' => $data['customer_phone'] !== null ? (string) $data['customer_phone'] : null,
            'location' => $data['customer_location'] !== null ? (string) $data['customer_location'] : null,
        ];

        $items = $this->findItemsByOrderId($orderId);
        $order['items'] = $items;
        $order['item_count'] = count($items);

        $historyRows = $this->db->query(
            'SELECT h.id, h.old_status, h.new_status, h.note, h.changed_at, u.contact_name AS changed_by_name, u.role AS changed_by_role
             FROM order_status_history h
             LEFT JOIN users u ON u.id = h.changed_by_user_id
             WHERE h.order_id = %i
             ORDER BY h.changed_at ASC, h.id ASC',
            $orderId
        )->fetchAll();

        $history = [];
        foreach ($historyRows as $historyRow) {
            $h = $historyRow->toArray();
            $history[] = [
                'id' => (int) $h['id'],
                'old_status' => $h['old_status'] !== null ? (string) $h['old_status'] : null,
                'new_status' => (string) $h['new_status'],
                'note' => $h['note'] !== null ? (string) $h['note'] : null,
                'changed_at' => $this->formatDateTime($h['changed_at'] ?? null),
                'changed_by_name' => $h['changed_by_name'] !== null ? (string) $h['changed_by_name'] : null,
                'changed_by_role' => $h['changed_by_role'] !== null ? (string) $h['changed_by_role'] : null,
            ];
        }
        $order['status_history'] = $history;

        return $order;
    }

    /**
     * Locks an order row for status update inside an active transaction.
     *
     * @return array<string, mixed>|null
     */
    public function findByIdForUpdate(int $orderId): ?array
    {
        $row = $this->db->query('SELECT * FROM orders WHERE id = %i FOR UPDATE', $orderId)->fetch();
        return $row ? $this->normalizeOrderRow($row->toArray()) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findItemsByOrderId(int $orderId): array
    {
        $itemRows = $this->db->query(
            'SELECT * FROM order_items WHERE order_id = %i ORDER BY id ASC',
            $orderId
        )->fetchAll();

        $items = [];
        foreach ($itemRows as $itemRow) {
            $items[] = $this->normalizeOrderItemRow($itemRow->toArray());
        }

        return $items;
    }

    public function updateStatusAndLogHistory(
        int $orderId,
        string $oldStatus,
        string $newStatus,
        int $changedByUserId,
        ?string $note,
        ?string $receivedAt,
        ?string $deliveredAt,
        string $now,
        ?string $cancelledAt = null
    ): void {
        $updateFields = [
            'status' => $newStatus,
            'received_at' => $receivedAt,
            'delivered_at' => $deliveredAt,
            'updated_at' => $now,
        ];
        if ($cancelledAt !== null) {
            $updateFields['cancelled_at'] = $cancelledAt;
        }

        $this->db->query('UPDATE orders SET', $updateFields, 'WHERE id = %i', $orderId);

        $this->db->query('INSERT INTO order_status_history', [
            'order_id' => $orderId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'changed_by_user_id' => $changedByUserId,
            'note' => $note,
            'changed_at' => $now,
        ]);
    }

    public function updateOrderNotes(int $orderId, ?string $notes, string $now): void
    {
        $this->db->query('UPDATE orders SET', [
            'notes' => $notes,
            'updated_at' => $now,
        ], 'WHERE id = %i', $orderId);
    }

    /**
     * Updates mutable customer-editable fields on a pending order.
     *
     * @param array{
     *   notes?: ?string,
     *   po_number?: ?string,
     *   requested_delivery_date?: ?string
     * } $fields
     */
    public function updatePendingOrderDetails(int $orderId, array $fields, string $now): void
    {
        $updateData = ['updated_at' => $now];
        if (array_key_exists('notes', $fields)) {
            $updateData['notes'] = $fields['notes'];
        }
        if (array_key_exists('po_number', $fields)) {
            $updateData['po_number'] = $fields['po_number'];
        }
        if (array_key_exists('requested_delivery_date', $fields)) {
            $updateData['requested_delivery_date'] = $fields['requested_delivery_date'];
        }

        $this->db->query('UPDATE orders SET', $updateData, 'WHERE id = %i', $orderId);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalizeOrderItemRow(array $data): array
    {
        return [
            'id' => (int) $data['id'],
            'product_id' => (int) $data['product_id'],
            'product_name_snapshot' => (string) $data['product_name_snapshot'],
            'unit_name_snapshot' => (string) $data['unit_name_snapshot'],
            'unit_price_snapshot' => round((float) $data['unit_price_snapshot'], 2),
            'quantity' => round((float) $data['quantity'], 2),
            'line_total' => round((float) $data['line_total'], 2),
        ];
    }

    /**
     * Computes customer spend analytics (excluding declined & cancelled orders):
     * monthly spend trend (delivered vs open), category spend breakdown, and top 5 products by spend.
     *
     * @return array{
     *   timeframe: string,
     *   totals: array{
     *     total_spend: float,
     *     delivered_spend: float,
     *     open_spend: float,
     *     order_count: int,
     *     average_order_value: float
     *   },
     *   monthly_trend: list<array{
     *     month: string,
     *     label: string,
     *     delivered_spend: float,
     *     open_spend: float,
     *     total_spend: float,
     *     order_count: int
     *   }>,
     *   category_breakdown: list<array{
     *     category_id: int,
     *     category_name: string,
     *     category_slug: string,
     *     total_spend: float,
     *     total_quantity: float,
     *     order_count: int,
     *     share_percent: float
     *   }>,
     *   top_products: list<array{
     *     product_id: int,
     *     description: string,
     *     unit_name: string,
     *     total_quantity: float,
     *     total_spend: float,
     *     order_count: int,
     *     current_unit_price: ?float,
     *     stock_quantity: float,
     *     image_path: ?string,
     *     is_active: bool,
     *     allow_decimal: bool,
     *     step_size: float,
     *     category_id: ?int,
     *     category_slug: ?string,
     *     category_name: ?string,
     *     can_add_to_cart: bool
     *   }>
     * }
     */
    public function getCustomerAnalytics(int $userId, string $timeframe = '6m'): array
    {
        $normalizedTimeframe = in_array($timeframe, ['6m', '12m', 'all'], true) ? $timeframe : '6m';
        $monthWindow = match ($normalizedTimeframe) {
            '12m' => 12,
            'all' => null,
            default => 6,
        };

        $sinceDate = null;
        if ($monthWindow !== null) {
            $monthsBack = $monthWindow - 1;
            $firstOfCurrentMonth = new \DateTimeImmutable('first day of this month 00:00:00');
            $sinceDate = $firstOfCurrentMonth->modify("-{$monthsBack} months")->format('Y-m-d H:i:s');
        }

        // 1. Monthly Spend Trend (Delivered vs Open; excludes declined & cancelled)
        $monthlySql = "SELECT
                DATE_FORMAT(o.ordered_at, '%Y-%m') AS month_key,
                COALESCE(SUM(CASE WHEN o.status = 'delivered' THEN o.total_amount ELSE 0 END), 0) AS delivered_spend,
                COALESCE(SUM(CASE WHEN o.status IN ('pending', 'received', 'in_progress', 'shipping') THEN o.total_amount ELSE 0 END), 0) AS open_spend,
                COUNT(o.id) AS order_count
            FROM orders o
            WHERE o.user_id = %i
              AND o.status NOT IN ('declined', 'cancelled')";
        $monthlyArgs = [$userId];
        if ($sinceDate !== null) {
            $monthlySql .= ' AND o.ordered_at >= %s';
            $monthlyArgs[] = $sinceDate;
        }
        $monthlySql .= ' GROUP BY month_key ORDER BY month_key ASC';

        $monthlyRows = $this->db->query($monthlySql, ...$monthlyArgs)->fetchAll();

        /** @var array<string, array{delivered_spend: float, open_spend: float, order_count: int}> $byMonth */
        $byMonth = [];
        $totalDeliveredCents = 0;
        $totalOpenCents = 0;
        $totalOrders = 0;

        foreach ($monthlyRows as $row) {
            $data = $row->toArray();
            $key = (string) ($data['month_key'] ?? '');
            if ($key === '') {
                continue;
            }
            $delivered = round((float) ($data['delivered_spend'] ?? 0), 2);
            $open = round((float) ($data['open_spend'] ?? 0), 2);
            $count = (int) ($data['order_count'] ?? 0);

            $byMonth[$key] = [
                'delivered_spend' => $delivered,
                'open_spend' => $open,
                'order_count' => $count,
            ];
            $totalDeliveredCents += (int) round($delivered * 100);
            $totalOpenCents += (int) round($open * 100);
            $totalOrders += $count;
        }

        $monthlyTrend = [];
        if ($monthWindow !== null) {
            $firstOfCurrentMonth = new \DateTimeImmutable('first day of this month 00:00:00');
            for ($i = $monthWindow - 1; $i >= 0; $i--) {
                $dt = $firstOfCurrentMonth->modify("-{$i} months");
                $key = $dt->format('Y-m');
                $bucket = $byMonth[$key] ?? ['delivered_spend' => 0.0, 'open_spend' => 0.0, 'order_count' => 0];
                $monthlyTrend[] = [
                    'month' => $key,
                    'label' => $dt->format('M Y'),
                    'delivered_spend' => $bucket['delivered_spend'],
                    'open_spend' => $bucket['open_spend'],
                    'total_spend' => round($bucket['delivered_spend'] + $bucket['open_spend'], 2),
                    'order_count' => $bucket['order_count'],
                ];
            }
        } else {
            foreach ($byMonth as $key => $bucket) {
                $dt = \DateTimeImmutable::createFromFormat('!Y-m', $key);
                $label = $dt !== false ? $dt->format('M Y') : $key;
                $monthlyTrend[] = [
                    'month' => $key,
                    'label' => $label,
                    'delivered_spend' => $bucket['delivered_spend'],
                    'open_spend' => $bucket['open_spend'],
                    'total_spend' => round($bucket['delivered_spend'] + $bucket['open_spend'], 2),
                    'order_count' => $bucket['order_count'],
                ];
            }
        }

        // 2. Category Spend Breakdown
        $categorySql = "SELECT
                COALESCE(c.id, 0) AS category_id,
                COALESCE(c.name, 'Other') AS category_name,
                COALESCE(c.slug, 'other') AS category_slug,
                COALESCE(SUM(oi.line_total), 0) AS total_spend,
                COALESCE(SUM(oi.quantity), 0) AS total_quantity,
                COUNT(DISTINCT o.id) AS order_count
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            LEFT JOIN products p ON p.id = oi.product_id
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE o.user_id = %i
              AND o.status NOT IN ('declined', 'cancelled')";
        $categoryArgs = [$userId];
        if ($sinceDate !== null) {
            $categorySql .= ' AND o.ordered_at >= %s';
            $categoryArgs[] = $sinceDate;
        }
        $categorySql .= ' GROUP BY category_id, category_name, category_slug ORDER BY total_spend DESC, category_name ASC';

        $categoryRows = $this->db->query($categorySql, ...$categoryArgs)->fetchAll();
        $categoryTotalSpendCents = 0;
        $rawCategories = [];
        foreach ($categoryRows as $row) {
            $data = $row->toArray();
            $spend = round((float) ($data['total_spend'] ?? 0), 2);
            $categoryTotalSpendCents += (int) round($spend * 100);
            $rawCategories[] = [
                'category_id' => (int) ($data['category_id'] ?? 0),
                'category_name' => (string) ($data['category_name'] ?? 'Other'),
                'category_slug' => (string) ($data['category_slug'] ?? 'other'),
                'total_spend' => $spend,
                'total_quantity' => round((float) ($data['total_quantity'] ?? 0), 2),
                'order_count' => (int) ($data['order_count'] ?? 0),
            ];
        }

        $categoryBreakdown = [];
        foreach ($rawCategories as $cat) {
            $share = $categoryTotalSpendCents > 0
                ? round((((int) round($cat['total_spend'] * 100)) / $categoryTotalSpendCents) * 100, 1)
                : 0.0;
            $categoryBreakdown[] = array_merge($cat, ['share_percent' => $share]);
        }

        // 3. Top 5 Most-Ordered Products (ranked by total ZAR spend)
        $topSql = "SELECT
                oi.product_id,
                MAX(oi.product_name_snapshot) AS snapshot_name,
                MAX(oi.unit_name_snapshot) AS snapshot_unit,
                COALESCE(SUM(oi.quantity), 0) AS total_quantity,
                COALESCE(SUM(oi.line_total), 0) AS total_spend,
                COUNT(DISTINCT o.id) AS order_count,
                p.description AS live_description,
                p.unit_price AS live_unit_price,
                p.stock_quantity AS live_stock_quantity,
                p.image_path AS live_image_path,
                p.is_active AS live_is_active,
                u.name AS live_unit_name,
                u.allow_decimal AS live_allow_decimal,
                u.step_size AS live_step_size,
                c.id AS category_id,
                c.slug AS category_slug,
                c.name AS category_name
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            LEFT JOIN products p ON p.id = oi.product_id
            LEFT JOIN units u ON u.id = p.unit_id
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE o.user_id = %i
              AND o.status NOT IN ('declined', 'cancelled')";
        $topArgs = [$userId];
        if ($sinceDate !== null) {
            $topSql .= ' AND o.ordered_at >= %s';
            $topArgs[] = $sinceDate;
        }
        $topSql .= ' GROUP BY
                oi.product_id,
                p.description, p.unit_price, p.stock_quantity, p.image_path, p.is_active,
                u.name, u.allow_decimal, u.step_size,
                c.id, c.slug, c.name
            ORDER BY total_spend DESC, order_count DESC, oi.product_id ASC
            LIMIT 5';

        $topRows = $this->db->query($topSql, ...$topArgs)->fetchAll();
        $topProducts = [];
        foreach ($topRows as $row) {
            $data = $row->toArray();
            $hasLiveProduct = $data['live_description'] !== null;
            $isActive = $hasLiveProduct && ((int) ($data['live_is_active'] ?? 0) === 1);
            $stockQuantity = $hasLiveProduct ? round((float) ($data['live_stock_quantity'] ?? 0), 2) : 0.0;
            $allowDecimal = $hasLiveProduct && ((int) ($data['live_allow_decimal'] ?? 0) === 1);
            $stepSize = $hasLiveProduct ? round((float) ($data['live_step_size'] ?? ($allowDecimal ? 0.1 : 1.0)), 2) : 1.0;

            $topProducts[] = [
                'product_id' => (int) $data['product_id'],
                'description' => $hasLiveProduct
                    ? (string) $data['live_description']
                    : (string) ($data['snapshot_name'] ?? 'Product'),
                'unit_name' => $data['live_unit_name'] !== null
                    ? (string) $data['live_unit_name']
                    : (string) ($data['snapshot_unit'] ?? 'Unit'),
                'total_quantity' => round((float) ($data['total_quantity'] ?? 0), 2),
                'total_spend' => round((float) ($data['total_spend'] ?? 0), 2),
                'order_count' => (int) ($data['order_count'] ?? 0),
                'current_unit_price' => $hasLiveProduct ? round((float) ($data['live_unit_price'] ?? 0), 2) : null,
                'stock_quantity' => $stockQuantity,
                'image_path' => $data['live_image_path'] !== null ? (string) $data['live_image_path'] : null,
                'is_active' => $isActive,
                'allow_decimal' => $allowDecimal,
                'step_size' => $stepSize > 0 ? $stepSize : ($allowDecimal ? 0.1 : 1.0),
                'category_id' => $data['category_id'] !== null ? (int) $data['category_id'] : null,
                'category_slug' => $data['category_slug'] !== null ? (string) $data['category_slug'] : null,
                'category_name' => $data['category_name'] !== null ? (string) $data['category_name'] : null,
                'can_add_to_cart' => $isActive && $stockQuantity > 0,
            ];
        }

        $totalSpendCents = $totalDeliveredCents + $totalOpenCents;
        $totalSpend = round($totalSpendCents / 100, 2);

        return [
            'timeframe' => $normalizedTimeframe,
            'totals' => [
                'total_spend' => $totalSpend,
                'delivered_spend' => round($totalDeliveredCents / 100, 2),
                'open_spend' => round($totalOpenCents / 100, 2),
                'order_count' => $totalOrders,
                'average_order_value' => $totalOrders > 0 ? round($totalSpend / $totalOrders, 2) : 0.0,
            ],
            'monthly_trend' => $monthlyTrend,
            'category_breakdown' => $categoryBreakdown,
            'top_products' => $topProducts,
        ];
    }

    /**
     * Computes supplier revenue, fulfillment, buyer, and low-stock demand analytics.
     *
     * @param string $timeframe '6m' | '12m' | 'all'
     * @return array{
     *   timeframe: string,
     *   totals: array{
     *     active_revenue: float,
     *     delivered_revenue: float,
     *     open_revenue: float,
     *     active_order_count: int,
     *     delivered_order_count: int,
     *     open_order_count: int,
     *     declined_order_count: int,
     *     cancelled_order_count: int,
     *     total_order_count: int,
     *     average_order_value: float,
     *     fulfillment_rate: float,
     *     cancellation_decline_rate: float
     *   },
     *   monthly_trend: list<array{
     *     month: string,
     *     label: string,
     *     delivered_revenue: float,
     *     open_revenue: float,
     *     total_revenue: float,
     *     order_count: int
     *   }>,
     *   category_breakdown: list<array{
     *     category_id: int,
     *     category_name: string,
     *     category_slug: string,
     *     total_revenue: float,
     *     total_quantity: float,
     *     order_count: int,
     *     share_percent: float
     *   }>,
     *   top_products: list<array{
     *     product_id: int,
     *     description: string,
     *     unit_name: string,
     *     total_quantity: float,
     *     total_revenue: float,
     *     order_count: int,
     *     current_unit_price: ?float,
     *     stock_quantity: float,
     *     image_path: ?string,
     *     is_active: bool,
     *     allow_decimal: bool,
     *     step_size: float,
     *     category_id: ?int,
     *     category_slug: ?string,
     *     category_name: ?string
     *   }>,
     *   top_buyers: list<array{
     *     user_id: int,
     *     role: string,
     *     company_name: ?string,
     *     contact_name: string,
     *     display_name: string,
     *     email: string,
     *     location: ?string,
     *     total_revenue: float,
     *     delivered_revenue: float,
     *     open_revenue: float,
     *     order_count: int,
     *     delivered_count: int,
     *     last_ordered_at: ?string
     *   }>,
     *   low_stock_demand: list<array{
     *     product_id: int,
     *     description: string,
     *     unit_name: string,
     *     category_name: ?string,
     *     image_path: ?string,
     *     current_unit_price: float,
     *     stock_quantity: float,
     *     allow_decimal: bool,
     *     step_size: float,
     *     total_quantity_ordered: float,
     *     total_revenue: float,
     *     order_count: int
     *   }>
     * }
     */
    public function getSupplierAnalytics(string $timeframe = '6m'): array
    {
        $normalizedTimeframe = in_array($timeframe, ['6m', '12m', 'all'], true) ? $timeframe : '6m';
        $monthWindow = match ($normalizedTimeframe) {
            '12m' => 12,
            'all' => null,
            default => 6,
        };

        $sinceDate = null;
        if ($monthWindow !== null) {
            $monthsBack = $monthWindow - 1;
            $firstOfCurrentMonth = new \DateTimeImmutable('first day of this month 00:00:00');
            $sinceDate = $firstOfCurrentMonth->modify("-{$monthsBack} months")->format('Y-m-d H:i:s');
        }

        // 1. Order Totals & Fulfillment / Cancellation Rates
        $totalsSql = "SELECT
                COUNT(o.id) AS total_order_count,
                COALESCE(SUM(CASE WHEN o.status NOT IN ('declined', 'cancelled') THEN 1 ELSE 0 END), 0) AS active_order_count,
                COALESCE(SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END), 0) AS delivered_order_count,
                COALESCE(SUM(CASE WHEN o.status IN ('pending', 'received', 'in_progress', 'shipping') THEN 1 ELSE 0 END), 0) AS open_order_count,
                COALESCE(SUM(CASE WHEN o.status = 'declined' THEN 1 ELSE 0 END), 0) AS declined_order_count,
                COALESCE(SUM(CASE WHEN o.status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled_order_count,
                COALESCE(SUM(CASE WHEN o.status = 'delivered' THEN o.total_amount ELSE 0 END), 0) AS delivered_revenue,
                COALESCE(SUM(CASE WHEN o.status IN ('pending', 'received', 'in_progress', 'shipping') THEN o.total_amount ELSE 0 END), 0) AS open_revenue
            FROM orders o";
        $totalsArgs = [];
        if ($sinceDate !== null) {
            $totalsSql .= ' WHERE o.ordered_at >= %s';
            $totalsArgs[] = $sinceDate;
        }
        $totalsRow = $this->db->query($totalsSql, ...$totalsArgs)->fetch();
        $totalsData = $totalsRow ? $totalsRow->toArray() : [];

        $totalOrderCount = (int) ($totalsData['total_order_count'] ?? 0);
        $activeOrderCount = (int) ($totalsData['active_order_count'] ?? 0);
        $deliveredOrderCount = (int) ($totalsData['delivered_order_count'] ?? 0);
        $openOrderCount = (int) ($totalsData['open_order_count'] ?? 0);
        $declinedOrderCount = (int) ($totalsData['declined_order_count'] ?? 0);
        $cancelledOrderCount = (int) ($totalsData['cancelled_order_count'] ?? 0);

        $deliveredRevenueCents = (int) round(((float) ($totalsData['delivered_revenue'] ?? 0)) * 100);
        $openRevenueCents = (int) round(((float) ($totalsData['open_revenue'] ?? 0)) * 100);
        $activeRevenueCents = $deliveredRevenueCents + $openRevenueCents;
        $activeRevenue = round($activeRevenueCents / 100, 2);

        $fulfillmentRate = $totalOrderCount > 0
            ? round(($deliveredOrderCount / $totalOrderCount) * 100, 1)
            : 0.0;
        $cancellationDeclineRate = $totalOrderCount > 0
            ? round((($declinedOrderCount + $cancelledOrderCount) / $totalOrderCount) * 100, 1)
            : 0.0;

        // 2. Monthly Revenue Trend (Delivered vs Open; excludes declined & cancelled)
        $monthlySql = "SELECT
                DATE_FORMAT(o.ordered_at, '%Y-%m') AS month_key,
                COALESCE(SUM(CASE WHEN o.status = 'delivered' THEN o.total_amount ELSE 0 END), 0) AS delivered_revenue,
                COALESCE(SUM(CASE WHEN o.status IN ('pending', 'received', 'in_progress', 'shipping') THEN o.total_amount ELSE 0 END), 0) AS open_revenue,
                COUNT(o.id) AS order_count
            FROM orders o
            WHERE o.status NOT IN ('declined', 'cancelled')";
        $monthlyArgs = [];
        if ($sinceDate !== null) {
            $monthlySql .= ' AND o.ordered_at >= %s';
            $monthlyArgs[] = $sinceDate;
        }
        $monthlySql .= ' GROUP BY month_key ORDER BY month_key ASC';

        $monthlyRows = $this->db->query($monthlySql, ...$monthlyArgs)->fetchAll();

        /** @var array<string, array{delivered_revenue: float, open_revenue: float, order_count: int}> $byMonth */
        $byMonth = [];
        foreach ($monthlyRows as $row) {
            $data = $row->toArray();
            $key = (string) ($data['month_key'] ?? '');
            if ($key === '') {
                continue;
            }
            $byMonth[$key] = [
                'delivered_revenue' => round((float) ($data['delivered_revenue'] ?? 0), 2),
                'open_revenue' => round((float) ($data['open_revenue'] ?? 0), 2),
                'order_count' => (int) ($data['order_count'] ?? 0),
            ];
        }

        $monthlyTrend = [];
        if ($monthWindow !== null) {
            $firstOfCurrentMonth = new \DateTimeImmutable('first day of this month 00:00:00');
            for ($i = $monthWindow - 1; $i >= 0; $i--) {
                $dt = $firstOfCurrentMonth->modify("-{$i} months");
                $key = $dt->format('Y-m');
                $bucket = $byMonth[$key] ?? ['delivered_revenue' => 0.0, 'open_revenue' => 0.0, 'order_count' => 0];
                $monthlyTrend[] = [
                    'month' => $key,
                    'label' => $dt->format('M Y'),
                    'delivered_revenue' => $bucket['delivered_revenue'],
                    'open_revenue' => $bucket['open_revenue'],
                    'total_revenue' => round($bucket['delivered_revenue'] + $bucket['open_revenue'], 2),
                    'order_count' => $bucket['order_count'],
                ];
            }
        } else {
            foreach ($byMonth as $key => $bucket) {
                $dt = \DateTimeImmutable::createFromFormat('!Y-m', $key);
                $label = $dt !== false ? $dt->format('M Y') : $key;
                $monthlyTrend[] = [
                    'month' => $key,
                    'label' => $label,
                    'delivered_revenue' => $bucket['delivered_revenue'],
                    'open_revenue' => $bucket['open_revenue'],
                    'total_revenue' => round($bucket['delivered_revenue'] + $bucket['open_revenue'], 2),
                    'order_count' => $bucket['order_count'],
                ];
            }
        }

        // 3. Category Revenue Breakdown
        $categorySql = "SELECT
                COALESCE(c.id, 0) AS category_id,
                COALESCE(c.name, 'Other') AS category_name,
                COALESCE(c.slug, 'other') AS category_slug,
                COALESCE(SUM(oi.line_total), 0) AS total_revenue,
                COALESCE(SUM(oi.quantity), 0) AS total_quantity,
                COUNT(DISTINCT o.id) AS order_count
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            LEFT JOIN products p ON p.id = oi.product_id
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE o.status NOT IN ('declined', 'cancelled')";
        $categoryArgs = [];
        if ($sinceDate !== null) {
            $categorySql .= ' AND o.ordered_at >= %s';
            $categoryArgs[] = $sinceDate;
        }
        $categorySql .= ' GROUP BY category_id, category_name, category_slug ORDER BY total_revenue DESC, category_name ASC';

        $categoryRows = $this->db->query($categorySql, ...$categoryArgs)->fetchAll();
        $categoryTotalRevenueCents = 0;
        $rawCategories = [];
        foreach ($categoryRows as $row) {
            $data = $row->toArray();
            $rev = round((float) ($data['total_revenue'] ?? 0), 2);
            $categoryTotalRevenueCents += (int) round($rev * 100);
            $rawCategories[] = [
                'category_id' => (int) ($data['category_id'] ?? 0),
                'category_name' => (string) ($data['category_name'] ?? 'Other'),
                'category_slug' => (string) ($data['category_slug'] ?? 'other'),
                'total_revenue' => $rev,
                'total_quantity' => round((float) ($data['total_quantity'] ?? 0), 2),
                'order_count' => (int) ($data['order_count'] ?? 0),
            ];
        }

        $categoryBreakdown = [];
        foreach ($rawCategories as $cat) {
            $share = $categoryTotalRevenueCents > 0
                ? round((((int) round($cat['total_revenue'] * 100)) / $categoryTotalRevenueCents) * 100, 1)
                : 0.0;
            $categoryBreakdown[] = array_merge($cat, ['share_percent' => $share]);
        }

        // 4. Top 5 Best-Selling Products (with live stock)
        $topProductsSql = "SELECT
                oi.product_id,
                MAX(oi.product_name_snapshot) AS snapshot_name,
                MAX(oi.unit_name_snapshot) AS snapshot_unit,
                COALESCE(SUM(oi.quantity), 0) AS total_quantity,
                COALESCE(SUM(oi.line_total), 0) AS total_revenue,
                COUNT(DISTINCT o.id) AS order_count,
                p.description AS live_description,
                p.unit_price AS live_unit_price,
                p.stock_quantity AS live_stock_quantity,
                p.image_path AS live_image_path,
                p.is_active AS live_is_active,
                u.name AS live_unit_name,
                u.allow_decimal AS live_allow_decimal,
                u.step_size AS live_step_size,
                c.id AS category_id,
                c.slug AS category_slug,
                c.name AS category_name
            FROM order_items oi
            INNER JOIN orders o ON o.id = oi.order_id
            LEFT JOIN products p ON p.id = oi.product_id
            LEFT JOIN units u ON u.id = p.unit_id
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE o.status NOT IN ('declined', 'cancelled')";
        $topProductsArgs = [];
        if ($sinceDate !== null) {
            $topProductsSql .= ' AND o.ordered_at >= %s';
            $topProductsArgs[] = $sinceDate;
        }
        $topProductsSql .= ' GROUP BY
                oi.product_id,
                p.description, p.unit_price, p.stock_quantity, p.image_path, p.is_active,
                u.name, u.allow_decimal, u.step_size,
                c.id, c.slug, c.name
            ORDER BY total_revenue DESC, order_count DESC, oi.product_id ASC
            LIMIT 5';

        $topProductRows = $this->db->query($topProductsSql, ...$topProductsArgs)->fetchAll();
        $topProducts = [];
        foreach ($topProductRows as $row) {
            $data = $row->toArray();
            $hasLiveProduct = $data['live_description'] !== null;
            $isActive = $hasLiveProduct && ((int) ($data['live_is_active'] ?? 0) === 1);
            $stockQuantity = $hasLiveProduct ? round((float) ($data['live_stock_quantity'] ?? 0), 2) : 0.0;
            $allowDecimal = $hasLiveProduct && ((int) ($data['live_allow_decimal'] ?? 0) === 1);
            $stepSize = $hasLiveProduct ? round((float) ($data['live_step_size'] ?? ($allowDecimal ? 0.1 : 1.0)), 2) : 1.0;

            $topProducts[] = [
                'product_id' => (int) $data['product_id'],
                'description' => $hasLiveProduct
                    ? (string) $data['live_description']
                    : (string) ($data['snapshot_name'] ?? 'Product'),
                'unit_name' => $data['live_unit_name'] !== null
                    ? (string) $data['live_unit_name']
                    : (string) ($data['snapshot_unit'] ?? 'Unit'),
                'total_quantity' => round((float) ($data['total_quantity'] ?? 0), 2),
                'total_revenue' => round((float) ($data['total_revenue'] ?? 0), 2),
                'order_count' => (int) ($data['order_count'] ?? 0),
                'current_unit_price' => $hasLiveProduct ? round((float) ($data['live_unit_price'] ?? 0), 2) : null,
                'stock_quantity' => $stockQuantity,
                'image_path' => $data['live_image_path'] !== null ? (string) $data['live_image_path'] : null,
                'is_active' => $isActive,
                'allow_decimal' => $allowDecimal,
                'step_size' => $stepSize > 0 ? $stepSize : ($allowDecimal ? 0.1 : 1.0),
                'category_id' => $data['category_id'] !== null ? (int) $data['category_id'] : null,
                'category_slug' => $data['category_slug'] !== null ? (string) $data['category_slug'] : null,
                'category_name' => $data['category_name'] !== null ? (string) $data['category_name'] : null,
            ];
        }

        // 5. Top 5 Buyers (ranked by active revenue)
        $topBuyersSql = "SELECT
                u.id AS user_id,
                u.role,
                u.company_name,
                u.contact_name,
                u.email,
                u.location,
                COALESCE(SUM(o.total_amount), 0) AS total_revenue,
                COALESCE(SUM(CASE WHEN o.status = 'delivered' THEN o.total_amount ELSE 0 END), 0) AS delivered_revenue,
                COALESCE(SUM(CASE WHEN o.status IN ('pending', 'received', 'in_progress', 'shipping') THEN o.total_amount ELSE 0 END), 0) AS open_revenue,
                COUNT(o.id) AS order_count,
                COALESCE(SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END), 0) AS delivered_count,
                MAX(o.ordered_at) AS last_ordered_at
            FROM orders o
            INNER JOIN users u ON u.id = o.user_id
            WHERE o.status NOT IN ('declined', 'cancelled')";
        $topBuyersArgs = [];
        if ($sinceDate !== null) {
            $topBuyersSql .= ' AND o.ordered_at >= %s';
            $topBuyersArgs[] = $sinceDate;
        }
        $topBuyersSql .= ' GROUP BY u.id, u.role, u.company_name, u.contact_name, u.email, u.location
            ORDER BY total_revenue DESC, order_count DESC, u.id ASC
            LIMIT 5';

        $topBuyerRows = $this->db->query($topBuyersSql, ...$topBuyersArgs)->fetchAll();
        $topBuyers = [];
        foreach ($topBuyerRows as $row) {
            $data = $row->toArray();
            $companyName = $data['company_name'] !== null && trim((string) $data['company_name']) !== ''
                ? trim((string) $data['company_name'])
                : null;
            $contactName = (string) ($data['contact_name'] ?? 'Buyer');

            $topBuyers[] = [
                'user_id' => (int) $data['user_id'],
                'role' => (string) ($data['role'] ?? 'customer'),
                'company_name' => $companyName,
                'contact_name' => $contactName,
                'display_name' => $companyName ?? $contactName,
                'email' => (string) ($data['email'] ?? ''),
                'location' => $data['location'] !== null ? (string) $data['location'] : null,
                'total_revenue' => round((float) ($data['total_revenue'] ?? 0), 2),
                'delivered_revenue' => round((float) ($data['delivered_revenue'] ?? 0), 2),
                'open_revenue' => round((float) ($data['open_revenue'] ?? 0), 2),
                'order_count' => (int) ($data['order_count'] ?? 0),
                'delivered_count' => (int) ($data['delivered_count'] ?? 0),
                'last_ordered_at' => $this->formatDateTime($data['last_ordered_at'] ?? null),
            ];
        }

        // 6. Low-Stock Demand Alerts (active products with stock <= 10 that have active order demand)
        $lowStockSql = "SELECT
                p.id AS product_id,
                p.description,
                p.unit_price,
                p.stock_quantity,
                p.image_path,
                u.name AS unit_name,
                u.allow_decimal,
                u.step_size,
                c.name AS category_name,
                COALESCE(SUM(oi.quantity), 0) AS total_quantity_ordered,
                COALESCE(SUM(oi.line_total), 0) AS total_revenue,
                COUNT(DISTINCT o.id) AS order_count
            FROM products p
            INNER JOIN order_items oi ON oi.product_id = p.id
            INNER JOIN orders o ON o.id = oi.order_id
            LEFT JOIN units u ON u.id = p.unit_id
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE p.is_active = 1
              AND p.stock_quantity <= 10
              AND o.status NOT IN ('declined', 'cancelled')";
        $lowStockArgs = [];
        if ($sinceDate !== null) {
            $lowStockSql .= ' AND o.ordered_at >= %s';
            $lowStockArgs[] = $sinceDate;
        }
        $lowStockSql .= ' GROUP BY
                p.id, p.description, p.unit_price, p.stock_quantity, p.image_path,
                u.name, u.allow_decimal, u.step_size, c.name
            ORDER BY p.stock_quantity ASC, total_quantity_ordered DESC, total_revenue DESC, p.id ASC
            LIMIT 8';

        $lowStockRows = $this->db->query($lowStockSql, ...$lowStockArgs)->fetchAll();
        $lowStockDemand = [];
        foreach ($lowStockRows as $row) {
            $data = $row->toArray();
            $allowDecimal = ((int) ($data['allow_decimal'] ?? 0)) === 1;
            $stepSize = round((float) ($data['step_size'] ?? ($allowDecimal ? 0.1 : 1.0)), 2);

            $lowStockDemand[] = [
                'product_id' => (int) $data['product_id'],
                'description' => (string) $data['description'],
                'unit_name' => $data['unit_name'] !== null ? (string) $data['unit_name'] : 'Unit',
                'category_name' => $data['category_name'] !== null ? (string) $data['category_name'] : null,
                'image_path' => $data['image_path'] !== null ? (string) $data['image_path'] : null,
                'current_unit_price' => round((float) ($data['unit_price'] ?? 0), 2),
                'stock_quantity' => round((float) ($data['stock_quantity'] ?? 0), 2),
                'allow_decimal' => $allowDecimal,
                'step_size' => $stepSize > 0 ? $stepSize : ($allowDecimal ? 0.1 : 1.0),
                'total_quantity_ordered' => round((float) ($data['total_quantity_ordered'] ?? 0), 2),
                'total_revenue' => round((float) ($data['total_revenue'] ?? 0), 2),
                'order_count' => (int) ($data['order_count'] ?? 0),
            ];
        }

        return [
            'timeframe' => $normalizedTimeframe,
            'totals' => [
                'active_revenue' => $activeRevenue,
                'delivered_revenue' => round($deliveredRevenueCents / 100, 2),
                'open_revenue' => round($openRevenueCents / 100, 2),
                'active_order_count' => $activeOrderCount,
                'delivered_order_count' => $deliveredOrderCount,
                'open_order_count' => $openOrderCount,
                'declined_order_count' => $declinedOrderCount,
                'cancelled_order_count' => $cancelledOrderCount,
                'total_order_count' => $totalOrderCount,
                'average_order_value' => $activeOrderCount > 0 ? round($activeRevenue / $activeOrderCount, 2) : 0.0,
                'fulfillment_rate' => $fulfillmentRate,
                'cancellation_decline_rate' => $cancellationDeclineRate,
            ],
            'monthly_trend' => $monthlyTrend,
            'category_breakdown' => $categoryBreakdown,
            'top_products' => $topProducts,
            'top_buyers' => $topBuyers,
            'low_stock_demand' => $lowStockDemand,
        ];
    }

    /**
     * Lightweight change-detection fingerprint for the Supplier Portal (Orders Queue,
     * Companies & Orders, and Inventory tabs).
     *
     * @return array{
     *   version: string,
     *   orders_version: string,
     *   inventory_version: string,
     *   total_orders: int,
     *   pending_count: int,
     *   open_count: int,
     *   latest_event: ?array{
     *     history_id: int,
     *     order_id: int,
     *     order_number: string,
     *     old_status: ?string,
     *     new_status: string,
     *     buyer_name: string,
     *     changed_at: ?string
     *   }
     * }
     */
    public function getSupplierSyncState(): array
    {
        $orderAgg = $this->db->query(
            "SELECT
                COUNT(*) AS total_count,
                COALESCE(MAX(id), 0) AS max_order_id,
                COALESCE(MAX(updated_at), '') AS max_updated_at,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_count,
                COALESCE(SUM(CASE WHEN status IN ('pending', 'received', 'in_progress', 'shipping') THEN 1 ELSE 0 END), 0) AS open_count,
                COALESCE(SUM(COALESCE(CHAR_LENGTH(notes), 0) + COALESCE(CHAR_LENGTH(po_number), 0) + COALESCE(CHAR_LENGTH(CAST(requested_delivery_date AS CHAR)), 0)), 0) AS detail_checksum
             FROM orders"
        )->fetch();

        $totalOrders = $orderAgg ? (int) $orderAgg['total_count'] : 0;
        $maxOrderId = $orderAgg ? (int) $orderAgg['max_order_id'] : 0;
        $maxUpdatedAt = $orderAgg ? ($this->formatDateTime($orderAgg['max_updated_at']) ?? '') : '';
        $pendingCount = $orderAgg ? (int) $orderAgg['pending_count'] : 0;
        $openCount = $orderAgg ? (int) $orderAgg['open_count'] : 0;
        $detailChecksum = $orderAgg ? (int) $orderAgg['detail_checksum'] : 0;

        $latestHistoryRow = $this->db->query(
            "SELECT
                h.id AS history_id,
                h.order_id,
                o.order_number,
                h.old_status,
                h.new_status,
                h.changed_at,
                COALESCE(NULLIF(TRIM(u.company_name), ''), u.contact_name) AS buyer_name
             FROM order_status_history h
             INNER JOIN orders o ON o.id = h.order_id
             INNER JOIN users u ON u.id = o.user_id
             ORDER BY h.id DESC
             LIMIT 1"
        )->fetch();

        $maxHistoryId = 0;
        $latestEvent = null;
        if ($latestHistoryRow) {
            $maxHistoryId = (int) $latestHistoryRow['history_id'];
            $latestEvent = [
                'history_id' => $maxHistoryId,
                'order_id' => (int) $latestHistoryRow['order_id'],
                'order_number' => (string) $latestHistoryRow['order_number'],
                'old_status' => $latestHistoryRow['old_status'] !== null ? (string) $latestHistoryRow['old_status'] : null,
                'new_status' => (string) $latestHistoryRow['new_status'],
                'buyer_name' => (string) $latestHistoryRow['buyer_name'],
                'changed_at' => $this->formatDateTime($latestHistoryRow['changed_at'] ?? null),
            ];
        }

        $productAgg = $this->db->query(
            "SELECT
                COUNT(*) AS total_products,
                COALESCE(MAX(id), 0) AS max_product_id,
                COALESCE(MAX(updated_at), '') AS max_updated_at,
                COALESCE(SUM(ROUND(stock_quantity * 100)), 0) AS stock_sum_hundredths,
                COALESCE(SUM(ROUND(unit_price * 100)), 0) AS price_sum_cents,
                COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_products
             FROM products"
        )->fetch();

        $totalProducts = $productAgg ? (int) $productAgg['total_products'] : 0;
        $maxProductId = $productAgg ? (int) $productAgg['max_product_id'] : 0;
        $maxProductUpdatedAt = $productAgg ? ($this->formatDateTime($productAgg['max_updated_at']) ?? '') : '';
        $stockSum = $productAgg ? (int) $productAgg['stock_sum_hundredths'] : 0;
        $priceSum = $productAgg ? (int) $productAgg['price_sum_cents'] : 0;
        $activeProducts = $productAgg ? (int) $productAgg['active_products'] : 0;

        $ordersVersion = sprintf(
            '%d:%d:%s:%d:%d',
            $totalOrders,
            $maxOrderId,
            $maxUpdatedAt,
            $maxHistoryId,
            $detailChecksum
        );
        $inventoryVersion = sprintf(
            '%d:%d:%s:%d:%d:%d',
            $totalProducts,
            $maxProductId,
            $maxProductUpdatedAt,
            $stockSum,
            $priceSum,
            $activeProducts
        );

        return [
            'version' => $ordersVersion . '|' . $inventoryVersion,
            'orders_version' => $ordersVersion,
            'inventory_version' => $inventoryVersion,
            'total_orders' => $totalOrders,
            'pending_count' => $pendingCount,
            'open_count' => $openCount,
            'latest_event' => $latestEvent,
        ];
    }

    /**
     * Lightweight change-detection fingerprint scoped to a single customer/company account.
     *
     * @return array{
     *   version: string,
     *   orders_version: string,
     *   total_orders: int,
     *   active_count: int,
     *   latest_event: ?array{
     *     history_id: int,
     *     order_id: int,
     *     order_number: string,
     *     old_status: ?string,
     *     new_status: string,
     *     changed_at: ?string
     *   }
     * }
     */
    public function getCustomerSyncState(int $userId): array
    {
        $orderAgg = $this->db->query(
            "SELECT
                COUNT(*) AS total_count,
                COALESCE(MAX(id), 0) AS max_order_id,
                COALESCE(MAX(updated_at), '') AS max_updated_at,
                COALESCE(SUM(CASE WHEN status IN ('pending', 'received', 'in_progress', 'shipping') THEN 1 ELSE 0 END), 0) AS active_count,
                COALESCE(SUM(COALESCE(CHAR_LENGTH(notes), 0) + COALESCE(CHAR_LENGTH(po_number), 0) + COALESCE(CHAR_LENGTH(CAST(requested_delivery_date AS CHAR)), 0)), 0) AS detail_checksum
             FROM orders
             WHERE user_id = %i",
            $userId
        )->fetch();

        $totalOrders = $orderAgg ? (int) $orderAgg['total_count'] : 0;
        $maxOrderId = $orderAgg ? (int) $orderAgg['max_order_id'] : 0;
        $maxUpdatedAt = $orderAgg ? ($this->formatDateTime($orderAgg['max_updated_at']) ?? '') : '';
        $activeCount = $orderAgg ? (int) $orderAgg['active_count'] : 0;
        $detailChecksum = $orderAgg ? (int) $orderAgg['detail_checksum'] : 0;

        $latestHistoryRow = $this->db->query(
            'SELECT
                h.id AS history_id,
                h.order_id,
                o.order_number,
                h.old_status,
                h.new_status,
                h.changed_at
             FROM order_status_history h
             INNER JOIN orders o ON o.id = h.order_id
             WHERE o.user_id = %i
             ORDER BY h.id DESC
             LIMIT 1',
            $userId
        )->fetch();

        $maxHistoryId = 0;
        $latestEvent = null;
        if ($latestHistoryRow) {
            $maxHistoryId = (int) $latestHistoryRow['history_id'];
            $latestEvent = [
                'history_id' => $maxHistoryId,
                'order_id' => (int) $latestHistoryRow['order_id'],
                'order_number' => (string) $latestHistoryRow['order_number'],
                'old_status' => $latestHistoryRow['old_status'] !== null ? (string) $latestHistoryRow['old_status'] : null,
                'new_status' => (string) $latestHistoryRow['new_status'],
                'changed_at' => $this->formatDateTime($latestHistoryRow['changed_at'] ?? null),
            ];
        }

        $ordersVersion = sprintf(
            '%d:%d:%s:%d:%d',
            $totalOrders,
            $maxOrderId,
            $maxUpdatedAt,
            $maxHistoryId,
            $detailChecksum
        );

        return [
            'version' => $ordersVersion,
            'orders_version' => $ordersVersion,
            'total_orders' => $totalOrders,
            'active_count' => $activeCount,
            'latest_event' => $latestEvent,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizeOrderRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'order_number' => (string) $row['order_number'],
            'user_id' => (int) $row['user_id'],
            'status' => (string) $row['status'],
            'total_amount' => round((float) $row['total_amount'], 2),
            'notes' => $row['notes'] !== null ? (string) $row['notes'] : null,
            'po_number' => isset($row['po_number'])
                ? (string) $row['po_number']
                : null,
            'requested_delivery_date' => $this->formatDate($row['requested_delivery_date'] ?? null),
            'ordered_at' => $this->formatDateTime($row['ordered_at'] ?? null),
            'received_at' => $this->formatDateTime($row['received_at'] ?? null),
            'delivered_at' => $this->formatDateTime($row['delivered_at'] ?? null),
            'cancelled_at' => $this->formatDateTime($row['cancelled_at'] ?? null),
            'updated_at' => $this->formatDateTime($row['updated_at'] ?? null),
        ];
    }

    private function formatDate(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        return substr($str, 0, 10);
    }

    private function formatDateTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return (string) $value;
    }
}
