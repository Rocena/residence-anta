<?php $edit = Access::can('properties.edit'); ?>
<?= heading($p['name'], $p['address'] . ', ' . $p['city'] . ', ' . Countries::name($p['country']), $edit ? opener('edit-property', t('Modifier')) . opener('add-units', t('Ajouter des logements'), 'primary', 'plus') : '', ['/biens', t('Biens')]) ?>
<section aria-labelledby="units"><h2 id="units" class="sr"><?= t('Logements') ?></h2>
<?php if ($units): ?><div class="building big"><?= facade($units, $p['name']) ?><ul class="legend" aria-label="<?= t('Légende') ?>"><?php foreach (array_unique(array_column($units, 'state')) as $s): ?><li><i class="window is-<?= $s ?>" aria-hidden="true"></i><?= e(label('rent', $s)) ?></li><?php endforeach ?></ul></div>
<?php else: ?><?= blank(t('Ajoutez les logements'), t('Saisissez un étage entier d’un coup : 101, 102, 103.'), $edit ? opener('add-units', t('Ajouter des logements'), 'primary') : '') ?><?php endif ?></section>
<div class="columns">
<section class="card"><h2><?= t('Repères juridiques') ?> · <?= e(Countries::name($p['country'])) ?></h2><p><?= e(Countries::note($p['country'])) ?></p><p class="muted"><?= t('Information générale, à faire valider par un juriste du pays.') ?></p></section>
<section class="card"><h2><?= t('Équipe sur ce bien') ?></h2><ul class="people"><?php foreach ($staff as $u): ?><li><strong><?= e($u['name']) ?></strong> <span class="muted"><?= e(label('role', $u['role'])) ?></span></li><?php endforeach ?></ul></section>
<section class="card"><h2><?= t('Chantiers en cours') ?></h2><?php if (!$projects): ?><p class="muted"><?= t('Aucun chantier en cours.') ?></p><?php endif ?><ul class="rows flat"><?php foreach ($projects as $j): ?><li><a class="row-link" href="/chantiers/<?= $j['id'] ?>"><span><strong><?= e($j['title']) ?></strong></span><?= badge('project', $j['status']) ?></a></li><?php endforeach ?></ul></section>
<?php if ($p['payment_info'] || $p['landlord_name']): ?><section class="card"><h2><?= t('Paiement du loyer') ?></h2><?= prose($p['payment_info'] ?: t('Aucune consigne indiquée.')) ?><p class="muted"><?= e(trim($p['landlord_name'] . ' · ' . $p['landlord_contact'], ' ·')) ?></p></section><?php endif ?>
</div>
<?php if (Auth::user()['role'] === 'admin') echo '<p class="quiet-actions">' . action("/biens/{$p['id']}/archiver", t('Archiver ce bien'), 'quiet', [], '', t('Le bien disparaîtra des listes. Son historique sera conservé.')) . '</p>';
if ($edit) {
    echo dialog_form('edit-property', t('Modifier le bien'), "/biens/{$p['id']}", partial('properties/form', ['p' => $p]), t('Enregistrer'));
    echo dialog_form('add-units', t('Ajouter des logements'), "/biens/{$p['id']}/logements",
        field(t('Numéros des logements'), 'labels', '', ['required' => true, 'hint' => t('Séparez-les par des virgules : 101, 102, 103.')]) . field(t('Étage'), 'floor', '0', ['type' => 'number', 'required' => true, 'half' => true, 'hint' => t('0 pour le rez-de-chaussée.')])
        . field(t('Type'), 'type', 'apartment', ['type' => 'select', 'options' => labels('unit'), 'required' => true, 'half' => true]) . money_field(t('Loyer par mois'), 'rent', 0, $p['country'], ['required' => true, 'half' => true]) . money_field(t('Charges par mois'), 'charges', 0, $p['country'], ['half' => true]), t('Ajouter les logements'));
} ?>
