<h1><?= t('Installation') ?></h1>
<p class="lead"><?= t('Créez le premier compte administrateur. Cette page disparaîtra ensuite.') ?></p>
<form method="post" action="/installation" data-door><?= csrf() ?>
<p class="form-error" role="alert" hidden></p>
<?= field(t('Clé d’installation'), 'setup_key', '', ['type' => 'password', 'required' => true, 'hint' => t('La valeur « setup_key » de votre fichier config.php.'), 'attrs' => ['autocomplete' => 'off']]) ?>
<?= field(t('Nom de votre organisation'), 'company', '', ['required' => true, 'attrs' => ['autocomplete' => 'organization']]) ?>
<?= field(t('Nom complet'), 'name', '', ['required' => true, 'attrs' => ['autocomplete' => 'name']]) ?>
<?= field(t('E-mail'), 'email', '', ['type' => 'email', 'required' => true, 'attrs' => ['autocomplete' => 'email']]) ?>
<?= field(t('Mot de passe'), 'password', '', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'new-password', 'minlength' => 10, 'data-reveal' => t('Afficher')]]) ?>
<button class="btn primary wide"><?= t('Créer le compte administrateur') ?></button>
</form>
