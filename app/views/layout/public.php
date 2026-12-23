<?= partial('layout/head', compact('title')) ?>
<body class="public">
<header class="public-head"><a href="/"><?= wordmark() ?></a><span class="door-tools"><?= Auth::user() ? listen() : partial('layout/comfort') ?></span></header>
<main id="main" class="public-main"><?= $content ?></main>
<?= partial('layout/legal') ?><?= partial('layout/flash') ?>
</body></html>
