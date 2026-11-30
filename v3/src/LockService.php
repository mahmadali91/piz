<?php
declare(strict_types=1);
namespace PIZ\V3;

use RuntimeException;

/**
 * Блокировка отчётности на время правки старой смены.
 * Живёт, пока админ держит страницу (heartbeat каждые 30 с), TTL — 5 минут.
 */
final class LockService
{
    public const TTL = 300;
    public const MESSAGE = 'В данный момент администратор корректирует отчетность. Пожалуйста, подождите несколько минут.';

    private static function t(): string
    {
        return V3_DB_PREFIX . 'locks';
    }

    public static function active(): ?array
    {
        Database::query('DELETE FROM ' . self::t() . ' WHERE id = 1 AND expires_at <= ?', [now_v3()]);
        return Database::fetch('SELECT * FROM ' . self::t() . ' WHERE id = 1');
    }

    public static function acquire(int $shiftId, array $admin): void
    {
        $lock = self::active();
        if ($lock && (int) $lock['admin_id'] !== (int) $admin['id']) {
            throw new RuntimeException('Отчётность уже правит ' . ($lock['admin_name'] ?: 'другой администратор') . '. Дождитесь завершения или снимите блокировку.');
        }
        Database::query(
            'INSERT INTO ' . self::t() . ' (id, shift_id, admin_id, admin_name, expires_at, created_at) VALUES (1, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE shift_id = VALUES(shift_id), admin_id = VALUES(admin_id), admin_name = VALUES(admin_name), expires_at = VALUES(expires_at), created_at = VALUES(created_at)',
            [$shiftId, (int) $admin['id'], (string) $admin['name'], date('Y-m-d H:i:s', time() + self::TTL), now_v3()]
        );
    }

    /** Продлить блокировку; false — блокировка потеряна (истекла/снята/перехвачена). */
    public static function heartbeat(int $adminId): bool
    {
        $lock = self::active();
        if (!$lock || (int) $lock['admin_id'] !== $adminId) {
            return false;
        }
        Database::query('UPDATE ' . self::t() . ' SET expires_at = ? WHERE id = 1', [date('Y-m-d H:i:s', time() + self::TTL)]);
        return true;
    }

    public static function holds(int $adminId, int $shiftId): bool
    {
        $lock = self::active();
        return $lock !== null && (int) $lock['admin_id'] === $adminId && (int) $lock['shift_id'] === $shiftId;
    }

    public static function release(): void
    {
        Database::query('DELETE FROM ' . self::t() . ' WHERE id = 1');
    }
}
