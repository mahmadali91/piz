<?php
/** @var array $user */
/** @var bool $initialized */
/** @var array|null $current */
/** @var array|null $last */
/** @var array|null $lock */
/** @var array $recent */
/** @var int $draftCount */
?>
<div class="v2-page-head">
    <div><span class="v2-kicker">Пакетный учёт по сменам</span><h2><?= $initialized ? 'Смена' : 'Подготовка системы' ?></h2><p>Продажи рассчитываются при закрытии смены: входящий остаток + приход − расход − фактический остаток.</p></div>
    <?php if ($initialized && !$current): ?>
        <form method="post" action="<?= v2_url('shift/open') ?>"><?= csrf_field() ?><button class="btn btn--primary" type="submit"><?= icon_v2('plus') ?> Открыть смену</button></form>
    <?php elseif ($current): ?>
        <a class="btn btn--primary" href="<?= v2_url('shift/' . (int) $current['id'] . '/close') ?>"><?= icon_v2('check') ?> Закрыть смену</a>
    <?php endif; ?>
</div>

<?php if (!$initialized): ?>
    <section class="card v2-start-card">
        <span class="v2-badge">Первый запуск</span>
        <h3>Сначала стартовые остатки</h3>
        <p>Пока не заполнена стартовая таблица, открыть первую смену нельзя. Введённые количества станут входящим остатком Смены №1.</p>
        <?php if ($user['role'] === 'admin'): ?>
            <a class="btn btn--primary" href="<?= v2_url('starting') ?>"><?= icon_v2('box') ?> Заполнить стартовые остатки</a>
        <?php else: ?>
            <div class="alert alert--warn">Система ещё настраивается администратором. Открытие смены станет доступно после заполнения стартовых остатков.</div>
        <?php endif; ?>
    </section>
<?php elseif ($current): ?>
    <?php if ($lock): ?>
        <div class="alert alert--warn"><?= icon_v2('alert') ?> Администратор сейчас корректирует старую смену. Не отправляйте закрытие текущей смены, пока редактирование не завершится.</div>
    <?php endif; ?>
    <section class="v2-grid">
        <div class="card v2-stat-card">
            <span class="v2-kicker">Открыта</span>
            <h3>Смена №<?= (int) $current['id'] ?></h3>
            <p class="muted"><?= h(date('d.m.Y H:i', strtotime((string) $current['opened_at']))) ?> · <?= h($user['name']) ?></p>
            <?php if ($draftCount > 0): ?><p class="muted">Черновик: заполнено <?= (int) $draftCount ?> поз. (автосохранение)</p><?php endif; ?>
            <a class="btn btn--primary" href="<?= v2_url('shift/' . (int) $current['id'] . '/close') ?>">Перейти к закрытию <?= icon_v2('arrow-right') ?></a>
        </div>
        <div class="card v2-stat-card">
            <span class="v2-kicker">Правило смены</span>
            <h3>Что заполнить</h3>
            <p class="muted">Приход, расход с комментарием и фактический остаток по каждой позиции. Продажи и деньги посчитаются автоматически.</p>
        </div>
    </section>
<?php else: ?>
    <section class="v2-grid">
        <div class="card v2-stat-card">
            <span class="v2-kicker">Готово к работе</span>
            <h3>Новая смена</h3>
            <p class="muted">Откройте смену, чтобы начать пакетный учёт.</p>
            <form method="post" action="<?= v2_url('shift/open') ?>"><?= csrf_field() ?><button class="btn btn--primary" type="submit"><?= icon_v2('plus') ?> Открыть смену</button></form>
        </div>
        <?php if ($last): ?>
            <div class="card v2-stat-card">
                <span class="v2-kicker">Последняя закрытая</span>
                <h3>Смена №<?= (int) $last['id'] ?></h3>
                <p class="muted"><?= h(date('d.m.Y H:i', strtotime((string) $last['opened_at']))) ?></p>
                <div class="v2-money-row"><span>Выручка</span><strong><?= h(money_v2((int) $last['total_revenue_kop'])) ?></strong></div>
                <div class="v2-money-row"><span>Прибыль</span><strong class="v2-green"><?= h(money_v2((int) $last['total_profit_kop'])) ?></strong></div>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>


<?php if ($recent !== []): ?>
    <section class="card">
        <div class="v2-list-head"><span class="v2-kicker">Недавние</span><a class="muted" href="<?= v2_url('shifts') ?>">Вся история →</a></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Смена</th><th>Дата</th><th class="num">Выручка</th><th class="num">Прибыль</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($recent as $r): ?>
                    <tr>
                        <td><strong>№<?= (int) $r['id'] ?></strong></td>
                        <td><?= h(date('d.m.Y H:i', strtotime((string) ($r['closed_at'] ?: $r['opened_at'])))) ?></td>
                        <td class="num"><?= h(money_v2((int) $r['total_revenue_kop'])) ?></td>
                        <td class="num"><strong><?= h(money_v2((int) $r['total_profit_kop'])) ?></strong></td>
                        <td><a class="btn btn--ghost btn--sm" href="<?= v2_url('shift/' . (int) $r['id']) ?>">Открыть</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
