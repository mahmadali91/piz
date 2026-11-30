<?php
declare(strict_types=1);

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function v3_url(string $path = ''): string
{
    return V3_BASE . '/' . ltrim($path, '/');
}

function v3_asset(string $path): string
{
    return V3_BASE . '/assets/' . ltrim($path, '/');
}

function photo_url(?string $path): string
{
    if (!$path) {
        return '';
    }
    return '/' . ltrim($path, '/');
}

function redirect_v3(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : v3_url($path)), true, 303);
    exit;
}

function now_v3(): string
{
    return date('Y-m-d H:i:s');
}

function money_v3(int $kop): string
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
    $_SESSION['v3_flash'][] = ['type' => $type, 'message' => $message];
}

function flashes(): array
{
    $items = $_SESSION['v3_flash'] ?? [];
    unset($_SESSION['v3_flash']);
    return $items;
}

function csrf_token(): string
{
    if (empty($_SESSION['v3_csrf'])) {
        $_SESSION['v3_csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['v3_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf_v3(): void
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

function icon_v3(string $name, string $class = 'icon'): string
{
    return '<svg class="' . h($class) . '" aria-hidden="true" focusable="false"><use href="#i-' . h($name) . '"></use></svg>';
}

function active_class_v3(string $uri, string $prefix): string
{
    $path = parse_url($uri, PHP_URL_PATH) ?: '';
    if ($prefix === '/v3/') {
        return rtrim($path, '/') === '/v3' ? 'is-active' : '';
    }
    return str_starts_with($path, $prefix) ? 'is-active' : '';
}

function v3_kop(mixed $value): ?int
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

function v3_kop_input(?int $kop): string
{
    $kop = (int) $kop;
    return rtrim(rtrim(number_format($kop / 100, 2, '.', ''), '0'), '.');
}

function v3_csv_safe(mixed $value): string
{
    $string = (string) $value;
    return preg_match('/^[=+\-@\t\r]/', $string) === 1 ? "'" . $string : $string;
}
