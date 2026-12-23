<?php
$print = get_str('imprimer') !== '';
$tot = ['income' => 0, 'expense' => 0, 'other_in' => 0, 'other_out' => 0, 'payout' => 0];
foreach ($rows as $r) {
    $k = Ledger::inResult($r['category']) ? ($r['direction'] === 'in' ? 'income' : 'expense') : ($r['category'] === 'payout' ? 'payout' : ($r['direction'] === 'in' ? 'other_in' : 'other_out'));
    $tot[$k] += (int) $r['amount'];
}
$c = $p['country'] ?? 'SN';
?>
<?php if (!$print): ?>
<?= heading(t('Comptabilité'), t('Le relevé à remettre au propriétaire : ce qui a été encaissé, payé et versé pour un bien.')) ?>
<?= partial('books/tabs', ['current' => 'owner']) ?>
<form method="get" action="/comptabilite/releve" class="filters"><?= field(t('Bien'), 'bien', $f['property'], ['type' => 'select', 'options' => $props]) . field(t('Du'), 'du', $f['from'], ['type' => 'date']) . field(t('Au'), 'au', $f['to'], ['type' => 'date']) ?><button class="btn"><?= t('Afficher') ?></button><?php if ($p): ?><a class="btn primary" href="/comptabilite/releve?bien=<?= (int) $p['id'] ?>&amp;du=<?= $f['from'] ?>&amp;au=<?= $f['to'] ?>&amp;imprimer=1"><?= icon('print') . t('Version à imprimer') ?></a><?php endif ?></form>
<?php endif ?>
<?php if (!$p): echo blank(t('Aucun bien'), t('Ajoutez un bien pour préparer son relevé.')); else: ?>
<article class="<?= $print ? 'paper' : 'card' ?> owner-statement"><header class="paper-head"><div><?= logo_mark() ?><div><strong><?= e(setting('company_name')) ?></strong><p><?= e(setting('company_address')) ?></p></div></div><p><?= e(t('Établi le %s', fdate(date('Y-m-d')))) ?></p></header>
<h1><?= e(t('Relevé de gestion · %s', $p['name'])) ?></h1>
<p><?= e(t('Du %s au %s. Propriétaire : %s.', fdate($f['from']), fdate($f['to']), $p['landlord_name'] ?: setting('company_name'))) ?></p>
<dl class="lines totals"><div><dt><?= t('Loyers et autres recettes') ?></dt><dd><?= money($tot['income'], $c) ?></dd></div><div><dt><?= t('Dépenses') ?></dt><dd>− <?= money($tot['expense'], $c) ?></dd></div><div class="is-total"><dt><?= t('Résultat de la période') ?></dt><dd><?= money($tot['income'] - $tot['expense'], $c) ?></dd></div>
<?php if ($tot['other_in'] || $tot['other_out']): ?><div><dt><?= t('Cautions, apports et autres mouvements') ?></dt><dd><?= money($tot['other_in'] - $tot['other_out'], $c) ?></dd></div><?php endif ?><div><dt><?= t('Déjà versé au propriétaire') ?></dt><dd>− <?= money($tot['payout'], $c) ?></dd></div>
<div class="is-total"><dt><?= t('Reste à verser') ?></dt><dd><?= money($tot['income'] - $tot['expense'] + $tot['other_in'] - $tot['other_out'] - $tot['payout'], $c) ?></dd></div></dl>
<?php if ($rows): ?><div class="table-wrap" tabindex="0" role="region" aria-label="<?= t('Relevé de gestion') ?>"><table class="report"><thead><tr><th scope="col"><?= t('Date') ?></th><th scope="col"><?= t('Libellé') ?></th><th scope="col"><?= t('Catégorie') ?></th><th scope="col" class="num"><?= t('Entrée') ?></th><th scope="col" class="num"><?= t('Sortie') ?></th></tr></thead><tbody>
<?php foreach ($rows as $r): $in = $r['direction'] === 'in'; ?><tr><td><?= fdate($r['on_date']) ?></td><td><?= e($r['label']) ?></td><td><?= e(label('ledger', $r['category'])) ?></td><td class="num"><?= $in ? money((int) $r['amount'], $c, false) : '' ?></td><td class="num"><?= $in ? '' : money((int) $r['amount'], $c, false) ?></td></tr><?php endforeach ?></tbody></table></div>
<?php else: ?><p><?= t('Aucun mouvement sur cette période.') ?></p><?php endif ?>
<footer><p><?= t('Comptabilité de trésorerie tenue avec ANTA immo. Les justificatifs sont disponibles sur demande.') ?></p></footer></article><?php endif ?>
