<?php
/** @var string $content */
/** @var array|null $user */
$user = $user ?? null;
$title = $title ?? 'Смена';
$focus = !empty($focus);
$navItems = [];
if ($user) {
    $isAdmin = ($user['role'] ?? '') === 'admin';
    $navItems[] = ['', 'clock', 'Смена', '/v3/'];
    $navItems[] = ['products', 'box', 'Товары', '/v3/products'];
    $navItems[] = ['shifts', 'receipt', 'История', '/v3/shifts'];
    if ($isAdmin) {
        $navItems[] = ['analytics', 'chart', 'Аналитика', '/v3/analytics'];
        if (!\PIZ\V3\ShiftService::initialized()) {
            $navItems[] = ['starting', 'box', 'Старт', '/v3/starting'];
        }
    }
}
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
<body class="v3-body<?= $focus ? ' v3-focus' : '' ?>">
<div class="v3-shell">
    <header class="v3-header">
        <a class="v3-brand" href="<?= v3_url('') ?>">
            <span class="v3-brand__mark">Д</span>
            <span><strong>КИОСК ДОНЕР</strong><small>v3 · сменный учёт</small></span>
        </a>
        <?php if ($user): ?>
            <nav class="v3-nav">
                <?php foreach ($navItems as [$href, $icon, $label, $prefix]): ?>
                    <a class="<?= active_class_v3($_SERVER['REQUEST_URI'] ?? '', $prefix) ?>" href="<?= v3_url($href) ?>"><?= icon_v3($icon) ?> <?= h($label) ?></a>
                <?php endforeach; ?>
            </nav>
            <div class="v3-user">
                <button type="button" class="v3-install-btn" data-install-trigger hidden title="Установить приложение"><?= icon_v3('download') ?><span>Установить</span></button>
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
<?php if ($user && !$focus): ?>
    <nav class="v3-tabbar" aria-label="Разделы">
        <?php foreach ($navItems as [$href, $icon, $label, $prefix]): ?>
            <a class="<?= active_class_v3($_SERVER['REQUEST_URI'] ?? '', $prefix) ?>" href="<?= v3_url($href) ?>"><?= icon_v3($icon) ?><span><?= h($label) ?></span></a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>
<?php require __DIR__ . '/icons.php'; ?>
<script src="<?= v3_asset('install.js') ?>?v=<?= h(V3_VERSION) ?>" defer></script>
<script>
if ('serviceWorker' in navigator && location.protocol === 'https:') {
    navigator.serviceWorker.register('<?= v3_url('sw.php') ?>', {scope: '<?= V3_BASE ?>/'}).catch(function(){});
}
</script>
</body>
</html>
