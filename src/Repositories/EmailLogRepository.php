<?php

declare(strict_types=1);

namespace App\Repositories;

use Dibi\Connection;

final class EmailLogRepository
{
    /**
     * Outbound customer order notification types visible to the supplier in Email Reports.
     * Customer account security emails (verification, password reset/change) are intentionally excluded.
     *
     * @var list<string>
     */
    public const SUPPLIER_VISIBLE_CUSTOMER_TYPES = [
        'order_confirmation',
        'order_status_update',
        'order_cancelled',
    ];

    /**
     * Supplier-specific alert types (inbound alerts addressed to the supplier).
     *
     * @var list<string>
     */
    public const SUPPLIER_ALERT_TYPES = [
        'supplier_order_alert',
        'supplier_order_cancelled',
    ];

    public function __construct(private readonly Connection $db)
    {
    }

    public function log(
        int $userId,
        string $recipientEmail,
        string $emailType,
        string $subject,
        string $status,
        ?string $errorMessage = null,
        ?int $orderId = null
    ): int {
        $this->db->query('INSERT INTO email_logs', [
            'order_id' => $orderId,
            'user_id' => $userId,
            'recipient_email' => $recipientEmail,
            'email_type' => $emailType,
            'subject' => $subject,
            'status' => $status === 'sent' ? 'sent' : 'failed',
            'error_message' => $errorMessage,
            'sent_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->db->getInsertId();
    }

    /**
     * Returns recent email notification logs for a specific user.
     *
     * @return list<array<string, mixed>>
     */
    public function findRecentByUserId(int $userId, int $limit = 20): array
    {
        $result = $this->findPaginatedByUserId($userId, 1, max(1, min(100, $limit)));

        return $result['items'];
    }

    /**
     * Returns paginated email notification logs for a specific user (newest first).
     *
     * @param array{status?: ?string, search?: ?string} $filters
     * @return array{
     *   items: list<array<string, mixed>>,
     *   pagination: array{page: int, per_page: int, total: int, total_pages: int}
     * }
     */
    public function findPaginatedByUserId(
        int $userId,
        int $page = 1,
        int $perPage = 10,
        array $filters = []
    ): array {
        $perPage = max(1, min(50, $perPage));
        $status = isset($filters['status']) ? strtolower(trim((string) $filters['status'])) : 'all';
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';

        $whereSql = ['el.user_id = %i'];
        $whereArgs = [$userId];

        if ($status === 'sent' || $status === 'failed') {
            $whereSql[] = 'el.status = %s';
            $whereArgs[] = $status;
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $whereSql[] = '(el.subject LIKE %s OR o.order_number LIKE %s OR el.email_type LIKE %s OR el.recipient_email LIKE %s)';
            $whereArgs[] = $like;
            $whereArgs[] = $like;
            $whereArgs[] = $like;
            $whereArgs[] = $like;
        }

        $whereClause = implode(' AND ', $whereSql);

        $total = (int) $this->db->query(
            "SELECT COUNT(*)
             FROM email_logs el
             LEFT JOIN orders o ON o.id = el.order_id
             WHERE {$whereClause}",
            ...$whereArgs
        )->fetchSingle();

        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $rows = $this->db->query(
            "SELECT
                el.id,
                el.order_id,
                o.order_number,
                o.status AS order_status,
                el.recipient_email,
                el.email_type,
                el.subject,
                el.status,
                el.error_message,
                el.sent_at
             FROM email_logs el
             LEFT JOIN orders o ON o.id = el.order_id
             WHERE {$whereClause}
             ORDER BY el.sent_at DESC, el.id DESC
             LIMIT %i OFFSET %i",
            ...[...$whereArgs, $perPage, $offset]
        )->fetchAll();

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->hydrateLogRow($row->toArray(), false);
        }

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
        ];
    }

    /**
     * Returns email log status counts (all, sent, failed) for a specific user,
     * optionally scoped by a search query.
     *
     * @return array{all: int, sent: int, failed: int}
     */
    public function getStatusCountsByUserId(int $userId, ?string $search = null): array
    {
        $search = $search !== null ? trim($search) : '';
        $whereSql = ['el.user_id = %i'];
        $whereArgs = [$userId];

        if ($search !== '') {
            $like = '%' . $search . '%';
            $whereSql[] = '(el.subject LIKE %s OR o.order_number LIKE %s OR el.email_type LIKE %s OR el.recipient_email LIKE %s)';
            $whereArgs[] = $like;
            $whereArgs[] = $like;
            $whereArgs[] = $like;
            $whereArgs[] = $like;
        }

        $whereClause = implode(' AND ', $whereSql);
        $rows = $this->db->query(
            "SELECT el.status, COUNT(*) AS cnt
             FROM email_logs el
             LEFT JOIN orders o ON o.id = el.order_id
             WHERE {$whereClause}
             GROUP BY el.status",
            ...$whereArgs
        )->fetchAll();

        return $this->aggregateStatusRows($rows);
    }

