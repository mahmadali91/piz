<?php
/** @var string $content */
/** @var array|null $user */
$user = $user ?? null;
$title = $title ?? 'Смена';
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#141821">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($title) ?> — КИОСК ДОНЕР v3</title>
    <link rel="manifest" href="<?= v3_url('manifest.webmanifest') ?>">
    <link rel="icon" href="/assets/icons/favicon-32.png">
    <link rel="stylesheet" href="<?= v3_asset('base.css') ?>?v=<?= h(V3_VERSION) ?>">
    <link rel="stylesheet" href="<?= v3_asset('v3.css') ?>?v=<?= h(V3_VERSION) ?>">
</head>
<body class="v3-body">
<div class="v3-shell">
    <header class="v3-header">
        <a class="v3-brand" href="<?= v3_url('') ?>">
            <span class="v3-brand__mark">Д</span>
            <span><strong>КИОСК ДОНЕР</strong><small>v3 · сменный учёт</small></span>
        </a>
        <?php if ($user): ?>
            <nav class="v3-nav">
                <a class="<?= active_class_v3($_SERVER['REQUEST_URI'] ?? '', '/v3/') ?>" href="<?= v3_url('') ?>"><?= icon_v3('clock') ?> Смена</a>
                <a class="<?= active_class_v3($_SERVER['REQUEST_URI'] ?? '', '/v3/products') ?>" href="<?= v3_url('products') ?>"><?= icon_v3('box') ?> Товары</a>
                <a class="<?= active_class_v3($_SERVER['REQUEST_URI'] ?? '', '/v3/shifts') ?>" href="<?= v3_url('shifts') ?>"><?= icon_v3('receipt') ?> История</a>
                <?php if (($user['role'] ?? '') === 'admin'): ?>
                    <a class="<?= active_class_v3($_SERVER['REQUEST_URI'] ?? '', '/v3/analytics') ?>" href="<?= v3_url('analytics') ?>"><?= icon_v3('chart') ?> Аналитика</a>
                    <?php if (!\PIZ\V3\ShiftService::initialized()): ?>
                        <a class="<?= active_class_v3($_SERVER['REQUEST_URI'] ?? '', '/v3/starting') ?>" href="<?= v3_url('starting') ?>"><?= icon_v3('box') ?> Старт</a>
                    <?php endif; ?>
                <?php endif; ?>
            </nav>
            <div class="v3-user">
                <span class="v3-avatar"><?= h(mb_strtoupper(mb_substr((string) $user['name'], 0, 1))) ?></span>
                <span><strong><?= h($user['name']) ?></strong><small><?= $user['role'] === 'admin' ? 'Администратор' : 'Продавец' ?></small></span>
                <form method="post" action="<?= v3_url('logout') ?>"><?= csrf_field() ?><button class="v3-logout" type="submit" title="Выйти"><?= icon_v3('logout') ?></button></form>
            </div>
        <?php endif; ?>
    </header>
    <main class="v3-main">
        <?php foreach (flashes() as $flash): ?>
            <div class="alert alert--<?= $flash['type'] === 'success' ? 'success' : ($flash['type'] === 'warn' ? 'warn' : 'error') ?>"><?= h($flash['message']) ?></div>
        <?php endforeach; ?>
        <?= $content ?>
    </main>
</div>
<?php require __DIR__ . '/icons.php'; ?>
<script>
if ('serviceWorker' in navigator && location.protocol === 'https:') {
    navigator.serviceWorker.register('<?= v3_url('sw.php') ?>', {scope: '<?= V3_BASE ?>/'}).catch(function(){});
}
</script>
</body>
</html>
