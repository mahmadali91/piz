<?php
/** @var array $products */
/** @var array $categories */
/** @var array $stock */
/** @var string $query */
/** @var string $category */
/** @var bool $lowOnly */
/** @var bool $archived */
/** @var int $total */
/** @var int $activeCount */
/** @var int $units */
/** @var int $lowCount */
/** @var bool $canManage */
$user = $user ?? null;
?>
<div class="page">
    <div class="v3-page-head">
        <div><span class="v3-kicker">Справочник</span><h2>Товары</h2><p>Полное управление товарами: цены, категории, фото, архив и импорт/экспорт. Остатки ведутся по сменам.</p></div>
        <?php if ($canManage): ?>
            <button class="btn btn--primary" type="button" data-v3-product-new><?= icon_v3('plus') ?> Добавить товар</button>
        <?php endif; ?>
    </div>

    <section class="summary-grid">
        <div class="stat"><span class="stat__label">В продаже</span><span class="stat__value"><?= (int) $activeCount ?></span></div>
        <div class="stat"><span class="stat__label">Единиц на складе</span><span class="stat__value"><?= (int) $units ?></span></div>
        <div class="stat <?= $lowCount > 0 ? 'stat--accent' : '' ?>"><span class="stat__label">Заканчивается</span><span class="stat__value <?= $lowCount > 0 ? 'stat__value--red' : '' ?>"><?= (int) $lowCount ?></span></div>
    </section>

    <section class="card">
        <div class="toolbar" style="margin-bottom: 14px;">
            <form method="get" action="<?= v3_url('products') ?>" class="toolbar__left" style="gap: 8px;">
                <div class="search-box"><span class="search-box__icon"><?= icon_v3('search') ?></span><input class="input" type="search" name="q" value="<?= h($query) ?>" placeholder="Название, артикул, категория"></div>
                <select class="select" name="category"><option value="">Все категории</option><?php foreach ($categories as $c): ?><option value="<?= h($c) ?>" <?= $category === $c ? 'selected' : '' ?>><?= h($c) ?></option><?php endforeach; ?></select>
                <label class="checkbox"><input type="checkbox" name="low" value="1" <?= $lowOnly ? 'checked' : '' ?>> Мало</label>
                <label class="checkbox"><input type="checkbox" name="archived" value="1" <?= $archived ? 'checked' : '' ?>> Архив</label>
                <button class="btn btn--ghost btn--sm" type="submit"><?= icon_v3('filter') ?> Показать</button>
            </form>
            <div class="toolbar__right">
                <?php if ($canManage): ?>
                    <button class="btn btn--ghost btn--sm" type="button" data-v3-price-mode><?= icon_v3('tag') ?> Цены массово</button>
                    <button class="btn btn--ghost btn--sm" type="button" data-v3-modal-open="import-modal"><?= icon_v3('upload') ?> Импорт</button>
                    <a class="btn btn--ghost btn--sm" href="<?= v3_url('products/template') ?>"><?= icon_v3('download') ?> Шаблон</a>
                <?php endif; ?>
                <a class="btn btn--ghost btn--sm" href="<?= v3_url('products/export') . ($query !== '' ? '?q=' . urlencode($query) : '') ?>"><?= icon_v3('download') ?> Экспорт</a>
            </div>
        </div>

        <?php if ($canManage): ?>
            <div class="price-mass-panel" data-v3-price-panel hidden>
                <form method="post" action="<?= v3_url('products/prices') ?>" class="price-mass-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="ids" data-v3-price-ids value="">
                    <div class="price-mass-form__head"><strong><?= icon_v3('tag') ?> Массовое изменение цен</strong><span>Выберите товары галочками в таблице, затем укажите изменение.</span></div>
                    <div class="price-mass-form__fields">
                        <label class="field"><span class="label">Что менять</span><select class="select" name="target"><option value="sale">Цена продажи</option><option value="purchase">Себестоимость</option><option value="both">И то, и другое</option></select></label>
                        <label class="field"><span class="label">Как</span><select class="select" name="mode"><option value="percent">На процент</option><option value="amount">На сумму, ₽</option><option value="set">Установить значение</option></select></label>
                        <label class="field"><span class="label">Значение</span><input class="input" type="text" name="value" inputmode="decimal" placeholder="10"></label>
                        <button class="btn btn--primary" type="submit"><?= icon_v3('refresh') ?> Применить</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($products === []): ?>
            <div class="empty"><?= icon_v3('box') ?><p>Товары не найдены</p><?php if ($canManage): ?><button class="btn btn--soft btn--sm" type="button" data-v3-product-new>Добавить первый товар</button><?php endif; ?></div>
        <?php else: ?>
            <div class="table-wrap v3-table-wrap">
                <table class="table v3-products-table v3-cards">
                    <thead><tr>
                        <?php if ($canManage): ?><th class="num"><input type="checkbox" data-v3-check-all></th><?php endif; ?>
                        <th>Товар</th><th>Артикул</th><th>Категория</th><th class="num">Закупка</th><th class="num">Цена</th><th class="num">Остаток</th><th>Статус</th><th></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($products as $p):
                        $pid = (int) $p['id'];
                        $qty = (int) ($stock[$pid] ?? 0);
                        $low = $qty <= (int) $p['low_stock'];
                        $editData = ['id' => $pid, 'name' => $p['name'], 'sku' => $p['sku'], 'category' => $p['category'], 'unit' => $p['unit'], 'purchase_price' => v3_kop_input((int) $p['purchase_price_kop']), 'sale_price' => v3_kop_input((int) $p['sale_price_kop']), 'low_stock' => (int) $p['low_stock'], 'photo' => $p['photo'], 'photo_url' => photo_url((string) $p['photo'])];
                    ?>
                        <tr>
                            <?php if ($canManage): ?><td class="num v3-check" data-label=""><input type="checkbox" value="<?= $pid ?>" data-v3-check-item></td><?php endif; ?>
                            <td class="v3-card-title" data-label="Товар"><div class="v3-product-cell"><?php if (!empty($p['photo'])): ?><img src="<?= h(photo_url((string) $p['photo'])) ?>" alt="" width="38" height="38" loading="lazy"><?php else: ?><span class="v3-product-photo"><?= h(mb_strtoupper(mb_substr((string) $p['name'], 0, 1))) ?></span><?php endif; ?><div><strong><?= h($p['name']) ?></strong><small class="v3-sub">мин. <?= (int) $p['low_stock'] ?> <?= h($p['unit']) ?></small></div></div></td>
                            <td class="muted" data-label="Артикул"><?= h($p['sku'] ?: '—') ?></td>
                            <td data-label="Категория"><?= h($p['category']) ?></td>
                            <td class="num muted" data-label="Закупка"><?= h(money_v3((int) $p['purchase_price_kop'])) ?></td>
                            <td class="num strong" data-label="Цена"><?= h(money_v3((int) $p['sale_price_kop'])) ?></td>
                            <td class="num" data-label="Остаток"><span class="v3-stock-pill <?= $qty <= 0 ? 'is-out' : ($low ? 'is-low' : '') ?>"><?= $qty ?> <?= h($p['unit']) ?></span></td>
                            <td data-label="Статус"><?= (int) $p['active'] === 1 ? '<span class="badge badge--green">активен</span>' : '<span class="badge badge--gray">архив</span>' ?></td>
                            <td class="v3-actions-cell" data-label=""><div class="row-actions">
                                <?php if ($canManage): ?>
                                    <button class="icon-btn" type="button" title="Редактировать" data-v3-product-edit="<?= h(json_encode($editData, JSON_UNESCAPED_UNICODE)) ?>"><?= icon_v3('edit') ?></button>
                                    <button class="icon-btn" type="button" title="История цен" data-v3-price-history="<?= $pid ?>"><?= icon_v3('tag') ?></button>
                                    <form method="post" action="<?= v3_url('products/toggle') ?>" data-confirm="<?= (int) $p['active'] === 1 ? 'Убрать товар в архив?' : 'Вернуть товар в продажу?' ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $pid ?>"><button class="icon-btn" type="submit" title="<?= (int) $p['active'] === 1 ? 'В архив' : 'Вернуть' ?>"><?= (int) $p['active'] === 1 ? icon_v3('trash') : icon_v3('refresh') ?></button></form>
                                <?php endif; ?>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php if ($canManage): ?>
