<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\OrderRepository;
use App\Repositories\OrderTemplateRepository;
use App\Repositories\ProductRepository;
use App\Support\ResponseHelper;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class OrderTemplateController
{
    public function __construct(
        private readonly OrderTemplateRepository $templateRepository,
        private readonly OrderRepository $orderRepository,
        private readonly ProductRepository $productRepository
    ) {
    }

    public function index(Request $request, Response $response): Response
    {
        /** @var array<string, mixed>|null $authUser */
        $authUser = $request->getAttribute('auth_user');
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $templates = $this->templateRepository->findAllByUserId((int) $authUser['id']);
        $hydrated = array_map(
            fn (array $tpl): array => $this->hydrateTemplateSummary($tpl),
            $templates
        );

        return ResponseHelper::json($response, [
            'templates' => $hydrated,
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        /** @var array<string, mixed>|null $authUser */
        $authUser = $request->getAttribute('auth_user');
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $userId = (int) $authUser['id'];
        $body = $this->parseBody($request);

        $name = trim((string) ($body['name'] ?? ''));
        if ($name === '') {
            return ResponseHelper::error($response, 'Please provide a name for this saved list.', 422, [
                'name' => 'Template name is required.',
            ]);
        }
        if (mb_strlen($name) > 120) {
            return ResponseHelper::error($response, 'Template name cannot exceed 120 characters.', 422, [
                'name' => 'Maximum 120 characters.',
            ]);
        }

        if ($this->templateRepository->existsByNameForUser($userId, $name)) {
            return ResponseHelper::error(
                $response,
                'A saved list with this name already exists. Please choose a different name.',
                409,
                ['name' => 'Template name must be unique.']
            );
        }

        $hasExplicitNotes = array_key_exists('default_notes', $body);
        $defaultNotes = $hasExplicitNotes ? trim((string) ($body['default_notes'] ?? '')) : null;
        if ($defaultNotes !== null && mb_strlen($defaultNotes) > 1000) {
            return ResponseHelper::error($response, 'Default notes cannot exceed 1000 characters.', 422, [
                'default_notes' => 'Maximum 1000 characters.',
            ]);
        }

        $rawItems = [];
        $orderId = isset($body['order_id']) ? (int) $body['order_id'] : 0;

        if ($orderId > 0) {
            $order = $this->orderRepository->findCustomerOrderDetail($userId, $orderId);
            if ($order === null) {
                return ResponseHelper::error($response, 'Order not found.', 404);
            }

            if (!$hasExplicitNotes && isset($order['notes']) && trim((string) $order['notes']) !== '') {
                $defaultNotes = trim((string) $order['notes']);
            }

            /** @var list<array<string, mixed>> $orderItems */
            $orderItems = is_array($order['items'] ?? null) ? $order['items'] : [];
            foreach ($orderItems as $item) {
                $rawItems[] = [
                    'product_id' => (int) ($item['product_id'] ?? 0),
                    'quantity' => (float) ($item['quantity'] ?? 0),
                ];
            }
        } elseif (isset($body['items']) && is_array($body['items'])) {
            $rawItems = $body['items'];
        } else {
            return ResponseHelper::error($response, 'Please provide cart items or a valid order_id to save.', 422);
        }

        $validation = $this->validateAndNormalizeItems($rawItems);
        if ($validation['error'] !== null) {
            return ResponseHelper::error($response, $validation['error'], 422);
        }

        $normalizedNotes = ($defaultNotes !== null && $defaultNotes !== '') ? $defaultNotes : null;
        $templateId = $this->templateRepository->create($userId, $name, $normalizedNotes, $validation['items']);
        $created = $this->templateRepository->findByIdForUser($userId, $templateId);

        return ResponseHelper::json($response, [
            'message' => 'Saved list created.',
            'template' => $created !== null ? $this->hydrateTemplateSummary($created) : null,
        ], 201);
    }

    /**
     * @param array<string, string> $args
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        /** @var array<string, mixed>|null $authUser */
        $authUser = $request->getAttribute('auth_user');
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $userId = (int) $authUser['id'];
        $templateId = (int) ($args['id'] ?? 0);
        if ($templateId <= 0) {
            return ResponseHelper::error($response, 'Invalid template ID.', 400);
        }

        $existing = $this->templateRepository->findByIdForUser($userId, $templateId);
        if ($existing === null) {
            return ResponseHelper::error($response, 'Saved list not found.', 404);
        }

        $body = $this->parseBody($request);

        $name = array_key_exists('name', $body)
            ? trim((string) ($body['name'] ?? ''))
            : (string) $existing['name'];

        if ($name === '') {
            return ResponseHelper::error($response, 'Template name cannot be empty.', 422, [
                'name' => 'Template name is required.',
            ]);
        }
        if (mb_strlen($name) > 120) {
            return ResponseHelper::error($response, 'Template name cannot exceed 120 characters.', 422, [
                'name' => 'Maximum 120 characters.',
            ]);
        }

        if ($this->templateRepository->existsByNameForUser($userId, $name, $templateId)) {
            return ResponseHelper::error(
                $response,
                'A saved list with this name already exists. Please choose a different name.',
                409,
                ['name' => 'Template name must be unique.']
            );
        }

        $defaultNotes = array_key_exists('default_notes', $body)
            ? trim((string) ($body['default_notes'] ?? ''))
            : ($existing['default_notes'] !== null ? (string) $existing['default_notes'] : '');

        if (mb_strlen($defaultNotes) > 1000) {
            return ResponseHelper::error($response, 'Default notes cannot exceed 1000 characters.', 422, [
                'default_notes' => 'Maximum 1000 characters.',
            ]);
        }

        $normalizedItems = null;
        if (array_key_exists('items', $body)) {
            if (!is_array($body['items'])) {
                return ResponseHelper::error($response, 'Items must be an array.', 422);
            }
            $validation = $this->validateAndNormalizeItems($body['items']);
            if ($validation['error'] !== null) {
                return ResponseHelper::error($response, $validation['error'], 422);
            }
            $normalizedItems = $validation['items'];
        }

        $this->templateRepository->update(
            $templateId,
            $name,
            $defaultNotes !== '' ? $defaultNotes : null,
            $normalizedItems
        );

        $updated = $this->templateRepository->findByIdForUser($userId, $templateId);

        return ResponseHelper::json($response, [
            'message' => 'Saved list updated.',
            'template' => $updated !== null ? $this->hydrateTemplateSummary($updated) : null,
        ]);
    }

    /**
     * @param array<string, string> $args
     */
    public function delete(Request $request, Response $response, array $args): Response
    {
        /** @var array<string, mixed>|null $authUser */
        $authUser = $request->getAttribute('auth_user');
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $templateId = (int) ($args['id'] ?? 0);
        if ($templateId <= 0) {
            return ResponseHelper::error($response, 'Invalid template ID.', 400);
        }

        $deleted = $this->templateRepository->deleteForUser((int) $authUser['id'], $templateId);
        if (!$deleted) {
            return ResponseHelper::error($response, 'Saved list not found.', 404);
        }

        return ResponseHelper::json($response, [
            'message' => 'Saved list deleted.',
        ]);
    }

    /**
     * Validates all items in a saved template against live catalog stock and current pricing,
     * returning ready-to-load cart items (including category metadata for Smart Sections).
     *
     * @param array<string, string> $args
     */
    public function load(Request $request, Response $response, array $args): Response
    {
        /** @var array<string, mixed>|null $authUser */
        $authUser = $request->getAttribute('auth_user');
        if ($authUser === null) {
            return ResponseHelper::error($response, 'Authentication required.', 401);
        }

        $templateId = (int) ($args['id'] ?? 0);
        if ($templateId <= 0) {
            return ResponseHelper::error($response, 'Invalid template ID.', 400);
        }

        $template = $this->templateRepository->findByIdForUser((int) $authUser['id'], $templateId);
        if ($template === null) {
            return ResponseHelper::error($response, 'Saved list not found.', 404);
        }

        /** @var list<array<string, mixed>> $templateItems */
        $templateItems = is_array($template['items'] ?? null) ? $template['items'] : [];

        $available = [];
        $adjusted = [];
        $unavailable = [];
        $estimatedTotalCents = 0;

        foreach ($templateItems as $item) {
            $eval = $this->evaluateLiveItem($item);

            if ($eval['status'] === 'unavailable') {
                $unavailable[] = [
                    'product_id' => $eval['product_id'],
                    'description' => $eval['description'],
                    'unit_name' => $eval['unit_name'],
                    'requested_quantity' => $eval['requested_quantity'],
                    'reason' => (string) $eval['reason'],
                ];
                continue;
            }

            $estimatedTotalCents += (int) round($eval['unit_price'] * $eval['suggested_quantity'] * 100);

            $entry = [
                'product_id' => $eval['product_id'],
                'category_id' => $eval['category_id'],
                'category_slug' => $eval['category_slug'],
                'category_name' => $eval['category_name'],
                'sku' => $eval['sku'],
                'description' => $eval['description'],
                'unit_name' => $eval['unit_name'],
                'allow_decimal' => $eval['allow_decimal'],
                'step_size' => $eval['step_size'],
                'image_path' => $eval['image_path'],
                'unit_price' => $eval['unit_price'],
                'stock_quantity' => $eval['stock_quantity'],
                'requested_quantity' => $eval['requested_quantity'],
                'suggested_quantity' => $eval['suggested_quantity'],
            ];

            if ($eval['status'] === 'available') {
                $available[] = $entry;
            } else {
                $entry['reason'] = (string) $eval['reason'];
                $adjusted[] = $entry;
            }
        }

        return ResponseHelper::json($response, [
            'template_id' => (int) $template['id'],
            'template_name' => (string) $template['name'],
            'default_notes' => $template['default_notes'],
            'available' => $available,
            'adjusted' => $adjusted,
            'unavailable' => $unavailable,
            'summary' => [
                'total_items' => count($templateItems),
                'available_count' => count($available),
                'adjusted_count' => count($adjusted),
                'unavailable_count' => count($unavailable),
                'estimated_total' => round($estimatedTotalCents / 100, 2),
                'can_load' => (count($available) + count($adjusted)) > 0,
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $template
     * @return array<string, mixed>
     */
    private function hydrateTemplateSummary(array $template): array
    {
        /** @var list<array<string, mixed>> $rawItems */
        $rawItems = is_array($template['items'] ?? null) ? $template['items'] : [];

        $hydratedItems = [];
        $availableCount = 0;
        $adjustedCount = 0;
        $unavailableCount = 0;
        $estimatedTotalCents = 0;

        foreach ($rawItems as $item) {
            $eval = $this->evaluateLiveItem($item);

            if ($eval['status'] === 'available') {
                $availableCount++;
                $estimatedTotalCents += (int) round($eval['unit_price'] * $eval['suggested_quantity'] * 100);
            } elseif ($eval['status'] === 'adjusted') {
                $adjustedCount++;
                $estimatedTotalCents += (int) round($eval['unit_price'] * $eval['suggested_quantity'] * 100);
            } else {
                $unavailableCount++;
            }

            $hydratedItems[] = [
                'id' => (int) ($item['id'] ?? 0),
                'product_id' => $eval['product_id'],
                'category_id' => $eval['category_id'],
                'category_slug' => $eval['category_slug'],
                'category_name' => $eval['category_name'],
                'sku' => $eval['sku'],
                'description' => $eval['description'],
                'unit_name' => $eval['unit_name'],
                'allow_decimal' => $eval['allow_decimal'],
                'step_size' => $eval['step_size'],
                'image_path' => $eval['image_path'],
                'unit_price' => $eval['unit_price'],
                'stock_quantity' => $eval['stock_quantity'],
                'is_active' => (bool) ($item['is_active'] ?? false),
                'quantity' => $eval['requested_quantity'],
                'suggested_quantity' => $eval['suggested_quantity'],
                'line_total' => $eval['status'] === 'unavailable'
                    ? 0.0
                    : round($eval['unit_price'] * $eval['suggested_quantity'], 2),
                'status' => $eval['status'],
                'status_reason' => $eval['reason'],
            ];
        }

        return [
            'id' => (int) $template['id'],
            'name' => (string) $template['name'],
            'default_notes' => $template['default_notes'],
            'created_at' => $template['created_at'],
            'updated_at' => $template['updated_at'],
            'item_count' => count($hydratedItems),
            'estimated_total' => round($estimatedTotalCents / 100, 2),
            'availability' => [
                'available_count' => $availableCount,
                'adjusted_count' => $adjustedCount,
                'unavailable_count' => $unavailableCount,
                'can_load' => ($availableCount + $adjustedCount) > 0,
            ],
            'items' => $hydratedItems,
        ];
    }

    /**
     * Evaluates a joined template item against live product state.
     *
     * @param array<string, mixed> $item
     * @return array{
     *   status: 'available'|'adjusted'|'unavailable',
     *   reason: ?string,
     *   product_id: int,
     *   category_id: int,
     *   category_slug: string,
     *   category_name: string,
     *   sku: string,
     *   description: string,
     *   unit_name: string,
     *   allow_decimal: bool,
     *   step_size: float,
     *   image_path: ?string,
     *   unit_price: float,
     *   stock_quantity: float,
     *   requested_quantity: float,
     *   suggested_quantity: float
     * }
     */
    private function evaluateLiveItem(array $item): array
    {
        $productId = (int) $item['product_id'];
        $allowDecimal = (bool) $item['allow_decimal'];
        $stepSize = (float) ($item['step_size'] ?? ($allowDecimal ? 0.1 : 1.0));
        $stepTenths = $allowDecimal ? 1 : 10;

        $requestedQty = round((float) $item['quantity'], 2);
        $requestedTenths = (int) round($requestedQty * 10);
        if (!$allowDecimal) {
            $requestedTenths = max(10, (int) round($requestedTenths / 10) * 10);
        } elseif ($requestedTenths < 1) {
            $requestedTenths = 1;
        }

        $stockQty = round((float) $item['stock_quantity'], 2);
        $unitPrice = round((float) $item['unit_price'], 2);

        $base = [
            'product_id' => $productId,
            'category_id' => (int) ($item['category_id'] ?? 0),
            'category_slug' => (string) ($item['category_slug'] ?? ''),
            'category_name' => (string) ($item['category_name'] ?? ''),
            'sku' => (string) $item['sku'],
            'description' => (string) $item['description'],
            'unit_name' => (string) $item['unit_name'],
            'allow_decimal' => $allowDecimal,
            'step_size' => $stepSize,
            'image_path' => $item['image_path'] !== null ? (string) $item['image_path'] : null,
            'unit_price' => $unitPrice,
            'stock_quantity' => $stockQty,
            'requested_quantity' => round($requestedTenths / 10, 2),
        ];

        if (!(bool) $item['is_active']) {
            return $base + [
                'status' => 'unavailable',
                'reason' => 'Product is currently inactive.',
                'suggested_quantity' => 0.0,
            ];
        }

        $stockTenths = (int) floor(round($stockQty * 10, 4));
        $maxOrderableTenths = $allowDecimal
            ? $stockTenths
            : intdiv(max(0, $stockTenths), 10) * 10;

        if ($maxOrderableTenths < $stepTenths) {
            return $base + [
                'status' => 'unavailable',
                'reason' => 'Currently out of stock.',
                'suggested_quantity' => 0.0,
            ];
        }

        if ($requestedTenths <= $maxOrderableTenths) {
            return $base + [
                'status' => 'available',
                'reason' => null,
                'suggested_quantity' => round($requestedTenths / 10, 2),
            ];
        }

        $suggestedQty = round($maxOrderableTenths / 10, 2);
        $formattedSuggested = $allowDecimal
            ? number_format($suggestedQty, 1, '.', '')
            : (string) (int) round($suggestedQty);
        $formattedRequested = $allowDecimal
            ? number_format($base['requested_quantity'], 1, '.', '')
            : (string) (int) round($base['requested_quantity']);

        return $base + [
            'status' => 'adjusted',
            'reason' => sprintf(
                'Adjusted from %s to %s %s based on available stock.',
                $formattedRequested,
                $formattedSuggested,
                $base['unit_name']
            ),
            'suggested_quantity' => $suggestedQty,
        ];
    }

    /**
     * @param array<mixed> $rawItems
     * @return array{items: list<array{product_id: int, quantity: float}>, error: ?string}
     */
    private function validateAndNormalizeItems(array $rawItems): array
    {
        if ($rawItems === []) {
            return ['items' => [], 'error' => 'A saved list must contain at least one item.'];
        }

        $mergedByProduct = [];
        foreach ($rawItems as $raw) {
            if (!is_array($raw)) {
                return ['items' => [], 'error' => 'Invalid item entry in saved list.'];
            }

            $productId = (int) ($raw['product_id'] ?? 0);
            $quantity = (float) ($raw['quantity'] ?? 0);
            if ($productId <= 0 || !is_finite($quantity) || $quantity <= 0) {
                return ['items' => [], 'error' => 'Each item must have a valid product and positive quantity.'];
            }

            $mergedByProduct[$productId] = round(($mergedByProduct[$productId] ?? 0.0) + $quantity, 2);
        }

        $productIds = array_keys($mergedByProduct);
        $products = $this->productRepository->findByIds($productIds);

        $normalized = [];
        foreach ($mergedByProduct as $productId => $qty) {
            $product = $products[$productId] ?? null;
            if ($product === null) {
                return ['items' => [], 'error' => sprintf('Product #%d was not found in the catalog.', $productId)];
            }

            $allowDecimal = (bool) $product['allow_decimal'];
            $tenths = (int) round($qty * 10);

            if ($allowDecimal) {
                if ($tenths < 1 || abs(($tenths / 10) - $qty) > 0.001) {
                    return [
                        'items' => [],
                        'error' => sprintf(
                            'Quantity for %s must be in 0.1 %s increments.',
                            (string) $product['description'],
                            (string) $product['unit_name']
                        ),
                    ];
                }
            } else {
                if ($tenths < 10 || ($tenths % 10) !== 0 || abs(($tenths / 10) - $qty) > 0.001) {
                    return [
                        'items' => [],
                        'error' => sprintf(
                            'Quantity for %s must be a whole number (%s).',
                            (string) $product['description'],
                            (string) $product['unit_name']
                        ),
                    ];
                }
            }

            $normalized[] = [
                'product_id' => $productId,
                'quantity' => round($tenths / 10, 2),
            ];
        }

        return ['items' => $normalized, 'error' => null];
    }

    /**
     * @return array<string, mixed>
     */
    private function parseBody(Request $request): array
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
}
