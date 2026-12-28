<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddShippingOrderStatus extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('orders');

        $table->changeColumn('status', 'enum', [
            'values' => ['pending', 'received', 'in_progress', 'shipping', 'delivered', 'declined', 'cancelled'],
            'default' => 'pending',
            'null' => false,
        ]);

        $table->update();
    }

    public function down(): void
    {
        // Map any shipping orders back to in_progress (Picking) before shrinking the ENUM
        $this->execute("UPDATE orders SET status = 'in_progress' WHERE status = 'shipping'");

        $table = $this->table('orders');

        $table->changeColumn('status', 'enum', [
            'values' => ['pending', 'received', 'in_progress', 'delivered', 'declined', 'cancelled'],
            'default' => 'pending',
            'null' => false,
        ]);

        $table->update();
    }
}
