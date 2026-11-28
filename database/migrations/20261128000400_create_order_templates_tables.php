<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateOrderTemplatesTables extends AbstractMigration
{
    public function change(): void
    {
        $this->table('order_templates', ['signed' => false, 'engine' => 'InnoDB', 'collation' => 'utf8mb4_unicode_ci'])
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('default_notes', 'text', ['null' => true])
            ->addTimestamps()
            ->addIndex(['user_id', 'name'], ['unique' => true, 'name' => 'uq_order_templates_user_name'])
            ->addForeignKey('user_id', 'users', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk_order_templates_user',
            ])
            ->create();

        $this->table('order_template_items', ['signed' => false, 'engine' => 'InnoDB', 'collation' => 'utf8mb4_unicode_ci'])
            ->addColumn('template_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('product_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('quantity', 'decimal', ['precision' => 10, 'scale' => 2, 'null' => false])
            ->addIndex(['template_id', 'product_id'], ['unique' => true, 'name' => 'uq_order_template_items_tpl_prod'])
            ->addIndex(['product_id'], ['name' => 'idx_order_template_items_product_id'])
            ->addForeignKey('template_id', 'order_templates', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk_order_template_items_template',
            ])
            ->addForeignKey('product_id', 'products', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk_order_template_items_product',
            ])
            ->create();
    }
}
