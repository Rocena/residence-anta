<?= partial('layout/head', compact('title')) ?>
<body class="public">
<header class="public-head"><a href="/"><?= wordmark() ?></a><?= Auth::user() ? '' : partial('layout/theme-toggle') ?></header>
<main id="main" class="public-main"><?= $content ?></main>
<?= partial('layout/legal') ?><?= partial('layout/flash') ?>
</body></html>
