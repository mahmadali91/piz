<?php
/** @var array $shifts */
/** @var array|null $current */
?>
<div class="v2-page-head">
    <div><span class="v2-kicker">Хронология</span><h2>История смен</h2><p>Каждая закрытая смена хранит приход, расход, остаток и рассчитанные продажи.</p></div>
    <?php if ($lock): ?><form method="post" action="<?= v2_url('unlock') ?>" style="display:inline"><?= csrf_field() ?><button class="btn btn--ghost" type="submit"><?= icon_v2('shield') ?> Снять блокировку</button></form><?php endif; ?>
    <?php if ($current): ?><a class="btn btn--primary" href="<?= v2_url('shift/' . (int) $current['id'] . '/close') ?>">Текущая смена №<?= (int) $current['id'] ?></a><?php endif; ?>
</div>
<section class="card">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Смена</th><th>Дата</th><th>Статус</th><th class="num">Выручка</th><th class="num">Прибыль</th><th></th></tr></thead>
            <tbody>
            <?php if ($shifts === []): ?><tr><td colspan="6" class="muted">Смен пока нет.</td></tr><?php endif; ?>
            <?php foreach ($shifts as $shift): ?>
                <tr>
                    <td><strong>№<?= (int) $shift['id'] ?></strong><small class="v2-sub"><?= h($shift['number']) ?></small></td>
                    <td><?= h(date('d.m.Y H:i', strtotime((string) $shift['opened_at']))) ?></td>
                    <td><span class="badge <?= $shift['status'] === 'open' ? 'badge--green' : 'badge--gray' ?>"><?= $shift['status'] === 'open' ? 'открыта' : 'закрыта' ?></span></td>
                    <td class="num"><?= h(money_v2((int) $shift['total_revenue_kop'])) ?></td>
                    <td class="num"><strong><?= h(money_v2((int) $shift['total_profit_kop'])) ?></strong></td>
                    <td>
                        <a class="btn btn--ghost btn--sm" href="<?= v2_url('shift/' . (int) $shift['id']) ?>">Открыть</a>
                        <?php if ($shift['status'] === 'closed' && ($user['role'] ?? '') === 'admin'): ?>
                            <a class="btn btn--ghost btn--sm" href="<?= v2_url('shift/' . (int) $shift['id'] . '/edit') ?>"><?= icon_v2('edit') ?> Изменить</a>
                        <?php elseif ($shift['status'] === 'open'): ?>
                            <a class="btn btn--ghost btn--sm" href="<?= v2_url('shift/' . (int) $shift['id'] . '/close') ?>">Закрыть</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
