<?php
declare(strict_types=1);
namespace PIZ\V3\Domain;

/**
 * Чистая бизнес-логика без доступа к БД (тестируется отдельно).
 */
final class Calc
{
    /** Продажи = входящий + приход − расход − текущий остаток. */
    public static function sold(int $opening, int $income, int $expense, int $closing): int
    {
        return $opening + $income - $expense - $closing;
    }

    /** Ожидаемый остаток, если ничего не продавали. */
    public static function expectedClosing(int $opening, int $income, int $expense): int
    {
        return $opening + $income - $expense;
    }

    /**
     * Деньги по строке. Прибыль = выручка − себестоимость проданного − себестоимость списанного.
     *
     * @return array{revenue:int,cost:int,expenseCost:int,profit:int}
     */
    public static function money(int $sold, int $expense, int $salePrice, int $costPrice): array
    {
        $revenue = $sold * $salePrice;
        $cost = $sold * $costPrice;
        $expenseCost = $expense * $costPrice;
        return [
            'revenue' => $revenue,
            'cost' => $cost,
            'expenseCost' => $expenseCost,
            'profit' => $revenue - $cost - $expenseCost,
        ];
    }

    /**
     * Пересчёт цепочки смен.
     *
     * @param array<int,int> $start  стартовые остатки [product_id => qty]
     * @param list<array{id:int,status:string,items:array<int,array>}> $shifts смены по порядку
     *        item: income, expense, closing, sale, cost, name
     * @return array{shifts:array<int,array<int,array>>,totals:array<int,array>,errors:list<string>,carry:array<int,int>}
     *         shifts[shiftId][pid] = строка с opening, sold, money; errors — отрицательные продажи
     */
    public static function chain(array $start, array $shifts): array
    {
        $carry = $start;
        $out = [];
        $totals = [];
        $errors = [];
        foreach ($shifts as $shift) {
            $sid = (int) $shift['id'];
            $isClosed = $shift['status'] === 'closed';
            $rows = [];
            $sum = ['revenue' => 0, 'cost' => 0, 'expense' => 0, 'profit' => 0, 'sold' => 0];
            foreach ($shift['items'] as $pid => $item) {
                $pid = (int) $pid;
                $opening = (int) ($carry[$pid] ?? 0);
                $income = (int) $item['income'];
                $expense = (int) $item['expense'];
                if (!$isClosed) {
                    $rows[$pid] = ['opening' => $opening];
                    continue;
                }
                $closing = (int) $item['closing'];
                $sold = self::sold($opening, $income, $expense, $closing);
                if ($sold < 0) {
                    $errors[] = 'Смена №' . ($shift['number'] ?? $sid) . ', «' . ($item['name'] ?? ('#' . $pid)) . '»: продажи ' . $sold
                        . ' (было ' . $opening . ' + приход ' . $income . ' − расход ' . $expense . ' − остаток ' . $closing . ')';
                }
                $m = self::money($sold, $expense, (int) $item['sale'], (int) $item['cost']);
                $rows[$pid] = ['opening' => $opening, 'sold' => $sold] + $m;
                $carry[$pid] = $closing;
                $sum['revenue'] += $m['revenue'];
                $sum['cost'] += $m['cost'];
                $sum['expense'] += $m['expenseCost'];
                $sum['profit'] += $m['profit'];
                $sum['sold'] += $sold;
            }
            $out[$sid] = $rows;
            $totals[$sid] = $sum;
            if (!$isClosed) {
                // Открытая смена закрывающих остатков не имеет — цепочка дальше не идёт.
                break;
            }
        }
        return ['shifts' => $out, 'totals' => $totals, 'errors' => $errors, 'carry' => $carry];
    }

    /** Целое неотрицательное из строки; пусто → $default; мусор → null. */
    public static function parseQty(mixed $value, int $default): ?int
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return $default;
        }
        if (!preg_match('/^\d{1,9}$/', $raw)) {
            return null;
        }
        return (int) $raw;
    }
}
