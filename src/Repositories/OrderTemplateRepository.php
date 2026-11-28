<?php

declare(strict_types=1);

namespace App\Repositories;

use Dibi\Connection;
use Throwable;

final class OrderTemplateRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * Lists all templates for a customer/company with their joined live product items.
     *
     * @return list<array<string, mixed>>
     */
    public function findAllByUserId(int $userId): array
    {
        $rows = $this->db->query(
            'SELECT id, user_id, name, default_notes, created_at, updated_at
             FROM order_templates
             WHERE user_id = %i
             ORDER BY COALESCE(updated_at, created_at) DESC, id DESC',
            $userId
        )->fetchAll();

        if ($rows === []) {
            return [];
        }

        $templates = [];
        $templateIds = [];
        foreach ($rows as $row) {
            $normalized = $this->normalizeTemplateRow($row->toArray());
            $templates[$normalized['id']] = $normalized;
            $templateIds[] = $normalized['id'];
        }

        $itemsByTemplate = $this->findItemsByTemplateIds($templateIds);
        foreach ($templates as $id => &$template) {
            $template['items'] = $itemsByTemplate[$id] ?? [];
        }
        unset($template);

        return array_values($templates);
    }

    /**
     * Returns a single template with its joined live product items, strictly scoped to the owner.
     *
     * @return array<string, mixed>|null
     */
    public function findByIdForUser(int $userId, int $templateId): ?array
    {
        $row = $this->db->query(
            'SELECT id, user_id, name, default_notes, created_at, updated_at
             FROM order_templates
             WHERE id = %i AND user_id = %i
             LIMIT 1',
            $templateId,
            $userId
        )->fetch();

        if ($row === null) {
            return null;
        }

        $template = $this->normalizeTemplateRow($row->toArray());
        $itemsByTemplate = $this->findItemsByTemplateIds([$templateId]);
        $template['items'] = $itemsByTemplate[$templateId] ?? [];

        return $template;
    }

    public function existsByNameForUser(int $userId, string $name, ?int $excludeTemplateId = null): bool
    {
        if ($excludeTemplateId !== null) {
            $found = $this->db->query(
                'SELECT 1
                 FROM order_templates
                 WHERE user_id = %i AND LOWER(name) = LOWER(%s) AND id != %i
                 LIMIT 1',
                $userId,
                $name,
                $excludeTemplateId
            )->fetchSingle();

            return $found !== false && $found !== null;
        }

        $found = $this->db->query(
            'SELECT 1
             FROM order_templates
             WHERE user_id = %i AND LOWER(name) = LOWER(%s)
             LIMIT 1',
            $userId,
            $name
        )->fetchSingle();

        return $found !== false && $found !== null;
    }

    /**
     * @param list<array{product_id: int, quantity: float}> $items
     */
    public function create(int $userId, string $name, ?string $defaultNotes, array $items): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->begin();
        try {
            $this->db->query('INSERT INTO order_templates', [
                'user_id' => $userId,
                'name' => $name,
                'default_notes' => $defaultNotes,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $templateId = $this->db->getInsertId();

            foreach ($items as $item) {
                $this->db->query('INSERT INTO order_template_items', [
                    'template_id' => $templateId,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                ]);
            }

            $this->db->commit();

            return $templateId;
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * @param list<array{product_id: int, quantity: float}>|null $items
     */
    public function update(int $templateId, string $name, ?string $defaultNotes, ?array $items = null): void
    {
        $now = date('Y-m-d H:i:s');

        $this->db->begin();
        try {
            $this->db->query(
                'UPDATE order_templates
                 SET name = %s,
                     default_notes = %sN,
                     updated_at = %s
                 WHERE id = %i',
                $name,
                $defaultNotes,
                $now,
                $templateId
            );

            if ($items !== null) {
                $this->db->query('DELETE FROM order_template_items WHERE template_id = %i', $templateId);

                foreach ($items as $item) {
                    $this->db->query('INSERT INTO order_template_items', [
                        'template_id' => $templateId,
                        'product_id' => $item['product_id'],
                        'quantity' => $item['quantity'],
                    ]);
                }
            }

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function deleteForUser(int $userId, int $templateId): bool
    {
        $this->db->query(
            'DELETE FROM order_templates WHERE id = %i AND user_id = %i',
            $templateId,
            $userId
        );

        return $this->db->getAffectedRows() > 0;
    }

    /**
     * @param list<int> $templateIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function findItemsByTemplateIds(array $templateIds): array
    {
        if ($templateIds === []) {
            return [];
        }

        $rows = $this->db->query(
            'SELECT
                oti.id,
                oti.template_id,
                oti.product_id,
                oti.quantity,
                p.category_id,
                c.name AS category_name,
                c.slug AS category_slug,
                p.unit_id,
                u.name AS unit_name,
                u.allow_decimal,
                u.step_size,
                p.sku,
                p.slug,
                p.description,
                p.image_path,
                p.unit_price,
                p.stock_quantity,
                p.is_active
             FROM order_template_items oti
             INNER JOIN products p ON p.id = oti.product_id
             INNER JOIN categories c ON c.id = p.category_id
             INNER JOIN units u ON u.id = p.unit_id
             WHERE oti.template_id IN %in
             ORDER BY c.sort_order ASC, p.description ASC, oti.id ASC',
            $templateIds
        )->fetchAll();

        $grouped = [];
        foreach ($rows as $row) {
            $data = $row->toArray();
            $tplId = (int) $data['template_id'];
            $grouped[$tplId][] = [
                'id' => (int) $data['id'],
                'template_id' => $tplId,
                'product_id' => (int) $data['product_id'],
                'quantity' => round((float) $data['quantity'], 2),
                'category_id' => (int) $data['category_id'],
                'category_name' => (string) $data['category_name'],
                'category_slug' => (string) $data['category_slug'],
                'unit_id' => (int) $data['unit_id'],
                'unit_name' => (string) $data['unit_name'],
                'allow_decimal' => (bool) ((int) ($data['allow_decimal'] ?? 0)),
                'step_size' => (float) ($data['step_size'] ?? 1.0),
                'sku' => (string) $data['sku'],
                'slug' => (string) $data['slug'],
                'description' => (string) $data['description'],
                'image_path' => $data['image_path'] !== null ? (string) $data['image_path'] : null,
                'unit_price' => round((float) $data['unit_price'], 2),
                'stock_quantity' => round((float) $data['stock_quantity'], 2),
                'is_active' => (bool) ((int) ($data['is_active'] ?? 0)),
            ];
        }

        return $grouped;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizeTemplateRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'name' => (string) $row['name'],
            'default_notes' => $row['default_notes'] !== null ? (string) $row['default_notes'] : null,
            'created_at' => $this->formatDateTime($row['created_at'] ?? null),
            'updated_at' => $this->formatDateTime($row['updated_at'] ?? null),
            'items' => [],
        ];
    }

    private function formatDateTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return (string) $value;
    }
}
