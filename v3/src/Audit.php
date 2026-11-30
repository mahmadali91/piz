<?php
declare(strict_types=1);
namespace PIZ\V3;

final class Audit
{
    public static function log(?int $userId, string $action, string $details = ''): void
    {
        Database::query(
            'INSERT INTO ' . V3_DB_PREFIX . 'audit (user_id, action, details, created_at) VALUES (?, ?, ?, ?)',
            [$userId, mb_substr($action, 0, 80), mb_substr($details, 0, 2000), now_v3()]
        );
    }
}
