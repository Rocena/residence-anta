<?= field(t('Nom du bien'), 'name', $p['name'] ?? '', ['required' => true, 'hint' => t('Par exemple : Résidence Les Palmiers.')]) ?>
<?php if (!isset($p['id'])) echo choices(t('Pays'), 'country', Countries::names()) ?>
<?= field(t('Adresse'), 'address', $p['address'] ?? '', ['required' => true, 'half' => true]) . field(t('Ville'), 'city', $p['city'] ?? '', ['required' => true, 'half' => true]) ?>
<?= field(t('Nom du bailleur'), 'landlord_name', $p['landlord_name'] ?? '', ['half' => true, 'hint' => t('Apparaît sur les quittances et les baux.')]) . field(t('Contact du bailleur'), 'landlord_contact', $p['landlord_contact'] ?? '', ['half' => true, 'hint' => t('Adresse, téléphone ou e-mail.')]) ?>
<?= field(t('Comment payer le loyer'), 'payment_info', $p['payment_info'] ?? '', ['type' => 'textarea', 'rows' => 3, 'hint' => t('Numéro Mobile Money, compte bancaire, horaires du bureau… Les locataires le voient au moment de payer.')]) ?>
