<?= partial('layout/head', compact('title')) ?>
<body class="paper-body">
<header class="paper-bar"><a class="btn" href="<?= e(back('/')) ?>"><?= icon('left') . t('Retour') ?></a><?= listen() ?><button type="button" class="btn primary" data-print><?= icon('print') . t('Imprimer ou enregistrer en PDF') ?></button></header>
<main id="main"><?= $content ?></main><?= partial('layout/confirm') ?><?= partial('layout/flash') ?>
</body></html>
