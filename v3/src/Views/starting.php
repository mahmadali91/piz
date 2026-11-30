<?php
/** @var array $products */
/** @var array $starting */
?>
<div class="v3-page-head">
    <div><span class="v3-kicker">Инициализация</span><h2>Стартовые остатки</h2><p>Введите фактическое количество каждого товара. После сохранения эти числа станут входящим остатком Смены №1.</p></div>
</div>
<form method="post" action="<?= v3_url('starting') ?>" class="card v3-form-card">
    <?= csrf_field() ?>
    <?php if (!empty($errors)): ?><div class="alert alert--error"><strong>Проверьте значения:</strong><ul><?php foreach ($errors as $err): ?><li><?= h($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <div class="alert alert--warn">Без сохранения этой таблицы открыть первую смену нельзя. Позже значения можно изменить только до создания первой смены.</div>
    <div class="table-wrap v3-table-wrap">
        <table class="table v3-table">
            <thead><tr><th>Товар</th><th>Категория</th><th class="num">Стартовый остаток</th></tr></thead>
            <tbody>
            <?php foreach ($products as $product): $pid = (int) $product['id']; $value = $posted[$pid] ?? ($starting[$pid] ?? (int) ($product['legacy_qty'] ?? 0)); ?>
                <tr>
                    <td><strong><?= h($product['name']) ?></strong><?php if ((int) $product['active'] !== 1): ?> <span class="badge badge--gray">архив</span><?php endif; ?><small class="v3-sub"><?= h($product['sku'] ?: '—') ?> · <?= h($product['unit']) ?></small></td>
                    <td><?= h($product['category']) ?></td>
                    <td class="num"><input class="input v3-qty" type="text" inputmode="numeric" pattern="[0-9]*" data-select name="qty[<?= $pid ?>]" value="<?= h($value) ?>" required></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="v3-form-actions"><a class="btn btn--ghost" href="<?= v3_url('') ?>">Отмена</a><button class="btn btn--primary" type="submit"><?= icon_v3('check') ?> Сохранить стартовые остатки</button></div>
</form>
