<?php
// Fenêtre « Ajouter une écriture », partagée par les pages de la comptabilité.
if (!Access::can('books.edit')) return;
$props = BooksController::propertyOptions();
$acc = ['' => t('Aucun')];
foreach (Ledger::accounts() as $a) $acc[Countries::name($a['country'])][$a['id']] = $a['name'];
echo dialog_form('add-entry', t('Ajouter une écriture'), '/comptabilite/ecritures',
    choices(t('Sens'), 'direction', ['in' => t('Recette'), 'out' => t('Dépense')], 'out')
    . field(t('Catégorie'), 'category', 'other', ['type' => 'select', 'required' => true, 'options' => [t('Recettes') => Ledger::categories('in'), t('Dépenses et sorties') => Ledger::categories('out')], 'hint' => t('Une catégorie doit aller avec le sens choisi.')])
    . field(t('Bien'), 'property_id', (string) array_key_first($props), ['type' => 'select', 'required' => true, 'options' => $props])
    . (isset($props['general']) ? field(t('Pays, pour une écriture hors bien'), 'country', Countries::codes()[0], ['type' => 'select', 'options' => Countries::names()]) : '')
    . field(t('Libellé'), 'label', '', ['required' => true, 'hint' => t('Par exemple : frais de tenue de compte de mars.')])
    . field(t('Montant'), 'amount', '', ['required' => true, 'half' => true, 'attrs' => ['inputmode' => 'decimal', 'autocomplete' => 'off']])
    . field(t('Date'), 'on_date', date('Y-m-d'), ['type' => 'date', 'required' => true, 'half' => true])
    . field(t('Compte'), 'account_id', '', ['type' => 'select', 'options' => $acc, 'hint' => t('La caisse, le Mobile Money ou la banque qui a reçu ou payé.')])
    . field(t('Tiers'), 'party', '', ['half' => true]) . field(t('Référence'), 'reference', '', ['half' => true])
    . file_field(t('Justificatif'), 'file'),
    t('Enregistrer'), true);