<div class="modal" id="product-modal" aria-hidden="true">
    <div class="modal__backdrop" data-v3-modal-close></div>
    <div class="modal__panel modal__panel--wide" role="dialog" aria-modal="true" aria-labelledby="product-modal-title">
        <div class="modal__head"><div><h3 id="product-modal-title">Новый товар</h3><p>Фото, цены и минимальный остаток</p></div><button type="button" class="icon-btn" data-v3-modal-close aria-label="Закрыть"><?= icon_v3('close') ?></button></div>
        <form method="post" action="<?= v3_url('products/save') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="">
            <div class="modal__body">
                <div class="stack">
                    <div class="product-form-photo">
                        <div class="photo-preview" data-v3-photo-preview><?= icon_v3('image') ?></div>
                        <div class="photo-actions">
                            <label class="field"><span class="label">Фото товара</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"><span class="hint">JPG, PNG или WEBP до 6 МБ.</span></label>
                            <label class="checkbox"><input type="checkbox" name="remove_photo" value="1"> Удалить текущее фото</label>
                        </div>
                    </div>
                    <div class="form-grid">
                        <label class="field span-2"><span class="label">Название *</span><input class="input" type="text" name="name" maxlength="160" required></label>
                        <label class="field"><span class="label">Артикул</span><input class="input" type="text" name="sku" maxlength="32"></label>
                        <label class="field"><span class="label">Категория</span><input class="input" type="text" name="category" list="category-list" maxlength="80"><datalist id="category-list"><?php foreach ($categories as $c): ?><option value="<?= h($c) ?>"></option><?php endforeach; ?></datalist></label>
                        <label class="field"><span class="label">Закупочная цена</span><input class="input" type="text" name="purchase_price" inputmode="decimal" placeholder="0"></label>
                        <label class="field"><span class="label">Цена продажи *</span><input class="input" type="text" name="sale_price" inputmode="decimal" required></label>
                        <label class="field"><span class="label">Единица</span><input class="input" type="text" name="unit" maxlength="16" value="шт"></label>
                        <label class="field"><span class="label">Минимальный остаток</span><input class="input" type="number" name="low_stock" min="0" max="100000" value="3"></label>
                    </div>
                    <div class="form-section price-history" data-v3-price-history-wrap hidden>
                        <div class="form-section__head"><div><h4>История изменения цен</h4></div></div>
                        <div class="price-history__list" data-v3-price-history-list></div>
                    </div>
                </div>
            </div>
            <div class="modal__foot"><button class="btn btn--ghost" type="button" data-v3-modal-close>Отмена</button><button class="btn btn--primary" type="submit">Сохранить товар</button></div>
        </form>
    </div>
