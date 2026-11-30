<?php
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
    $groups[(string) $item['category']][] = $item;
}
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
?>
<div class="v3-page-head">
    <div>
        <span class="v3-kicker"><?= $editing ? 'Корректировка отчётности' : 'Закрытие смены' ?></span>
        <h2><?= $editing ? 'Правка смены №' : 'Смена №' ?><?= (int) $shift['number'] ?></h2>
        <p>Открыта <?= h(date('d.m.Y H:i', strtotime((string) $shift['opened_at']))) ?>.
            <?= $editing ? 'После сохранения все последующие смены будут пересчитаны автоматически.' : 'Заполните приход, расход и фактический остаток — продажи посчитаются сами.' ?></p>
    </div>
    <?php if ($editing): ?>
        <form method="post" action="<?= v3_url('shift/' . (int) $shift['id'] . '/cancel-edit') ?>"><?= csrf_field() ?><button class="btn btn--ghost" type="submit"><?= icon_v3('close') ?> Выйти без сохранения</button></form>
    <?php endif; ?>
</div>

<div class="alert alert--warn v3-lock-banner" data-lock-banner <?= $locked ? '' : 'hidden' ?>><?= icon_v3('alert') ?> <span><?= h(\PIZ\V3\LockService::MESSAGE) ?></span></div>
<?php if ($editing): ?>
    <div class="alert alert--warn" data-edit-banner><?= icon_v3('shield') ?> Режим правки: продавцы временно не могут закрывать смену. Блокировка продлевается, пока эта страница открыта.</div>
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

    <div class="v3-toolbar card">
        <div class="v3-progress">
            <div class="v3-progress__text"><strong data-counted>0</strong> из <?= count($items) ?> остатков посчитано</div>
            <div class="v3-progress__bar"><span data-progress-bar></span></div>
        </div>
        <div class="v3-toolbar__search"><?= icon_v3('search') ?><input class="input" type="search" placeholder="Найти товар" data-search autocomplete="off"></div>
        <div class="v3-chips" role="group" aria-label="Фильтр">
            <button type="button" class="v3-chip is-active" data-filter="all">Все</button>
            <button type="button" class="v3-chip" data-filter="unset">Не посчитаны <b data-count-unset>0</b></button>
            <button type="button" class="v3-chip" data-filter="moved">С движением <b data-count-moved>0</b></button>
            <button type="button" class="v3-chip" data-filter="bad">Ошибки <b data-count-bad>0</b></button>
        </div>
        <?php if (!$editing): ?>
            <button type="button" class="btn btn--ghost btn--sm" data-fill-unset title="Пустые остатки считаются ожидаемыми: продаж по этим товарам нет"><?= icon_v3('check') ?> Пустые = без продаж</button>
        <?php endif; ?>
        <span class="v3-draft muted" data-draft-status><?= $editing ? '' : 'Черновик сохраняется автоматически' ?></span>
    </div>

    <div class="card v3-form-card">
        <div class="v3-table-wrap">
            <table class="table v3-table v3-count-table">
                <thead>
                <tr>
                    <th>Товар</th>
                    <th class="num">Было</th>
                    <th class="num">Приход</th>
                    <th class="num">Расход</th>
                    <th class="num">Текущий остаток</th>
                    <th class="num">Продано</th>
                </tr>
                </thead>
                <?php foreach ($groups as $category => $rows): ?>
                    <tbody data-group>
                    <tr class="v3-cat-row"><th colspan="6"><?= h($category) ?> <span class="muted">· <?= count($rows) ?></span></th></tr>
                    <?php foreach ($rows as $item):
                        $pid = (int) $item['product_id'];
                        $income = $cell($item, 'income', $values, $editing);
                        $expense = $cell($item, 'expense', $values, $editing);
                        $closing = $cell($item, 'closing', $values, $editing);
                        $comment = $cell($item, 'comment', $values, $editing);
                        $unitLabel = (string) $item['unit'];
                        ?>
                        <tr class="v3-row" data-row
                            data-name="<?= h(mb_strtolower((string) $item['name'] . ' ' . (string) ($item['sku'] ?? ''))) ?>"
                            data-opening="<?= (int) $item['opening_qty'] ?>"
                            data-sale="<?= (int) $item['sale_price_kop'] ?>"
                            data-cost="<?= (int) $item['cost_price_kop'] ?>"
                            data-title="<?= h($item['name']) ?>">
                            <td class="v3-name">
                                <?php if (!empty($item['photo'])): ?><img class="v3-thumb" src="<?= h(photo_url($item['photo'])) ?>" alt="" loading="lazy" width="36" height="36"><?php endif; ?>
                                <span><strong><?= h($item['name']) ?></strong><small class="v3-sub"><?= h($item['sku'] ?: '') ?><?= $item['sku'] ? ' · ' : '' ?><?= h($unitLabel) ?><?= (int) $item['product_active'] === 1 ? '' : ' · архив' ?></small></span>
                            </td>
                            <td class="num v3-opening" data-label="Было"><?= (int) $item['opening_qty'] ?></td>
                            <td class="num" data-label="Приход"><input class="input v3-qty" type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" name="item[<?= $pid ?>][income]" value="<?= h($income) ?>" placeholder="0" data-f="income"></td>
                            <td class="num v3-expense-cell" data-label="Расход">
                                <input class="input v3-qty" type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" name="item[<?= $pid ?>][expense]" value="<?= h($expense) ?>" placeholder="0" data-f="expense">
                                <input class="input v3-comment" type="text" maxlength="255" name="item[<?= $pid ?>][comment]" value="<?= h($comment) ?>" placeholder="Причина: брак, порча…" data-f="comment" <?= ($expense !== '' && (int) $expense > 0) || $comment !== '' ? '' : 'hidden' ?>>
                            </td>
                            <td class="num" data-label="Остаток"><input class="input v3-qty v3-closing" type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" name="item[<?= $pid ?>][closing]" value="<?= h($closing) ?>" placeholder="<?= (int) $item['opening_qty'] ?>" data-f="closing"></td>
                            <td class="num v3-sold-cell" data-label="Продано"><strong data-sold>0</strong><small class="v3-sub" data-money></small></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                <?php endforeach; ?>
            </table>
        </div>
    </div>

    <div class="v3-summary" data-summary>
        <div class="v3-summary__cells">
            <div><span>Продано</span><strong data-sum-sold>0 шт</strong></div>
            <div><span>Выручка</span><strong data-sum-revenue>0 ₽</strong></div>
            <div><span>Себестоимость</span><strong data-sum-cost>0 ₽</strong></div>
            <div><span>Списано</span><strong data-sum-expense>0 ₽</strong></div>
            <div><span>Прибыль</span><strong class="v3-green" data-sum-profit>0 ₽</strong></div>
        </div>
        <div class="v3-summary__actions">
            <?php if ($editing): ?>
                <label class="checkbox v3-reprice" title="Пересчитать выручку и себестоимость этой смены по ценам из каталога"><input type="checkbox" name="reprice" value="1"> Цены из каталога</label>
            <?php endif; ?>
            <button class="btn btn--primary" type="button" data-open-confirm><?= icon_v3('check') ?> <?= $editing ? 'Проверить и сохранить' : 'Проверить и закрыть' ?></button>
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
