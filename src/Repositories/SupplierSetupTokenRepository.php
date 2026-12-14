<?php

declare(strict_types=1);

namespace App\Repositories;

use Dibi\Connection;
use Throwable;

final class SupplierSetupTokenRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * Returns true if any setup token has ever been marked as used.
     * Used rows are intentionally retained in the database as a permanent lockout and audit record.
     */
    public function hasUsedToken(): bool
    {
        $id = $this->db->query(
            'SELECT id FROM supplier_setup_tokens WHERE used_at IS NOT NULL LIMIT 1'
        )->fetchSingle();

        return $id !== false && $id !== null;
    }

    /**
     * Revokes any prior unused, unrevoked tokens (retaining them for audit) and inserts a new hashed token.
     */
    public function createToken(string $tokenHash, string $expiresAt): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->begin();
        try {
            $this->db->query(
                'UPDATE supplier_setup_tokens SET revoked_at = %s WHERE used_at IS NULL AND revoked_at IS NULL',
                $now
            );

            $this->db->query('INSERT INTO supplier_setup_tokens', [
                'token_hash' => $tokenHash,
                'expires_at' => $expiresAt,
                'used_at' => null,
                'used_by_user_id' => null,
                'revoked_at' => null,
                'created_at' => $now,
            ]);

            $insertId = $this->db->getInsertId();
            $this->db->commit();

            return $insertId;
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Finds a currently valid, unexpired, unused, unrevoked token by its SHA-256 hash.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveByHash(string $tokenHash): ?array
    {
        $now = date('Y-m-d H:i:s');
        $row = $this->db->query(
            'SELECT * FROM supplier_setup_tokens
             WHERE token_hash = %s
               AND used_at IS NULL
               AND revoked_at IS NULL
               AND expires_at > %s
             LIMIT 1',
            $tokenHash,
            $now
        )->fetch();

        return $row ? $row->toArray() : null;
    }

    /**
     * Permanently marks all active setup token(s) as used without deleting them.
     */
    public function markActiveTokensUsed(int $userId): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->query(
            'UPDATE supplier_setup_tokens
             SET used_at = %s, used_by_user_id = %i
             WHERE used_at IS NULL AND revoked_at IS NULL',
            $now,
            $userId
        );
    }
}
