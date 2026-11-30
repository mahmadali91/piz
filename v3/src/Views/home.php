<?php
/** @var array $user */
/** @var bool $initialized */
/** @var array|null $current */
/** @var list<array> $recent */
/** @var array|null $lock */
/** @var int $draftCount */
$isAdmin = ($user['role'] ?? '') === 'admin';
?>
<div class="v3-page-head">
    <div><span class="v3-kicker">Учёт по сменам</span><h2><?= $initialized ? 'Смена' : 'Подготовка системы' ?></h2>
        <p>Продажи считаются при закрытии смены: <strong>было + приход − расход − остаток</strong>. Чеки и типы оплаты не нужны.</p></div>
</div>

<?php if (!$initialized): ?>
    <section class="card v3-start-card">
        <span class="v3-badge">Первый запуск</span>
        <h3>Сначала стартовые остатки</h3>
        <p>Пока не заполнена стартовая таблица, открыть первую смену нельзя. Введённые количества станут входящим остатком Смены №1.</p>
        <?php if ($isAdmin): ?>
            <a class="btn btn--primary" href="<?= v3_url('starting') ?>"><?= icon_v3('box') ?> Заполнить стартовые остатки</a>
        <?php else: ?>
            <div class="alert alert--warn">Система настраивается администратором. Открытие смены станет доступно после ввода стартовых остатков.</div>
        <?php endif; ?>
    </section>
<?php else: ?>
    <?php if ($lock): ?>
        <div class="alert alert--warn"><?= icon_v3('alert') ?> <?= h(\PIZ\V3\LockService::MESSAGE) ?></div>
    <?php endif; ?>
    <section class="v3-grid">
        <?php if ($current): ?>
            <div class="card v3-stat-card v3-stat-card--main">
                <span class="v3-kicker">Открыта</span>
                <h3>Смена №<?= (int) $current['number'] ?></h3>
                <p class="muted">С <?= h(date('d.m.Y H:i', strtotime((string) $current['opened_at']))) ?><?= $draftCount > 0 ? ' · есть черновик' : '' ?></p>
                <a class="btn btn--primary btn--lg" href="<?= v3_url('shift/' . (int) $current['id'] . '/close') ?>"><?= icon_v3('check') ?> <?= $draftCount > 0 ? 'Продолжить закрытие' : 'Закрыть смену' ?></a>
            </div>
        <?php else: ?>
            <div class="card v3-stat-card v3-stat-card--main">
                <span class="v3-kicker">Готово к работе</span>
                <h3>Новая смена</h3>
                <p class="muted">Входящие остатки подставятся из прошлой закрытой смены.</p>
                <form method="post" action="<?= v3_url('shift/open') ?>"><?= csrf_field() ?><button class="btn btn--primary btn--lg" type="submit"><?= icon_v3('plus') ?> Открыть смену</button></form>
            </div>
        <?php endif; ?>
        <div class="card v3-stat-card">
            <span class="v3-kicker">Как это работает</span>
            <h3>Три шага при закрытии</h3>
            <ol class="v3-steps">
                <li><b>Приход</b> — сколько привезли за смену.</li>
                <li><b>Расход</b> — сколько списали (брак, порча) и почему.</li>
                <li><b>Остатки</b> — сколько реально осталось. Программа сама посчитает продажи.</li>
            </ol>
            <p class="muted">Пример: было 10, привезли 5, списали 2 → должно быть 13. Осталось 8 → продано 5.</p>
        </div>
    </section>

    <?php if ($recent): ?>
        <section class="card">
            <div class="v3-card-head"><h3>Последние смены</h3><a href="<?= v3_url('shifts') ?>">Вся история</a></div>
            <div class="v3-table-wrap">
                <table class="table v3-cards">
                    <thead><tr><th>Смена</th><th>Закрыта</th><th class="num">Продано</th><th class="num">Выручка</th><th class="num">Прибыль</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $s): ?>
                        <tr onclick="location='<?= v3_url('shift/' . (int) $s['id']) ?>'" class="is-link">
                            <td data-label="Смена"><a href="<?= v3_url('shift/' . (int) $s['id']) ?>"><strong>№<?= (int) $s['number'] ?></strong></a></td>
                            <td data-label="Закрыта"><?= h(date('d.m.Y H:i', strtotime((string) $s['closed_at']))) ?></td>
                            <td data-label="Продано" class="num"><?= (int) $s['total_sold'] ?> шт</td>
                            <td data-label="Выручка" class="num"><?= h(money_v3((int) $s['total_revenue_kop'])) ?></td>
                            <td data-label="Прибыль" class="num"><strong class="v3-green"><?= h(money_v3((int) $s['total_profit_kop'])) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>
