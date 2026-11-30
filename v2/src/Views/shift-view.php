<?php
/** @var array $shift */
/** @var array $items */
/** @var string|null $opener */
/** @var string|null $closer */
$rows = [];
foreach (\PIZ\V2\ShiftService::products() as $product) {
    $pid = (int) $product['id'];
    if (isset($items[$pid])) {
        $rows[$pid] = $items[$pid];
    }
}
$isAdmin = ($user['role'] ?? '') === 'admin';
?>
<div class="v2-page-head">
    <div><span class="v2-kicker">Смена</span><h2>Смена №<?= (int) $shift['id'] ?></h2><p>Открыта <?= h(date('d.m.Y H:i', strtotime((string) $shift['opened_at']))) ?><?= $shift['closed_at'] ? ' · закрыта ' . h(date('d.m.Y H:i', strtotime((string) $shift['closed_at']))) : '' ?></p></div>
    <?php if ($isAdmin && $shift['status'] === 'closed'): ?><a class="btn btn--primary" href="<?= v2_url('shift/' . (int) $shift['id'] . '/edit') ?>"><?= icon_v2('edit') ?> Изменить</a><?php endif; ?>
</div>

<div class="v2-analysis-summary">
    <span>Выручка: <strong><?= h(money_v2((int) $shift['total_revenue_kop'])) ?></strong></span>
    <span>Себестоимость: <strong><?= h(money_v2((int) $shift['total_cost_kop'])) ?></strong></span>
    <span>Списания: <strong><?= h(money_v2((int) $shift['total_expense_kop'])) ?></strong></span>
    <span>Прибыль: <strong class="v2-green"><?= h(money_v2((int) $shift['total_profit_kop'])) ?></strong></span>
    <span>Продано: <strong><?= (int) $shift['total_sold'] ?> ед.</strong></span>
</div>

<section class="card">
    <div class="v2-list-head"><span class="v2-kicker">Состав смены</span><span class="muted"><?= h($opener ? 'Открыл: ' . $opener : '') ?><?= $closer ? ' · Закрыл: ' . h($closer) : '' ?></span></div>
    <div class="table-wrap">
        <table class="table v2-analysis-table">
            <thead><tr><th>Товар</th><th class="num">Входящий</th><th class="num">Приход</th><th class="num">Расход</th><th class="num">Остаток</th><th class="num">Продано</th><th class="num">Выручка</th><th class="num">Прибыль</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><strong><?= h($row['name']) ?></strong><small class="v2-sub"><?= h($row['sku'] ?: '—') ?> · <?= h($row['unit']) ?></small><?php if ($row['expense_comment'] !== ''): ?><small class="v2-sub">Расход: <?= h($row['expense_comment']) ?></small><?php endif; ?></td>
                    <td class="num"><?= (int) $row['opening_qty'] ?></td>
                    <td class="num"><?= (int) $row['income_qty'] ?></td>
                    <td class="num"><?= (int) $row['expense_qty'] ?></td>
                    <td class="num"><?= (int) $row['closing_qty'] ?></td>
                    <td class="num"><strong><?= (int) $row['sold_qty'] ?></strong></td>
                    <td class="num"><?= h(money_v2((int) $row['revenue_kop'])) ?></td>
                    <td class="num"><strong class="v2-green"><?= h(money_v2((int) $row['profit_kop'])) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
