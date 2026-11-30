<?php
/** @var array $products */
/** @var array $categories */
/** @var array $stock */
/** @var string $query */
/** @var string $category */
/** @var int $total */
?>
<div class="v2-page-head">
    <div><span class="v2-kicker">Справочник</span><h2>Товары</h2><p>Товары и цены скопированы из старой версии. Здесь виден текущий остаток по последней смене.</p></div>
    <span class="v2-count-badge"><?= (int) $total ?> позиций</span>
</div>
<form method="get" action="<?= v2_url('products') ?>" class="card v2-filter-card">
    <label class="field v2-grow"><span class="label">Поиск</span><input class="input" type="search" name="q" value="<?= h($query) ?>" placeholder="Название, артикул, категория"></label>
    <label class="field"><span class="label">Категория</span><select class="select" name="category"><option value="">Все</option><?php foreach ($categories as $c): ?><option value="<?= h($c) ?>" <?= $category === $c ? 'selected' : '' ?>><?= h($c) ?></option><?php endforeach; ?></select></label>
    <button class="btn btn--primary btn--sm" type="submit"><?= icon_v2('filter') ?> Показать</button>
    <?php if ($query !== '' || $category !== ''): ?><a class="btn btn--ghost btn--sm" href="<?= v2_url('products') ?>">Сбросить</a><?php endif; ?>
</form>
<section class="card">
    <div class="table-wrap">
        <table class="table v2-products-table">
            <thead><tr><th>Товар</th><th>Артикул</th><th>Категория</th><th class="num">Закупка</th><th class="num">Цена</th><th class="num">Остаток</th><th>Статус</th></tr></thead>
            <tbody>
            <?php if ($products === []): ?><tr><td colspan="7" class="muted">Товары не найдены.</td></tr><?php endif; ?>
            <?php foreach ($products as $p): $pid = (int) $p['id']; $qty = (int) ($stock[$pid] ?? 0); ?>
                <tr>
                    <td><div class="v2-product-cell"><?php if (!empty($p['photo'])): ?><img src="<?= h(photo_url((string) $p['photo'])) ?>" alt="" width="38" height="38" loading="lazy"><?php else: ?><span class="v2-product-photo"><?= h(mb_substr((string) $p['name'], 0, 1)) ?></span><?php endif; ?><div><strong><?= h($p['name']) ?></strong><small class="v2-sub"><?= h($p['unit']) ?></small></div></div></td>
                    <td class="muted"><?= h($p['sku'] ?: '—') ?></td>
                    <td><?= h($p['category']) ?></td>
                    <td class="num muted"><?= h(money_v2((int) $p['purchase_price_kop'])) ?></td>
                    <td class="num"><strong><?= h(money_v2((int) $p['sale_price_kop'])) ?></strong></td>
                    <td class="num"><span class="v2-stock-pill <?= $qty <= 0 ? 'is-out' : '' ?>"><?= $qty ?> <?= h($p['unit']) ?></span></td>
                    <td><?= (int) $p['active'] === 1 ? '<span class="badge badge--green">активен</span>' : '<span class="badge badge--gray">архив</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
