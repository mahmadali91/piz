<?php
declare(strict_types=1);
namespace PIZ\V2;

use PDO;
use RuntimeException;

final class ShiftService
{
    private static function t(string $table): string
    {
        return V2_DB_PREFIX . $table;
    }

    public static function initialized(): bool
    {
        return (string) Database::fetchValue('SELECT svalue FROM ' . self::t('settings') . ' WHERE skey = "initialized"') === '1';
    }

    public static function setInitialized(bool $value): void
    {
        Database::query(
            'INSERT INTO ' . self::t('settings') . ' (skey, svalue) VALUES ("initialized", ?)
             ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)',
            [$value ? '1' : '0']
        );
    }

    public static function products(): array
    {
        return Database::fetchAll('SELECT * FROM ' . self::t('products') . ' ORDER BY active DESC, name ASC');
    }

    public static function startingMap(): array
    {
        $rows = Database::fetchAll('SELECT product_id, qty FROM ' . self::t('starting_stock'));
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['product_id']] = (int) $row['qty'];
        }
        return $map;
    }

    public static function currentShift(): ?array
    {
        return Database::fetch('SELECT * FROM ' . self::t('shifts') . ' WHERE status = "open" ORDER BY id DESC LIMIT 1');
    }

    public static function shift(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . self::t('shifts') . ' WHERE id = ?', [$id]);
    }

    public static function shifts(int $limit = 200): array
    {
        return Database::fetchAll('SELECT * FROM ' . self::t('shifts') . ' ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)));
    }

    public static function items(int $shiftId): array
    {
        $rows = Database::fetchAll('SELECT * FROM ' . self::t('shift_items') . ' WHERE shift_id = ? ORDER BY id ASC', [$shiftId]);
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['product_id']] = $row;
        }
        return $out;
    }

    public static function currentStockMap(): array
    {
        $current = self::currentShift();
        if ($current) {
            $map = [];
            foreach (Database::fetchAll('SELECT product_id, opening_qty FROM ' . self::t('shift_items') . ' WHERE shift_id = ?', [(int) $current['id']]) as $row) {
                $map[(int) $row['product_id']] = (int) $row['opening_qty'];
            }
            return $map;
        }
        $last = self::lastClosed();
        if ($last) {
            $map = [];
            foreach (Database::fetchAll('SELECT product_id, closing_qty FROM ' . self::t('shift_items') . ' WHERE shift_id = ?', [(int) $last['id']]) as $row) {
                $map[(int) $row['product_id']] = (int) $row['closing_qty'];
            }
            return $map;
        }
        return self::startingMap();
    }

    public static function shiftCount(): int
    {
        return (int) Database::fetchValue('SELECT COUNT(*) FROM ' . self::t('shifts'));
    }

    public static function closedCount(): int
    {
        return (int) Database::fetchValue('SELECT COUNT(*) FROM ' . self::t('shifts') . ' WHERE status = "closed"');
    }

    public static function lastClosed(): ?array
    {
        return Database::fetch('SELECT * FROM ' . self::t('shifts') . ' WHERE status = "closed" ORDER BY id DESC LIMIT 1');
    }

    public static function openingFor(int $shiftId): array
    {
        $previous = Database::fetch(
            'SELECT * FROM ' . self::t('shifts') . ' WHERE status = "closed" AND id < ? ORDER BY id DESC LIMIT 1',
            [$shiftId]
        );
        if ($previous) {
            $map = [];
            foreach (Database::fetchAll('SELECT product_id, closing_qty FROM ' . self::t('shift_items') . ' WHERE shift_id = ?', [(int) $previous['id']]) as $row) {
                $map[(int) $row['product_id']] = (int) $row['closing_qty'];
            }
            return $map;
        }
        return self::startingMap();
    }

    public static function openShift(int $userId): int
    {
        if (!self::initialized()) {
            throw new RuntimeException('Сначала заполните стартовые остатки.');
        }
        if (self::currentShift()) {
            throw new RuntimeException('Смена уже открыта.');
        }
        $previous = self::lastClosed();
        $opening = $previous ? self::openingFor(((int) $previous['id']) + 1) : self::startingMap();
        $products = Database::fetchAll('SELECT * FROM ' . self::t('products') . ' ORDER BY id ASC');
        if ($products === []) {
            throw new RuntimeException('В каталоге нет товаров.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::query(
                'INSERT INTO ' . self::t('shifts') . ' (number, status, opened_by, opened_at) VALUES (?, "open", ?, ?)',
                ['V2-' . date('Ymd-His'), $userId, now_v2()]
            );
            $shiftId = (int) $pdo->lastInsertId();
            foreach ($products as $product) {
                $pid = (int) $product['id'];
                $start = (int) ($opening[$pid] ?? 0);
                Database::query(
                    'INSERT INTO ' . self::t('shift_items') . '
                     (shift_id, product_id, name, sku, unit, opening_qty, income_qty, expense_qty, expense_comment, closing_qty, sold_qty, sale_price_kop, cost_price_kop, revenue_kop, cost_kop, expense_cost_kop, profit_kop)
                     VALUES (?, ?, ?, ?, ?, ?, 0, 0, "", ?, 0, ?, ?, 0, 0, 0, 0)',
                    [$shiftId, $pid, $product['name'], $product['sku'], $product['unit'], $start, $start,
                     (int) $product['sale_price_kop'], (int) $product['purchase_price_kop']]
                );
            }
            $pdo->commit();
            return $shiftId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    public static function saveStarting(array $qty): void
    {
        if (self::shiftCount() > 0) {
            throw new RuntimeException('Стартовые остатки уже зафиксированы в сменах.');
        }
        $products = Database::fetchAll('SELECT id FROM ' . self::t('products'));
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($products as $product) {
                $id = (int) $product['id'];
                $value = filter_var($qty[$id] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000000]]);
                if ($value === false) {
                    throw new RuntimeException('Некорректное количество.');
                }
                Database::query(
                    'INSERT INTO ' . self::t('starting_stock') . ' (product_id, qty) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE qty = VALUES(qty)',
                    [$id, (int) $value]
                );
            }
            self::setInitialized(true);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    private static function parseQty(mixed $value, int $default): int|false
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return $default;
        }
        if (!preg_match('/^\d+$/', $raw)) {
            return false;
        }
        $number = (int) $raw;
        return $number >= 0 && $number <= 100000000 ? $number : false;
    }

    /**
     * @param array<int, array{income?:mixed,expense?:mixed,comment?:mixed,closing?:mixed}> $input
     * @param bool $isEdit
     */
    public static function saveCounts(int $shiftId, array $input, int $userId, bool $isEdit): void
    {
        $shift = self::shift($shiftId);
        if (!$shift) {
            throw new RuntimeException('Смена не найдена.');
        }
        if (!$isEdit && $shift['status'] !== 'open') {
            throw new RuntimeException('Эта смена уже закрыта.');
        }
        if ($isEdit && $shift['status'] !== 'closed') {
            throw new RuntimeException('Редактировать можно только закрытую смену.');
        }
        $opening = self::openingFor($shiftId);
        self::ensureItems($shiftId);
        $products = Database::fetchAll('SELECT * FROM ' . self::t('products') . ' ORDER BY id ASC');
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($products as $product) {
                $pid = (int) $product['id'];
                $row = $input[$pid] ?? [];
                $openingQty = (int) ($opening[$pid] ?? 0);
                $income = self::parseQty($row['income'] ?? '', 0);
                $expense = self::parseQty($row['expense'] ?? '', 0);
                $closing = self::parseQty($row['closing'] ?? '', max(0, $openingQty + (int) $income - (int) $expense));
                if ($income === false || $expense === false || $closing === false) {
                    throw new RuntimeException('Все количества должны быть целыми неотрицательными числами.');
                }
                $sold = $openingQty + (int) $income - (int) $expense - (int) $closing;
                if ($sold < 0) {
                    throw new RuntimeException('По товару «' . $product['name'] . '» продажи получились отрицательными. Проверьте приход, расход и остаток.');
                }
                $comment = trim((string) ($row['comment'] ?? ''));
                if (mb_strlen($comment) > 255) {
                    $comment = mb_substr($comment, 0, 255);
                }
                $existingItem = Database::fetch('SELECT sale_price_kop, cost_price_kop FROM ' . self::t('shift_items') . ' WHERE shift_id = ? AND product_id = ? LIMIT 1', [$shiftId, $pid]);
                $sale = (int) ($existingItem['sale_price_kop'] ?? $product['sale_price_kop']);
                $cost = (int) ($existingItem['cost_price_kop'] ?? $product['purchase_price_kop']);
                $revenue = $sold * $sale;
                $costSold = $sold * $cost;
                $expenseCost = (int) $expense * $cost;
                $profit = $revenue - $costSold - $expenseCost;
                Database::query(
                    'UPDATE ' . self::t('shift_items') . '
                     SET opening_qty = ?, income_qty = ?, expense_qty = ?, expense_comment = ?, closing_qty = ?, sold_qty = ?,
                         sale_price_kop = ?, cost_price_kop = ?, revenue_kop = ?, cost_kop = ?, expense_cost_kop = ?, profit_kop = ?
                     WHERE shift_id = ? AND product_id = ?',
                    [$openingQty, (int) $income, (int) $expense, $comment, (int) $closing, $sold,
                     $sale, $cost, $revenue, $costSold, $expenseCost, $profit, $shiftId, $pid]
                );
            }
            self::recalcTotals($shiftId);
            if ($isEdit) {
                self::cascadeAfter($shiftId);
            } else {
                Database::query(
                    'UPDATE ' . self::t('shifts') . ' SET status = "closed", closed_by = ?, closed_at = ?, draft_json = NULL, draft_at = NULL WHERE id = ?',
                    [$userId, now_v2(), $shiftId]
                );
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    // ───────────── черновик и состав смены ─────────────

    /** @param array<int|string,array> $input */
    public static function saveDraft(int $shiftId, array $input): void
    {
        $clean = [];
        foreach ($input as $pid => $row) {
            if (!is_array($row)) {
                continue;
            }
            $clean[(int) $pid] = [
                'income' => mb_substr(trim((string) ($row['income'] ?? '')), 0, 9),
                'expense' => mb_substr(trim((string) ($row['expense'] ?? '')), 0, 9),
                'closing' => mb_substr(trim((string) ($row['closing'] ?? '')), 0, 9),
                'comment' => mb_substr(trim((string) ($row['comment'] ?? '')), 0, 255),
            ];
        }
        Database::query(
            'UPDATE ' . self::t('shifts') . ' SET draft_json = ?, draft_at = ? WHERE id = ? AND status = "open"',
            [json_encode($clean, JSON_UNESCAPED_UNICODE), now_v2(), $shiftId]
        );
    }

    /** @return array<int,array> */
    public static function draft(array $shift): array
    {
        $data = json_decode((string) ($shift['draft_json'] ?? ''), true);
        $out = [];
        if (is_array($data)) {
            foreach ($data as $pid => $row) {
                $out[(int) $pid] = is_array($row) ? $row : [];
            }
        }
        return $out;
    }

    public static function ensureItems(int $shiftId): void
    {
        $have = [];
        foreach (Database::fetchAll('SELECT product_id FROM ' . self::t('shift_items') . ' WHERE shift_id = ?', [$shiftId]) as $row) {
            $have[(int) $row['product_id']] = true;
        }
        $opening = self::openingFor($shiftId);
        foreach (Database::fetchAll('SELECT * FROM ' . self::t('products') . ' ORDER BY id ASC') as $product) {
            $pid = (int) $product['id'];
            if (isset($have[$pid])) {
                continue;
            }
            $start = (int) ($opening[$pid] ?? 0);
            Database::query(
                'INSERT INTO ' . self::t('shift_items') . '
                 (shift_id, product_id, name, sku, unit, opening_qty, income_qty, expense_qty, expense_comment, closing_qty, sold_qty, sale_price_kop, cost_price_kop, revenue_kop, cost_kop, expense_cost_kop, profit_kop)
                 VALUES (?, ?, ?, ?, ?, ?, 0, 0, "", ?, 0, ?, ?, 0, 0, 0, 0)',
                [$shiftId, $pid, $product['name'], $product['sku'], $product['unit'], $start, $start,
                 (int) $product['sale_price_kop'], (int) $product['purchase_price_kop']]
            );
        }
    }

    public static function itemsFull(int $shiftId): array
    {
        return self::items($shiftId);
    }

    public static function recentClosed(int $limit = 5): array
    {
        return array_slice(array_values(array_filter(self::shifts(100), static fn (array $s): bool => $s['status'] === 'closed')), 0, $limit);
    }

    public static function recalcTotals(int $shiftId): void
    {
        $sum = Database::fetch(
            'SELECT COALESCE(SUM(revenue_kop),0) revenue, COALESCE(SUM(cost_kop),0) cost,
                    COALESCE(SUM(expense_cost_kop),0) expense_cost, COALESCE(SUM(profit_kop),0) profit,
                    COALESCE(SUM(sold_qty),0) sold
             FROM ' . self::t('shift_items') . ' WHERE shift_id = ?',
            [$shiftId]
        );
        Database::query(
            'UPDATE ' . self::t('shifts') . ' SET total_revenue_kop = ?, total_cost_kop = ?, total_expense_kop = ?, total_profit_kop = ?, total_sold = ? WHERE id = ?',
            [(int) $sum['revenue'], (int) $sum['cost'], (int) $sum['expense_cost'], (int) $sum['profit'], (int) $sum['sold'], $shiftId]
        );
    }

    private static function cascadeAfter(int $shiftId): void
    {
        $shifts = Database::fetchAll('SELECT * FROM ' . self::t('shifts') . ' WHERE id > ? ORDER BY id ASC', [$shiftId]);
        foreach ($shifts as $shift) {
            $sid = (int) $shift['id'];
            $opening = self::openingFor($sid);
            $items = Database::fetchAll('SELECT * FROM ' . self::t('shift_items') . ' WHERE shift_id = ?', [$sid]);
            foreach ($items as $item) {
                $pid = (int) $item['product_id'];
                $openingQty = (int) ($opening[$pid] ?? 0);
                if ($shift['status'] === 'open') {
                    Database::query(
                        'UPDATE ' . self::t('shift_items') . ' SET opening_qty = ?, closing_qty = ?, sold_qty = 0, revenue_kop = 0, cost_kop = 0, expense_cost_kop = 0, profit_kop = 0 WHERE id = ?',
                        [$openingQty, $openingQty, (int) $item['id']]
                    );
                    continue;
                }
                $sold = $openingQty + (int) $item['income_qty'] - (int) $item['expense_qty'] - (int) $item['closing_qty'];
                if ($sold < 0) {
                    throw new RuntimeException('В смене №' . $sid . ' по товару «' . $item['name'] . '» продажи стали отрицательными.');
                }
                $sale = (int) $item['sale_price_kop'];
                $cost = (int) $item['cost_price_kop'];
                $revenue = $sold * $sale;
                $costSold = $sold * $cost;
                $expenseCost = (int) $item['expense_qty'] * $cost;
                $profit = $revenue - $costSold - $expenseCost;
                Database::query(
                    'UPDATE ' . self::t('shift_items') . ' SET opening_qty = ?, sold_qty = ?, revenue_kop = ?, cost_kop = ?, expense_cost_kop = ?, profit_kop = ? WHERE id = ?',
                    [$openingQty, $sold, $revenue, $costSold, $expenseCost, $profit, (int) $item['id']]
                );
            }
            self::recalcTotals($sid);
        }
    }

    public static function analytics(string $from, string $to, ?int $shiftId = null): array
    {
        $params = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $where = 's.status = "closed" AND s.closed_at >= ? AND s.closed_at <= ?';
        if ($shiftId !== null && $shiftId > 0) {
            $where .= ' AND s.id = ?';
            $params[] = $shiftId;
        }
        $rows = Database::fetchAll(
            'SELECT si.*, s.id shift_id, s.opened_at FROM ' . self::t('shift_items') . ' si
             JOIN ' . self::t('shifts') . ' s ON s.id = si.shift_id
             WHERE ' . $where . ' ORDER BY s.id ASC, si.id ASC',
            $params
        );
        $products = [];
        foreach ($rows as $row) {
            $pid = (int) $row['product_id'];
            if (!isset($products[$pid])) {
                $products[$pid] = [
                    'product_id' => $pid,
                    'name' => $row['name'],
                    'sku' => $row['sku'],
                    'unit' => $row['unit'],
                    'opening' => (int) $row['opening_qty'],
                    'income' => 0, 'expense' => 0, 'sold' => 0,
                    'revenue' => 0, 'cost' => 0, 'expense_cost' => 0, 'profit' => 0,
                ];
            }
            $products[$pid]['income'] += (int) $row['income_qty'];
            $products[$pid]['expense'] += (int) $row['expense_qty'];
            $products[$pid]['sold'] += (int) $row['sold_qty'];
            $products[$pid]['revenue'] += (int) $row['revenue_kop'];
            $products[$pid]['cost'] += (int) $row['cost_kop'];
            $products[$pid]['expense_cost'] += (int) $row['expense_cost_kop'];
            $products[$pid]['profit'] += (int) $row['profit_kop'];
        }
        usort($products, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        $totals = ['opening' => 0, 'income' => 0, 'expense' => 0, 'sold' => 0, 'revenue' => 0, 'cost' => 0, 'expense_cost' => 0, 'profit' => 0];
        foreach ($products as $row) {
            foreach ($totals as $key => $_) {
                $totals[$key] += (int) $row[$key];
            }
        }
        return ['products' => $products, 'totals' => $totals];
    }
}
