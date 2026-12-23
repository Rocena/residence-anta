<h1><?= t('Bonjour') ?></h1>
<p class="lead"><?= t('Entrez votre e-mail ou votre téléphone pour ouvrir votre espace.') ?></p>
<form method="post" action="/connexion" data-door><?= csrf() ?>
<p class="form-error" role="alert" hidden></p>
<?= field(t('E-mail ou téléphone'), 'identifier', '', ['required' => true, 'hint' => t('Pour un téléphone, gardez l’indicatif : +221, +228, +223 ou +233.'), 'attrs' => ['autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'autofocus' => true]]) ?>
<?= field(t('Mot de passe'), 'password', '', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'current-password', 'data-reveal' => t('Afficher')]]) ?>
<button class="btn primary wide"><?= t('Ouvrir mon espace') ?></button>
<p class="after"><a href="/mot-de-passe-oublie"><?= t('J’ai oublié mon mot de passe') ?></a> · <a href="/aide"><?= t('J’ai besoin d’aide') ?></a></p>
</form>
<form method="post" action="/connexion/cle" data-passkey="get" data-options="/connexion/cle/options" class="or-passkey"><?= csrf() ?>
<p class="or"><span><?= t('ou') ?></span></p><p class="form-error" role="alert" hidden></p>
<button class="btn wide"><?= icon('key') . t('Se connecter avec une clé d’accès') ?></button>
<p class="hint"><?= t('Empreinte, visage ou code de votre téléphone, sans mot de passe. À créer d’abord dans Mon compte.') ?></p></form>
