<?php [$title, $text] = $tour[$n - 1]; $count = count($tour); $last = $n === $count; ?>
<section class="focus-card" aria-labelledby="w-title">
<div class="focus-art"><?= street() ?></div>
<div class="focus-body">
<header class="focus-head"><ol class="dots" aria-hidden="true"><?php for ($i = 1; $i <= $count; $i++): ?><li class="<?= $i < $n ? 'is-done' : ($i === $n ? 'is-now' : '') ?>"></li><?php endfor ?></ol><?php if (!$last): ?><form method="post" action="/bienvenue" data-ajax="full"><?= csrf() ?><button class="btn quiet small"><?= t('Passer le guide') ?></button></form><?php endif ?></header>
<div class="focus-tools"><p class="step-count"><?= e(t('Étape %d sur %d', $n, $count)) ?></p><?= listen('bare') ?></div>
<?php if ($n === 1): ?><p class="focus-kicker"><?= e(t('Bienvenue, %s', explode(' ', Auth::user()['name'])[0])) ?></p><?php endif ?>
<h1 id="w-title"><?= e($title) ?></h1>
<p class="focus-text"><?= e($text) ?></p>
<div class="focus-actions"><?php if ($last): ?><form method="post" action="/bienvenue" data-ajax="full"><?= csrf() ?><button class="btn primary big"><?= t('C’est parti') ?></button></form><?php else: ?><a class="btn primary big" href="/bienvenue?etape=<?= $n + 1 ?>"><?= t('Suivant') ?></a><?php endif ?><?php if ($n > 1): ?><a class="btn big" href="/bienvenue?etape=<?= $n - 1 ?>"><?= t('Précédent') ?></a><?php endif ?></div>
</div>
</section>
