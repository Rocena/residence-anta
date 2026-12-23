<?php if (!$r): ?><?= blank(t('Quittance introuvable'), t('Aucune quittance ANTA immo ne correspond à ce lien. Le document présenté n’est peut-être pas authentique.')) ?>
<?php else: $masked = implode(' ', array_map(static fn($w) => mb_substr($w, 0, 1) . '***', explode(' ', $s['tenant']))); ?>
<article class="reading"><h1><?= $r['voided_at'] ? t('Cette quittance a été annulée') : t('Cette quittance est authentique') ?></h1>
<?= badge('payment', $r['voided_at'] ? 'voided' : 'confirmed') ?>
<dl class="facts"><div><dt><?= t('Numéro') ?></dt><dd><?= e($r['number']) ?></dd></div><div><dt><?= t('Date') ?></dt><dd><?= fdate($r['issued_at']) ?></dd></div><div><dt><?= t('Montant') ?></dt><dd><?= money($s['amount'], $s['country']) ?></dd></div><div><dt><?= t('Bien') ?></dt><dd><?= e($s['property']) ?></dd></div><div><dt><?= t('Locataire') ?></dt><dd><?= e($masked) ?></dd></div></dl>
<p class="muted"><?= t('Le nom est masqué pour protéger le locataire. Comparez les autres informations avec le document reçu.') ?></p></article><?php endif ?>
