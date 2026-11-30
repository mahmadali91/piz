<?php
declare(strict_types=1);

/**
 * Тесты v3. Запуск (нужен PHP и доступ к БД, как на хостинге):
 *   php8.2 tests/v3/run.php            — юнит + интеграционный сценарий на временных таблицах v3t_*
 *   php8.2 tests/v3/run.php --unit     — только чистая логика (БД не нужна)
 */

putenv('V3_DB_PREFIX=v3t_');
$unitOnly = in_array('--unit', $argv ?? [], true);

$failed = 0;
$passed = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $failed, $passed;
    if ($ok) {
        $passed++;
        echo "  ok   {$name}\n";
    } else {
        $failed++;
        echo "  FAIL {$name} {$detail}\n";
    }
}
function expect_throw(string $name, callable $fn, ?string $contains = null): void
{
    try {
        $fn();
        check($name, false, '(исключение не брошено)');
    } catch (Throwable $e) {
        check($name, $contains === null || str_contains($e->getMessage() . ' ' . implode(' ', $e instanceof \PIZ\V3\ShiftException ? $e->errors() : []), $contains), $e->getMessage());
    }
}

if ($unitOnly) {
    define('V3_ROOT', dirname(__DIR__, 2) . '/v3');
    spl_autoload_register(static function (string $c): void {
        $f = V3_ROOT . '/src/' . str_replace('\\', '/', substr($c, strlen('PIZ\\V3\\'))) . '.php';
        if (is_file($f)) { require $f; }
    });
} else {
    require dirname(__DIR__, 2) . '/v3/src/bootstrap.php';
}

use PIZ\V3\Database;
use PIZ\V3\Domain\Calc;
use PIZ\V3\LockService;
use PIZ\V3\ShiftException;
use PIZ\V3\ShiftService;

echo "Calc\n";
check('sold формула', Calc::sold(10, 5, 2, 8) === 5);
check('sold отрицательные', Calc::sold(1, 0, 0, 3) === -2);
check('expectedClosing', Calc::expectedClosing(10, 5, 2) === 13);
$m = Calc::money(5, 2, 1000, 400);
check('money', $m === ['revenue' => 5000, 'cost' => 2000, 'expenseCost' => 800, 'profit' => 2200], json_encode($m));
check('parseQty пусто', Calc::parseQty('', 7) === 7);
check('parseQty число', Calc::parseQty(' 12 ', 0) === 12);
check('parseQty мусор', Calc::parseQty('-1', 0) === null && Calc::parseQty('1.5', 0) === null && Calc::parseQty('abc', 0) === null);

$item = static fn (int $in, int $ex, int $cl): array => ['income' => $in, 'expense' => $ex, 'closing' => $cl, 'sale' => 1000, 'cost' => 400, 'name' => 'Шаурма'];
$r = Calc::chain([1 => 10], [
    ['id' => 1, 'number' => 1, 'status' => 'closed', 'items' => [1 => $item(0, 0, 6)]],
    ['id' => 2, 'number' => 2, 'status' => 'closed', 'items' => [1 => $item(10, 0, 8)]],
    ['id' => 3, 'number' => 3, 'status' => 'open', 'items' => [1 => $item(0, 0, 0)]],
]);
check('chain: продажи смены 1', $r['shifts'][1][1]['sold'] === 4);
check('chain: входящий смены 2 = остаток смены 1', $r['shifts'][2][1]['opening'] === 6);
check('chain: продажи смены 2', $r['shifts'][2][1]['sold'] === 8);
check('chain: открытая смена получает входящий', $r['shifts'][3][1]['opening'] === 8);
check('chain: без ошибок', $r['errors'] === []);
$r2 = Calc::chain([1 => 10], [
    ['id' => 1, 'number' => 1, 'status' => 'closed', 'items' => [1 => $item(0, 0, 2)]],
    ['id' => 2, 'number' => 2, 'status' => 'closed', 'items' => [1 => $item(0, 0, 5)]],
]);
check('chain: отрицательные продажи в смене 2 найдены', count($r2['errors']) === 1 && str_contains($r2['errors'][0], 'Смена №2'), json_encode($r2['errors'], JSON_UNESCAPED_UNICODE));

if ($unitOnly) {
    echo "\n{$passed} ok, {$failed} failed\n";
    exit($failed ? 1 : 0);
}

// ───────────── интеграционный сценарий ─────────────
echo "Сценарий смен (таблицы v3t_*)\n";
$pdo = Database::pdo();
$tables = ['users', 'products', 'starting_stock', 'settings', 'shifts', 'shift_items', 'locks', 'price_history', 'audit'];
$drop = static function () use ($pdo, $tables): void {
    foreach ($tables as $t) { $pdo->exec('DROP TABLE IF EXISTS v3t_' . $t); }
};
$drop();
$schema = str_replace('v3_', 'v3t_', (string) file_get_contents(dirname(__DIR__, 2) . '/v3/database/schema.sql'));
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) as $st) { if (trim($st) !== '') { $pdo->exec($st); } }

