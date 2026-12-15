<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class FixSupplierEmailLogOwnership extends AbstractMigration
{
    public function up(): void
    {
        $emailLogs = $this->table('email_logs');

        if (!$emailLogs->hasIndexByName('idx_email_logs_type_sent_at')) {
            $emailLogs
                ->addIndex(['email_type', 'sent_at'], ['name' => 'idx_email_logs_type_sent_at'])
                ->update();
        }

        // Reassign historical supplier order & cancellation alerts from the customer's user_id
        // to the primary supplier account's user_id.
        $supplier = $this->fetchRow(
            "SELECT id FROM users WHERE role = 'supplier' ORDER BY id ASC LIMIT 1"
        );

        if (is_array($supplier) && isset($supplier['id'])) {
            $supplierId = (int) $supplier['id'];
            if ($supplierId > 0) {
                $this->execute(
                    sprintf(
                        "UPDATE email_logs
                         SET user_id = %d
                         WHERE email_type IN ('supplier_order_alert', 'supplier_order_cancelled')
                           AND user_id <> %d",
                        $supplierId,
                        $supplierId
                    )
                );
            }
        }
    }

    public function down(): void
    {
        $emailLogs = $this->table('email_logs');

        if ($emailLogs->hasIndexByName('idx_email_logs_type_sent_at')) {
            $emailLogs
                ->removeIndexByName('idx_email_logs_type_sent_at')
                ->update();
        }
    }
}
