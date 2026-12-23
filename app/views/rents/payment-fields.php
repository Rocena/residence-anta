<?= money_field(t('Montant'), 'amount', $amount, $c, ['required' => true, 'half' => true]) . field(t('Date du paiement'), 'paid_on', date('Y-m-d'), ['type' => 'date', 'required' => true, 'half' => true, 'attrs' => ['max' => date('Y-m-d')]]) ?>
<?= tiles(t('Moyen de paiement'), 'method', labels('method'), METHOD_ICONS) ?>
<?= field(t('Référence'), 'external_ref', '', ['hint' => t('Le numéro de transaction reçu par SMS ou inscrit sur le reçu.')]) ?>
<?= file_field(t('Photo du reçu'), 'proof') ?>
