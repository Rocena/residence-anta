# ANTA : règles pour modifier le code

Application PHP 8.1+ sans dépendance, MySQL/MariaDB, JavaScript natif. Pas de Composer, pas de npm, pas de compilation.

## Repères

- `public/` est la seule racine web. `app/routes.php` liste chaque route avec sa permission : toute nouvelle route doit en avoir une.
- `app/Access.php` : droits par rôle et biens visibles. Toute requête sur un bien, un bail ou un fichier passe par `Access::scope`, `Access::property` ou `Rent::lease`.
- `app/Rent.php` : échéances, répartition des paiements, quittances. Une quittance est une copie figée.
- Guide PDF (`/aide/guide.pdf`) : fabriqué à la demande par `app/Manual.php` et `app/Pdf.php` depuis `app/help/`. À chaque nouveauté : une entrée dans `updates.php`, et le chapitre ou l'article concerné mis à jour en français et en anglais.
- `app/ui.php` : composants (`field`, `dialog_form`, `badge`, `plate`, `facade`…). `app/views/` : pages.

## À respecter

- Montants en entiers (plus petite unité) ; `parse_money` et `money` pour convertir. Ne jamais additionner deux devises.
- Toute valeur affichée passe par `e()`. Requêtes préparées uniquement.
- La politique de sécurité interdit tout script ou style dans le HTML : ni `style=""`, ni `onclick=""`, ni `<script>` dans une page.
- Tout formulaire contient `csrf()`.
- Textes : le français dans `t('…')` sert de clé, l'anglais va dans `app/lang/en.php`. Phrases courtes, sans jargon.
- Identité : la plaque émaillée et le logo « Le trait » (`LOGO_WORD`, `LOGO_SIGN` dans `app/ui.php`), en bleu ou en blanc seulement. Un seul bleu, police Geist, états toujours écrits en toutes lettres (jamais la couleur seule). Pas de dégradé décoratif, ni halo, ni point lumineux.
- Zones tactiles de 44 px ou plus, mouvements courts, `prefers-reduced-motion` respecté.

## Avant de terminer

`php tests/acces.php`, `php tests/loyers.php`, `php tests/securite.php` et `php bin/textes.php` doivent réussir.