</div>

<div class="modal" id="import-modal" aria-hidden="true">
    <div class="modal__backdrop" data-v3-modal-close></div>
    <div class="modal__panel" role="dialog" aria-modal="true" aria-labelledby="import-modal-title">
        <div class="modal__head"><div><h3 id="import-modal-title">Импорт товаров</h3><p>CSV с разделителем «;»</p></div><button type="button" class="icon-btn" data-v3-modal-close aria-label="Закрыть"><?= icon_v3('close') ?></button></div>
        <form method="post" action="<?= v3_url('products/import') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="modal__body">
                <label class="field"><span class="label">Файл CSV</span><input type="file" name="file" accept=".csv,text/csv" required></label>
                <label class="checkbox"><input type="checkbox" name="update_prices" value="1"> Обновлять цены у существующих товаров</label>
                <p class="hint">Колонки: Наименование; Закупка; Продажа; Категория; Артикул; Ед.; Мин. остаток.</p>
            </div>
            <div class="modal__foot"><button class="btn btn--ghost" type="button" data-v3-modal-close>Отмена</button><button class="btn btn--primary" type="submit">Загрузить</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
(function(){
    function openModal(id){ var m=document.getElementById(id); if(m){ m.removeAttribute('aria-hidden'); m.style.display='flex'; } }
    function closeModals(){ document.querySelectorAll('.modal').forEach(function(m){ m.setAttribute('aria-hidden','true'); m.style.display=''; }); }
    document.querySelectorAll('[data-v3-modal-open]').forEach(function(b){ b.addEventListener('click',function(){ openModal(b.getAttribute('data-v3-modal-open')); }); });
    document.querySelectorAll('[data-v3-modal-close]').forEach(function(b){ b.addEventListener('click',function(){ closeModals(); }); });
    document.querySelectorAll('.modal__backdrop').forEach(function(b){ b.addEventListener('click',function(){ closeModals(); }); });

    var productModal=document.getElementById('product-modal');
    if(productModal){
        var form=productModal.querySelector('form');
        var title=productModal.querySelector('#product-modal-title');
        var preview=productModal.querySelector('[data-v3-photo-preview]');
        var historyWrap=productModal.querySelector('[data-v3-price-history-wrap]');
        var historyList=productModal.querySelector('[data-v3-price-history-list]');
        function fill(d){ form.elements.id.value=d.id||''; form.elements.name.value=d.name||''; form.elements.sku.value=d.sku||''; form.elements.category.value=d.category||''; form.elements.unit.value=d.unit||'шт'; form.elements.purchase_price.value=d.purchase_price||'0'; form.elements.sale_price.value=d.sale_price||''; form.elements.low_stock.value=d.low_stock!=null?d.low_stock:3; title.textContent=d.id?'Редактировать товар':'Новый товар'; if(preview){ preview.innerHTML=''; if(d.photo_url){ var img=document.createElement('img'); img.src=d.photo_url; preview.appendChild(img); } else { preview.innerHTML='<svg class="icon"><use href="#i-image"></use></svg>'; } } if(historyWrap){ historyWrap.hidden=false; historyList.innerHTML='<p class="hint">Загрузка…</p>'; fetch('<?= v3_url('products/export') ?>'.replace('/export','') + '/..', {method:'GET'}).catch(function(){}); loadHistory(d.id); } }
        function loadHistory(id){ if(!id){ historyList.innerHTML=''; return; } historyList.innerHTML='<p class="hint">Загрузка…</p>'; fetch('<?= v3_url('products/price-history/') ?>' + id).then(function(r){ return r.json(); }).then(function(rows){ historyList.innerHTML=''; if(!rows || !rows.length){ historyList.innerHTML='<p class="hint">История появится после первого изменения цены.</p>'; return; } rows.forEach(function(r){ var d=document.createElement('div'); d.className='price-history__item'; d.innerHTML='<strong>'+r.comment+'</strong><span>'+r.user_name+' · '+r.created_at+'</span><span>'+r.old_sale+' → '+r.new_sale+'</span>'; historyList.appendChild(d); }); }).catch(function(){ historyList.innerHTML=''; }); }
        document.querySelectorAll('[data-v3-product-new]').forEach(function(b){ b.addEventListener('click',function(){ fill({}); openModal('product-modal'); }); });
        document.querySelectorAll('[data-v3-product-edit]').forEach(function(b){ b.addEventListener('click',function(){ var d={}; try{ d=JSON.parse(b.getAttribute('data-v3-product-edit')); }catch(e){} fill(d); openModal('product-modal'); }); });
        var file=productModal.querySelector('input[type=file]'); if(file){ file.addEventListener('change',function(){ var f=file.files&&file.files[0]; if(!f) return; var r=new FileReader(); r.onload=function(e){ if(preview){ preview.innerHTML=''; var img=document.createElement('img'); img.src=e.target.result; preview.appendChild(img); } }; r.readAsDataURL(f); }); }
    }

    var pricePanel=document.querySelector('[data-v3-price-panel]');
    document.querySelectorAll('[data-v3-price-mode]').forEach(function(b){ b.addEventListener('click',function(){ pricePanel.hidden=!pricePanel.hidden; }); });
    var checkAll=document.querySelector('[data-v3-check-all]');
    if(checkAll){ checkAll.addEventListener('change',function(){ document.querySelectorAll('[data-v3-check-item]').forEach(function(c){ c.checked=checkAll.checked; }); }); }
    var priceForm=document.querySelector('.price-mass-form'); var priceIds=document.querySelector('[data-v3-price-ids]');
    if(priceForm){ priceForm.addEventListener('submit',function(){ var ids=[]; document.querySelectorAll('[data-v3-check-item]:checked').forEach(function(c){ ids.push(c.value); }); if(priceIds) priceIds.value=ids.join(','); if(!ids.length){ alert('Отметьте хотя бы один товар.'); return false; } }); }
})();
</script>