try {
    $now = date('Y-m-d H:i:s');
    Database::query('INSERT INTO v3t_users (id, login, name, password_hash, role, active, created_at) VALUES (1, "admin", "Админ", "x", "admin", 1, ?), (2, "seller", "Продавец", "x", "seller", 1, ?), (3, "admin2", "Админ 2", "x", "admin", 1, ?)', [$now, $now, $now]);
    foreach ([[1, 'Донер', 30000, 15000], [2, 'Кола', 8000, 4000], [3, 'Соус', 2000, 500]] as [$id, $name, $sale, $cost]) {
        Database::query('INSERT INTO v3t_products (id, name, category, purchase_price_kop, sale_price_kop, unit, active, created_at) VALUES (?, ?, "Тест", ?, ?, "шт", 1, ?)', [$id, $name, $cost, $sale, $now]);
    }
    $admin = ['id' => 1, 'name' => 'Админ']; $seller = ['id' => 2, 'name' => 'Продавец']; $admin2 = ['id' => 3, 'name' => 'Админ 2'];

    expect_throw('смена не открывается без стартовых остатков', fn () => ShiftService::openShift(2), 'стартовые остатки');
    expect_throw('стартовые остатки: мусор отклоняется', fn () => ShiftService::saveStarting([1 => 'abc', 2 => '5', 3 => '5']), 'Донер');
    ShiftService::saveStarting([1 => '10', 2 => '20', 3 => '0']);
    check('стартовые сохранены', ShiftService::initialized() && ShiftService::startingMap() === [1 => 10, 2 => 20, 3 => 0]);

    $s1 = ShiftService::openShift(2);
    $items = ShiftService::itemsFull($s1);
    check('смена №1: входящие = стартовые', array_column($items, 'opening_qty', 'product_id') == [1 => 10, 2 => 20, 3 => 0]);
    expect_throw('вторая открытая смена запрещена', fn () => ShiftService::openShift(2), 'уже открыта');

    // Смена 1: донер приход 5 расход 1 остаток 8 → продано 6; кола остаток пуст → без продаж; соус приход 10 остаток 7 → 3
    ShiftService::close($s1, [1 => ['income' => '5', 'expense' => '1', 'comment' => 'порча', 'closing' => '8'], 2 => ['closing' => ''], 3 => ['income' => '10', 'closing' => '7']], $seller);
    $sh = ShiftService::shift($s1);
    check('смена №1 закрыта, продано 9 шт', $sh['status'] === 'closed' && (int) $sh['total_sold'] === 9, json_encode($sh));
    $byPid = array_column(ShiftService::itemsFull($s1), null, 'product_id');
    check('донер: продано 6, выручка 1800.00', (int) $byPid[1]['sold_qty'] === 6 && (int) $byPid[1]['revenue_kop'] === 180000);
    check('донер: прибыль = выручка − себестоимость − списание', (int) $byPid[1]['profit_kop'] === 180000 - 90000 - 15000, (string) $byPid[1]['profit_kop']);
    check('кола: пустой остаток = без продаж', (int) $byPid[2]['sold_qty'] === 0 && (int) $byPid[2]['closing_qty'] === 20);

    // Смена 2
    $s2 = ShiftService::openShift(2);
    check('смена №2: входящие = остатки смены 1', array_column(ShiftService::itemsFull($s2), 'opening_qty', 'product_id') == [1 => 8, 2 => 20, 3 => 7]);
    ShiftService::close($s2, [1 => ['income' => '0', 'closing' => '3'], 2 => ['closing' => '15'], 3 => ['closing' => '2']], $seller);
    // Смена 3 — открыта
    $s3 = ShiftService::openShift(2);
    check('смена №3: входящие из смены 2', array_column(ShiftService::itemsFull($s3), 'opening_qty', 'product_id') == [1 => 3, 2 => 15, 3 => 2]);
    ShiftService::saveDraft($s3, [1 => ['income' => '4', 'closing' => '5']]);
    check('черновик сохраняется', ShiftService::draft(ShiftService::shift($s3))[1]['closing'] === '5');

    // Блокировка
    expect_throw('правка без блокировки отклонена', fn () => ShiftService::saveEdit($s1, [], $admin), 'Блокировка');
    LockService::acquire($s1, $admin);
    expect_throw('второй админ не берёт блокировку', fn () => LockService::acquire($s1, $admin2), 'правит');
    expect_throw('продавец не может закрыть смену во время правки', fn () => ShiftService::close($s3, [1 => ['closing' => '5']], $seller), 'администратор корректирует');
    check('сообщение блокировки дословное', LockService::MESSAGE === 'В данный момент администратор корректирует отчетность. Пожалуйста, подождите несколько минут.');

    // Каскад: в смене 1 донер остаток 8 → 9 (продано 5). Входящие смены 2: 9; продажи смены 2 = 9+0-0-3 = 6; входящие смены 3 = 3 (без изменений)
    $count = ShiftService::saveEdit($s1, [1 => ['income' => '5', 'expense' => '1', 'comment' => 'порча', 'closing' => '9'], 2 => ['closing' => ''], 3 => ['income' => '10', 'closing' => '7']], $admin);
    check('каскад: пересчитано 2 смены', $count === 2, (string) $count);
    $b1 = array_column(ShiftService::itemsFull($s1), null, 'product_id');
    $b2 = array_column(ShiftService::itemsFull($s2), null, 'product_id');
    check('каскад: продано в смене 1 = 5', (int) $b1[1]['sold_qty'] === 5);
    check('каскад: входящий смены 2 = 9', (int) $b2[1]['opening_qty'] === 9);
    check('каскад: продано в смене 2 = 6', (int) $b2[1]['sold_qty'] === 6);
    check('каскад: итоги смен обновлены', (int) ShiftService::shift($s1)['total_revenue_kop'] === 5 * 30000 + 0 + 3 * 2000);

    // Отрицательные: уменьшаем остаток смены 1 донер до 0 → смена 2: opening 0 + 0 − 0 − 3 = −3 → откат
    $before = array_column(ShiftService::itemsFull($s2), 'sold_qty', 'product_id');
    expect_throw('отрицательные продажи в следующей смене → ошибка', fn () => ShiftService::saveEdit($s1, [1 => ['income' => '0', 'closing' => '0'], 2 => ['closing' => '20'], 3 => ['income' => '10', 'closing' => '7']], $admin), 'Смена №2');
    check('откат: данные не изменились', array_column(ShiftService::itemsFull($s2), 'sold_qty', 'product_id') == $before);

    // Цены меняются в каталоге — закрытая смена не «плывёт»
    Database::query('UPDATE v3t_products SET sale_price_kop = 99999 WHERE id = 1');
    check('цены закрытой смены зафиксированы', (int) array_column(ShiftService::itemsFull($s1), null, 'product_id')[1]['sale_price_kop'] === 30000);

    LockService::release();
    check('блокировка снята', LockService::active() === null);

    // Теперь продавец закрывает смену 3
    ShiftService::close($s3, [1 => ['income' => '4', 'closing' => '5'], 2 => ['closing' => '15'], 3 => ['closing' => '2']], $seller);
    check('смена №3 закрыта (опенинг донера = 3, +4 −5 → продано 2)', (int) array_column(ShiftService::itemsFull($s3), null, 'product_id')[1]['sold_qty'] === 2);
    check('закрытие берёт актуальные цены каталога', (int) array_column(ShiftService::itemsFull($s3), null, 'product_id')[1]['sale_price_kop'] === 99999);

    // Новый товар после начала работы
    Database::query('INSERT INTO v3t_products (id, name, category, purchase_price_kop, sale_price_kop, unit, active, created_at) VALUES (4, "Новинка", "Тест", 100, 300, "шт", 1, ?)', [$now]);
    $s4 = ShiftService::openShift(2);
    check('новый товар появляется в новой смене с остатком 0', (int) (array_column(ShiftService::itemsFull($s4), 'opening_qty', 'product_id')[4] ?? -1) === 0);

    // Популярность: донер двигался во всех 3 закрытых сменах → первый
    $pop = ShiftService::popularity();
    check('популярность: донер двигался в 3 сменах', ($pop[1]['shifts'] ?? 0) === 3, json_encode($pop));
    $ranked = ShiftService::rankItems(ShiftService::itemsFull($s4), $pop);
    check('форма: самый частый товар первым', (int) $ranked[0]['product_id'] === 1 && (int) end($ranked)['product_id'] === 4, json_encode(array_column($ranked, 'product_id')));
    $closedRanked = ShiftService::rankClosedItems(ShiftService::itemsFull($s3), $pop);
    check('отчёт: сначала с продажами в смене, по убыванию', (int) $closedRanked[0]['sold_qty'] >= (int) $closedRanked[1]['sold_qty']);
    $apdf = ShiftService::analytics(date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('+1 day')))['products'];
    check('аналитика: самый продаваемый первым', (int) $apdf[0]['product_id'] === 1);

    // PDF отчёт смены
    $pdfData = \PIZ\V3\PdfService::shift(ShiftService::shift($s3), $closedRanked, 'Продавец', 'Продавец', 'КИОСК ДОНЕР');
    check('PDF смены сформирован', str_starts_with($pdfData, '%PDF') && strlen($pdfData) > 3000, (string) strlen($pdfData));

    // Аналитика
    $a = ShiftService::analytics(date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('+1 day')));
    $row = array_column($a['products'], null, 'product_id')[1];
    check('аналитика: начальный остаток периода = входящий первой смены', $row['opening'] === 10);
    check('аналитика: приход/продано суммируются по сменам', $row['income'] === 9 && $row['sold'] === 5 + 6 + 2, json_encode($row));
    check('аналитика по одной смене', ShiftService::analytics('2000-01-01', '2000-01-01', $s2)['totals']['sold'] === 6 + 5 + 5, json_encode(ShiftService::analytics('2000-01-01', '2000-01-01', $s2)['totals']));
} finally {
    $drop();
}

echo "\n{$passed} ok, {$failed} failed\n";
exit($failed ? 1 : 0);
