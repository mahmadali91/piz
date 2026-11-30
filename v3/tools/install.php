<?php
declare(strict_types=1);

/**
 * Установка/обновление v3.
 *   php8.2 v3/tools/install.php            — таблицы v3_* + первичное копирование пользователей и товаров из v1
 *   php8.2 v3/tools/install.php --resync   — подтянуть из v1 новые/изменённые товары, цены, пользователей
 *                                            (только пока нет ни одной смены v3)
 * Таблицы v1 (users, products, …) только читаются.
 */

require __DIR__ . '/../src/bootstrap.php';

use PIZ\V3\Database;

$pdo = Database::pdo();
$prefix = V3_DB_PREFIX;
$resync = in_array('--resync', $argv ?? [], true);

$schema = (string) file_get_contents(__DIR__ . '/../database/schema.sql');
$schema = str_replace('v3_', $prefix, $schema);
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) as $statement) {
    $statement = trim($statement);
    if ($statement !== '') {
        $pdo->exec($statement);
    }
}
echo "schema ok ({$prefix}*)\n";

$hasLegacy = (bool) $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn() && (bool) $pdo->query("SHOW TABLES LIKE 'products'")->fetchColumn();
$shiftCount = (int) Database::fetchValue('SELECT COUNT(*) FROM ' . $prefix . 'shifts');

if ($hasLegacy && ($resync ? $shiftCount === 0 : true)) {
    // ── пользователи ──
    $existing = [];
    foreach (Database::fetchAll('SELECT id FROM ' . $prefix . 'users') as $r) {
        $existing[(int) $r['id']] = true;
    }
    $added = $updated = 0;
    foreach (Database::fetchAll('SELECT id, login, name, email, password_hash, role, active, created_at FROM users ORDER BY id') as $u) {
        $role = ($u['role'] ?? '') === 'admin' ? 'admin' : 'seller';
        if (isset($existing[(int) $u['id']])) {
            if ($resync) {
                Database::query(
                    'UPDATE ' . $prefix . 'users SET login = ?, name = ?, email = ?, password_hash = ?, role = ?, active = ? WHERE id = ?',
                    [$u['login'], $u['name'], $u['email'], $u['password_hash'], $role, (int) $u['active'], (int) $u['id']]
                );
                $updated++;
            }
            continue;
        }
        Database::query(
            'INSERT INTO ' . $prefix . 'users (id, login, name, email, password_hash, role, active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [(int) $u['id'], $u['login'], $u['name'], $u['email'], $u['password_hash'], $role, (int) $u['active'], $u['created_at'] ?? date('Y-m-d H:i:s')]
        );
        $added++;
    }
    echo "users: +{$added}, updated {$updated}\n";

    // ── товары и цены ──
    $bySource = [];
    foreach (Database::fetchAll('SELECT id, source_id FROM ' . $prefix . 'products WHERE source_id IS NOT NULL') as $r) {
        $bySource[(int) $r['source_id']] = (int) $r['id'];
    }
    $added = $updated = 0;
    foreach (Database::fetchAll('SELECT id, sku, name, category, purchase_price_kop, sale_price_kop, unit, photo, active, stock_qty, created_at FROM products ORDER BY id') as $p) {
        $sid = (int) $p['id'];
        if (isset($bySource[$sid])) {
            if ($resync) {
                Database::query(
                    'UPDATE ' . $prefix . 'products SET sku = ?, name = ?, category = ?, purchase_price_kop = ?, sale_price_kop = ?, unit = ?, photo = ?, active = ?, legacy_qty = ? WHERE id = ?',
                    [$p['sku'], $p['name'], $p['category'], (int) $p['purchase_price_kop'], (int) $p['sale_price_kop'], $p['unit'], $p['photo'], (int) $p['active'], (int) $p['stock_qty'], $bySource[$sid]]
                );
                $updated++;
            }
            continue;
        }
        Database::query(
            'INSERT INTO ' . $prefix . 'products (source_id, sku, name, category, purchase_price_kop, sale_price_kop, unit, photo, active, legacy_qty, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$sid, $p['sku'], $p['name'], $p['category'], (int) $p['purchase_price_kop'], (int) $p['sale_price_kop'], $p['unit'], $p['photo'], (int) $p['active'], (int) $p['stock_qty'], $p['created_at'] ?? date('Y-m-d H:i:s')]
        );
        $added++;
    }
    echo "products: +{$added}, updated {$updated}\n";
} elseif ($resync) {
    echo "resync пропущен: смены уже созданы — справочник v3 теперь ведётся отдельно.\n";
}

Database::query('INSERT IGNORE INTO ' . $prefix . 'settings (skey, svalue) VALUES ("initialized", "0")');
Database::query('INSERT IGNORE INTO ' . $prefix . 'settings (skey, svalue) VALUES ("store_name", "КИОСК ДОНЕР")');
echo "v3 installed\n";
