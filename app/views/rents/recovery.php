<?php
$collect = Access::can('rents.collect');
$docs = Access::can('documents.edit');
$auto = setting('auto_reminders') !== '0';
?>
<?= heading(t('Recouvrement'), t('Les retards du plus ancien au plus récent, avec l’étape conseillée. Plus on relance tôt, plus on récupère.'), $cases && $collect ? action('/loyers/relancer', t('Relancer tout le monde'), 'primary', [], 'bell', t('Envoyer un rappel à tous les locataires en retard ?')) : '', ['/loyers', t('Loyers')]) ?>
<?php foreach ($cur as $c => $s): $rate = $s['due'] ? (int) floor($s['paid'] * 100 / $s['due']) : 100; ?>
<?php if (count($cur) > 1): ?><h2 class="kpi-cur"><?= e(t('En %s', $c)) ?></h2><?php endif ?>
<section class="kpis"><div class="kpi"><span><?= e(t('Encaissé ce mois')) ?></span><strong><?= e($rate) ?> %</strong><small><?= e(t('%s sur %s', money($s['paid'], $s['country']), money($s['due'], $s['country']))) ?></small></div>
<div class="kpi"><span><?= t('Total des retards') ?></span><strong><?= money($s['arrears'], $s['country']) ?></strong></div></section>
<dl class="aging" aria-label="<?= e(t('Ancienneté des retards')) ?>"><?php foreach ([t('1 à 30 jours'), t('31 à 60 jours'), t('61 à 90 jours'), t('Plus de 90 jours')] as $i => $l): ?><div><dt><?= e($l) ?></dt><dd><?= money($s['aging'][$i], $s['country']) ?></dd></div><?php endforeach ?></dl>
<?php endforeach ?>
<?php if (!$cases): echo blank(t('Aucun retard'), t('Tous les loyers échus sont payés. Bravo.')); else: ?>
<ul class="rows"><?php foreach ($cases as $x): [$step, $stepLabel] = RentsController::nextStep($x['days']); $wa = whatsapp($x['phone'], RentsController::reminderText($x['months'])); ?>
<li class="row"><span><strong><?= e($x['tenant']) ?></strong><small><?= e($x['property']) ?> · <?= e($x['label']) ?> · <?= e(implode(', ', array_map(static fn($r) => fmonth($r['period']), $x['months']))) ?><?= $x['last'] ? ' · ' . e(t('relancé le %s', fdate(substr($x['last'], 0, 10)))) : '' ?></small>
<small class="next-step"><?= icon('right') ?><?= e(t('Conseil : %s', $stepLabel)) ?></small></span>
<span class="row-end"><b><?= money($x['due'], $x['country']) ?></b><span class="badge is-<?= $x['days'] > 60 ? 'bad' : 'warn' ?>"><?= icon($x['days'] > 60 ? 'alert' : 'clock') ?><?= e($x['days'] === 1 ? t('1 jour de retard') : t('%d jours de retard', $x['days'])) ?></span>
<?php if ($wa): ?><a class="btn small" href="<?= e($wa) ?>" target="_blank" rel="noopener"><?= icon('phone') ?>WhatsApp</a><?php endif ?>
<?php if ($docs && in_array($step, ['plan', 'notice'], true)): ?><a class="btn small" href="/documents/nouveau?bail=<?= (int) $x['lease_id'] ?>&amp;type=<?= $step === 'plan' ? 'payment_plan' : 'formal_notice' ?>"><?= $step === 'plan' ? t('Préparer l’échéancier') : t('Préparer la mise en demeure') ?></a><?php endif ?></span></li>
<?php endforeach ?></ul>
<?php endif ?>
<section class="card"><h2><?= t('Les bonnes habitudes') ?></h2><ol class="tips">
<li><?= e(t('Rappel automatique 3 jours avant l’échéance, puis 3 et 10 jours après. Le locataire le reçoit dans son espace et par e-mail.')) ?></li>
<li><?= e(t('Au premier retard, un message WhatsApp personnel. Restez courtois et donnez le montant exact.')) ?></li>
<li><?= e(t('Après 30 jours, proposez un échéancier écrit plutôt que d’attendre : un petit paiement régulier vaut mieux que rien.')) ?></li>
<li><?= e(t('Après 60 jours, la mise en demeure. Gardez une copie, elle sert de preuve.')) ?></li>
<li><?= e(t('Une preuve de paiement acceptée vite donne confiance : vérifiez les paiements déclarés chaque jour.')) ?></li></ol>
<?php if (Access::can('admin')): ?><form method="post" action="/loyers/rappels-auto" data-ajax data-confirm="<?= e($auto ? t('Arrêter les rappels automatiques ?') : t('Envoyer automatiquement les rappels de loyer aux locataires ?')) ?>" class="inline"><?= csrf() ?><input type="hidden" name="on" value="<?= $auto ? '0' : '1' ?>"><p><?= e($auto ? t('Les rappels automatiques sont activés.') : t('Les rappels automatiques sont arrêtés.')) ?> <button class="btn small"><?= $auto ? t('Arrêter') : t('Activer') ?></button></p></form><?php endif ?></section>
