<?= heading(t('Mon compte'), $u['email'] ?: $u['phone']) ?>
<div class="stack narrow">
<section class="card"><h2><?= t('Informations') ?></h2>
<form method="post" action="/compte" data-ajax="full"><?= csrf() ?><div class="fields"><?= field(t('Nom complet'), 'name', $u['name'], ['required' => true, 'attrs' => ['autocomplete' => 'name']]) ?><?= Auth::isTenant() ? field(t('Personne à prévenir'), 'emergency_contact', Access::tenant()['emergency_contact'], ['hint' => t('Nom et téléphone, en cas d’urgence.')]) : '' ?><?= choices(t('Langue'), 'locale', ['fr' => 'Français', 'en' => 'English'], $u['locale']) ?><?= checkbox(e(t('Recevoir aussi par e-mail les moments importants (paiement, demande, document, versement…)')), 'mail_alerts', (bool) ($u['mail_alerts'] ?? 1)) ?></div><button class="btn primary"><?= t('Enregistrer') ?></button></form></section>

<section class="card" id="affichage"><h2><?= t('Affichage') ?></h2><p><?= t('Jour, nuit, ou le réglage de votre appareil.') ?></p><?= partial('layout/theme') . partial('layout/text-size') ?></section>
<section class="card" id="double"><h2><?= t('Double vérification') ?></h2>
<p class="hint"><?= t('Même si quelqu’un découvre votre mot de passe, il ne pourra pas entrer sans cette deuxième preuve. Activez-en au moins deux : si l’une manque, l’autre vous sauve.') ?></p>
<?php if ($codes): ?><div class="note is-warn"><?= icon('lock') ?><div><p><strong><?= t('Vos codes de secours') ?></strong></p><p><?= t('Notez-les sur papier et rangez-les. Chacun fonctionne une seule fois, si vous n’avez plus accès à vos autres méthodes. Ils ne seront plus affichés.') ?></p><ul class="codes" translate="no"><?php foreach ($codes as $c): ?><li><?= e($c) ?></li><?php endforeach ?></ul></div></div><?php endif ?>
<ul class="mfa-list">
<li class="mfa-item"><?= icon('key') ?><h3><?= t('Clé d’accès') ?> <?= $keys ? '<span class="badge is-ok">' . icon('check') . t('Active') . '</span>' : '<span class="badge is-calm">' . t('La plus sûre') . '</span>' ?></h3>
<p class="hint"><?= t('Votre empreinte, votre visage ou le code de votre téléphone. Rien à recopier, et impossible à voler par un faux site. Elle permet aussi d’entrer sans mot de passe.') ?></p>
<?php if ($keys): ?><ul class="keys"><?php foreach ($keys as $k): ?><li><span><strong><?= e($k['name']) ?></strong> <small><?= e($k['last_used_at'] ? t('utilisée le %s', fdate(substr($k['last_used_at'], 0, 10))) : t('ajoutée le %s', fdate(substr($k['created_at'], 0, 10)))) ?></small></span><?= opener('key-off-' . $k['id'], t('Retirer'), 'small') ?></li><?php endforeach ?></ul><?php endif ?>
<div class="actions"><?= opener('key-on', $keys ? t('Ajouter une autre clé') : t('Créer une clé d’accès'), $keys ? '' : 'primary', 'plus') ?></div><p class="hint" data-passkey-unsupported hidden><?= t('Ce navigateur ne gère pas les clés d’accès. Essayez avec un navigateur à jour.') ?></p></li>

