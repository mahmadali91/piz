<?php
declare(strict_types=1);
namespace PIZ\V3;

use PIZ\V3\Domain\Calc;
use RuntimeException;
use Throwable;

final class ShiftService
{
    private static function t(string $table): string
    {
        return V3_DB_PREFIX . $table;
    }

    // ───────────── справочные выборки ─────────────

    public static function initialized(): bool
    {
        return (string) Database::fetchValue('SELECT svalue FROM ' . self::t('settings') . ' WHERE skey = "initialized"') === '1';
    }

    public static function products(): array
    {
        return Database::fetchAll('SELECT * FROM ' . self::t('products') . ' ORDER BY active DESC, name ASC');
    }

    /** @return array<int,int> */
    public static function startingMap(): array
    {
        $map = [];
        foreach (Database::fetchAll('SELECT product_id, qty FROM ' . self::t('starting_stock')) as $row) {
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

    public static function shiftCount(): int
    {
        return (int) Database::fetchValue('SELECT COUNT(*) FROM ' . self::t('shifts'));
    }

    public static function lastClosed(): ?array
    {
        return Database::fetch('SELECT * FROM ' . self::t('shifts') . ' WHERE status = "closed" ORDER BY id DESC LIMIT 1');
    }

    /** Строки смены вместе с категорией/фото товара, по категориям и названиям. */
    public static function itemsFull(int $shiftId): array
    {
        return Database::fetchAll(
            'SELECT si.*, COALESCE(p.category, "Без категории") category, p.photo photo, COALESCE(p.active, 0) product_active
             FROM ' . self::t('shift_items') . ' si LEFT JOIN ' . self::t('products') . ' p ON p.id = si.product_id
             WHERE si.shift_id = ? ORDER BY category ASC, si.name ASC',
            [$shiftId]
        );
    }

    /** Текущие остатки по товарам (для списка товаров): открытая смена → её входящие; иначе закрывающие последней. */
    public static function currentStockMap(): array
    {
        return self::carryNow();
    }

    /** Остатки «на сейчас» = результат цепочки по всем закрытым сменам. */
    public static function carryNow(): array
    {
        $shifts = self::loadChain(0, null);
        $closed = array_values(array_filter($shifts, static fn (array $s): bool => $s['status'] === 'closed'));
        return Calc::chain(self::startingMap(), $closed)['carry'];
    }

    // ───────────── инициализация ─────────────

    public static function saveStarting(array $qty): void
    {
        if (self::shiftCount() > 0) {
            throw new RuntimeException('Стартовые остатки уже зафиксированы: смены созданы.');
        }
        $products = Database::fetchAll('SELECT id, name FROM ' . self::t('products'));
        $errors = [];
        $values = [];
        foreach ($products as $product) {
            $id = (int) $product['id'];
            $value = Calc::parseQty($qty[$id] ?? '', 0);
            if ($value === null) {
                $errors[] = '«' . $product['name'] . '»: нужно целое число от 0.';
                continue;
            }
            $values[$id] = $value;
        }
        if ($errors !== []) {
            throw new ShiftException('Проверьте стартовые остатки.', $errors);
        }
        self::tx(static function () use ($values): void {
            foreach ($values as $id => $value) {
                Database::query(
                    'INSERT INTO ' . self::t('starting_stock') . ' (product_id, qty) VALUES (?, ?) ON DUPLICATE KEY UPDATE qty = VALUES(qty)',
                    [$id, $value]
                );
            }
            Database::query(
                'INSERT INTO ' . self::t('settings') . ' (skey, svalue) VALUES ("initialized", "1") ON DUPLICATE KEY UPDATE svalue = "1"'
            );
        });
    }

    // ───────────── смена: открытие ─────────────

    public static function openShift(int $userId): int
    {
        if (!self::initialized()) {
            throw new RuntimeException('Сначала заполните стартовые остатки.');
        }
        return self::tx(static function () use ($userId): int {
            if (self::currentShift()) {
                throw new RuntimeException('Смена уже открыта.');
            }
            $carry = self::carryNow();
            $number = (int) Database::fetchValue('SELECT COALESCE(MAX(number), 0) FROM ' . self::t('shifts')) + 1;
            Database::query(
                'INSERT INTO ' . self::t('shifts') . ' (number, status, opened_by, opened_at) VALUES (?, "open", ?, ?)',
                [$number, $userId, now_v3()]
            );
            $shiftId = (int) Database::pdo()->lastInsertId();
            self::fillMissingItems($shiftId, $carry);
            return $shiftId;
        });
    }

    /** Добавляет в открытую смену строки товаров, которых там ещё нет (новые товары каталога). */
    public static function ensureItems(int $shiftId): void
    {
        $shift = self::shift($shiftId);
        if (!$shift || $shift['status'] !== 'open') {
            return;
        }
        self::fillMissingItems($shiftId, self::carryNow());
    }

    private static function fillMissingItems(int $shiftId, array $carry): void
    {
        $have = [];
        foreach (Database::fetchAll('SELECT product_id FROM ' . self::t('shift_items') . ' WHERE shift_id = ?', [$shiftId]) as $row) {
            $have[(int) $row['product_id']] = true;
        }
        foreach (Database::fetchAll('SELECT * FROM ' . self::t('products') . ' ORDER BY id ASC') as $product) {
            $pid = (int) $product['id'];
            $opening = (int) ($carry[$pid] ?? 0);
            if (isset($have[$pid]) || ((int) $product['active'] !== 1 && $opening === 0)) {
                continue;
            }
            Database::query(
                'INSERT INTO ' . self::t('shift_items') . ' (shift_id, product_id, name, sku, unit, opening_qty, closing_qty, sale_price_kop, cost_price_kop)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$shiftId, $pid, $product['name'], $product['sku'], $product['unit'], $opening, $opening,
                 (int) $product['sale_price_kop'], (int) $product['purchase_price_kop']]
            );
        }
    }

    // ───────────── черновик ─────────────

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
            [json_encode($clean, JSON_UNESCAPED_UNICODE), now_v3(), $shiftId]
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

    // ───────────── закрытие и правка ─────────────

    /** @param array<int|string,array> $input */
    public static function close(int $shiftId, array $input, array $actor): void
    {
        $lock = LockService::active();
        if ($lock && (int) $lock['admin_id'] !== (int) $actor['id']) {
            throw new ShiftException(LockService::MESSAGE, []);
        }
        self::tx(static function () use ($shiftId, $input, $actor): void {
            $shift = Database::fetch('SELECT * FROM ' . self::t('shifts') . ' WHERE id = ? FOR UPDATE', [$shiftId]);
            if (!$shift || $shift['status'] !== 'open') {
                throw new RuntimeException('Смена не найдена или уже закрыта.');
            }
            self::fillMissingItems($shiftId, self::carryNow());
            self::runChain($shiftId, $input, true, true);
            Database::query(
                'UPDATE ' . self::t('shifts') . ' SET status = "closed", closed_by = ?, closed_at = ?, draft_json = NULL, draft_at = NULL WHERE id = ?',
                [(int) $actor['id'], now_v3(), $shiftId]
            );
            Audit::log((int) $actor['id'], 'shift.close', 'shift ' . $shiftId);
        });
    }

    /**
     * Правка закрытой смены с каскадным пересчётом всех следующих.
     *
     * @param array<int|string,array> $input
     * @return int сколько смен пересчитано (включая правленую)
     */
    public static function saveEdit(int $shiftId, array $input, array $admin, bool $reprice = false): int
    {
        if (!LockService::holds((int) $admin['id'], $shiftId)) {
            throw new RuntimeException('Блокировка редактирования потеряна (истекло время). Откройте смену для правки заново.');
        }
        return self::tx(static function () use ($shiftId, $input, $admin, $reprice): int {
            $shift = Database::fetch('SELECT * FROM ' . self::t('shifts') . ' WHERE id = ? FOR UPDATE', [$shiftId]);
            if (!$shift || $shift['status'] !== 'closed') {
                throw new RuntimeException('Редактировать можно только закрытую смену.');
            }
            $count = self::runChain($shiftId, $input, false, $reprice);
            Database::query(
                'UPDATE ' . self::t('shifts') . ' SET edited_by = ?, edited_at = ? WHERE id = ?',
                [(int) $admin['id'], now_v3(), $shiftId]
            );
            Audit::log((int) $admin['id'], 'shift.edit', 'shift ' . $shiftId . ', recalculated ' . $count);
            return $count;
        });
    }

    /**
     * Загрузить смены начиная с $fromId в формате Calc::chain.
     *
     * @return list<array>
     */
    private static function loadChain(int $fromId, ?array $unused): array
    {
        $shifts = Database::fetchAll('SELECT * FROM ' . self::t('shifts') . ' WHERE id >= ? ORDER BY id ASC', [$fromId]);
        if ($shifts === []) {
            return [];
        }
        $itemsByShift = [];
        $rows = Database::fetchAll(
            'SELECT * FROM ' . self::t('shift_items') . ' WHERE shift_id >= ? ORDER BY shift_id ASC, id ASC',
            [$shifts[0]['id']]
        );
        foreach ($rows as $r) {
            $itemsByShift[(int) $r['shift_id']][(int) $r['product_id']] = [
                'income' => (int) $r['income_qty'],
                'expense' => (int) $r['expense_qty'],
                'closing' => (int) $r['closing_qty'],
                'sale' => (int) $r['sale_price_kop'],
                'cost' => (int) $r['cost_price_kop'],
                'name' => $r['name'],
                'comment' => (string) $r['expense_comment'],
                'opening' => (int) $r['opening_qty'],
            ];
        }
        $out = [];
        foreach ($shifts as $s) {
            $out[] = [
                'id' => (int) $s['id'],
                'number' => (int) $s['number'],
                'status' => (string) $s['status'],
                'items' => $itemsByShift[(int) $s['id']] ?? [],
            ];
        }
        return $out;
    }

    /**
     * Применяет ввод к смене $fromId (если $input не null), пересчитывает цепочку от неё
     * до конца и записывает результат. Вызывать только внутри транзакции.
     */
    private static function runChain(int $fromId, array $input, bool $closingNow, bool $reprice): int
    {
        $all = self::loadChain(0, null);
        $prior = array_values(array_filter($all, static fn (array $s): bool => $s['id'] < $fromId && $s['status'] === 'closed'));
        $shifts = array_values(array_filter($all, static fn (array $s): bool => $s['id'] >= $fromId));
        if ($shifts === [] || $shifts[0]['id'] !== $fromId) {
            throw new RuntimeException('Смена не найдена.');
        }
        // Входящие правленой смены — результат предыдущих смен, от правки они не зависят.
        $carry = Calc::chain(self::startingMap(), $prior)['carry'];
        $prices = [];
        if ($reprice) {
            foreach (Database::fetchAll('SELECT id, sale_price_kop, purchase_price_kop FROM ' . self::t('products')) as $p) {
                $prices[(int) $p['id']] = [(int) $p['sale_price_kop'], (int) $p['purchase_price_kop']];
            }
        }

        $parseErrors = [];
        foreach ($shifts[0]['items'] as $pid => &$item) {
            $row = is_array($input[$pid] ?? null) ? $input[$pid] : [];
            $income = Calc::parseQty($row['income'] ?? '', 0);
            $expense = Calc::parseQty($row['expense'] ?? '', 0);
            if ($income === null || $expense === null) {
                $parseErrors[] = '«' . $item['name'] . '»: приход и расход — целые числа от 0.';
                continue;
            }
            $closing = Calc::parseQty($row['closing'] ?? '', Calc::expectedClosing($item['opening'], $income, $expense));
            if ($closing === null) {
                $parseErrors[] = '«' . $item['name'] . '»: остаток — целое число от 0.';
                continue;
            }
            $item['income'] = $income;
            $item['expense'] = $expense;
            $item['closing'] = $closing;
            $item['comment'] = mb_substr(trim((string) ($row['comment'] ?? '')), 0, 255);
            if ($reprice && isset($prices[$pid])) {
                [$item['sale'], $item['cost']] = $prices[$pid];
            }
        }
        unset($item);
        if ($parseErrors !== []) {
            throw new ShiftException('Некорректные значения.', $parseErrors);
        }
        if ($closingNow) {
            $shifts[0]['status'] = 'closed';
            // При закрытии берём актуальные цены на этот момент.
            foreach (Database::fetchAll('SELECT id, sale_price_kop, purchase_price_kop FROM ' . self::t('products')) as $p) {
                $pid = (int) $p['id'];
                if (isset($shifts[0]['items'][$pid])) {
                    $shifts[0]['items'][$pid]['sale'] = (int) $p['sale_price_kop'];
                    $shifts[0]['items'][$pid]['cost'] = (int) $p['purchase_price_kop'];
                }
            }
        }

        $result = Calc::chain($carry, $shifts);
        if ($result['errors'] !== []) {
            throw new ShiftException('Продажи получаются отрицательными — проверьте значения.', $result['errors']);
        }

        $recalculated = 0;
        foreach ($shifts as $shift) {
            $sid = $shift['id'];
            $calc = $result['shifts'][$sid] ?? null;
            if ($calc === null) {
                continue;
            }
            $isClosed = $shift['status'] === 'closed';
            foreach ($calc as $pid => $row) {
                if (!$isClosed) {
                    Database::query(
                        'UPDATE ' . self::t('shift_items') . ' SET opening_qty = ?, closing_qty = ? WHERE shift_id = ? AND product_id = ?',
                        [$row['opening'], $row['opening'], $sid, $pid]
                    );
                    continue;
                }
                $item = $shift['items'][$pid];
                Database::query(
                    'UPDATE ' . self::t('shift_items') . '
                     SET opening_qty = ?, income_qty = ?, expense_qty = ?, expense_comment = ?, closing_qty = ?, sold_qty = ?,
                         sale_price_kop = ?, cost_price_kop = ?, revenue_kop = ?, cost_kop = ?, expense_cost_kop = ?, profit_kop = ?
                     WHERE shift_id = ? AND product_id = ?',
                    [$row['opening'], $item['income'], $item['expense'], $item['comment'], $item['closing'], $row['sold'],
                     $item['sale'], $item['cost'], $row['revenue'], $row['cost'], $row['expenseCost'], $row['profit'], $sid, $pid]
                );
            }
            if ($isClosed) {
                $t = $result['totals'][$sid];
                Database::query(
                    'UPDATE ' . self::t('shifts') . ' SET total_revenue_kop = ?, total_cost_kop = ?, total_expense_kop = ?, total_profit_kop = ?, total_sold = ? WHERE id = ?',
                    [$t['revenue'], $t['cost'], $t['expense'], $t['profit'], $t['sold'], $sid]
                );
                $recalculated++;
            }
        }
        return $recalculated;
    }

    // ───────────── популярность товаров ─────────────

    /**
     * Ранг товара: сколько из последних $window закрытых смен по нему было движение
     * (продажа, приход или расход), затем — сколько всего единиц прошло.
     *
     * @return array<int,array{shifts:int,units:int,sold:int}>
     */
    public static function popularity(int $window = 30): array
    {
        $rows = Database::fetchAll(
            'SELECT si.product_id, COUNT(DISTINCT si.shift_id) shifts_moved,
                    SUM(si.income_qty + si.expense_qty + si.sold_qty) units, SUM(si.sold_qty) sold
             FROM ' . self::t('shift_items') . ' si
             JOIN (SELECT id FROM ' . self::t('shifts') . ' WHERE status = "closed" ORDER BY id DESC LIMIT ' . max(1, $window) . ') s ON s.id = si.shift_id
             WHERE si.sold_qty > 0 OR si.income_qty > 0 OR si.expense_qty > 0
             GROUP BY si.product_id'
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['product_id']] = ['shifts' => (int) $r['shifts_moved'], 'units' => (int) $r['units'], 'sold' => (int) $r['sold']];
        }
        return $out;
    }

