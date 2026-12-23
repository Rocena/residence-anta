<?php
// Copiez ce fichier sous le nom « config.php » puis complétez-le.
// config.php contient des secrets : il ne doit jamais être envoyé sur GitHub.
return [
    'env'      => 'production',              // « local » uniquement sur votre ordinateur
    'url'      => 'https://www.exemple.com', // adresse du site, sans barre finale
    'timezone' => 'Africa/Dakar',

    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => '',
        'user' => '',
        'pass' => '',
    ],

    // Deux longues suites aléatoires différentes (au moins 32 caractères).
    // Ne changez plus app_key ensuite : elle chiffre les codes de double vérification.
    'app_key'   => '',
    // Demandée une seule fois, sur la page /installation.
    'setup_key' => '',

    'mail' => [
        'mode' => 'mail',                    // « mail » = envoi réel, « log » = copie dans storage/outbox
        'from' => 'noreply@exemple.com',
    ],
];
