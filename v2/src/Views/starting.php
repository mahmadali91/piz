<?php
/** @var array $products */
/** @var array $starting */
?>
<div class="v2-page-head">
    <div><span class="v2-kicker">Инициализация</span><h2>Стартовые остатки</h2><p>Введите фактическое количество каждого товара. После сохранения эти числа станут входящим остатком Смены №1.</p></div>
</div>
<form method="post" action="<?= v2_url('starting') ?>" class="card v2-form-card">
    <?= csrf_field() ?>
    <div class="alert alert--warn">Без сохранения этой таблицы открыть первую смену нельзя. Позже значения можно изменить только до создания первой смены.</div>
    <div class="table-wrap v2-table-wrap">
        <table class="table v2-table">
            <thead><tr><th>Товар</th><th>Категория</th><th class="num">Стартовый остаток</th></tr></thead>
            <tbody>
            <?php foreach ($products as $product): $pid = (int) $product['id']; $value = $starting[$pid] ?? (int) ($product['legacy_qty'] ?? 0); ?>
                <tr>
                    <td><strong><?= h($product['name']) ?></strong><?php if ((int) $product['active'] !== 1): ?> <span class="badge badge--gray">архив</span><?php endif; ?><small class="v2-sub"><?= h($product['sku'] ?: '—') ?> · <?= h($product['unit']) ?></small></td>
                    <td><?= h($product['category']) ?></td>
                    <td class="num"><input class="input v2-qty" type="number" min="0" step="1" inputmode="numeric" name="qty[<?= $pid ?>]" value="<?= (int) $value ?>" required></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="v2-form-actions"><a class="btn btn--ghost" href="<?= v2_url('') ?>">Отмена</a><button class="btn btn--primary" type="submit"><?= icon_v2('check') ?> Сохранить стартовые остатки</button></div>
</form>