    /** Сортировка строк по популярности: чаще движение → больше единиц → по названию. */
    public static function rankItems(array $items, array $pop): array
    {
        usort($items, static function (array $a, array $b) use ($pop): int {
            $pa = $pop[(int) $a['product_id']] ?? ['shifts' => 0, 'units' => 0];
            $pb = $pop[(int) $b['product_id']] ?? ['shifts' => 0, 'units' => 0];
            return [$pb['shifts'], $pb['units'], $a['name']] <=> [$pa['shifts'], $pa['units'], $b['name']];
        });
        return $items;
    }

    /** Для закрытой смены: сначала то, что двигалось в ней (по продажам), затем по популярности. */
    public static function rankClosedItems(array $items, array $pop): array
    {
        $items = self::rankItems($items, $pop);
        usort($items, static function (array $a, array $b): int {
            $ma = (int) $a['sold_qty'] + (int) $a['income_qty'] + (int) $a['expense_qty'];
            $mb = (int) $b['sold_qty'] + (int) $b['income_qty'] + (int) $b['expense_qty'];
            if (($ma > 0) !== ($mb > 0)) {
                return $mb > 0 ? 1 : -1;
            }
            return (int) $b['sold_qty'] <=> (int) $a['sold_qty'];
        });
        return $items;
    }

