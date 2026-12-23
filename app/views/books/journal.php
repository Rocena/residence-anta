<?php
$edit = Access::can('books.edit');
$q = static fn(array $o = []) => http_build_query(array_filter(['du' => $f['from'], 'au' => $f['to'], 'bien' => $f['property'], 'categorie' => $f['category'], 'sens' => $f['direction'], 'compte' => $f['account'] ?: '', 'q' => $f['q']] + $o, static fn($v) => $v !== '' && $v !== null));
$acc = ['' => t('Tous')];
foreach ($accounts as $a) $acc[Countries::name($a['country'])][$a['id']] = $a['name'];
$pages = (int) ceil($totals['count'] / Ledger::PAGE);
?>
<?= heading(t('Comptabilité'), t('Toutes les recettes et dépenses : loyers confirmés, dépenses payées et écritures ajoutées.'), $edit ? opener('add-entry', t('Ajouter une écriture'), 'primary', 'plus') : '') ?>
<?= partial('books/tabs', ['current' => 'journal']) ?>
<form method="get" action="/comptabilite/journal" class="filters card"><div class="fields">
<?= field(t('Du'), 'du', $f['from'], ['type' => 'date', 'half' => true]) . field(t('Au'), 'au', $f['to'], ['type' => 'date', 'half' => true])
. field(t('Bien'), 'bien', $f['property'], ['type' => 'select', 'options' => ['' => t('Tous')] + $props, 'half' => true])
. field(t('Catégorie'), 'categorie', $f['category'], ['type' => 'select', 'options' => ['' => t('Toutes'), t('Recettes') => Ledger::categories('in'), t('Dépenses et sorties') => Ledger::categories('out') + ['transfer' => label('ledger', 'transfer')]], 'half' => true])
. field(t('Sens'), 'sens', $f['direction'], ['type' => 'select', 'options' => ['' => t('Les deux'), 'in' => t('Recettes'), 'out' => t('Dépenses')], 'half' => true])
. field(t('Compte'), 'compte', (string) ($f['account'] ?: ''), ['type' => 'select', 'options' => $acc, 'half' => true])
. field(t('Chercher'), 'q', $f['q'], ['type' => 'search', 'attrs' => ['placeholder' => t('Libellé, tiers ou référence'), 'enterkeyhint' => 'search']]) ?></div>
<div class="actions"><button class="btn primary"><?= t('Afficher') ?></button><a class="btn quiet" href="/comptabilite/journal"><?= t('Effacer les filtres') ?></a></div></form>
<?php foreach ($totals['by'] as $cur => $b): ?><p class="sum-line"><span><?= e(t('%d mouvements', $b['n'])) ?> · <?= e($cur) ?></span><span><?= t('Entrées') ?> <b class="is-in"><?= money($b['in'], $b['country']) ?></b></span><span><?= t('Sorties') ?> <b class="is-out"><?= money($b['out'], $b['country']) ?></b></span><span><?= t('Résultat') ?> <b><?= money($b['income'] - $b['expense'], $b['country']) ?></b></span></p><?php endforeach ?>
<?php if (!$rows): echo blank(t('Aucun mouvement'), t('Changez les dates ou les filtres.')); else: ?>
<div class="only-small"><?= partial('books/lines', ['rows' => $rows]) ?></div>
<div class="table-wrap only-wide" tabindex="0" role="region" aria-label="<?= t('Journal') ?>"><table class="report journal"><thead><tr><th scope="col"><?= t('Date') ?></th><th scope="col"><?= t('Libellé') ?></th><th scope="col"><?= t('Catégorie') ?></th><th scope="col"><?= t('Bien') ?></th><th scope="col"><?= t('Compte') ?></th><th scope="col" class="num"><?= t('Recette') ?></th><th scope="col" class="num"><?= t('Dépense') ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): $in = $r['direction'] === 'in'; ?><tr><td class="nowrap"><?= fdate($r['on_date']) ?></td><th scope="row"><a href="/comptabilite/ecritures/<?= e($r['ref']) ?>"><?= e($r['label']) ?></a><?php if ($r['party'] || $r['reference']): ?><small><?= e(implode(' · ', array_filter([$r['party'], $r['reference']]))) ?></small><?php endif ?></th><td><?= e(label('ledger', $r['category'])) ?><small><?= e(Ledger::code($r['category'], $r['direction'])) ?></small></td><td><?= e($r['property'] ?? t('Hors bien')) ?></td><td><?= e($r['account'] ?? '—') ?></td><td class="num is-in"><?= $in ? money((int) $r['amount'], $r['country']) : '' ?></td><td class="num is-out"><?= $in ? '' : money((int) $r['amount'], $r['country']) ?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php if ($pages > 1): ?><nav class="pager" aria-label="<?= t('Pages') ?>"><?php if ($page > 1): ?><a class="btn" href="?<?= e($q(['page' => $page - 1])) ?>"><?= icon('left') . t('Précédents') ?></a><?php endif ?><span><?= e(t('Page %d sur %d', $page, $pages)) ?></span><?php if ($page < $pages): ?><a class="btn" href="?<?= e($q(['page' => $page + 1])) ?>"><?= t('Suivants') . icon('right') ?></a><?php endif ?></nav><?php endif ?>
<?php endif ?>
<section class="card export"><h2><?= t('Exporter pour votre comptable') ?></h2><p><?= t('Les lignes affichées, avec les filtres choisis. Le numéro de compte SYSCOHADA est indicatif : faites-le confirmer par votre comptable.') ?></p><p class="actions"><a class="btn primary" href="/comptabilite/export?<?= e($q(['format' => 'xlsx'])) ?>" download><?= icon('file') . t('Exporter en Excel') ?></a><a class="btn" href="/comptabilite/export?<?= e($q(['format' => 'csv'])) ?>" download><?= t('Exporter en CSV') ?></a></p></section>
<?= partial('books/add') ?>
