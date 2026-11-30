<?php
/** @var array $shift */
/** @var array $items */
/** @var array|null $lock */
/** @var bool $locked */
/** @var bool $editing */
$action = $editing ? v2_url('shift/' . (int) $shift['id'] . '/edit') : v2_url('shift/' . (int) $shift['id'] . '/close');
$products = \PIZ\V2\ShiftService::products();
$openingMap = $opening ?? [];
?>
<div class="v2-page-head">
    <div><span class="v2-kicker"><?= $editing ? 'Корректировка' : 'Закрытие' ?></span><h2><?= $editing ? 'Редактирование смены №' : 'Смена №' ?><?= (int) $shift['id'] ?></h2><p><?= h(date('d.m.Y H:i', strtotime((string) $shift['opened_at']))) ?> · <?= $editing ? 'изменения пересчитают все последующие смены' : 'заполните приход, расход и фактический остаток по вкладкам' ?></p></div>
    <?php if ($editing): ?><a class="btn btn--ghost" href="<?= v2_url('shift/' . (int) $shift['id'] . '/cancel-edit') ?>"><?= icon_v2('close') ?> Выйти без сохранения</a><?php endif; ?>
</div>
<?php if ($locked): ?>
    <div class="alert alert--warn">В данный момент администратор корректирует отчетность. Пожалуйста, подождите несколько минут.</div>
<?php endif; ?>
<?php if ($lock && $editing): ?>
    <div class="card v2-lock-note"><?= icon_v2('shield') ?> Режим редактирования открыт. Пока вы здесь, продавцы не смогут закрыть текущую смену. Лимит — 15 минут.</div>