    // ───────────── аналитика ─────────────

    /**
     * @return array{products:list<array>,totals:array<string,int>}
     */
    public static function analytics(string $from, string $to, ?int $shiftId = null): array
    {
        $params = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $where = 's.status = "closed" AND s.closed_at >= ? AND s.closed_at <= ?';
        if ($shiftId !== null && $shiftId > 0) {
            $where = 's.status = "closed" AND s.id = ?';
            $params = [$shiftId];
        }
        $rows = Database::fetchAll(
            'SELECT si.*, s.id shift_id FROM ' . self::t('shift_items') . ' si
             JOIN ' . self::t('shifts') . ' s ON s.id = si.shift_id
             WHERE ' . $where . ' ORDER BY s.id ASC, si.id ASC',
            $params
        );
        $products = [];
        foreach ($rows as $row) {
            $pid = (int) $row['product_id'];
            if (!isset($products[$pid])) {
                $products[$pid] = [
                    'product_id' => $pid, 'name' => $row['name'], 'sku' => $row['sku'], 'unit' => $row['unit'],
                    'opening' => (int) $row['opening_qty'],
                    'income' => 0, 'expense' => 0, 'sold' => 0, 'revenue' => 0, 'cost' => 0, 'expense_cost' => 0, 'profit' => 0,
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
        $products = array_values($products);
        usort($products, static fn (array $a, array $b): int => [$b['sold'], $b['income'] + $b['expense'], $a['name']] <=> [$a['sold'], $a['income'] + $a['expense'], $b['name']]);
        $totals = ['opening' => 0, 'income' => 0, 'expense' => 0, 'sold' => 0, 'revenue' => 0, 'cost' => 0, 'expense_cost' => 0, 'profit' => 0];
        foreach ($products as $row) {
            foreach ($totals as $key => $_) {
                $totals[$key] += (int) $row[$key];
            }
        }
        return ['products' => $products, 'totals' => $totals];
    }

    // ───────────── транзакции ─────────────

    /**
     * @template T
     * @param callable():T $fn
     * @return T
     */
    private static function tx(callable $fn): mixed
    {
        $pdo = Database::pdo();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
