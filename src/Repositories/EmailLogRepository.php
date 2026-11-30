<?php

declare(strict_types=1);

namespace App\Repositories;

use Dibi\Connection;

final class EmailLogRepository
{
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
     * @return array{
     *   items: list<array<string, mixed>>,
     *   pagination: array{page: int, per_page: int, total: int, total_pages: int}
     * }
     */
    public function findPaginatedByUserId(int $userId, int $page = 1, int $perPage = 10): array
    {
        $perPage = max(1, min(50, $perPage));
        $total = (int) $this->db->query(
            'SELECT COUNT(*) FROM email_logs WHERE user_id = %i',
            $userId
        )->fetchSingle();

        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;

        $rows = $this->db->query(
            'SELECT
                el.id,
                el.order_id,
                o.order_number,
                el.recipient_email,
                el.email_type,
                el.subject,
                el.status,
                el.sent_at
             FROM email_logs el
             LEFT JOIN orders o ON o.id = el.order_id
             WHERE el.user_id = %i
             ORDER BY el.sent_at DESC, el.id DESC
             LIMIT %i OFFSET %i',
            $userId,
            $perPage,
            $offset
        )->fetchAll();

        $items = [];
        foreach ($rows as $row) {
            $data = $row->toArray();
            $sentAt = $data['sent_at'] ?? null;
            if ($sentAt instanceof \DateTimeInterface) {
                $sentAt = $sentAt->format('Y-m-d H:i:s');
            }

            $items[] = [
                'id' => (int) $data['id'],
                'order_id' => $data['order_id'] !== null ? (int) $data['order_id'] : null,
                'order_number' => $data['order_number'] !== null ? (string) $data['order_number'] : null,
                'recipient_email' => (string) $data['recipient_email'],
                'email_type' => (string) $data['email_type'],
                'subject' => (string) $data['subject'],
                'status' => (string) $data['status'],
                'sent_at' => $sentAt !== null ? (string) $sentAt : '',
            ];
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
}
