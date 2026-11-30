<?php /** @var string|null $error */ /** @var string|null $oldLogin */ ?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#141821">
    <meta name="robots" content="noindex, nofollow">
    <title>Вход — КИОСК ДОНЕР v3</title>
    <link rel="manifest" href="<?= v3_url('manifest.webmanifest') ?>">
    <link rel="icon" href="/assets/icons/favicon-32.png">
    <link rel="stylesheet" href="<?= v3_asset('base.css') ?>?v=<?= h(V3_VERSION) ?>">
    <link rel="stylesheet" href="<?= v3_asset('v3.css') ?>?v=<?= h(V3_VERSION) ?>">
</head>
<body class="v3-login-body">
<div class="v3-login">
    <div class="v3-login__left">
        <div class="v3-brand v3-brand--light"><span class="v3-brand__mark">Д</span><span><strong>КИОСК ДОНЕР</strong><small>v3 · сменный учёт</small></span></div>
        <span class="v3-kicker">новая версия · пакетный учёт</span>
        <h1>Одна смена.<br>Точные остатки.</h1>
        <p>Закрывайте смену одной таблицей: приход, расход и фактический остаток. Продажи система посчитает сама.</p>
        <ul class="v3-login__features">
            <li><?= icon_v3('check') ?> Стартовые остатки и первая смена</li>
            <li><?= icon_v3('check') ?> Каскадный пересчёт истории</li>
            <li><?= icon_v3('check') ?> Аналитика по каждому товару</li>
        </ul>
    </div>
    <div class="v3-login__right">
        <div class="v3-login__card">
            <span class="v3-brand__mark">Д</span>
            <h2>Вход в v3</h2>
            <p class="muted">Используйте логин и пароль администратора киоска.</p>
            <?php if (!empty($error)): ?><div class="alert alert--error"><?= h($error) ?></div><?php endif; ?>
            <form method="post" action="<?= v3_url('login') ?>" class="stack" style="gap:12px;margin-top:18px;">
                <?= csrf_field() ?>
                <label class="field"><span class="label">Логин</span><span class="input-group"><span class="input-group__icon"><?= icon_v3('user') ?></span><input class="input" name="login" value="<?= h($oldLogin ?? '') ?>" required autofocus autocomplete="username" placeholder="admin"></span></label>
                <label class="field"><span class="label">Пароль</span><span class="input-group"><span class="input-group__icon"><?= icon_v3('key') ?></span><input class="input" type="password" name="password" required autocomplete="current-password" placeholder="••••••••"></span></label>
                <button class="btn btn--primary btn--block" type="submit">Войти <?= icon_v3('arrow-right') ?></button>
            </form>
            <p class="v3-login__hint">Это отдельная версия. Старый кабинет на <a href="/">piz.itop7.ru</a> продолжает работать.</p>
        </div>
        <p class="v3-login__footer">КИОСК ДОНЕР v3 · <?= h(V3_VERSION) ?></p>
    </div>
</div>
<?php require __DIR__ . '/icons.php'; ?>
<script src="<?= v3_asset('install.js') ?>?v=<?= h(V3_VERSION) ?>" defer></script>
<script>
if ('serviceWorker' in navigator && location.protocol === 'https:') {
    navigator.serviceWorker.register('<?= v3_url('sw.php') ?>', {scope: '<?= V3_BASE ?>/'}).catch(function(){});
}
</script>
</body>
</html>
