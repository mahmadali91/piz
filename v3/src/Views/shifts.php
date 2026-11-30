<?php
/** @var array $shifts */
/** @var array|null $lock */
$isAdmin = ($user['role'] ?? '') === 'admin';
?>
<div class="v3-page-head">
    <div><span class="v3-kicker">Хронология</span><h2>История смен</h2><p>Закрытую смену можно открыть для исправления (администратор): все следующие смены пересчитаются автоматически.</p></div>
</div>
<?php if ($lock): ?>
    <div class="alert alert--warn"><?= icon_v3('alert') ?> Идёт правка отчётности (смена №<?= (int) $lock['shift_id'] ?>, <?= h($lock['admin_name']) ?>). Продавцы не могут закрывать смену.
        <?php if ($isAdmin): ?>
            <form method="post" action="<?= v3_url('unlock') ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn--ghost btn--sm" type="submit">Снять блокировку</button></form>
        <?php endif; ?>
    </div>
<?php endif; ?>
<section class="card">
    <div class="v3-table-wrap">
        <table class="table v3-shifts-table v3-cards">
            <thead><tr><th>Смена</th><th>Открыта</th><th>Статус</th><th class="num">Продано</th><th class="num">Выручка</th><th class="num">Прибыль</th><th></th></tr></thead>
            <tbody>
            <?php if ($shifts === []): ?><tr><td colspan="7" class="muted">Смен пока нет.</td></tr><?php endif; ?>
            <?php foreach ($shifts as $s): ?>
                <tr>
                    <td data-label="Смена"><a href="<?= v3_url('shift/' . (int) $s['id']) ?>"><strong>№<?= (int) $s['number'] ?></strong></a><?php if ($s['edited_at']): ?><small class="v3-sub">исправлена <?= h(date('d.m H:i', strtotime((string) $s['edited_at']))) ?></small><?php endif; ?></td>
                    <td data-label="Открыта"><?= h(date('d.m.Y H:i', strtotime((string) $s['opened_at']))) ?></td>
                    <td data-label="Статус"><span class="badge <?= $s['status'] === 'open' ? 'badge--green' : 'badge--gray' ?>"><?= $s['status'] === 'open' ? 'открыта' : 'закрыта' ?></span></td>
                    <td data-label="Продано" class="num"><?= $s['status'] === 'closed' ? (int) $s['total_sold'] . ' шт' : '—' ?></td>
                    <td data-label="Выручка" class="num"><?= $s['status'] === 'closed' ? h(money_v3((int) $s['total_revenue_kop'])) : '—' ?></td>
                    <td data-label="Прибыль" class="num"><?= $s['status'] === 'closed' ? '<strong>' . h(money_v3((int) $s['total_profit_kop'])) . '</strong>' : '—' ?></td>
                    <td data-label="" class="num v3-actions-cell">
                        <?php if ($s['status'] === 'closed'): ?>
                            <a class="btn btn--ghost btn--sm" href="<?= v3_url('shift/' . (int) $s['id']) ?>"><?= icon_v3('eye') ?> Открыть</a>
                            <a class="btn btn--ghost btn--sm" href="<?= v3_url('shift/' . (int) $s['id'] . '/pdf') ?>"><?= icon_v3('download') ?> PDF</a>
                            <?php if ($isAdmin): ?><a class="btn btn--ghost btn--sm" href="<?= v3_url('shift/' . (int) $s['id'] . '/edit') ?>"><?= icon_v3('edit') ?> Исправить</a><?php endif; ?>
                        <?php else: ?>
                            <a class="btn btn--primary btn--sm" href="<?= v3_url('shift/' . (int) $s['id'] . '/close') ?>">Закрыть</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