    /**
     * Returns paginated email notification logs for the supplier portal, combining:
     * - Supplier's own alerts & account security emails (audience = 'supplier')
     * - Outbound customer order notifications (audience = 'customer')
     *
     * Customer account security emails (verification, password reset/change) are never exposed.
     *
     * @param array{status?: ?string, audience?: ?string, search?: ?string} $filters
     * @return array{
     *   items: list<array<string, mixed>>,
     *   pagination: array{page: int, per_page: int, total: int, total_pages: int}
     * }
     */
    public function findPaginatedForSupplier(
        int $supplierUserId,
        int $page = 1,
        int $perPage = 10,
        array $filters = []
    ): array {
        $perPage = max(1, min(50, $perPage));
        $status = isset($filters['status']) ? strtolower(trim((string) $filters['status'])) : 'all';
        $audience = isset($filters['audience']) ? strtolower(trim((string) $filters['audience'])) : 'all';
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';

        [$whereClause, $whereArgs] = $this->buildSupplierWhere($supplierUserId, $audience, $status, $search);

        $total = (int) $this->db->query(
            "SELECT COUNT(*)
             FROM email_logs el
             LEFT JOIN orders o ON o.id = el.order_id
             LEFT JOIN users buyer ON buyer.id = o.user_id
             WHERE {$whereClause}",
            ...$whereArgs
        )->fetchSingle();

        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $rows = $this->db->query(
            "SELECT
                el.id,
                el.order_id,
                el.user_id,
                o.order_number,
                o.status AS order_status,
                el.recipient_email,
                el.email_type,
                el.subject,
                el.status,
                el.error_message,
                el.sent_at,
                buyer.company_name AS buyer_company_name,
                buyer.contact_name AS buyer_contact_name,
                buyer.email AS buyer_email
             FROM email_logs el
             LEFT JOIN orders o ON o.id = el.order_id
             LEFT JOIN users buyer ON buyer.id = o.user_id
             WHERE {$whereClause}
             ORDER BY el.sent_at DESC, el.id DESC
             LIMIT %i OFFSET %i",
            ...[...$whereArgs, $perPage, $offset]
        )->fetchAll();

        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->hydrateLogRow($row->toArray(), true, $supplierUserId);
        }

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
        ];
    }

    /**
     * Returns status counts (all, sent, failed) for the supplier email reports view,
     * scoped by the active audience and search query.
     *
     * @return array{all: int, sent: int, failed: int}
     */
    public function getStatusCountsForSupplier(
        int $supplierUserId,
        string $audience = 'all',
        ?string $search = null
    ): array {
        [$whereClause, $whereArgs] = $this->buildSupplierWhere(
            $supplierUserId,
            strtolower(trim($audience)),
            'all',
            $search !== null ? trim($search) : ''
        );

        $rows = $this->db->query(
            "SELECT el.status, COUNT(*) AS cnt
             FROM email_logs el
             LEFT JOIN orders o ON o.id = el.order_id
             LEFT JOIN users buyer ON buyer.id = o.user_id
             WHERE {$whereClause}
             GROUP BY el.status",
            ...$whereArgs
        )->fetchAll();

        return $this->aggregateStatusRows($rows);
    }

    /**
     * Returns audience counts (all, supplier, customer) for the supplier email reports view,
     * scoped by the active search query.
     *
     * @return array{all: int, supplier: int, customer: int}
     */
    public function getAudienceCountsForSupplier(int $supplierUserId, ?string $search = null): array
    {
        $trimmedSearch = $search !== null ? trim($search) : '';

        [$supplierWhere, $supplierArgs] = $this->buildSupplierWhere($supplierUserId, 'supplier', 'all', $trimmedSearch);
        $supplierCount = (int) $this->db->query(
            "SELECT COUNT(*)
             FROM email_logs el
             LEFT JOIN orders o ON o.id = el.order_id
             LEFT JOIN users buyer ON buyer.id = o.user_id
             WHERE {$supplierWhere}",
            ...$supplierArgs
        )->fetchSingle();

        [$customerWhere, $customerArgs] = $this->buildSupplierWhere($supplierUserId, 'customer', 'all', $trimmedSearch);
        $customerCount = (int) $this->db->query(
            "SELECT COUNT(*)
             FROM email_logs el
             LEFT JOIN orders o ON o.id = el.order_id
             LEFT JOIN users buyer ON buyer.id = o.user_id
             WHERE {$customerWhere}",
            ...$customerArgs
        )->fetchSingle();

        return [
            'all' => $supplierCount + $customerCount,
            'supplier' => $supplierCount,
            'customer' => $customerCount,
        ];
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private function buildSupplierWhere(
        int $supplierUserId,
        string $audience,
        string $status,
        string $search
    ): array {
        $whereSql = [];
        $whereArgs = [];

        $supplierCondition = '(el.user_id = %i OR el.email_type IN %in)';
        $customerCondition = '(el.email_type IN %in)';

        if ($audience === 'supplier') {
            $whereSql[] = $supplierCondition;
            $whereArgs[] = $supplierUserId;
            $whereArgs[] = self::SUPPLIER_ALERT_TYPES;
        } elseif ($audience === 'customer') {
            $whereSql[] = $customerCondition;
            $whereArgs[] = self::SUPPLIER_VISIBLE_CUSTOMER_TYPES;
        } else {
            $whereSql[] = "({$supplierCondition} OR {$customerCondition})";
            $whereArgs[] = $supplierUserId;
            $whereArgs[] = self::SUPPLIER_ALERT_TYPES;
            $whereArgs[] = self::SUPPLIER_VISIBLE_CUSTOMER_TYPES;
        }

        if ($status === 'sent' || $status === 'failed') {
            $whereSql[] = 'el.status = %s';
            $whereArgs[] = $status;
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $whereSql[] = '(el.subject LIKE %s OR o.order_number LIKE %s OR el.email_type LIKE %s OR el.recipient_email LIKE %s OR buyer.company_name LIKE %s OR buyer.contact_name LIKE %s)';
            $whereArgs[] = $like;
            $whereArgs[] = $like;
            $whereArgs[] = $like;
            $whereArgs[] = $like;
            $whereArgs[] = $like;
            $whereArgs[] = $like;
        }

        return [implode(' AND ', $whereSql), $whereArgs];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function hydrateLogRow(array $data, bool $includeSupplierContext, ?int $supplierUserId = null): array
    {
        $sentAt = $data['sent_at'] ?? null;
        if ($sentAt instanceof \DateTimeInterface) {
            $sentAt = $sentAt->format('Y-m-d H:i:s');
        }

        $status = (string) ($data['status'] ?? 'sent');
        $errorMessage = isset($data['error_message']) && trim((string) $data['error_message']) !== ''
            ? trim((string) $data['error_message'])
            : null;

        $item = [
            'id' => (int) $data['id'],
            'order_id' => $data['order_id'] !== null ? (int) $data['order_id'] : null,
            'order_number' => $data['order_number'] !== null ? (string) $data['order_number'] : null,
            'order_status' => isset($data['order_status'])
                ? (string) $data['order_status']
                : null,
            'recipient_email' => (string) $data['recipient_email'],
            'email_type' => (string) $data['email_type'],
            'subject' => (string) $data['subject'],
            'status' => $status,
            'error_message' => $status === 'failed' ? $errorMessage : null,
            'sent_at' => $sentAt !== null ? (string) $sentAt : '',
        ];

        if ($includeSupplierContext) {
            $emailType = (string) $data['email_type'];
            $isCustomerOutbound = in_array($emailType, self::SUPPLIER_VISIBLE_CUSTOMER_TYPES, true);
            $companyName = isset($data['buyer_company_name']) ? trim((string) $data['buyer_company_name']) : '';
            $contactName = isset($data['buyer_contact_name']) ? trim((string) $data['buyer_contact_name']) : '';
            $buyerName = $companyName !== ''
                ? ($contactName !== '' ? "{$companyName} ({$contactName})" : $companyName)
                : ($contactName !== '' ? $contactName : null);

            $item['audience'] = $isCustomerOutbound ? 'customer' : 'supplier';
            $item['buyer_name'] = $buyerName;
            $item['buyer_email'] = isset($data['buyer_email']) && trim((string) $data['buyer_email']) !== ''
                ? trim((string) $data['buyer_email'])
                : null;
            unset($supplierUserId);
        }

        return $item;
    }

    /**
     * @param list<\Dibi\Row> $rows
     * @return array{all: int, sent: int, failed: int}
     */
    private function aggregateStatusRows(array $rows): array
    {
        $counts = [
            'all' => 0,
            'sent' => 0,
            'failed' => 0,
        ];

        foreach ($rows as $row) {
            $data = $row->toArray();
            $status = (string) ($data['status'] ?? '');
            $cnt = (int) ($data['cnt'] ?? 0);
            if ($status === 'sent' || $status === 'failed') {
                $counts[$status] = $cnt;
            }
            $counts['all'] += $cnt;
        }

        return $counts;
    }
}
