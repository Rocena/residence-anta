<?php
$edit = Access::can('expenses.approve');
$fields = static function (?array $r) use ($props): string {
    $country = $r['country'] ?? '';
    return ($r ? '' : field(t('Bien'), 'property_id', '', ['type' => 'select', 'required' => true, 'options' => array_column($props, 'name', 'id')]))
        . field(t('Objet'), 'label', $r['label'] ?? '', ['required' => true, 'hint' => t('Par exemple : gardiennage, électricité des parties communes.')])
        . field(t('Catégorie'), 'category', $r['category'] ?? 'security', ['type' => 'select', 'required' => true, 'half' => true, 'options' => labels('expense_category')])
        . field(t('Payé à'), 'payee', $r['payee'] ?? '', ['half' => true])
        . field(t('Montant par mois'), 'amount', $r ? money((int) $r['amount'], $country, false) : '', ['required' => true, 'half' => true, 'attrs' => ['inputmode' => 'decimal'], 'hint' => $r ? t('Les administrateurs sont prévenus si le montant change.') : t('Dans la devise du bien.')])
        . field(t('Jour du mois'), 'day', (string) ($r['day'] ?? 1), ['type' => 'number', 'half' => true, 'attrs' => ['min' => 1, 'max' => 28, 'inputmode' => 'numeric'], 'hint' => t('La demande est créée ce jour-là.')])
        . ($r ? checkbox(e(t('Active')), 'is_active', (bool) $r['is_active'], '1') : field(t('Première demande'), 'start', 'now', ['type' => 'select', 'options' => ['now' => t('Dès ce mois-ci'), 'next' => t('À partir du mois prochain')]]));
};
?>
<?= heading(t('Dépenses mensuelles'), t('Les dépenses qui reviennent chaque mois. La demande est créée toute seule au jour prévu, puis approuvée comme les autres. Elle ne dépend pas du versement du 15.'), $edit && $props ? opener('new-recurring', t('Ajouter'), 'primary', 'plus') : '', ['/depenses', t('Dépenses')]) ?>
<?php if (!$rows): echo blank(t('Aucune dépense mensuelle'), t('Ajoutez par exemple le gardiennage ou l’entretien des parties communes.')); else: ?>
<ul class="rows"><?php foreach ($rows as $r): ?><li class="row"><span><strong><?= e($r['label']) ?></strong><small><?= e($r['property']) ?> · <?= e(label('expense_category', $r['category'])) ?><?= $r['payee'] ? ' · ' . e($r['payee']) : '' ?> · <?= e(t('le %d de chaque mois', (int) $r['day'])) ?><?= $r['last_period'] ? ' · ' . e(t('dernière : %s', fmonth($r['last_period']))) : '' ?></small></span>
<span class="row-end"><b><?= money((int) $r['amount'], $r['country']) ?></b><?= $r['is_active'] ? '' : '<span class="badge is-calm">' . t('Arrêtée') . '</span>' ?><?= $edit ? opener('recurring-' . $r['id'], t('Modifier'), 'small') : '' ?></span></li><?php endforeach ?></ul>
<?php endif ?>
<?php if ($edit) {
    echo dialog_form('new-recurring', t('Nouvelle dépense mensuelle'), '/depenses/mensuelles', $fields(null), t('Enregistrer'));
    foreach ($rows as $r) echo dialog_form('recurring-' . $r['id'], t('Modifier · %s', $r['label']), '/depenses/mensuelles/' . $r['id'], $fields($r), t('Enregistrer'));
} ?>
