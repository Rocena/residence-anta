<?php $h = (int) date('G'); $first = explode(' ', Auth::user()['name'])[0]; ?>
<?= hero(t($h < 18 ? 'Bonjour %s' : 'Bonsoir %s', $first), $todo ? (count($todo) === 1 ? t('Une chose vous attend.') : t('%d choses vous attendent.', count($todo))) : '',
    Access::can('tenants.edit') && $props ? '<a class="btn primary" href="/locataires/installer">' . icon('plus') . t('Installer un locataire') . '</a>' : '') ?>
<?php if (!$props): ?><?= partial('home/start', ['steps' => $start]) ?><?= blank(t('Ajoutons votre premier bien'), Access::can('properties.edit') ? t('Donnez son nom, son adresse et ses logements. Cinq minutes suffisent.') : t('Aucun bien ne vous est confié pour le moment. Demandez à un administrateur.'), Access::can('properties.edit') ? '<a class="btn primary" href="/biens">' . t('Ajouter un bien') . '</a>' : '') ?>
<?php else: ?>
<section aria-labelledby="todo"><h2 id="todo" class="sr"><?= t('À faire') ?></h2>
<?php if (!$todo): ?><p class="all-done"><?= icon('check') ?><span><strong><?= t('Tout est à jour.') ?></strong> <?= t('Aucun paiement, retard ou demande ne vous attend.') ?></span></p>
<?php else: ?><ul class="todo"><?php foreach ($todo as $x): ?><li class="is-<?= $x['tone'] ?>"><span class="todo-ico"><?= icon($x['ico']) ?></span><div><strong><?= e($x['title']) ?></strong><p><?= e($x['text']) ?></p></div><a class="btn" href="<?= e($x['url']) ?>"><?= e($x['cta']) ?></a></li><?php endforeach ?></ul><?php endif ?></section>

<?= partial('home/start', ['steps' => $start]) ?>
<?php if ($totals): ?><section class="month" aria-labelledby="month"><h2 id="month"><?= e(t('Loyers de %s', fmonth(date('Y-m-01')))) ?></h2><div class="meters"><?php foreach ($totals as $m): $pct = $m['expected'] ? min(100, (int) floor($m['paid'] * 100 / $m['expected'])) : 0; ?>
<div class="meter"><p><strong><?= money($m['paid'], $m['country']) ?></strong> <?= e(t('reçus sur %s', money($m['expected'], $m['country']))) ?></p><progress max="100" value="<?= $pct ?>" aria-label="<?= e(t('Part des loyers reçus')) ?>"><?= $pct ?> %</progress><span><?= $pct ?> %</span></div><?php endforeach ?></div></section><?php endif ?>

<section aria-labelledby="props"><h2 id="props"><?= t('Vos biens') ?></h2><div class="buildings"><?php foreach ($props as $p): $us = $units[$p['id']] ?? []; ?><article class="building"><header><h3><a href="/biens/<?= $p['id'] ?>"><?= e($p['name']) ?></a></h3><p><?= e($p['city'] . ', ' . Countries::name($p['country'])) ?></p></header><?= $us ? facade($us, $p['name']) : '<p class="muted">' . t('Aucun logement pour le moment.') . '</p>' ?></article><?php endforeach ?></div></section>
<?php endif ?>