<?php endif; ?>
<form method="post" action="<?= $action ?>" class="card v2-form-card" data-v2-count-form data-shift-id="<?= (int) $shift['id'] ?>" data-editing="<?= $editing ? '1' : '0' ?>">
    <?= csrf_field() ?>

    <div class="v2-tabs" role="tablist">
        <button type="button" class="is-active" data-v2-tab="income" role="tab"><?= icon_v2('truck') ?> Приход</button>
        <button type="button" data-v2-tab="expense" role="tab"><?= icon_v2('circle-minus') ?> Расход</button>
        <button type="button" data-v2-tab="stock" role="tab"><?= icon_v2('box') ?> Остатки и продажи</button>
    </div>

    <?php foreach (['income' => 'Приход', 'expense' => 'Расход', 'stock' => 'Остатки и продажи'] as $tabKey => $tabTitle): ?>
        <div class="v2-tab-panel" data-v2-panel="<?= $tabKey ?>" <?= $tabKey !== 'income' ? 'hidden' : '' ?>>
            <div class="v2-tab-toolbar">
                <span class="v2-tab-title"><?= h($tabTitle) ?></span>
                <input class="input v2-tab-search" type="search" data-tab-search placeholder="Поиск товара…">
                <span class="v2-tab-count" data-tab-count></span>
            </div>
            <div class="table-wrap v2-table-wrap">
                <table class="table v2-count-table" data-v2-tab-table>
                    <thead>
                    <?php if ($tabKey === 'income'): ?>
                        <tr><th>Товар</th><th class="num">Входящий</th><th class="num">Приход</th></tr>
                    <?php elseif ($tabKey === 'expense'): ?>
                        <tr><th>Товар</th><th class="num">Входящий</th><th class="num">Расход</th><th>Комментарий к расходу</th></tr>
                    <?php else: ?>
                        <tr><th>Товар</th><th class="num">Входящий</th><th class="num">Приход</th><th class="num">Расход</th><th class="num">Текущий остаток</th><th class="num">Продажи</th></tr>
                    <?php endif; ?>
                    </thead>
                    <tbody>
                    <?php foreach ($products as $product):
                        $pid = (int) $product['id'];
                        $item = $items[$pid] ?? null;
                        if (!$item) continue;
                        $openingQty = (int) ($openingMap[$pid] ?? $item['opening_qty']);
                    ?>
                        <tr data-tab-row data-product-id="<?= $pid ?>" data-opening="<?= $openingQty ?>">
                            <td><strong><?= h($product['name']) ?></strong><small class="v2-sub"><?= h($product['sku'] ?: '—') ?> · <?= h($product['unit']) ?></small></td>
                            <td class="num v2-opening"><?= $openingQty ?></td>
                            <?php if ($tabKey === 'income'): ?>
                                <td class="num"><input class="input v2-qty" type="number" min="0" step="1" inputmode="numeric" name="item[<?= $pid ?>][income]" value="<?= (int) $item['income_qty'] ?>" data-income <?= $locked ? 'disabled' : '' ?>></td>
                            <?php elseif ($tabKey === 'expense'): ?>
                                <td class="num"><input class="input v2-qty" type="number" min="0" step="1" inputmode="numeric" name="item[<?= $pid ?>][expense]" value="<?= (int) $item['expense_qty'] ?>" data-expense <?= $locked ? 'disabled' : '' ?>></td>
                                <td><input class="input v2-comment" type="text" maxlength="255" name="item[<?= $pid ?>][comment]" value="<?= h($item['expense_comment']) ?>" placeholder="причина расхода" <?= $locked ? 'disabled' : '' ?>></td>
                            <?php else: ?>
                                <td class="num v2-opening" data-rd-income><?= (int) $item['income_qty'] ?></td>
                                <td class="num v2-opening" data-rd-expense><?= (int) $item['expense_qty'] ?></td>
                                <td class="num"><input class="input v2-qty" type="number" min="0" step="1" inputmode="numeric" name="item[<?= $pid ?>][closing]" value="<?= (int) $item['closing_qty'] ?>" data-closing <?= $locked ? 'disabled' : '' ?>></td>
                                <td class="num"><span class="v2-sold" data-sold><?= (int) $item['sold_qty'] ?></span></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="v2-form-actions">
        <span class="muted">Продажи = входящий + приход − расход − текущий остаток</span>
        <span class="v2-draft-status" data-v2-draft-status></span>
        <?php if (!$locked): ?><button class="btn btn--primary" type="submit"><?= icon_v2('check') ?> <?= $editing ? 'Сохранить и пересчитать' : 'Закрыть смену' ?></button><?php endif; ?>
    </div>
