<h1><?= $first ? e(t('Bienvenue, %s', $u['name'])) : t('Nouveau mot de passe') ?></h1>
<p class="lead"><?= t('Choisissez un mot de passe d’au moins 10 caractères. Une courte phrase facile à retenir est un bon choix.') ?></p>
<form method="post" action="/acces/<?= e($token) ?>" data-door><?= csrf() ?>
<p class="form-error" role="alert" hidden></p>
<p class="known"><?= t('Vous vous connecterez avec') ?> <strong><?= e($u['email'] ?: $u['phone']) ?></strong></p>
<?= field(t('Mot de passe'), 'password', '', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'new-password', 'minlength' => 10, 'maxlength' => 72, 'data-reveal' => t('Afficher')]]) ?>
<?php if ($first) echo checkbox(t('J’accepte les <a href="/legal/conditions" target="_blank">conditions d’utilisation</a> et j’ai lu la <a href="/legal/confidentialite" target="_blank">page confidentialité</a>.'), 'terms', false, '1', true) ?>
<button class="btn primary wide"><?= t('Enregistrer et entrer') ?></button>
</form>
