<?php // Gardée sur l'appareil par sw.js : ne jamais y mettre le nom ou les données d'une personne. ?>
<?= partial('layout/head', compact('title')) ?>
<body class="offline">
<header><?= wordmark() ?><?= listen() ?></header>
<main id="main"><?= $content ?></main>
</body></html>
