<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use PIZ\V2\Database;

$pdo = Database::pdo();

function v2_column_exists(PDO $pdo, string $table, string $column): bool {
    foreach ($pdo->query('SHOW COLUMNS FROM `' . $table . '`') as $row) {
        if (($row['Field'] ?? '') === $column) {
            return true;
        }
    }
    return false;
}

$schema = file_get_contents(__DIR__ . '/../database/schema.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $schema) as $statement) {
    $statement = trim($statement);
    if ($statement !== '') {
        $pdo->exec($statement);
    }
}

$userCount = (int) Database::fetchValue('SELECT COUNT(*) FROM v2_users');
if ($userCount === 0) {
    $oldUsers = Database::fetchAll('SELECT id, login, name, email, password_hash, role, active, created_at FROM users ORDER BY id');
    foreach ($oldUsers as $u) {
        $role = ($u['role'] ?? '') === 'admin' ? 'admin' : 'seller';
        Database::query(
            'INSERT INTO v2_users (id, login, name, email, password_hash, role, active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [(int) $u['id'], $u['login'], $u['name'], $u['email'], $u['password_hash'], $role, (int) $u['active'], $u['created_at'] ?? now_v2()]
        );
    }
    echo "users copied: " . count($oldUsers) . "\n";
}

$productCount = (int) Database::fetchValue('SELECT COUNT(*) FROM v2_products');
if ($productCount === 0) {
    $oldProducts = Database::fetchAll('SELECT id, sku, name, category, purchase_price_kop, sale_price_kop, unit, photo, active, stock_qty, created_at FROM products ORDER BY id');
    foreach ($oldProducts as $p) {
        Database::query(
            'INSERT INTO v2_products (source_id, sku, name, category, purchase_price_kop, sale_price_kop, unit, photo, active, legacy_qty, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [(int) $p['id'], $p['sku'], $p['name'], $p['category'], (int) $p['purchase_price_kop'], (int) $p['sale_price_kop'], $p['unit'], $p['photo'], (int) $p['active'], (int) $p['stock_qty'], $p['created_at'] ?? now_v2()]
        );
    }
    echo "products copied: " . count($oldProducts) . "\n";
}

// Миграция существующей базы: минимальный остаток у товаров.
if (!v2_column_exists($pdo, 'v2_products', 'low_stock')) {
    $pdo->exec('ALTER TABLE v2_products ADD COLUMN low_stock INT NOT NULL DEFAULT 3 AFTER unit');
    echo "migration: v2_products.low_stock added\n";
}
foreach ([
    'v2_shifts' => [
        'draft_json' => 'TEXT NULL',
        'draft_at' => 'DATETIME NULL',
        'edited_by' => 'INT UNSIGNED NULL',
        'edited_at' => 'DATETIME NULL',
    ],
    'v2_locks' => [
        'admin_name' => 'VARCHAR(120) NULL',
    ],
] as $table => $columns) {
    foreach ($columns as $col => $def) {
        if (!v2_column_exists($pdo, $table, $col)) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN {$col} {$def}");
            echo "migration: {$table}.{$col} added\n";
        }
    }
}

Database::query('INSERT IGNORE INTO v2_settings (skey, svalue) VALUES ("initialized", "0")');
Database::query('INSERT IGNORE INTO v2_settings (skey, svalue) VALUES ("store_name", "КИОСК ДОНЕР")');
echo "v2 installed\n";
