<?= partial('layout/head', compact('title')) ?>
<body class="door">
<main class="door-main" id="main">
  <header class="door-head"><span class="door-brand"><?= wordmark() ?></span><?= partial('layout/comfort') ?></header>
  <div class="door-box"><?= $content ?></div>
  <footer class="door-foot"><a href="/aide"><?= t('Aide') ?></a><a href="/aide#legal"><?= t('Informations juridiques') ?></a></footer>
</main>
<aside class="door-plate"><p><?= t('Votre logement, votre loyer, au même endroit.') ?></p><?= logo_roof() ?></aside>
<?= partial('layout/flash') ?>
</body></html>
