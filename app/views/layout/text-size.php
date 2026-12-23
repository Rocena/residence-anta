<?php $now = text_size(); $id = 'ts-' . bin2hex(random_bytes(3)); ?>
<div class="theme-pick text-pick"><p id="<?= $id ?>"><?= t('Taille du texte') ?></p>
<form method="post" action="/affichage/texte" class="seg" data-ajax="full" role="group" aria-labelledby="<?= $id ?>"><?= csrf() ?>
<?php foreach (['normal' => t('Normal'), 'large' => t('Grand'), 'huge' => t('Très grand')] as $k => $l): ?><button name="size" value="<?= $k ?>" aria-pressed="<?= $now === $k ? 'true' : 'false' ?>"><b class="aa is-<?= $k ?>" aria-hidden="true">A</b><span><?= e($l) ?></span></button><?php endforeach ?>
</form></div>
