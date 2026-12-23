<?php
$send = Access::can('remit.send');
$approve = Access::can('remit.approve');
$acc = ['' => t('Aucun')];
foreach ($accounts as $a) $acc[Countries::name($a['country'])][$a['id']] = $a['name'];
$day = (int) date('j');
?>
<?= heading(t('Versements'), t('Chaque mois, les loyers encaissés sont versés sur le compte d’ANTA au plus tard le %d, avec une preuve. Les demandes de dépenses s’ouvrent une fois ce premier versement validé.', Control::DEADLINE)) ?>
<?php if (setting('remit_info') !== ''): ?><section class="card accent"><h2><?= t('Où verser') ?></h2><p class="pre"><?= e(setting('remit_info')) ?></p></section><?php endif ?>
<?php if (!$props): echo blank(t('Aucun bien loué'), t('Le versement concerne les biens qui ont au moins un locataire.')); else: ?>
<h2 class="section-title"><?= e(t('Versement du mois : %s', fmonth(Control::period()))) ?></h2>
<ul class="rows remit-list"><?php foreach ($props as $p): $c = $p['country']; ?><li class="row"><span><strong><?= e($p['name']) ?></strong><small><?php if ($p['current']): ?><?= e(t('%s versés le %s', money((int) $p['current']['amount'], $c), fdate($p['current']['paid_on']))) ?><?php else: ?><?= e(t('Encaissé depuis le 1er : %s', money($p['collected'], $c))) ?><?php endif ?></small></span>
<span class="row-end"><?= badge('remit', $p['state']) ?><?php if ($send && in_array($p['state'], ['missing', 'late', 'done'], true)): ?><?= opener('remit-' . $p['id'], $p['state'] === 'done' ? t('Nouveau versement') : t('Déclarer le versement'), 'small' . ($p['state'] === 'done' ? '' : ' primary')) ?><?php endif ?></span></li><?php endforeach ?></ul>
<?php if ($day <= Control::DEADLINE && array_filter($props, static fn($p) => $p['state'] === 'missing')): ?><p class="note is-warn"><?= icon('clock') ?><span><?= e(t('Encore %d jours pour verser.', Control::DEADLINE - $day)) ?></span></p><?php endif ?>
<?php endif ?>
<?php if ($rows): ?><section class="card"><h2><?= t('Historique') ?></h2><ul class="rows flat"><?php foreach ($rows as $m): ?><li class="row"><span><strong><?= e($m['property']) ?> · <?= e(fmonth($m['period'])) ?></strong><small><?= e(t('%s, versé le %s par %s', money((int) $m['amount'], $m['country']), fdate($m['paid_on']), $m['author'])) ?><?= $m['reference'] ? ' · ' . e($m['reference']) : '' ?><?= $m['reviewer'] ? ' · ' . e(t('vu par %s', $m['reviewer'])) : '' ?><?= $m['reason'] ? ' · ' . e($m['reason']) : '' ?></small><?= $m['file_id'] ? attachment(['id' => $m['file_id'], 'original_name' => $m['original_name']]) : '' ?></span>
<span class="row-end"><?= badge('remit', $m['status']) ?><?php if ($approve && $m['status'] === 'pending' && (int) $m['created_by'] !== Auth::id()): ?><?= opener('no-remit-' . $m['id'], t('Refuser'), 'small') . action("/versements/{$m['id']}/valider", t('Valider'), 'small primary', ['decision' => 'yes'], '', t('Valider ce versement ? Il sera compté comme reçu sur le compte d’ANTA.')) ?><?php endif ?></span></li><?php endforeach ?></ul></section><?php endif ?>
<?php if (Access::can('admin')): ?><section class="card"><h2><?= t('Compte ANTA de réception') ?></h2><form method="post" action="/versements/compte" data-ajax><?= csrf() ?><div class="fields"><?= field(t('Comment verser'), 'remit_info', setting('remit_info'), ['type' => 'textarea', 'rows' => 3, 'hint' => t('Numéro Mobile Money ou coordonnées bancaires, affichés à l’intendant.')]) . field(t('Compte dans la comptabilité'), 'remit_account_id', setting('remit_account_id'), ['type' => 'select', 'options' => $acc, 'hint' => t('Le versement validé y est enregistré comme un virement.')]) ?></div><button class="btn primary"><?= t('Enregistrer') ?></button></form></section><?php endif ?>
<?php if ($send) foreach ($props as $p) echo dialog_form('remit-' . $p['id'], t('Versement · %s', $p['name']), '/versements',
    '<input type="hidden" name="property_id" value="' . (int) $p['id'] . '">'
    . money_field(t('Montant versé'), 'amount', $p['collected'], $p['country'], ['required' => true, 'hint' => t('Tout ce qui a été encaissé, même si tous les locataires n’ont pas payé.')])
    . field(t('Date du versement'), 'paid_on', date('Y-m-d'), ['type' => 'date', 'required' => true, 'half' => true]) . field(t('Référence'), 'reference', '', ['half' => true, 'hint' => t('Numéro de transaction ou de bordereau.')])
    . field(t('Depuis le compte'), 'from_account_id', '', ['type' => 'select', 'options' => $acc])
    . file_field(t('Preuve du versement'), 'file', t('Reçu, capture Mobile Money ou bordereau. Photo ou PDF, 8 Mo au maximum.')),
    t('Envoyer pour validation'), true);
if ($approve) foreach ($rows as $m) if ($m['status'] === 'pending') echo dialog_form('no-remit-' . $m['id'], t('Refuser ce versement'), "/versements/{$m['id']}/valider", '<input type="hidden" name="decision" value="no">' . field(t('Raison'), 'reason', '', ['required' => true, 'hint' => t('Par exemple : la preuve ne correspond pas au montant.')]), t('Refuser le versement')) ?>
