<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddLiveSyncIndexes extends AbstractMigration
{
    public function up(): void
    {
        $orders = $this->table('orders');
        $ordersChanged = false;

        if (!$orders->hasIndexByName('idx_orders_updated_at')) {
            $orders->addIndex(['updated_at'], [
                'name' => 'idx_orders_updated_at',
            ]);
            $ordersChanged = true;
        }

        if (!$orders->hasIndexByName('idx_orders_user_updated_at')) {
            $orders->addIndex(['user_id', 'updated_at'], [
                'name' => 'idx_orders_user_updated_at',
            ]);
            $ordersChanged = true;
        }

        if ($ordersChanged) {
            $orders->update();
        }

        $products = $this->table('products');
        if (!$products->hasIndexByName('idx_products_updated_at')) {
            $products->addIndex(['updated_at'], [
                'name' => 'idx_products_updated_at',
            ]);
            $products->update();
        }
    }

    public function down(): void
    {
        $orders = $this->table('orders');
        $ordersChanged = false;

        if ($orders->hasIndexByName('idx_orders_updated_at')) {
            $orders->removeIndexByName('idx_orders_updated_at');
            $ordersChanged = true;
        }

        if ($orders->hasIndexByName('idx_orders_user_updated_at')) {
            $orders->removeIndexByName('idx_orders_user_updated_at');
            $ordersChanged = true;
        }

        if ($ordersChanged) {
            $orders->update();
        }

        $products = $this->table('products');
        if ($products->hasIndexByName('idx_products_updated_at')) {
            $products->removeIndexByName('idx_products_updated_at');
            $products->update();
        }
    }
}
