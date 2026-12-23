<?= partial('layout/head', compact('title')) ?>
<body class="paper-body entry-page">
<header class="paper-bar"><span class="entry-brand"><?= logo_mark() ?></span><?= listen() ?><button type="button" class="btn" data-print><?= icon('print') . t('Imprimer') ?></button></header>
<main id="main"><?= $content ?></main>
<?= partial('layout/legal') ?><?= partial('layout/confirm') ?><?= partial('layout/flash') ?>
</body></html>
