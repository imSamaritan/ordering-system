<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\InventoryService;
use App\Services\OrderService;
use PHPUnit\Framework\TestCase;

final class OrderLifecycleAndInventoryHelperTest extends TestCase
{
    public function testOrderStatusTransitionMatrix(): void
    {
        // Allowed strict single-step linear transitions + Decline from every open stage
        $this->assertTrue(OrderService::canTransition('pending', 'received'));
        $this->assertTrue(OrderService::canTransition('pending', 'declined'));

        $this->assertTrue(OrderService::canTransition('received', 'in_progress'));
        $this->assertTrue(OrderService::canTransition('received', 'declined'));

        $this->assertTrue(OrderService::canTransition('in_progress', 'shipping'));
        $this->assertTrue(OrderService::canTransition('in_progress', 'declined'));

        $this->assertTrue(OrderService::canTransition('shipping', 'delivered'));
        $this->assertTrue(OrderService::canTransition('shipping', 'declined'));

        // Disallowed stage-skipping transitions
        $this->assertFalse(OrderService::canTransition('pending', 'in_progress'));
        $this->assertFalse(OrderService::canTransition('pending', 'shipping'));
        $this->assertFalse(OrderService::canTransition('pending', 'delivered'));
        $this->assertFalse(OrderService::canTransition('received', 'shipping'));
        $this->assertFalse(OrderService::canTransition('received', 'delivered'));
        $this->assertFalse(OrderService::canTransition('in_progress', 'delivered'));

        // Disallowed backward, self, and terminal transitions
        $this->assertFalse(OrderService::canTransition('pending', 'pending'));
        $this->assertFalse(OrderService::canTransition('received', 'pending'));
        $this->assertFalse(OrderService::canTransition('received', 'received'));
        $this->assertFalse(OrderService::canTransition('in_progress', 'received'));
        $this->assertFalse(OrderService::canTransition('shipping', 'in_progress'));
        $this->assertFalse(OrderService::canTransition('delivered', 'shipping'));
        $this->assertFalse(OrderService::canTransition('delivered', 'in_progress'));
        $this->assertFalse(OrderService::canTransition('delivered', 'declined'));
        $this->assertFalse(OrderService::canTransition('declined', 'received'));
        $this->assertFalse(OrderService::canTransition('declined', 'delivered'));
        $this->assertFalse(OrderService::canTransition('unknown', 'received'));
    }

    public function testStatusLabelsAndInventoryHelpers(): void
    {
        $this->assertSame('Pending', OrderService::formatStatusLabel('pending'));
        $this->assertSame('Received', OrderService::formatStatusLabel('received'));
        $this->assertSame('Picking', OrderService::formatStatusLabel('in_progress'));
        $this->assertSame('Shipping', OrderService::formatStatusLabel('shipping'));
        $this->assertSame('Delivered', OrderService::formatStatusLabel('delivered'));
        $this->assertSame('Declined', OrderService::formatStatusLabel('declined'));

        $this->assertSame('oyster-mushrooms-fresh', InventoryService::slugify('Oyster Mushrooms (Fresh)!'));
        $this->assertSame('eggs-large-30', InventoryService::slugify('  Eggs Large (30)  '));

        $this->assertSame(0.0, InventoryService::parseNonNegativeDecimal(0));
        $this->assertSame(45.5, InventoryService::parseNonNegativeDecimal('45.50'));
        $this->assertNull(InventoryService::parseNonNegativeDecimal(-1));
        $this->assertNull(InventoryService::parseNonNegativeDecimal('abc'));
        $this->assertNull(InventoryService::parseNonNegativeDecimal(null));
    }

    public function testBulkOrderLimitAndRetryableLockExceptionDetection(): void
    {
        $this->assertSame(15, OrderService::MAX_BULK_ORDERS);
        $this->assertSame(3, OrderService::MAX_DEADLOCK_RETRIES);

        $this->assertTrue(OrderService::isRetryableLockException(new \RuntimeException('MySQL error', 1213)));
        $this->assertTrue(OrderService::isRetryableLockException(new \RuntimeException('MySQL error', 1205)));
        $this->assertTrue(OrderService::isRetryableLockException(
            new \RuntimeException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock')
        ));
        $this->assertTrue(OrderService::isRetryableLockException(
            new \RuntimeException('Lock wait timeout exceeded; try restarting transaction')
        ));

        $wrapped = new \RuntimeException(
            'Transaction failed',
            0,
            new \RuntimeException('Deadlock found when trying to get lock', 1213)
        );
        $this->assertTrue(OrderService::isRetryableLockException($wrapped));

        $this->assertFalse(OrderService::isRetryableLockException(new \RuntimeException('Duplicate entry', 1062)));
        $this->assertFalse(OrderService::isRetryableLockException(new \InvalidArgumentException('Invalid quantity')));
    }
}
