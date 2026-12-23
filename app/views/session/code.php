<?php
$names = ['passkey' => [t('Clé d’accès'), 'key'], 'app' => [t('Application'), 'phone'], 'email' => [t('Code par e-mail'), 'mail'], 'recovery' => [t('Code de secours'), 'lock']];
?>
<h1><?= t('Double vérification') ?></h1>
<?php if ($way === 'passkey'): ?>
<p class="lead"><?= t('Utilisez l’empreinte, le visage ou le code de votre appareil pour confirmer que c’est vous.') ?></p>
<form method="post" action="/connexion/cle" data-passkey="get" data-options="/connexion/cle/options"><?= csrf() ?><p class="form-error" role="alert" hidden></p>
<button class="btn primary wide"><?= icon('key') . t('Utiliser ma clé d’accès') ?></button>
<p class="hint" data-passkey-unsupported hidden><?= t('Ce navigateur ne gère pas les clés d’accès. Choisissez une autre méthode ci-dessous.') ?></p></form>
<?php elseif ($way === 'email' && !$sent): ?>
<p class="lead"><?= e(t('Nous envoyons un code à six chiffres à %s.', $mail)) ?></p>
<form method="post" action="/connexion/code/email" data-door><?= csrf() ?><p class="form-error" role="alert" hidden></p><button class="btn primary wide"><?= icon('mail') . t('Envoyer le code') ?></button></form>
<?php else: ?>
<p class="lead"><?= e(match ($way) { 'app' => t('Ouvrez votre application d’authentification et recopiez le code à six chiffres.'), 'email' => t('Recopiez le code reçu à %s. Il est valable 10 minutes.', $mail), default => t('Entrez un de vos codes de secours. Chacun ne sert qu’une fois.') }) ?></p>
<form method="post" action="/connexion/code" data-door><?= csrf() ?><input type="hidden" name="method" value="<?= e($way) ?>">
<p class="form-error" role="alert" hidden></p>
<?= field(t('Code'), 'code', '', ['required' => true, 'attrs' => $way === 'recovery' ? ['autocomplete' => 'off', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'autofocus' => true, 'class' => 'code', 'enterkeyhint' => 'done']
    : ['autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'pattern' => '[0-9 ]{6,7}', 'maxlength' => 7, 'autofocus' => true, 'class' => 'code', 'enterkeyhint' => 'done']]) ?>
<button class="btn primary wide"><?= t('Continuer') ?></button>
</form>
<?php if ($way === 'email'): ?><form method="post" action="/connexion/code/email" data-door class="after"><?= csrf() ?><p class="form-error" role="alert" hidden></p><button class="link"><?= t('Renvoyer un code') ?></button></form><?php endif ?>
<?php endif ?>
<nav class="other-ways" aria-label="<?= e(t('Autres méthodes')) ?>"><p class="hint"><?= t('Autre méthode :') ?></p>
<?php foreach ([...$methods, 'recovery'] as $m): if ($m === $way) continue; ?><a class="btn" href="/connexion/code?methode=<?= $m ?>"><?= icon($names[$m][1]) . e($names[$m][0]) ?></a><?php endforeach ?></nav>
<p class="after"><a href="/connexion"><?= t('Utiliser un autre compte') ?></a></p>
