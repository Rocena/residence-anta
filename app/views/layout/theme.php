<?php $now = theme(); $id = 'th-' . bin2hex(random_bytes(3)); ?>
<div class="theme-pick"><p id="<?= $id ?>"><?= t('Affichage') ?></p>
<form method="post" action="/affichage" class="seg" data-ajax="full" role="group" aria-labelledby="<?= $id ?>"><?= csrf() ?>
<?php foreach (['auto' => [t('Auto'), 'auto'], 'light' => [t('Jour'), 'sun'], 'dark' => [t('Nuit'), 'moon']] as $k => [$l, $ico]): ?><button name="theme" value="<?= $k ?>" aria-pressed="<?= $now === $k ? 'true' : 'false' ?>"<?= $k === 'auto' ? ' title="' . e(t('Suit le réglage du téléphone ou de l’ordinateur')) . '"' : '' ?>><?= icon($ico) ?><span><?= e($l) ?></span></button><?php endforeach ?>
</form></div>