</form>
<script>
(function () {
    var form = document.querySelector('[data-v2-count-form]');
    if (!form) return;

    // Вкладки
    var tabs = form.querySelectorAll('[data-v2-tab]');
    var panels = form.querySelectorAll('[data-v2-panel]');
    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            var key = tab.getAttribute('data-v2-tab');
            tabs.forEach(function (t) { t.classList.toggle('is-active', t === tab); });
            panels.forEach(function (panel) { panel.hidden = panel.getAttribute('data-v2-panel') !== key; });
        });
    });

    // Поиск внутри вкладки
    form.querySelectorAll('[data-tab-search]').forEach(function (search) {
        search.addEventListener('input', function () {
            var panel = search.closest('[data-v2-panel]');
            var needle = search.value.trim().toLowerCase();
            panel.querySelectorAll('[data-tab-row]').forEach(function (row) {
                var text = row.textContent.toLowerCase();
                row.hidden = needle !== '' && text.indexOf(needle) === -1;
            });
        });
    });

    // Живой подсчёт и счётчики
    function calc() {
        var incomeTotal = 0, expenseTotal = 0;
        form.querySelectorAll('[data-tab-row]').forEach(function (row) {
            var pid = row.getAttribute('data-product-id');
            var opening = Number(row.getAttribute('data-opening') || 0);
            var income = form.querySelector('input[name="item[' + pid + '][income]"]');
            var expense = form.querySelector('input[name="item[' + pid + '][expense]"]');
            var closing = form.querySelector('input[name="item[' + pid + '][closing]"]');
            var incomeVal = income && String(income.value).trim() !== '' ? Number(income.value) : 0;
            var expenseVal = expense && String(expense.value).trim() !== '' ? Number(expense.value) : 0;
            var closingVal = closing && String(closing.value).trim() !== '' ? Number(closing.value) : opening;
            incomeTotal += incomeVal;
            expenseTotal += expenseVal;
            var sold = opening + incomeVal - expenseVal - closingVal;
            var soldEl = form.querySelector('input[name="item[' + pid + '][closing]"]') ? row.querySelector('[data-sold]') : null;
            if (soldEl) {
                soldEl.textContent = sold;
                soldEl.classList.toggle('is-negative', sold < 0);
            }
            var rdIncome = row.querySelector('[data-rd-income]');
            var rdExpense = row.querySelector('[data-rd-expense]');
            if (rdIncome) rdIncome.textContent = incomeVal;
            if (rdExpense) rdExpense.textContent = expenseVal;
        });
        var incomePanel = form.querySelector('[data-v2-panel="income"]');
        var expensePanel = form.querySelector('[data-v2-panel="expense"]');
        function countFilled(panel) {
            var n = 0;
            panel.querySelectorAll('[data-tab-row]').forEach(function (row) {
                var pid = row.getAttribute('data-product-id');
                var inputs = panel.querySelectorAll('input[name^="item[' + pid + ']"]');
                inputs.forEach(function (input) {
                    if (input.type !== 'text' && String(input.value).trim() !== '' && Number(input.value) !== 0) n++;
                    if (input.type === 'text' && String(input.value).trim() !== '') n++;
                });
            });
            return n;
        }
        var ic = incomePanel ? incomePanel.querySelector('[data-tab-count]') : null;
        var ec = expensePanel ? expensePanel.querySelector('[data-tab-count]') : null;
        if (ic) ic.textContent = 'Приход: ' + incomeTotal + ' ед. · ' + countFilled(incomePanel) + ' поз.';
        if (ec) ec.textContent = 'Расход: ' + expenseTotal + ' ед. · ' + countFilled(expensePanel) + ' поз.';
    }
    form.addEventListener('input', calc);
    calc();

    // Автосохранение черновика (только для открытой смены) + heartbeat при правке
    var shiftId = form.getAttribute('data-shift-id');
    var editing = form.getAttribute('data-editing') === '1';
    var statusEl = form.querySelector('[data-v2-draft-status]');
    var tokenInput = form.querySelector('input[name="_token"]');
    var token = tokenInput ? tokenInput.value : '';
    function collect() {
        var item = {};
        form.querySelectorAll('input[name^="item["]').forEach(function (input) {
            var m = input.name.match(/^item\[([0-9]+)\]\[([a-z]+)\]$/);
            if (!m) return;
            var pid = m[1]; var field = m[2];
            item[pid] = item[pid] || {};
            item[pid][field] = input.value;
        });
        return item;
    }
    if (!editing) {
        var timer = null;
        form.addEventListener('input', function () {
            if (statusEl) { statusEl.textContent = 'Сохраняю…'; statusEl.classList.remove('is-saved'); }
            clearTimeout(timer);
            timer = setTimeout(function () {
                fetch('<?= v2_url('shift/') ?>' + shiftId + '/draft', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json', 'X-CSRF-Token': token, 'Accept': 'application/json'},
                    body: JSON.stringify({item: collect()})
                }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d && d.ok && statusEl) { statusEl.textContent = 'Сохранено ' + d.saved_at; statusEl.classList.add('is-saved'); }
                }).catch(function () { if (statusEl) statusEl.textContent = ''; });
            }, 900);
        });
    } else {
        setInterval(function () {
            fetch('<?= v2_url('api/heartbeat') ?>', {method: 'POST', headers: {'X-CSRF-Token': token, 'Accept': 'application/json'}}).catch(function () {});
        }, 30000);
    }
})();
</script>
