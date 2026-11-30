<?php
$focus = true;
/** @var array $shift */
/** @var list<array> $items */
/** @var array<int,array> $values */
/** @var list<string> $errors */
/** @var bool $editing */
/** @var bool $locked */
/** @var array|null $lock */
$action = v3_url('shift/' . (int) $shift['id'] . ($editing ? '/edit' : '/close'));
$groups = [];
foreach ($items as $item) {
    $isFrequent = isset($frequent[(int) $item['product_id']]);
    $groups[$isFrequent ? '★ Частые товары' : (string) $item['category']][] = $item;
}
// «Частые» — всегда первой группой, остальные категории — по алфавиту.
$top = $groups['★ Частые товары'] ?? [];
unset($groups['★ Частые товары']);
ksort($groups);
$groups = ($top ? ['★ Частые товары' => $top] : []) + $groups;
$cell = static function (array $item, string $key, array $values, bool $editing): string {
    $pid = (int) $item['product_id'];
    if (isset($values[$pid][$key])) {
        return (string) $values[$pid][$key];
    }
    if (!$editing) {
        return '';
    }
    $map = ['income' => 'income_qty', 'expense' => 'expense_qty', 'closing' => 'closing_qty', 'comment' => 'expense_comment'];
    $v = $item[$map[$key]] ?? '';
    return ($key === 'income' || $key === 'expense') && (int) $v === 0 ? '' : (string) $v;
};
$tabs = [
    'income' => ['Приход', 'truck', 'Впишите, сколько товара привезли за смену: поставки, дозаказ. Если ничего не привозили, оставьте пустым.'],
    'expense' => ['Расход', 'circle-minus', 'Впишите, сколько списали: брак, порча, на себя. Продажи вносить не нужно, они посчитаются сами. Укажите причину.'],
    'stock' => ['Остатки и продажи', 'box', 'Пересчитайте, сколько товара осталось на самом деле. Должно быть = было + приход − расход. Продано = должно быть − осталось.'],
];
?>
<div class="v3-page-head">
    <div>
        <span class="v3-kicker"><?= $editing ? 'Корректировка отчётности' : 'Закрытие смены' ?></span>
        <h2><?= $editing ? 'Правка смены №' : 'Смена №' ?><?= (int) $shift['number'] ?></h2>
        <p>Открыта <?= h(date('d.m.Y H:i', strtotime((string) $shift['opened_at']))) ?>.
            <?= $editing ? 'После сохранения все следующие смены пересчитаются автоматически: остаток этой смены станет «было» следующей.' : 'Пройдите три вкладки по порядку: Приход → Расход → Остатки. Продажи программа посчитает сама.' ?></p>
    </div>
    <?php if ($editing): ?>
        <form method="post" action="<?= v3_url('shift/' . (int) $shift['id'] . '/cancel-edit') ?>"><?= csrf_field() ?><button class="btn btn--ghost" type="submit"><?= icon_v3('close') ?> Выйти без сохранения</button></form>
    <?php endif; ?>
</div>

<div class="alert alert--warn v3-lock-banner" data-lock-banner <?= $locked ? '' : 'hidden' ?>><?= icon_v3('alert') ?> <span><?= h(\PIZ\V3\LockService::MESSAGE) ?></span></div>
<?php if ($editing): ?>
    <div class="alert alert--warn"><?= icon_v3('shield') ?> Режим правки: продавцы временно не могут закрывать смену. Блокировка держится, пока эта страница открыта (до 5 минут без активности).</div>
