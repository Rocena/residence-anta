<?php $edit = Access::can('books.edit'); ?>
<?= heading(t('Comptabilité'), t('Recettes, dépenses et trésorerie de vos biens. Chaque devise a ses propres totaux.'), $edit ? opener('add-entry', t('Ajouter une écriture'), 'primary', 'plus') : '') ?>
<?= partial('books/tabs', ['current' => 'home']) ?>
<?php if ($imports): ?><p class="note"><?= icon('clock') ?><span><?= e(t('Un import attend votre validation.')) ?> <a href="/comptabilite/importer"><?= t('Le reprendre') ?></a></span></p><?php endif ?>
<?php if (!$year['by'] && !$accounts): ?>
<?= blank(t('Votre comptabilité commence ici'), t('Les loyers confirmés et les dépenses payées y entrent tout seuls. Créez vos comptes, puis importez vos anciens relevés si vous en avez.'), $edit ? '<p class="actions"><a class="btn primary" href="/comptabilite/comptes">' . t('Créer vos comptes') . '</a><a class="btn" href="/comptabilite/importer">' . t('Importer un fichier') . '</a></p>' : '') ?>
<?php else: ?>
<?php foreach ($year['by'] as $cur => $b): $c = $b['country']; ?>
<?php if (count($year['by']) > 1): ?><h2 class="kpi-cur"><?= e(t('Année %s en %s', date('Y'), $cur)) ?></h2><?php endif ?>
<section class="kpis" aria-label="<?= e(t('Année %s en %s', date('Y'), $cur)) ?>">
<div class="kpi"><span><?= e(t('Recettes %s', date('Y'))) ?></span><strong><?= money($b['income'], $c) ?></strong></div>
<div class="kpi"><span><?= e(t('Dépenses %s', date('Y'))) ?></span><strong><?= money($b['expense'], $c) ?></strong></div>
<div class="kpi is-main"><span><?= t('Résultat') ?></span><strong><?= money($b['income'] - $b['expense'], $c) ?></strong><small><?= $b['income'] >= $b['expense'] ? t('Bénéfice') : t('Perte') ?></small></div>
</section>
<?php endforeach ?>
<?php foreach ($monthly as $cur => $m): echo partial('books/chart', ['cur' => $cur, 'country' => $m['country'], 'months' => $m['months']]); endforeach ?>
<div class="split">
<section class="card"><header class="card-head"><h2><?= t('Par bien, cette année') ?></h2><a class="link" href="/comptabilite/resultat"><?= t('Compte de résultat') ?></a></header>
<?php if ($props): ?><div class="table-wrap" tabindex="0" role="region" aria-label="<?= t('Résultat par bien') ?>"><table class="report"><thead><tr><th scope="col"><?= t('Bien') ?></th><th scope="col"><?= t('Recettes') ?></th><th scope="col"><?= t('Dépenses') ?></th><th scope="col"><?= t('Résultat') ?></th><th scope="col"><?= t('Versé au propriétaire') ?></th></tr></thead><tbody>
<?php foreach ($props as $p): ?><tr><th scope="row"><?= $p['id'] ? '<a href="/comptabilite/journal?bien=' . (int) $p['id'] . '">' . e($p['name']) . '</a>' : e($p['name']) ?></th><td><?= money($p['income'], $p['country']) ?></td><td><?= money($p['expense'], $p['country']) ?></td><td><strong><?= money($p['income'] - $p['expense'], $p['country']) ?></strong></td><td><?= money($p['payout'], $p['country']) ?></td></tr><?php endforeach ?>
</tbody></table></div><?php else: ?><p><?= t('Aucun mouvement cette année.') ?></p><?php endif ?></section>
<aside class="stack"><section class="card"><header class="card-head"><h2><?= t('Trésorerie') ?></h2><a class="link" href="/comptabilite/comptes"><?= t('Les comptes') ?></a></header>
<?php if ($accounts): ?><ul class="rows flat"><?php foreach ($accounts as $a): ?><li><a class="row-link" href="/comptabilite/journal?compte=<?= $a['id'] ?>&amp;du=1990-01-01"><?= icon($a['kind'] === 'cash' ? 'money' : ($a['kind'] === 'mobile' ? 'phone' : 'book')) ?><span><strong><?= e($a['name']) ?></strong><small><?= e(label('account_kind', $a['kind']) . ($a['property'] ? ' · ' . $a['property'] : '')) ?></small></span><b class="<?= $a['balance'] < 0 ? 'is-neg' : '' ?>"><?= money($a['balance'], $a['country']) ?></b></a></li><?php endforeach ?></ul>
<?php else: ?><p><?= t('Créez un compte par caisse, Mobile Money ou banque pour suivre vos soldes.') ?></p><?php if ($edit): ?><a class="btn" href="/comptabilite/comptes"><?= t('Créer un compte') ?></a><?php endif ?><?php endif ?></section>
<section class="card"><header class="card-head"><h2><?= t('Derniers mouvements') ?></h2><a class="link" href="/comptabilite/journal?du=1990-01-01"><?= t('Tout le journal') ?></a></header><?= partial('books/lines', ['rows' => array_slice($recent, 0, 6), 'compact' => true]) ?></section></aside>
</div><?php endif ?>
<?= partial('books/add') ?>
