<?php
declare(strict_types=1);

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function v2_url(string $path = ''): string
{
    return V2_BASE . '/' . ltrim($path, '/');
}

function v2_asset(string $path): string
{
    return V2_BASE . '/assets/' . ltrim($path, '/');
}

function photo_url(?string $path): string
{
    if (!$path) {
        return '';
    }
    return '/' . ltrim($path, '/');
}

function redirect_v2(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : v2_url($path)), true, 303);
    exit;
}

function now_v2(): string
{
    return date('Y-m-d H:i:s');
}

function money_v2(int $kop): string
{
    return number_format($kop / 100, 2, ',', ' ') . ' ₽';
}

function money_input(int $kop): string
{
    return number_format($kop / 100, 2, ',', '');
}

function qty_int(mixed $value): int
{
    return max(0, (int) $value);
}

function flash(string $type, string $message): void
{
    $_SESSION['v2_flash'][] = ['type' => $type, 'message' => $message];
}

function flashes(): array
{
    $items = $_SESSION['v2_flash'] ?? [];
    unset($_SESSION['v2_flash']);
    return $items;
}

function csrf_token(): string
{
    if (empty($_SESSION['v2_csrf'])) {
        $_SESSION['v2_csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['v2_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf_v2(): void
{
    $sent = $_POST['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || $sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Сессия истекла. Обновите страницу.');
    }
}

function is_json_request(): bool
{
    return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function icon_v2(string $name, string $class = 'icon'): string
{
    return '<svg class="' . h($class) . '" aria-hidden="true" focusable="false"><use href="#i-' . h($name) . '"></use></svg>';
}

function lock_active(): ?array
{
    try {
        $row = PIZ\V2\Database::fetch('SELECT * FROM ' . V2_DB_PREFIX . 'locks WHERE id = 1 AND expires_at > ?', [now_v2()]);
        if (!$row) {
            PIZ\V2\Database::query('DELETE FROM ' . V2_DB_PREFIX . 'locks WHERE id = 1 AND expires_at <= ?', [now_v2()]);
            return null;
        }
        return $row;
    } catch (Throwable) {
        return null;
    }
}

function lock_message(): string
{
    return 'В данный момент администратор корректирует отчетность. Пожалуйста, подождите несколько минут.';
}

function acquire_edit_lock(int $shiftId, array $admin): void
{
    $lock = lock_active();
    if ($lock && (int) $lock['admin_id'] !== (int) $admin['id']) {
        throw new RuntimeException('Отчётность уже правит ' . ($lock['admin_name'] ?: 'другой администратор') . '. Дождитесь завершения.');
    }
    $expires = date('Y-m-d H:i:s', time() + 300);
    PIZ\V2\Database::query(
        'INSERT INTO ' . V2_DB_PREFIX . 'locks (id, shift_id, admin_id, admin_name, expires_at, created_at) VALUES (1, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE shift_id = VALUES(shift_id), admin_id = VALUES(admin_id), admin_name = VALUES(admin_name), expires_at = VALUES(expires_at), created_at = VALUES(created_at)',
        [$shiftId, (int) $admin['id'], (string) $admin['name'], $expires, now_v2()]
    );
}

function lock_heartbeat(int $adminId): bool
{
    $lock = lock_active();
    if (!$lock || (int) $lock['admin_id'] !== $adminId) {
        return false;
    }
    PIZ\V2\Database::query('UPDATE ' . V2_DB_PREFIX . 'locks SET expires_at = ? WHERE id = 1', [date('Y-m-d H:i:s', time() + 300)]);
    return true;
}

function lock_holds(int $adminId, int $shiftId): bool
{
    $lock = lock_active();
    return $lock !== null && (int) $lock['admin_id'] === $adminId && (int) $lock['shift_id'] === $shiftId;
}

function release_edit_lock(): void
{
    PIZ\V2\Database::query('DELETE FROM ' . V2_DB_PREFIX . 'locks WHERE id = 1');
}
function active_class_v2(string $uri, string $prefix): string
{
    $path = parse_url($uri, PHP_URL_PATH) ?: '';
    if ($prefix === '/v2/') {
        return rtrim($path, '/') === '/v2' ? 'is-active' : '';
    }
    return str_starts_with($path, $prefix) ? 'is-active' : '';
}

function v2_kop(mixed $value): ?int
{
    if ($value === null) {
        return null;
    }
    if (is_int($value) || is_float($value)) {
        return (int) round($value * 100);
    }
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }
    $value = str_replace(["\xC2\xA0", "\xE2\x80\xAF", ' '], '', $value);
    $value = str_replace(',', '.', $value);
    if (!preg_match('/^-?\d+(\.\d{1,4})?$/', $value)) {
        return null;
    }
    return (int) round((float) $value * 100);
}

function v2_kop_input(?int $kop): string
{
    $kop = (int) $kop;
    return rtrim(rtrim(number_format($kop / 100, 2, '.', ''), '0'), '.');
}

function v2_csv_safe(mixed $value): string
{
    $string = (string) $value;
    return preg_match('/^[=+\-@\t\r]/', $string) === 1 ? "'" . $string : $string;
}
