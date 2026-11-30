<?php
declare(strict_types=1);
namespace PIZ\V2;

final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $id = (int) ($_SESSION['v2_user_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $user = Database::fetch('SELECT * FROM ' . V2_DB_PREFIX . 'users WHERE id = ? AND active = 1 LIMIT 1', [$id]);
        self::$user = $user ?: null;
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'admin';
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['v2_user_id'] = (int) $user['id'];
        unset($_SESSION['v2_csrf']);
        self::$user = null;
        self::$loaded = false;
    }

    public static function attempt(string $login, string $password): ?array
    {
        $login = mb_strtolower(trim($login));
        if ($login === '' || $password === '') {
            return null;
        }
        $user = Database::fetch('SELECT * FROM ' . V2_DB_PREFIX . 'users WHERE login = ? AND active = 1 LIMIT 1', [$login]);
        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            return null;
        }
        return $user;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $p['path'],
                'domain' => $p['domain'],
                'secure' => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        self::$user = null;
        self::$loaded = true;
    }

    public static function requireLogin(): void
    {
        if (self::check()) {
            return;
        }
        if (is_json_request()) {
            json_response(['ok' => false, 'error' => 'Требуется вход.'], 401);
        }
        $_SESSION['v2_intended'] = $_SERVER['REQUEST_URI'] ?? v2_url('');
        redirect_v2('login');
    }

    public static function requireAdmin(): void
    {
        self::requireLogin();
        if (!self::isAdmin()) {
            http_response_code(403);
            exit('Доступ только для администратора.');
        }
    }
}
