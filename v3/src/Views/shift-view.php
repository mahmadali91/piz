<?php
/** @var array $shift */
/** @var list<array> $items */
/** @var string|null $opener */
/** @var string|null $closer */
$isAdmin = ($user['role'] ?? '') === 'admin';
?>
<div class="v3-page-head">
    <div><span class="v3-kicker">Закрытая смена</span><h2>Смена №<?= (int) $shift['number'] ?></h2>
        <p>Открыл: <?= h($opener ?: '—') ?> · <?= h(date('d.m.Y H:i', strtotime((string) $shift['opened_at']))) ?> · закрыл: <?= h($closer ?: '—') ?> · <?= h(date('d.m.Y H:i', strtotime((string) $shift['closed_at']))) ?></p></div>
    <div class="v3-actions v3-actions--row">
        <a class="btn btn--primary" href="<?= v3_url('shift/' . (int) $shift['id'] . '/pdf') ?>"><?= icon_v3('download') ?><span>Скачать PDF</span></a>
        <a class="btn btn--ghost" href="<?= v3_url('shifts') ?>"><?= icon_v3('list') ?><span>К истории</span></a>
        <?php if ($isAdmin): ?><a class="btn btn--ghost" href="<?= v3_url('shift/' . (int) $shift['id'] . '/edit') ?>"><?= icon_v3('edit') ?><span>Исправить</span></a><?php endif; ?>
    </div>
</div>
<section class="card v3-form-card v3-receipt">
    <div class="v3-analysis-summary">
        <span>Продано: <strong><?= (int) $shift['total_sold'] ?> шт</strong></span>
        <span>Выручка: <strong><?= h(money_v3((int) $shift['total_revenue_kop'])) ?></strong></span>
        <span>Себестоимость: <strong><?= h(money_v3((int) $shift['total_cost_kop'])) ?></strong></span>
        <span>Списано: <strong><?= h(money_v3((int) $shift['total_expense_kop'])) ?></strong></span>
        <span>Прибыль: <strong class="v3-green"><?= h(money_v3((int) $shift['total_profit_kop'])) ?></strong></span>
    </div>
    <div class="v3-table-wrap">
        <table class="table v3-table v3-cards">
            <thead><tr><th>Товар</th><th class="num">Было</th><th class="num">Приход</th><th class="num">Расход</th><th>Причина расхода</th><th class="num">Остаток</th><th class="num">Продано</th><th class="num">Выручка</th><th class="num">Прибыль</th></tr></thead>
            <tbody>
            <?php foreach ($items as $it): $moved = (int) $it['income_qty'] || (int) $it['expense_qty'] || (int) $it['sold_qty']; ?>
                <tr class="<?= $moved ? '' : 'v3-dim' ?>">
                    <td data-label="Товар"><strong><?= h($it['name']) ?></strong><small class="v3-sub"><?= h($it['category']) ?></small></td>
                    <td data-label="Было" class="num"><?= (int) $it['opening_qty'] ?></td>
                    <td data-label="Приход" class="num"><?= (int) $it['income_qty'] ?: '' ?></td>
                    <td data-label="Расход" class="num"><?= (int) $it['expense_qty'] ?: '' ?></td>
                    <td data-label="Причина"><?= h($it['expense_comment']) ?></td>
                    <td data-label="Остаток" class="num"><?= (int) $it['closing_qty'] ?></td>
                    <td data-label="Продано" class="num"><strong><?= (int) $it['sold_qty'] ?></strong></td>
                    <td data-label="Выручка" class="num"><?= (int) $it['sold_qty'] ? h(money_v3((int) $it['revenue_kop'])) : '' ?></td>
                    <td data-label="Прибыль" class="num"><?= $moved ? h(money_v3((int) $it['profit_kop'])) : '' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
