<?php
$edit = Access::can('books.edit');
$closed = Ledger::closedUntil($r['property_id'] ? (int) $r['property_id'] : null);
$locked = $closed && $r['on_date'] <= $closed;
$in = $r['direction'] === 'in';
$source = ['p' => t('Loyer confirmé'), 'x' => t('Dépense payée'), 'e' => $r['import_id'] ? t('Écriture importée') : ($r['transfer_key'] ? t('Virement entre comptes') : t('Écriture ajoutée'))][$r['src']];
$acc = ['' => t('Aucun')] + array_column($accounts, 'name', 'id');
?>
<?= heading($r['label'], $source . ' · ' . fdate($r['on_date']), '', ['/comptabilite/journal', t('Journal')]) ?>
<div class="split"><section class="card"><p class="entry-amount <?= $in ? 'is-in' : 'is-out' ?>"><?= ($in ? '+' : '−') . money((int) $r['amount'], $r['country']) ?><small><?= $in ? t('Recette') : t('Dépense') ?></small></p>
<dl class="lines"><div><dt><?= t('Catégorie') ?></dt><dd><?= e(label('ledger', $r['category'])) ?> <small><?= e(t('compte %s, indicatif', Ledger::code($r['category'], $r['direction']))) ?></small></dd></div><div><dt><?= t('Bien') ?></dt><dd><?= e($r['property'] ?? t('Hors bien')) ?></dd></div><div><dt><?= t('Compte') ?></dt><dd><?= e($r['account'] ?? t('Aucun')) ?></dd></div>
<?php if ($r['party']): ?><div><dt><?= t('Tiers') ?></dt><dd><?= e($r['party']) ?></dd></div><?php endif ?><?php if ($r['reference']): ?><div><dt><?= t('Référence') ?></dt><dd><?= e($r['reference']) ?></dd></div><?php endif ?>
<?php if ($twin): ?><div><dt><?= $in ? t('Venu de') : t('Envoyé vers') ?></dt><dd><?= e($twin['account'] ?? '') ?></dd></div><?php endif ?>
<div><dt><?= t('Saisi par') ?></dt><dd><?= e($r['author'] ?? '') ?></dd></div></dl>
<?php if ($r['file_id']): ?><?= attachment(['id' => $r['file_id'], 'original_name' => $r['original_name']]) ?><?php endif ?>
<?php if ($r['src'] === 'p'): ?><p><a class="btn" href="/loyers"><?= t('Voir les loyers') ?></a></p><?php elseif ($r['src'] === 'x'): ?><p><a class="btn" href="/depenses?etat=paid"><?= t('Voir les dépenses') ?></a></p><?php endif ?>
</section>
<aside class="stack"><?php if ($locked): ?><section class="card"><p class="note"><?= icon('lock') ?><span><?= e(t('Période clôturée jusqu’au %s : cette écriture ne peut plus changer.', fdate($closed))) ?></span></p></section>
<?php elseif ($edit && $r['src'] === 'e' && !$r['transfer_key']): ?><section class="card"><h2><?= t('Corriger') ?></h2><form method="post" action="/comptabilite/ecritures/<?= e($r['ref']) ?>" data-ajax><?= csrf() ?><div class="fields">
<?= choices(t('Sens'), 'direction', ['in' => t('Recette'), 'out' => t('Dépense')], $r['direction'])
. field(t('Catégorie'), 'category', $r['category'], ['type' => 'select', 'required' => true, 'options' => [t('Recettes') => Ledger::categories('in'), t('Dépenses et sorties') => Ledger::categories('out')]])
. field(t('Bien'), 'property_id', $r['property_id'] ? (string) $r['property_id'] : 'general', ['type' => 'select', 'required' => true, 'options' => $props])
. (isset($props['general']) ? '<input type="hidden" name="country" value="' . e($r['country']) . '">' : '')
. field(t('Libellé'), 'label', $r['label'], ['required' => true]) . field(t('Montant'), 'amount', money((int) $r['amount'], $r['country'], false), ['required' => true, 'half' => true, 'attrs' => ['inputmode' => 'decimal']])
. field(t('Date'), 'on_date', $r['on_date'], ['type' => 'date', 'required' => true, 'half' => true]) . field(t('Compte'), 'account_id', (string) $r['account_id'], ['type' => 'select', 'options' => $acc])
. field(t('Tiers'), 'party', $r['party'], ['half' => true]) . field(t('Référence'), 'reference', $r['reference'], ['half' => true]) ?></div><button class="btn primary"><?= t('Enregistrer') ?></button></form></section>
<?php elseif ($edit && !$r['transfer_key']): ?><section class="card"><h2><?= t('Compte de trésorerie') ?></h2><p><?= t('Le reste se modifie depuis le loyer ou la dépense.') ?></p><form method="post" action="/comptabilite/ecritures/<?= e($r['ref']) ?>" data-ajax><?= csrf() ?><div class="fields"><?= field(t('Compte'), 'account_id', (string) $r['account_id'], ['type' => 'select', 'options' => $acc]) ?></div><button class="btn primary"><?= t('Enregistrer') ?></button></form></section><?php endif ?>
<?php if ($edit && !$locked && $r['src'] === 'e'): ?><section class="card"><?= action('/comptabilite/ecritures/' . $r['ref'] . '/supprimer', $r['transfer_key'] ? t('Supprimer le virement') : t('Supprimer l’écriture'), 'danger', [], 'close', $r['transfer_key'] ? t('Les deux côtés du virement seront supprimés.') : t('L’écriture sera retirée du journal.')) ?></section><?php endif ?></aside></div>
