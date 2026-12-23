<?php
// Guide en images, plein écran, à faire glisser. $slides : titre, texte, dessin, lien. $end : le dernier bouton (HTML).
$count = count($slides); ?>
<div class="story-in" data-story>
<header class="story-head"><ol class="story-steps" aria-hidden="true"><?php foreach ($slides as $i => $s): ?><li<?= $i ? '' : ' class="is-now"' ?>></li><?php endforeach ?></ol><div class="story-tools"><p tabindex="-1" autofocus><?= e($label) ?></p><?= listen('bare') ?><?= $close ?></div></header>
<div class="story-track" tabindex="0" role="group" aria-label="<?= e($label) ?>"><?php foreach ($slides as $i => $s): ?><section class="story-slide<?= $i ? '' : ' is-on' ?>" aria-label="<?= e(t('Étape %d sur %d', $i + 1, $count)) ?>"><div class="story-art"><?= scene($s['art']) ?></div><div class="story-text"><h2><?= e($s['title']) ?></h2><p><?= e($s['text']) ?></p><?php if (!empty($s['link'])): ?><a href="<?= e($s['link']) ?>"><?= t('Essayer maintenant') . icon('right') ?></a><?php endif ?></div></section><?php endforeach ?></div>
<footer class="story-foot"><button type="button" class="story-back" data-story-go="-1" aria-label="<?= t('Précédent') ?>" hidden><?= icon('left') ?></button><button type="button" class="btn big" data-story-go="1" hidden><?= t('Suivant') ?></button><div data-story-end><?= $end ?></div></footer>
</div>