<?php endif; ?>
<?php if ($errors): ?>
    <div class="alert alert--error v3-errors" role="alert">
        <strong>Не удалось <?= $editing ? 'сохранить' : 'закрыть' ?> смену:</strong>
        <ul><?php foreach ($errors as $err): ?><li><?= h($err) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= $action ?>" class="v3-shift-form" data-shift-form
      data-editing="<?= $editing ? '1' : '0' ?>"
      data-token="<?= h(csrf_token()) ?>"
      data-lock-url="<?= v3_url('api/lock') ?>"
      data-heartbeat-url="<?= v3_url('api/heartbeat') ?>"
      data-draft-url="<?= v3_url('shift/' . (int) $shift['id'] . '/draft') ?>"
      data-cancel-url="<?= v3_url('shift/' . (int) $shift['id'] . '/cancel-edit') ?>"
      data-initial-locked="<?= $locked ? '1' : '0' ?>">
    <?= csrf_field() ?>

    <div class="card v3-form-card">
        <div class="v3-tabs" role="tablist">
            <?php $n = 0; foreach ($tabs as $key => [$title, $icon]): $n++; ?>
                <button type="button" role="tab" class="v3-tab <?= $n === 1 ? 'is-active' : '' ?>" data-tab="<?= $key ?>">
                    <span class="v3-tab__num"><?= $n ?></span> <?= icon_v3($icon) ?> <?= h($title) ?> <b class="v3-tab__badge" data-badge="<?= $key ?>"></b>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="v3-tab-tools">
            <div class="v3-toolbar__search"><?= icon_v3('search') ?><input class="input" type="search" placeholder="Найти товар" data-search autocomplete="off"></div>
            <span class="v3-draft muted" data-draft-status><?= $editing ? '' : 'Черновик сохраняется автоматически' ?></span>
        </div>

        <?php foreach ($tabs as $key => [$title, $icon, $hint]): ?>
            <div class="v3-panel" data-panel="<?= $key ?>" <?= $key !== 'income' ? 'hidden' : '' ?>>
                <p class="v3-hint"><?= h($hint) ?></p>
                <?php if ($key === 'stock' && !$editing): ?>
                    <div class="v3-stock-tools">
                        <div class="v3-chips" role="group" aria-label="Фильтр">
                            <button type="button" class="v3-chip is-active" data-filter="all">Все</button>
                            <button type="button" class="v3-chip" data-filter="unset">Не посчитаны <b data-count-unset>0</b></button>
                            <button type="button" class="v3-chip" data-filter="bad">Ошибки <b data-count-bad>0</b></button>
                        </div>
                        <button type="button" class="btn btn--ghost btn--sm" data-fill-unset title="Пустые остатки станут равны «должно быть»: продаж по этим товарам нет"><?= icon_v3('check') ?> Пустые = ничего не продано</button>
                    </div>
                <?php endif; ?>
                <div class="v3-table-wrap">
                    <table class="table v3-table">
                        <thead>
                        <?php if ($key === 'income'): ?>
                            <tr><th>Товар</th><th class="num">Было на начало</th><th class="num">Привезли</th></tr>
                        <?php elseif ($key === 'expense'): ?>
                            <tr><th>Товар</th><th class="num">Было + привезли</th><th class="num">Списали</th><th>Причина списания</th></tr>
                        <?php else: ?>
                            <tr><th>Товар</th><th class="num">Должно быть</th><th class="num">Осталось</th><th class="num">Продано</th></tr>
                        <?php endif; ?>
                        </thead>
                        <?php foreach ($groups as $category => $rows): ?>
                            <tbody data-group>
                            <tr class="v3-cat-row"><th colspan="4"><?php if ($category === '★ Частые товары'): ?><span class="v3-dot"></span>Частые товары<?php else: ?><?= h($category) ?><?php endif; ?> <span class="muted">· <?= count($rows) ?></span></th></tr>
                            <?php foreach ($rows as $item):
                                $pid = (int) $item['product_id'];
                                $income = $cell($item, 'income', $values, $editing);
                                $expense = $cell($item, 'expense', $values, $editing);
                                $closing = $cell($item, 'closing', $values, $editing);
                                $comment = $cell($item, 'comment', $values, $editing);
                                ?>
                                <tr class="v3-row" data-row data-pid="<?= $pid ?>"
                                    data-name="<?= h(mb_strtolower((string) $item['name'] . ' ' . (string) ($item['sku'] ?? ''))) ?>"
                                    data-opening="<?= (int) $item['opening_qty'] ?>"
                                    data-sale="<?= (int) $item['sale_price_kop'] ?>"
                                    data-cost="<?= (int) $item['cost_price_kop'] ?>"
                                    data-title="<?= h($item['name']) ?>">
                                    <td class="v3-name">
                                        <?php if (!empty($item['photo'])): ?><img class="v3-thumb" src="<?= h(photo_url($item['photo'])) ?>" alt="" loading="lazy" width="36" height="36"><?php endif; ?>
                                        <span><strong><?= h($item['name']) ?></strong><small class="v3-sub"><?= h((string) $item['unit']) ?><?= (int) $item['product_active'] === 1 ? '' : ' · архив' ?></small></span>
                                    </td>
                                    <?php if ($key === 'income'): ?>
                                        <td class="num v3-muted"><?= (int) $item['opening_qty'] ?></td>
                                        <td class="num"><input class="input v3-qty" type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" name="item[<?= $pid ?>][income]" value="<?= h($income) ?>" placeholder="0" data-f="income"></td>
                                    <?php elseif ($key === 'expense'): ?>
                                        <td class="num v3-muted" data-show="have">0</td>
                                        <td class="num"><input class="input v3-qty" type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" name="item[<?= $pid ?>][expense]" value="<?= h($expense) ?>" placeholder="0" data-f="expense"></td>
                                        <td><input class="input v3-comment" type="text" maxlength="255" name="item[<?= $pid ?>][comment]" value="<?= h($comment) ?>" placeholder="брак, порча, на себя…" data-f="comment"></td>
                                    <?php else: ?>
                                        <td class="num"><strong data-show="expected">0</strong><small class="v3-sub" data-show="breakdown"></small></td>
                                        <td class="num"><input class="input v3-qty v3-closing" type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" name="item[<?= $pid ?>][closing]" value="<?= h($closing) ?>" placeholder="—" data-f="closing"></td>
                                        <td class="num v3-sold-cell"><strong data-show="sold">0</strong><small class="v3-sub" data-show="money"></small></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        <?php endforeach; ?>
                    </table>
                </div>
                <div class="v3-panel-foot">
                    <?php if ($key === 'income'): ?>
                        <span class="muted">Привезли всего: <b data-total="income">0</b> ед. · позиций: <b data-total="income-pos">0</b></span>
                    <?php elseif ($key === 'expense'): ?>
                        <span class="muted">Списали всего: <b data-total="expense">0</b> ед. · позиций: <b data-total="expense-pos">0</b></span>
                    <?php else: ?>
                        <span class="muted">Посчитано остатков: <b data-counted>0</b> из <?= count($items) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="v3-bottom" data-bottom>
        <div class="v3-bottom__stats">
            <div><span>Продано</span><strong data-sum-sold>0 шт</strong></div>
            <div><span>Выручка</span><strong data-sum-revenue>0 ₽</strong></div>
            <div class="v3-hide-m"><span>Себестоимость</span><strong data-sum-cost>0 ₽</strong></div>
            <div class="v3-hide-m"><span>Списано</span><strong data-sum-expense>0 ₽</strong></div>
            <div><span>Прибыль</span><strong class="v3-green" data-sum-profit>0 ₽</strong></div>
        </div>
        <div class="v3-bottom__btns">
            <button type="button" class="btn btn--ghost btn--lg" data-nav="back" hidden>Назад</button>
            <?php if ($editing): ?>
                <label class="checkbox v3-reprice" data-reprice hidden title="Пересчитать выручку и себестоимость этой смены по ценам из каталога"><input type="checkbox" name="reprice" value="1"> Цены каталога</label>
            <?php endif; ?>
            <button type="button" class="btn btn--primary btn--lg v3-grow" data-nav="next">Далее</button>
            <button type="button" class="btn btn--success btn--lg v3-grow" data-open-confirm hidden><?= icon_v3('check') ?> <?= $editing ? 'Проверить и сохранить' : 'Закрыть смену' ?></button>
        </div>
    </div>

    <dialog class="v3-dialog" data-confirm>
        <h3><?= $editing ? 'Сохранить правки?' : 'Закрыть смену?' ?></h3>
        <div class="v3-dialog__body" data-confirm-body></div>
        <div class="v3-dialog__actions">
            <button type="button" class="btn btn--ghost" data-confirm-cancel>Вернуться</button>
            <button type="submit" class="btn btn--primary" data-confirm-submit><?= $editing ? 'Сохранить и пересчитать' : 'Закрыть смену' ?></button>
        </div>
    </dialog>
</form>
<script src="<?= v3_asset('v3.js') ?>?v=<?= h(V3_VERSION) ?>" defer></script>
