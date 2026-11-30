<?php
/** @var array $shift */
/** @var array $items */
/** @var array|null $lock */
/** @var bool $locked */
/** @var bool $editing */
$action = $editing ? v3_url('shift/' . (int) $shift['id'] . '/edit') : v3_url('shift/' . (int) $shift['id'] . '/close');
$products = \PIZ\V3\ShiftService::products();
$openingMap = $opening ?? [];
?>
<div class="v3-page-head">
    <div><span class="v3-kicker"><?= $editing ? 'Корректировка' : 'Закрытие' ?></span><h2><?= $editing ? 'Редактирование смены №' : 'Смена №' ?><?= (int) $shift['id'] ?></h2><p><?= h(date('d.m.Y H:i', strtotime((string) $shift['opened_at']))) ?> · <?= $editing ? 'изменения пересчитают все последующие смены' : 'заполните приход, расход и фактический остаток' ?></p></div>
    <?php if ($editing): ?><a class="btn btn--ghost" href="<?= v3_url('shift/' . (int) $shift['id'] . '/cancel-edit') ?>"><?= icon_v3('close') ?> Выйти без сохранения</a><?php endif; ?>
</div>
<?php if ($locked): ?>
    <div class="alert alert--warn">В данный момент администратор корректирует отчетность. Пожалуйста, подождите несколько минут.</div>
<?php endif; ?>
<?php if ($lock && $editing): ?>
    <div class="card v3-lock-note"><?= icon_v3('shield') ?> Режим редактирования открыт. Пока вы здесь, продавцы не смогут закрыть текущую смену. Лимит — 15 минут.</div>
<?php endif; ?>
<form method="post" action="<?= $action ?>" class="card v3-form-card">
    <?= csrf_field() ?>
    <div class="table-wrap v3-table-wrap">
        <table class="table v3-table v3-count-table">
            <thead>
            <tr><th>Товар</th><th class="num">Входящий</th><th class="num">Приход</th><th class="num">Расход</th><th>Комментарий к расходу</th><th class="num">Текущий остаток</th><th class="num">Продажи</th></tr>
            </thead>
            <tbody>
            <?php foreach ($products as $product): $pid = (int) $product['id']; $item = $items[$pid] ?? null; if (!$item) continue; $openingQty = (int) ($openingMap[$pid] ?? $item['opening_qty']); ?>
                <tr data-calc-row data-opening="<?= $openingQty ?>">
                    <td><strong><?= h($product['name']) ?></strong><small class="v3-sub"><?= h($product['sku'] ?: '—') ?> · <?= h($product['unit']) ?></small></td>
                    <td class="num v3-opening"><?= $openingQty ?></td>
                    <td class="num"><input class="input v3-qty" type="number" min="0" step="1" inputmode="numeric" name="item[<?= $pid ?>][income]" value="<?= (int) $item['income_qty'] ?>" <?= $locked ? 'disabled' : '' ?>></td>
                    <td class="num"><input class="input v3-qty" type="number" min="0" step="1" inputmode="numeric" name="item[<?= $pid ?>][expense]" value="<?= (int) $item['expense_qty'] ?>" <?= $locked ? 'disabled' : '' ?>></td>
                    <td><input class="input v3-comment" type="text" maxlength="255" name="item[<?= $pid ?>][comment]" value="<?= h($item['expense_comment']) ?>" placeholder="причина расхода" <?= $locked ? 'disabled' : '' ?>></td>
                    <td class="num"><input class="input v3-qty" type="number" min="0" step="1" inputmode="numeric" name="item[<?= $pid ?>][closing]" value="<?= (int) $item['closing_qty'] ?>" data-closing <?= $locked ? 'disabled' : '' ?>></td>
                    <td class="num"><span class="v3-sold" data-sold><?= (int) $item['sold_qty'] ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="v3-form-actions">
        <span class="muted">Продажи = входящий + приход − расход − текущий остаток</span>
        <?php if (!$locked): ?><button class="btn btn--primary" type="submit"><?= icon_v3('check') ?> <?= $editing ? 'Сохранить и пересчитать' : 'Закрыть смену' ?></button><?php endif; ?>
    </div>
</form>
<script>
document.querySelectorAll('[data-calc-row]').forEach(function (row) {
    var opening = Number(row.getAttribute('data-opening') || 0);
    var income = row.querySelector('input[name$="[income]"]');
    var expense = row.querySelector('input[name$="[expense]"]');
    var closing = row.querySelector('[data-closing]');
    var sold = row.querySelector('[data-sold]');
    function calc() {
        var closingValue = closing && String(closing.value).trim() !== '' ? Number(closing.value) : opening;
        var value = opening + Number(income && String(income.value).trim() !== '' ? income.value : 0) - Number(expense && String(expense.value).trim() !== '' ? expense.value : 0) - closingValue;
        if (sold) { sold.textContent = value; sold.classList.toggle('is-negative', value < 0); }
    }
    [income, expense, closing].forEach(function (input) { if (input) input.addEventListener('input', calc); });
    calc();
});
</script>
