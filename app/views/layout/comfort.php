<?php // Écouter, taille du texte, jour ou nuit, langue : un seul bouton sur les pages d'entrée. ?>
<button type="button" class="comfort" popovertarget="comfort" aria-label="<?= t('Lecture et affichage') ?>"><?= icon('sound') ?><b aria-hidden="true">Aa</b></button>
<div id="comfort" popover class="menu"><header><p><strong><?= t('Lecture et affichage') ?></strong></p><button type="button" class="icon-btn" popovertarget="comfort" popovertargetaction="hide" aria-label="<?= t('Fermer') ?>"><?= icon('close') ?></button></header>
<?= listen('wide') ?><?= partial('layout/text-size') ?><?= partial('layout/theme') ?>
<div class="theme-pick"><p id="comfort-lang"><?= t('Langue') ?></p><nav class="seg" aria-labelledby="comfort-lang"><a href="/langue/fr" lang="fr"<?= locale() === 'fr' ? ' aria-current="true"' : '' ?>>Français</a><a href="/langue/en" lang="en"<?= locale() === 'en' ? ' aria-current="true"' : '' ?>>English</a></nav></div></div>
