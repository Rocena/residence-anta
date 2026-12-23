<h1><?= t('Bonjour') ?></h1>
<form method="post" action="/connexion" data-door><?= csrf() ?>
<p class="form-error" role="alert" hidden></p>
<?= field(t('Téléphone ou e-mail'), 'identifier', '', ['required' => true, 'attrs' => ['autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'autofocus' => true]]) ?>
<?= field(t('Mot de passe'), 'password', '', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'current-password', 'data-reveal' => t('Afficher')]]) ?>
<button class="btn primary wide"><?= t('Ouvrir mon espace') ?></button>
</form>
<form method="post" action="/connexion/cle" id="passkey" data-passkey="get" data-options="/connexion/cle/options"><?= csrf() ?><p class="form-error" role="alert" hidden></p></form>
<p class="door-links"><a class="link" href="/mot-de-passe-oublie"><?= t('Mot de passe oublié') ?></a><button class="link" form="passkey" data-passkey-only><?= icon('finger') . t('Avec mon empreinte') ?></button></p>
