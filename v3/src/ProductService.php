<?php
declare(strict_types=1);
namespace PIZ\V3;

use RuntimeException;

final class ProductService
{
    private static function t(string $table): string
    {
        return V3_DB_PREFIX . $table;
    }

    public static function all(): array
    {
        return Database::fetchAll('SELECT * FROM ' . self::t('products') . ' ORDER BY active DESC, name ASC');
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . self::t('products') . ' WHERE id = ?', [$id]);
    }

    public static function categories(): array
    {
        $rows = Database::fetchAll('SELECT DISTINCT category FROM ' . self::t('products') . ' ORDER BY category ASC');
        return array_values(array_filter(array_map(static fn (array $r): string => (string) $r['category'], $rows)));
    }

    public static function create(array $data, int $userId): int
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::query(
                'INSERT INTO ' . self::t('products') . ' (sku, name, category, purchase_price_kop, sale_price_kop, unit, low_stock, photo, active, legacy_qty, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 0, ?)',
                [$data['sku'] ?: null, $data['name'], $data['category'], (int) $data['purchase_price_kop'],
                 (int) $data['sale_price_kop'], $data['unit'], (int) $data['low_stock'], $data['photo'] ?? null, now_v3()]
            );
            $id = (int) $pdo->lastInsertId();
            if (empty($data['sku'])) {
                Database::query('UPDATE ' . self::t('products') . ' SET sku = ? WHERE id = ?', ['P' . str_pad((string) $id, 4, '0', STR_PAD_LEFT), $id]);
            }
            self::recordPrice($id, 0, 0, (int) $data['purchase_price_kop'], (int) $data['sale_price_kop'], $userId, 'Создание товара');
            $pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    public static function update(array $data, int $userId): void
    {
        $old = self::find((int) $data['id']);
        if (!$old) {
            throw new RuntimeException('Товар не найден.');
        }
        $newPurchase = (int) $data['purchase_price_kop'];
        $newSale = (int) $data['sale_price_kop'];
        $oldPurchase = (int) $old['purchase_price_kop'];
        $oldSale = (int) $old['sale_price_kop'];
        Database::query(
            'UPDATE ' . self::t('products') . ' SET name = ?, sku = ?, category = ?, purchase_price_kop = ?, sale_price_kop = ?, unit = ?, low_stock = ?, photo = ?, updated_at = ? WHERE id = ?',
            [$data['name'], $data['sku'] ?: $old['sku'], $data['category'], $newPurchase, $newSale, $data['unit'], (int) $data['low_stock'], $data['photo'] ?? $old['photo'], now_v3(), (int) $data['id']]
        );
        if ($newPurchase !== $oldPurchase || $newSale !== $oldSale) {
            self::recordPrice((int) $data['id'], $oldPurchase, $oldSale, $newPurchase, $newSale, $userId, 'Изменение товара');
        }
    }

    public static function setActive(int $id, bool $active): void
    {
        Database::query('UPDATE ' . self::t('products') . ' SET active = ?, updated_at = ? WHERE id = ?', [$active ? 1 : 0, now_v3(), $id]);
    }

    public static function updatePricesMany(array $ids, string $target, string $mode, float $value, int $userId): int
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll('SELECT * FROM ' . self::t('products') . ' WHERE id IN (' . $in . ')', $ids);
        $changed = 0;
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($rows as $row) {
                $oldSale = (int) $row['sale_price_kop'];
                $oldPurchase = (int) $row['purchase_price_kop'];
                $newSale = $oldSale;
                $newPurchase = $oldPurchase;
                if ($target === 'sale' || $target === 'both') {
                    $newSale = self::applyMode($oldSale, $mode, $value);
                }
                if ($target === 'purchase' || $target === 'both') {
                    $newPurchase = self::applyMode($oldPurchase, $mode, $value);
                }
                if ($newSale === $oldSale && $newPurchase === $oldPurchase) {
                    continue;
                }
                Database::query('UPDATE ' . self::t('products') . ' SET purchase_price_kop = ?, sale_price_kop = ?, updated_at = ? WHERE id = ?', [$newPurchase, $newSale, now_v3(), (int) $row['id']]);
                self::recordPrice((int) $row['id'], $oldPurchase, $oldSale, $newPurchase, $newSale, $userId, 'Массовое изменение цен');
                $changed++;
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
        return $changed;
    }

    private static function applyMode(int $current, string $mode, float $value): int
    {
        return match ($mode) {
            'percent' => (int) round($current * (1 + $value / 100)),
            'amount' => (int) round($current + $value * 100),
            'set' => (int) round($value * 100),
            default => $current,
        };
    }

    public static function recordPrice(int $productId, int $oldPurchase, int $oldSale, int $newPurchase, int $newSale, int $userId, string $comment): void
    {
        if ($oldPurchase === $newPurchase && $oldSale === $newSale) {
            return;
        }
        Database::query(
            'INSERT INTO ' . self::t('price_history') . ' (product_id, old_purchase_kop, new_purchase_kop, old_sale_kop, new_sale_kop, comment, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$productId, max(0, $oldPurchase), max(0, $newPurchase), max(0, $oldSale), max(0, $newSale), $comment, $userId, now_v3()]
        );
    }

    public static function priceHistory(int $productId): array
    {
        return Database::fetchAll(
            'SELECT h.*, u.name AS user_name FROM ' . self::t('price_history') . ' h
             LEFT JOIN ' . self::t('users') . ' u ON u.id = h.user_id
             WHERE h.product_id = ? ORDER BY h.id DESC LIMIT 50',
            [$productId]
        );
    }

    public static function importCsv(string $path, bool $updatePrices, int $userId): array
    {
        $handle = fopen($path, 'rb');
        if (!$handle) {
            throw new RuntimeException('Не удалось открыть файл.');
        }
        $rows = [];
        while (($row = fgetcsv($handle, 0, ';', '"', '\\')) !== false) {
            $row = array_map(static fn ($v) => trim((string) $v), $row);
            if (array_filter($row) === []) {
                continue;
            }
            $rows[] = $row;
        }
        fclose($handle);
        if ($rows === []) {
            throw new RuntimeException('Файл пуст.');
        }
        $map = self::mapHeader(array_shift($rows));
        $added = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        foreach ($rows as $index => $row) {
            $name = trim((string) ($row[$map['name']] ?? ''));
            if ($name === '') {
                $skipped++;
                continue;
            }
            $sale = v3_kop($row[$map['sale']] ?? null);
            if ($sale === null || $sale < 0) {
                $errors[] = 'Строка ' . ($index + 2) . ': некорректная цена продажи.';
                $skipped++;
                continue;
            }
            $purchase = isset($map['purchase']) ? v3_kop($row[$map['purchase']] ?? null) : null;
            if ($purchase === null) {
                $purchase = 0;
            }
            if ($purchase < 0) {
                $purchase = 0;
            }
            $category = trim((string) ($row[$map['category'] ?? $map['name']] ?? '')) !== '' ? trim((string) ($row[$map['category'] ?? $map['name']] ?? '')) : 'Без категории';
            $sku = trim((string) ($row[$map['sku'] ?? ''] ?? ''));
            $unit = trim((string) ($row[$map['unit'] ?? ''] ?? ''));
            if ($unit === '') { $unit = 'шт'; }
            $low = 3;
            if (isset($map['low'])) {
                $raw = trim((string) ($row[$map['low']] ?? ''));
                if ($raw !== '' && ctype_digit($raw)) { $low = (int) $raw; }
            }
            $existing = null;
            if ($sku !== '') {
                $existing = Database::fetch('SELECT * FROM ' . self::t('products') . ' WHERE sku = ? LIMIT 1', [$sku]);
            }
            $existing = $existing ?: Database::fetch('SELECT * FROM ' . self::t('products') . ' WHERE name = ? LIMIT 1', [$name]);
            if ($existing) {
                if ($updatePrices) {
                    Database::query('UPDATE ' . self::t('products') . ' SET purchase_price_kop = ?, sale_price_kop = ?, updated_at = ? WHERE id = ?', [$purchase, $sale, now_v3(), (int) $existing['id']]);
                    self::recordPrice((int) $existing['id'], (int) $existing['purchase_price_kop'], (int) $existing['sale_price_kop'], (int) $purchase, (int) $sale, $userId, 'Импорт CSV');
                }
                $updated++;
            } else {
                self::create([
                    'sku' => $sku, 'name' => $name, 'category' => $category,
                    'purchase_price_kop' => $purchase, 'sale_price_kop' => $sale,
                    'unit' => $unit, 'low_stock' => $low, 'photo' => null,
                ], $userId);
                $added++;
            }
        }
        return ['added' => $added, 'updated' => $updated, 'skipped' => $skipped, 'errors' => $errors];
    }

    private static function mapHeader(array $row): array
    {
        $map = [];
        foreach ($row as $index => $header) {
            $h = mb_strtolower(trim((string) $header));
            $map['name'] ??= $h === 'наименование' || $h === 'name' ? $index : null;
            $map['sku'] ??= str_contains($h, 'артикул') || $h === 'sku' ? $index : null;
            $map['purchase'] ??= str_contains($h, 'закуп') || $h === 'purchase' ? $index : null;
            $map['sale'] ??= str_contains($h, 'продаж') || str_contains($h, 'цена') || $h === 'sale' || $h === 'price' ? $index : null;
            $map['low'] ??= str_contains($h, 'мин') || $h === 'low' ? $index : null;
            $map['stock'] ??= str_contains($h, 'остаток') || $h === 'stock' ? $index : null;
            $map['category'] ??= $h === 'категория' || $h === 'category' ? $index : null;
            $map['unit'] ??= $h === 'ед.' || $h === 'ед' || str_contains($h, 'единиц') || $h === 'unit' ? $index : null;
        }
        $map['name'] ??= 0;
        $map['sale'] ??= 2;
        return $map;
    }
}
