# ANTA

Gestion immobilière pour plusieurs biens, dans plusieurs pays (Sénégal, Togo, Mali, Ghana), avec un espace pour l'équipe et un espace pour les locataires.

HTML, CSS, JavaScript (AJAX), PHP et SQL. Aucune dépendance à installer, aucune compilation.

## Ce que l'on peut faire

| Équipe | Locataires |
| --- | --- |
| Voir chaque matin ce qui demande une action | Voir le loyer à payer et déclarer un paiement avec sa preuve |
| Gérer biens, logements, baux, arrivées et départs | Recevoir quittances et reçus |
| Vérifier les paiements, relancer par e-mail ou WhatsApp | Signaler un problème et suivre la réponse |
| Traiter les demandes, suivre chantiers, tâches et dépenses | Lire les nouvelles de la résidence |
| Préparer baux, états des lieux, mises en demeure… | Lire et accepter les documents partagés |
| Exporter les paiements et les dépenses | Télécharger ses données |

### Rôles

| Rôle | Accès |
| --- | --- |
| Administrateur | Tout, sur tous les biens |
| Propriétaire | Consulte ses biens, approuve les dépenses, ouvre des chantiers |
| Gestionnaire | Locataires, loyers, documents, demandes, chantiers |
| Comptable | Loyers, dépenses, rapports |
| Intendant | Demandes et vie de l'immeuble, sans les montants des loyers |
| Technicien | Demandes et tâches |

Sauf l'administrateur, chacun voit seulement les biens qui lui sont confiés.

## Installer sur un hébergement mutualisé

Il faut PHP 8.1 ou plus (`pdo_mysql`, `mbstring`, `openssl`, `fileinfo`), MySQL 5.7 ou MariaDB 10.3 ou plus, et un certificat HTTPS.

1. Créez une base de données chez l'hébergeur, puis importez `database/schema.sql` avec phpMyAdmin.
2. Envoyez les dossiers `app`, `bin`, `config`, `database`, `public`, `storage` et le fichier `.htaccess`.
3. Choisissez **`public`** comme racine du site. Si l'hébergeur ne le permet pas, le fichier `.htaccess` s'en charge (Apache ou LiteSpeed).
4. Copiez `config/config.example.php` en `config/config.php` et complétez-le. Pour créer chaque clé : `php -r "echo bin2hex(random_bytes(32));"`
5. Vérifiez que PHP peut écrire dans `storage/`.
6. Ouvrez `https://votre-site/installation`, entrez la clé d'installation et créez le compte administrateur. La page se ferme ensuite.
7. Dans **Réglages**, complétez l'identité de l'organisation et l'hébergeur : ces textes alimentent les pages juridiques.
8. Activez la double vérification dans **Mon compte**, puis exigez-la pour l'équipe dans **Réglages**.
9. Avant d'ouvrir le site, vérifiez que `https://votre-site/config/config.php` et `https://votre-site/storage/` répondent « introuvable » ou « interdit ».

Facultatif, une tâche planifiée chaque nuit : `php /chemin/vers/bin/cron.php`. Sans elle, la première visite du jour (équipe, locataire ou page de connexion) fait le travail : échéances, rappels, relances internes et point de la semaine. Avec elle, tout part même si personne n'ouvre le site.

### Sauvegardes

Chaque jour, copiez **la base de données** et le dossier **`storage/files`** hors du serveur. Gardez aussi `config/config.php` en lieu sûr : sans `app_key`, les codes de double vérification ne peuvent plus être lus.

## Essayer sur son ordinateur

1. Créez une base vide et importez `database/schema.sql`.
2. Dans `config/config.php`, mettez `'env' => 'local'`, `'url' => 'http://localhost:8000'` et `'mode' => 'log'` pour les e-mails.
3. `php bin/demo.php` crée quatre biens fictifs et affiche les comptes d'essai. Cette commande refuse de tourner en production ou sur une base déjà utilisée.
4. `php -S localhost:8000 -t public public/index.php`

## Vérifier après une modification

Ces commandes créent puis effacent leurs propres bases `anta_test_…` et peuvent tourner en même temps :

```
php tests/acces.php
php tests/loyers.php
php tests/securite.php
php bin/textes.php
```

La dernière signale les textes sans traduction anglaise. Les tests demandent l'extension `curl` et lisent `ANTA_TEST_HOST`, `ANTA_TEST_PORT`, `ANTA_TEST_USER` et `ANTA_TEST_PASS`.

## Documents juridiques

Les modèles et les repères par pays sont une base de travail. **Faites-les valider par un juriste de chaque pays** avant de les utiliser, en particulier pour le Mali, où les sources consultées se contredisent. Les parties entre crochets doivent être complétées : le partage reste bloqué tant qu'il en manque une. L'accord en ligne conserve la date, l'adresse IP et l'empreinte du texte ; ce n'est pas une signature électronique qualifiée.

Modèles : `app/LegalTemplates.php`. Pages du site : `app/PlatformLegal.php`. Pays : `app/Countries.php`.
