<?php
// Nouveautés, la plus récente en premier. Ajoutez une entrée à chaque mise à jour : chacun la verra une fois.
// roles : staff, tenant ou un rôle précis.
return [
    ['version' => '2.3', 'date' => '2026-12-23', 'items' => [
        ['roles' => ['staff', 'tenant'], 'link' => '/compte',
            'fr' => ['Les moments importants par e-mail', 'Paiement, demande, document, versement : vous recevez aussi un e-mail. Vous pouvez l’arrêter dans Mon compte.'],
            'en' => ['Important moments by email', 'Payment, request, document, transfer: you also get an email. You can turn it off in My account.']],
        ['roles' => ['staff', 'tenant'], 'link' => '/aide',
            'fr' => ['Une question avant chaque action importante', 'Avant de signer, confirmer, supprimer ou retirer un accès, une fenêtre au centre vous demande si vous êtes sûr.'],
            'en' => ['A question before each important action', 'Before signing, confirming, deleting or removing access, a window in the centre asks if you are sure.']],
    ]],
    ['version' => '2.2', 'date' => '2026-12-20', 'items' => [
        ['roles' => ['staff', 'tenant'], 'link' => '/compte#double',
            'fr' => ['Plusieurs façons de prouver que c’est vous', 'Clé d’accès (empreinte, visage ou code du téléphone), application d’authentification, code par e-mail et codes de secours. Activez-en deux dans Mon compte.'],
            'en' => ['Several ways to prove it is you', 'Passkey (fingerprint, face or phone code), authenticator app, email code and backup codes. Turn on two of them in My account.']],
        ['roles' => ['staff', 'tenant'], 'link' => '/compte',
            'fr' => ['Mode nuit', 'L’affichage suit votre appareil, ou choisissez Jour ou Nuit dans le menu de votre compte.'],
            'en' => ['Night mode', 'The display follows your device, or choose Day or Night in your account menu.']],
    ]],
    ['version' => '2.1', 'date' => '2026-12-20', 'items' => [
        ['roles' => ['admin', 'owner', 'manager', 'accountant', 'caretaker'], 'link' => '/versements',
            'fr' => ['Le versement du 15', 'Chaque mois, les loyers encaissés sont versés sur le compte d’ANTA au plus tard le 15, avec une preuve. Un rappel arrive les jours d’avant. Les demandes de dépenses s’ouvrent une fois ce versement validé, sauf urgence.'],
            'en' => ['The payment of the 15th', 'Each month, the rent collected is paid into ANTA’s account by the 15th at the latest, with a proof. A reminder arrives in the days before. Expense requests open once this payment is approved, except emergencies.']],
        ['roles' => ['admin', 'owner', 'manager', 'accountant'], 'link' => '/depenses',
            'fr' => ['Des dépenses mieux suivies', 'Dépenses mensuelles créées toutes seules, demande proposée à la création d’un chantier, doublons arrêtés et coûts inhabituels signalés à l’administration.'],
            'en' => ['Better tracked expenses', 'Monthly expenses created by themselves, a request suggested when a project is created, duplicates stopped and unusual costs reported to administration.']],
        ['roles' => ['admin', 'owner', 'manager', 'accountant'], 'link' => '/loyers/recouvrement',
            'fr' => ['Le recouvrement', 'Les retards classés par ancienneté, avec l’étape conseillée : rappel WhatsApp, échéancier ou mise en demeure. Les locataires reçoivent aussi des rappels automatiques.'],
            'en' => ['Collection', 'Arrears sorted by age, with the suggested step: WhatsApp reminder, payment plan or formal notice. Tenants also get automatic reminders.']],
    ]],
    ['version' => '2.0', 'date' => '2026-12-20', 'items' => [
        ['roles' => ['staff', 'tenant'], 'link' => '/aide',
            'fr' => ['Un nouveau nom : ANTA immo', 'Nouveau logo, nouvelle allure. Les lettres du nom sont devenues une rue : une maison, un immeuble, un toit. Le menu du téléphone ne répète plus les raccourcis du bas.'],
            'en' => ['A new name: ANTA immo', 'New logo, new look. The letters of the name have become a street: a house, a block, a roof. The phone menu no longer repeats the shortcuts at the bottom.']],
        ['roles' => ['admin', 'manager'], 'link' => '/dossiers/nouveau',
            'fr' => ['Le lien d’entrée', 'Envoyez un lien par WhatsApp au futur locataire : il remplit son dossier, vous vérifiez, chacun signe le contrat en ligne et son espace s’ouvre tout seul.'],
            'en' => ['The move-in link', 'Send a link by WhatsApp to the future tenant: they fill in their file, you check it, both sign the agreement online, and their space opens by itself.']],
        ['roles' => ['admin', 'owner', 'accountant'], 'link' => '/comptabilite',
            'fr' => ['La comptabilité', 'Recettes, dépenses, comptes et résultat, bien par bien. Imports Excel ou CSV, exports pour votre comptable et relevé de gestion pour le propriétaire.'],
            'en' => ['Accounting', 'Income, expenses, accounts and result, property by property. Excel or CSV imports, exports for your accountant and an owner statement.']],
        ['roles' => ['staff', 'tenant'], 'link' => '/aide',
            'fr' => ['Aide et support', 'Des réponses aux questions fréquentes, un guide pour bien démarrer, et un bouton pour écrire au support si quelque chose bloque.'],
            'en' => ['Help and support', 'Answers to common questions, a guide to get started, and a button to write to support if something is in the way.']],
    ]],
];
