<?php
/** @var array $products */
/** @var array $totals */
/** @var array $closed */
/** @var string $from */
/** @var string $to */
/** @var int $shiftId */
?>
<div class="v2-page-head">
    <div><span class="v2-kicker">Финансовый отчет</span><h2>Аналитика по товарам</h2><p>Данные по закрытым сменам, сгруппированные по каждой позиции.</p></div>
</div>
<form method="get" action="<?= v2_url('analytics') ?>" class="card v2-filter-card">
    <label class="field"><span class="label">С</span><input class="input" type="date" name="from" value="<?= h($from) ?>"></label>
    <label class="field"><span class="label">По</span><input class="input" type="date" name="to" value="<?= h($to) ?>"></label>
    <label class="field"><span class="label">Или смена</span><select class="select" name="shift_id"><option value="">Все смены за период</option><?php foreach ($closed as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $shiftId === (int) $s['id'] ? 'selected' : '' ?>>№<?= (int) $s['id'] ?> · <?= h(date('d.m.Y', strtotime((string) $s['opened_at']))) ?></option><?php endforeach; ?></select></label>
    <button class="btn btn--primary btn--sm" type="submit"><?= icon_v2('filter') ?> Показать</button>
    <a class="btn btn--ghost btn--sm" href="<?= v2_url('analytics/csv') ?>?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&shift_id=<?= (int) $shiftId ?>"><?= icon_v2('download') ?> CSV</a>
</form>
<section class="card">
    <div class="v2-analysis-summary">
        <span>Выручка: <strong><?= h(money_v2((int) $totals['revenue'])) ?></strong></span>
        <span>Себестоимость: <strong><?= h(money_v2((int) $totals['cost'])) ?></strong></span>
        <span>Списания: <strong><?= h(money_v2((int) $totals['expense_cost'])) ?></strong></span>
        <span>Чистая прибыль: <strong class="v2-green"><?= h(money_v2((int) $totals['profit'])) ?></strong></span>
    </div>
    <div class="table-wrap v2-table-wrap">
        <table class="table v2-analysis-table">
            <thead><tr><th>Товар</th><th class="num">Начальный остаток</th><th class="num">Пришло</th><th class="num">Списано</th><th class="num">Продано шт.</th><th class="num">Выручка</th><th class="num">Себестоимость</th><th class="num">Чистая прибыль</th></tr></thead>
            <tbody>
            <?php if ($products === []): ?><tr><td colspan="8" class="muted">За выбранный период закрытых смен нет.</td></tr><?php endif; ?>
            <?php foreach ($products as $p): ?>
                <tr>
                    <td><strong><?= h($p['name']) ?></strong><small class="v2-sub"><?= h($p['sku'] ?: '—') ?> · <?= h($p['unit']) ?></small></td>
                    <td class="num"><?= (int) $p['opening'] ?></td>
                    <td class="num"><?= (int) $p['income'] ?></td>
                    <td class="num"><?= (int) $p['expense'] ?></td>
                    <td class="num"><strong><?= (int) $p['sold'] ?></strong></td>
                    <td class="num"><?= h(money_v2((int) $p['revenue'])) ?></td>
                    <td class="num"><?= h(money_v2((int) $p['cost'])) ?></td>
                    <td class="num"><strong class="v2-green"><?= h(money_v2((int) $p['profit'])) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if ($products !== []): ?>
                <tfoot><tr><th>Итого</th><th class="num"><?= (int) $totals['opening'] ?></th><th class="num"><?= (int) $totals['income'] ?></th><th class="num"><?= (int) $totals['expense'] ?></th><th class="num"><?= (int) $totals['sold'] ?></th><th class="num"><?= h(money_v2((int) $totals['revenue'])) ?></th><th class="num"><?= h(money_v2((int) $totals['cost'])) ?></th><th class="num"><?= h(money_v2((int) $totals['profit'])) ?></th></tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</section>
