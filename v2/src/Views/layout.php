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
    <title><?= h($title) ?> — КИОСК ДОНЕР v2</title>
    <link rel="manifest" href="<?= v2_url('manifest.webmanifest') ?>">
    <link rel="icon" href="/assets/icons/favicon-32.png">
    <link rel="stylesheet" href="/assets/css/app.css">
    <link rel="stylesheet" href="<?= v2_asset('v2.css') ?>?v=<?= h(V2_VERSION) ?>">
</head>
<body class="v2-body">
<div class="v2-shell">
    <header class="v2-header">
        <a class="v2-brand" href="<?= v2_url('') ?>">
            <span class="v2-brand__mark">Д</span>
            <span><strong>КИОСК ДОНЕР</strong><small>v2 · сменный учёт</small></span>
        </a>
        <?php if ($user): ?>
            <nav class="v2-nav">
                <a class="<?= active_class_v2($_SERVER['REQUEST_URI'] ?? '', '/v2/') ?>" href="<?= v2_url('') ?>"><?= icon_v2('clock') ?> Смена</a>
                <a class="<?= active_class_v2($_SERVER['REQUEST_URI'] ?? '', '/v2/products') ?>" href="<?= v2_url('products') ?>"><?= icon_v2('box') ?> Товары</a>
                <a class="<?= active_class_v2($_SERVER['REQUEST_URI'] ?? '', '/v2/shifts') ?>" href="<?= v2_url('shifts') ?>"><?= icon_v2('receipt') ?> История</a>
                <?php if (($user['role'] ?? '') === 'admin'): ?>
                    <a class="<?= active_class_v2($_SERVER['REQUEST_URI'] ?? '', '/v2/analytics') ?>" href="<?= v2_url('analytics') ?>"><?= icon_v2('chart') ?> Аналитика</a>
                    <?php if (!\PIZ\V2\ShiftService::initialized()): ?>
                        <a class="<?= active_class_v2($_SERVER['REQUEST_URI'] ?? '', '/v2/starting') ?>" href="<?= v2_url('starting') ?>"><?= icon_v2('box') ?> Старт</a>
                    <?php endif; ?>
                <?php endif; ?>
            </nav>
            <div class="v2-user">
                <span class="v2-avatar"><?= h(mb_strtoupper(mb_substr((string) $user['name'], 0, 1))) ?></span>
                <span><strong><?= h($user['name']) ?></strong><small><?= $user['role'] === 'admin' ? 'Администратор' : 'Продавец' ?></small></span>
                <form method="post" action="<?= v2_url('logout') ?>"><?= csrf_field() ?><button class="v2-logout" type="submit" title="Выйти"><?= icon_v2('logout') ?></button></form>
            </div>
        <?php endif; ?>
    </header>
    <main class="v2-main">
        <?php foreach (flashes() as $flash): ?>
            <div class="alert alert--<?= $flash['type'] === 'success' ? 'success' : ($flash['type'] === 'warn' ? 'warn' : 'error') ?>"><?= h($flash['message']) ?></div>
        <?php endforeach; ?>
        <?= $content ?>
    </main>
</div>
<?php require __DIR__ . '/icons.php'; ?>
<script>
if ('serviceWorker' in navigator && location.protocol === 'https:') {
    navigator.serviceWorker.register('<?= v2_url('sw.php') ?>', {scope: '<?= V2_BASE ?>/'}).catch(function(){});
}
</script>
</body>
</html>
