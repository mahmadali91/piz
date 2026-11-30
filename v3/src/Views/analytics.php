<?php
/** @var array $products */
/** @var array $totals */
/** @var array $closed */
/** @var string $from */
/** @var string $to */
/** @var int $shiftId */
?>
<div class="v3-page-head">
    <div><span class="v3-kicker">Финансовый отчет</span><h2>Аналитика по товарам</h2><p>Данные по закрытым сменам, сгруппированные по каждой позиции.</p></div>
</div>
<form method="get" action="<?= v3_url('analytics') ?>" class="card v3-filter-card">
    <label class="field"><span class="label">С</span><input class="input" type="date" name="from" value="<?= h($from) ?>"></label>
    <label class="field"><span class="label">По</span><input class="input" type="date" name="to" value="<?= h($to) ?>"></label>
    <label class="field"><span class="label">Или смена</span><select class="select" name="shift_id"><option value="">Все смены за период</option><?php foreach ($closed as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $shiftId === (int) $s['id'] ? 'selected' : '' ?>>№<?= (int) $s['number'] ?> · <?= h(date('d.m.Y', strtotime((string) $s['closed_at']))) ?></option><?php endforeach; ?></select></label>
    <button class="btn btn--primary btn--sm" type="submit"><?= icon_v3('filter') ?> Показать</button>
    <a class="btn btn--ghost btn--sm" href="<?= v3_url('analytics/csv') ?>?<?= h(http_build_query(array_filter(['from' => $from, 'to' => $to, 'shift_id' => $shiftId ?: null]))) ?>"><?= icon_v3('download') ?> CSV</a>
    <span class="v3-presets">
        <a href="<?= v3_url('analytics') ?>?from=<?= date('Y-m-d') ?>&amp;to=<?= date('Y-m-d') ?>">Сегодня</a>
        <a href="<?= v3_url('analytics') ?>?from=<?= date('Y-m-d', strtotime('-6 days')) ?>&amp;to=<?= date('Y-m-d') ?>">7 дней</a>
        <a href="<?= v3_url('analytics') ?>?from=<?= date('Y-m-01') ?>&amp;to=<?= date('Y-m-d') ?>">Месяц</a>
    </span>
</form>
<section class="card">
    <div class="v3-analysis-summary">
        <span>Выручка: <strong><?= h(money_v3((int) $totals['revenue'])) ?></strong></span>
        <span>Себестоимость: <strong><?= h(money_v3((int) $totals['cost'])) ?></strong></span>
        <span>Списания: <strong><?= h(money_v3((int) $totals['expense_cost'])) ?></strong></span>
        <span>Чистая прибыль: <strong class="v3-green"><?= h(money_v3((int) $totals['profit'])) ?></strong></span>
    </div>
    <div class="table-wrap v3-table-wrap">
        <table class="table v3-analysis-table v3-cards">
            <thead><tr><th>Название товара</th><th class="num">Начальный остаток</th><th class="num">Всего пришло</th><th class="num">Всего списано</th><th class="num">Продано шт.</th><th class="num">Выручка</th><th class="num">Себестоимость</th><th class="num">Чистая прибыль</th></tr></thead>
            <tbody>
            <?php if ($products === []): ?><tr><td colspan="8" class="muted">За выбранный период закрытых смен нет.</td></tr><?php endif; ?>
            <?php foreach ($products as $p): ?>
                <tr>
                    <td data-label="Товар"><strong><?= h($p['name']) ?></strong><small class="v3-sub"><?= h($p['sku'] ?: '—') ?> · <?= h($p['unit']) ?></small></td>
                    <td data-label="Начальный остаток" class="num"><?= (int) $p['opening'] ?></td>
                    <td data-label="Всего пришло" class="num"><?= (int) $p['income'] ?></td>
                    <td data-label="Всего списано" class="num"><?= (int) $p['expense'] ?></td>
                    <td data-label="Продано шт." class="num"><strong><?= (int) $p['sold'] ?></strong></td>
                    <td data-label="Выручка" class="num"><?= h(money_v3((int) $p['revenue'])) ?></td>
                    <td data-label="Себестоимость" class="num"><?= h(money_v3((int) $p['cost'])) ?></td>
                    <td data-label="Чистая прибыль" class="num"><strong class="v3-green"><?= h(money_v3((int) $p['profit'])) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if ($products !== []): ?>
                <tfoot><tr><th>Итого</th><th class="num"><?= (int) $totals['opening'] ?></th><th class="num"><?= (int) $totals['income'] ?></th><th class="num"><?= (int) $totals['expense'] ?></th><th class="num"><?= (int) $totals['sold'] ?></th><th class="num"><?= h(money_v3((int) $totals['revenue'])) ?></th><th class="num"><?= h(money_v3((int) $totals['cost'])) ?></th><th class="num"><?= h(money_v3((int) $totals['profit'])) ?></th></tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
    <p class="muted v3-foot">Выручка = продано × цена продажи. Себестоимость — проданных единиц по закупочной цене. Чистая прибыль = выручка − себестоимость − себестоимость списаний.</p>
</section>
