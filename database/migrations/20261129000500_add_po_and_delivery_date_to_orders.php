<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddPoAndDeliveryDateToOrders extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('orders');

        if (!$table->hasColumn('po_number')) {
            $table->addColumn('po_number', 'string', [
                'limit' => 64,
                'null' => true,
                'after' => 'notes',
            ]);
        }

        if (!$table->hasColumn('requested_delivery_date')) {
            $table->addColumn('requested_delivery_date', 'date', [
                'null' => true,
                'after' => 'po_number',
            ]);
        }

        if (!$table->hasIndexByName('idx_orders_user_delivery_date')) {
            $table->addIndex(['user_id', 'requested_delivery_date'], [
                'name' => 'idx_orders_user_delivery_date',
            ]);
        }

        if (!$table->hasIndexByName('idx_orders_user_po_number')) {
            $table->addIndex(['user_id', 'po_number'], [
                'name' => 'idx_orders_user_po_number',
            ]);
        }

        $table->update();
    }

    public function down(): void
    {
        $table = $this->table('orders');

        if ($table->hasIndexByName('idx_orders_user_po_number')) {
            $table->removeIndexByName('idx_orders_user_po_number');
        }

        if ($table->hasIndexByName('idx_orders_user_delivery_date')) {
            $table->removeIndexByName('idx_orders_user_delivery_date');
        }

        if ($table->hasColumn('requested_delivery_date')) {
            $table->removeColumn('requested_delivery_date');
        }

        if ($table->hasColumn('po_number')) {
            $table->removeColumn('po_number');
        }

        $table->update();
    }
}