<li class="mfa-item"><?= icon('phone') ?><h3><?= t('Application d’authentification') ?> <?= $u['totp_secret'] ? '<span class="badge is-ok">' . icon('check') . t('Active') . '</span>' : '' ?></h3>
<p class="hint"><?= t('Un code à six chiffres qui change toutes les 30 secondes, dans Google Authenticator, Microsoft Authenticator ou un gestionnaire de mots de passe. Marche sans réseau.') ?></p>
<?php if ($pending): ?><ol class="steps"><li><?= t('Installez une application d’authentification sur votre téléphone, par exemple Google Authenticator ou Microsoft Authenticator.') ?></li><li><?= t('Ajoutez un compte avec cette clé, ou touchez le lien si vous êtes sur ce téléphone :') ?><p class="secret" translate="no"><?= e(implode(' ', str_split($pending, 4))) ?></p><a class="btn" href="otpauth://totp/<?= rawurlencode('ANTA immo:' . ($u['email'] ?: $u['phone'])) ?>?secret=<?= e($pending) ?>&amp;issuer=<?= rawurlencode('ANTA immo') ?>"><?= t('Ouvrir dans l’application') ?></a></li><li><?= t('Recopiez le code affiché :') ?><form method="post" action="/compte/double/activer" data-ajax><?= csrf() ?><?= field(t('Code à six chiffres'), 'code', '', ['required' => true, 'attrs' => ['inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'class' => 'code', 'enterkeyhint' => 'done']]) ?><button class="btn primary"><?= t('Activer') ?></button></form></li></ol>
<?php else: ?><div class="actions"><?= $u['totp_secret'] ? opener('totp-off', t('Retirer'), 'small') : opener('totp-on', t('Activer'), 'small') ?></div><?php endif ?></li>

<li class="mfa-item"><?= icon('mail') ?><h3><?= t('Code par e-mail') ?> <?= in_array('email', $methods, true) ? '<span class="badge is-ok">' . icon('check') . t('Active') . '</span>' : '' ?></h3>
<p class="hint"><?= t('Un code à six chiffres envoyé à votre adresse à chaque connexion. Simple, mais moins sûr : à garder en plus d’une autre méthode.') ?></p>
<?php if (!$u['email']): ?><p class="hint"><?= t('Ajoutez d’abord une adresse e-mail à votre compte.') ?></p>
<?php elseif ($mailNew): ?><form method="post" action="/compte/double/email/activer" data-ajax><?= csrf() ?><?= field(t('Code reçu par e-mail'), 'code', '', ['required' => true, 'attrs' => ['inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'class' => 'code', 'enterkeyhint' => 'done']]) ?><button class="btn primary"><?= t('Activer') ?></button></form>
<?php else: ?><div class="actions"><?= in_array('email', $methods, true) ? opener('mail-off', t('Retirer'), 'small') : opener('mail-on', t('Activer'), 'small') ?></div><?php endif ?></li>

<li class="mfa-item"><?= icon('lock') ?><h3><?= t('Codes de secours') ?></h3>
<p class="hint"><?= t('Dix codes à usage unique, à garder sur papier, si vous perdez votre téléphone.') ?></p>
<?php if ($methods): ?><div class="actions"><?= opener('codes-new', t('Créer de nouveaux codes'), 'small') ?></div><?php else: ?><p class="hint"><?= t('Ils sont créés avec votre première méthode.') ?></p><?php endif ?></li>
</ul>
<p class="hint"><?= t('Code par SMS ou WhatsApp : pas proposé, car ces messages peuvent être détournés (vol de carte SIM). Les méthodes ci-dessus sont plus sûres.') ?></p></section>

<section class="card"><h2><?= t('Changer de mot de passe') ?></h2><form method="post" action="/compte/mot-de-passe" data-ajax><?= csrf() ?><div class="fields"><?= field(t('Mot de passe actuel'), 'current', '', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'current-password']]) ?><?= field(t('Nouveau mot de passe'), 'password', '', ['type' => 'password', 'required' => true, 'hint' => t('Au moins 10 caractères.'), 'attrs' => ['autocomplete' => 'new-password', 'minlength' => 10, 'data-reveal' => t('Afficher')]]) ?></div><button class="btn"><?= t('Changer le mot de passe') ?></button></form></section>

<section class="card"><h2><?= t('Mes données') ?></h2><p><?= t('Recevez une copie des informations enregistrées à votre sujet.') ?></p><form method="post" action="/compte/donnees"><?= csrf() ?><?= field(t('Mot de passe actuel'), 'current', '', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'current-password']]) ?><button class="btn"><?= t('Télécharger mes données') ?></button></form></section>
</div>
<?php $pw = field(t('Mot de passe actuel'), 'current', '', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'current-password']]);
echo dialog_form('totp-on', t('Confirmez que c’est vous'), '/compte/double/commencer', $pw, t('Continuer'));
echo dialog_form('totp-off', t('Retirer l’application d’authentification'), '/compte/double/retirer', $pw, t('Retirer'));
echo dialog_form('mail-on', t('Confirmez que c’est vous'), '/compte/double/email/commencer', $pw . '<p class="hint">' . e(t('Un code part ensuite vers votre adresse e-mail.')) . '</p>', t('Envoyer le code'));
echo dialog_form('mail-off', t('Retirer le code par e-mail'), '/compte/double/email/retirer', $pw, t('Retirer'));
echo dialog_form('codes-new', t('Créer de nouveaux codes de secours'), '/compte/double/secours', $pw . '<p class="hint">' . e(t('Les anciens codes ne marcheront plus.')) . '</p>', t('Créer les codes'));
foreach ($keys as $k) echo dialog_form('key-off-' . $k['id'], t('Retirer la clé « %s »', $k['name']), '/compte/cles/' . $k['id'] . '/retirer', $pw, t('Retirer'));
echo dialog('key-on', t('Créer une clé d’accès'), '<form method="post" action="/compte/cles" data-passkey="create" data-options="/compte/cles/options">' . csrf() . '<p class="form-error" role="alert" hidden></p><div class="fields">' . $pw
    . field(t('Nom de la clé'), 'name', '', ['hint' => t('Pour la reconnaître, par exemple : téléphone de Awa.'), 'attrs' => ['maxlength' => 80, 'autocomplete' => 'off']]) . '</div><p class="hint">' . e(t('Votre appareil va ensuite demander votre empreinte, votre visage ou son code.')) . '</p><footer><button class="btn primary">' . icon('key') . e(t('Créer la clé')) . '</button></footer></form>'); ?>
