<h1><?= t('Mot de passe oublié') ?></h1>
<p class="lead"><?= t('Indiquez votre e-mail : vous recevrez un lien pour en choisir un nouveau. Sans e-mail, demandez un lien à votre gestionnaire.') ?></p>
<form method="post" action="/mot-de-passe-oublie" data-door><?= csrf() ?>
<p class="form-error" role="alert" hidden></p>
<?= field(t('E-mail'), 'email', '', ['type' => 'email', 'required' => true, 'attrs' => ['autocomplete' => 'email']]) ?>
<button class="btn primary wide"><?= t('Envoyer le lien') ?></button>
<p class="after"><a href="/connexion"><?= t('Revenir à la connexion') ?></a></p>
</form>
