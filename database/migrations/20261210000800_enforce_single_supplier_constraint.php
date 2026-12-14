<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class EnforceSingleSupplierConstraint extends AbstractMigration
{
    public function up(): void
    {
        $users = $this->table('users');

        if (!$users->hasColumn('supplier_singleton')) {
            $this->execute(
                "ALTER TABLE users
                 ADD COLUMN supplier_singleton TINYINT(1)
                 GENERATED ALWAYS AS (IF(role = 'supplier', 1, NULL)) STORED"
            );
        }

        if (!$users->hasIndexByName('uq_users_single_supplier')) {
            $this->execute(
                'ALTER TABLE users ADD UNIQUE KEY uq_users_single_supplier (supplier_singleton)'
            );
        }

        if (!$this->hasTable('supplier_setup_tokens')) {
            $this->table('supplier_setup_tokens', [
                'signed' => false,
                'engine' => 'InnoDB',
                'collation' => 'utf8mb4_unicode_ci',
            ])
                ->addColumn('token_hash', 'char', ['limit' => 64, 'null' => false])
                ->addColumn('expires_at', 'datetime', ['null' => false])
                ->addColumn('used_at', 'datetime', ['null' => true, 'default' => null])
                ->addColumn('used_by_user_id', 'integer', ['signed' => false, 'null' => true, 'default' => null])
                ->addColumn('revoked_at', 'datetime', ['null' => true, 'default' => null])
                ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
                ->addIndex(['token_hash'], ['unique' => true, 'name' => 'uq_supplier_setup_token_hash'])
                ->addIndex(['used_at'], ['name' => 'idx_supplier_setup_tokens_used_at'])
                ->addIndex(['expires_at'], ['name' => 'idx_supplier_setup_tokens_expires_at'])
                ->addForeignKey('used_by_user_id', 'users', 'id', [
                    'delete' => 'SET_NULL',
                    'update' => 'NO_ACTION',
                    'constraint' => 'fk_supplier_setup_tokens_user',
                ])
                ->create();
        }
    }

    public function down(): void
    {
        if ($this->hasTable('supplier_setup_tokens')) {
            $this->table('supplier_setup_tokens')->drop()->save();
        }

        $users = $this->table('users');

        if ($users->hasIndexByName('uq_users_single_supplier')) {
            $this->execute('ALTER TABLE users DROP INDEX uq_users_single_supplier');
        }

        if ($users->hasColumn('supplier_singleton')) {
            $this->execute('ALTER TABLE users DROP COLUMN supplier_singleton');
        }
    }
}
