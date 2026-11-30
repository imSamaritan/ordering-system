<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddSupplierDeliveryScheduleIndex extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('orders');

        if (!$table->hasIndexByName('idx_orders_delivery_status')) {
            $table->addIndex(['requested_delivery_date', 'status'], [
                'name' => 'idx_orders_delivery_status',
            ]);
            $table->update();
        }
    }

    public function down(): void
    {
        $table = $this->table('orders');

        if ($table->hasIndexByName('idx_orders_delivery_status')) {
            $table->removeIndexByName('idx_orders_delivery_status');
            $table->update();
        }
    }
}
