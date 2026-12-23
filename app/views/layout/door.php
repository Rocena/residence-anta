<?= partial('layout/head', compact('title')) ?>
<body class="door">
<aside class="door-plate">
  <div class="door-brand"><?= wordmark() ?></div>
  <p><?= t('Vos biens, vos locataires et votre équipe, au même endroit.') ?></p>
  <?= street() ?>
</aside>
<main class="door-main" id="main">
  <?= partial('layout/theme-toggle') ?>
  <div class="door-box"><?= $content ?></div>
  <?= partial('layout/legal') ?>
</main>
<?= partial('layout/flash') ?>
</body></html>
