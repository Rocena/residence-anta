<?php
declare(strict_types=1);

/** Données d'essai. Refuse de tourner en production ou sur une base déjà utilisée. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';
Updates::run();
if (config('env') !== 'local') exit("Refusé : env doit valoir « local » dans config.php.\n");
if (Db::val('SELECT 1 FROM users LIMIT 1')) exit("Refusé : la base contient déjà des comptes.\n");

$password = getenv('ANTA_DEMO_PASSWORD') ?: rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'xy'), '=');
$hash = Auth::hash($password);
$user = static fn(string $n, string $mail, string $role, string $l = 'fr', ?string $phone = null): int => Db::insert('users', ['name' => $n, 'email' => $mail, 'phone' => $phone, 'role' => $role, 'locale' => $l, 'password_hash' => $hash]);
$admin = $user('Awa Démo', 'admin@demo.test', 'admin');
$owner = $user('Kofi Démo', 'proprietaire@demo.test', 'owner');
$manager = $user('Mariam Démo', 'gestion@demo.test', 'manager');
$accountant = $user('Yao Démo', 'compta@demo.test', 'accountant');
$tech = $user('Issa Démo', 'technique@demo.test', 'technician');
$care = $user('Efua Démo', 'intendance@demo.test', 'caretaker', 'en');
setting('company_name', 'ANTA Démo');

$prop = static fn(string $n, string $a, string $c, string $k): int => Db::insert('properties', ['name' => $n, 'address' => $a, 'city' => $c, 'country' => $k, 'landlord_name' => 'Famille Démo', 'landlord_contact' => 'contact@demo.test',
    'payment_info' => $k === 'GH' ? "Mobile Money: 000 000 0000 (ANTA Demo)\nOffice open Monday to Friday, 9am to 4pm." : "Mobile Money : 00 000 00 00 (ANTA Démo)\nBureau ouvert du lundi au vendredi, de 9 h à 16 h."]);
$p = [$prop('Résidence Teranga', '12 rue des Manguiers', 'Dakar', 'SN'), $prop('Immeuble du Lac', '4 avenue du Golfe', 'Lomé', 'TG'), $prop('Palm Court', '8 Independence Road', 'Accra', 'GH'), $prop('Villa Djoliba', '3 rue du Fleuve', 'Bamako', 'ML')];
foreach ([[$owner, [0, 1, 2, 3]], [$manager, [0, 1, 2]], [$accountant, [0, 1, 2, 3]], [$tech, [0, 1]], [$care, [2]]] as [$u, $ids]) foreach ($ids as $i) Db::insert('user_properties', ['user_id' => $u, 'property_id' => $p[$i]]);
// Comptes de trésorerie : les loyers confirmés plus bas y sont rangés d'office selon le moyen de paiement.
$acc = [];
foreach ([[0, 'Orange Money Teranga', 'mobile'], [0, 'Caisse Teranga', 'cash'], [1, 'Flooz Immeuble du Lac', 'mobile'], [2, 'MTN MoMo Palm Court', 'mobile'], [3, 'Caisse Djoliba', 'cash']] as [$i, $n, $k]) {
    $acc[$n] = Db::insert('money_accounts', ['name' => $n, 'kind' => $k, 'country' => Db::val('SELECT country FROM properties WHERE id=?', [$p[$i]]), 'property_id' => $p[$i], 'opening' => 0, 'created_by' => $accountant]);
}
$acc['Banque'] = Db::insert('money_accounts', ['name' => 'Banque Démo, compte courant', 'kind' => 'bank', 'country' => 'SN', 'opening' => 1500000, 'created_by' => $accountant]);

$units = [];
$add = static function (int $pi, string $label, int $floor, string $type, int $rent, int $charges) use (&$units, $p): void { $units[$label . '@' . $pi] = Db::insert('units', ['property_id' => $p[$pi], 'label' => $label, 'floor' => $floor, 'type' => $type, 'rent' => $rent, 'charges' => $charges]); };
foreach (['B1' => 'shop', 'B2' => 'shop'] as $l => $t) $add(0, $l, 0, $t, 250000, 10000);
foreach ([1, 2, 3] as $f) foreach ([1, 2, 3, 4] as $n) $add(0, "$f" . "0$n", $f, $n === 4 ? 'studio' : 'apartment', $n === 4 ? 110000 : 185000, 8000);
foreach ([0, 1, 2] as $f) foreach (['A', 'B', 'C'] as $n) $add(1, $n . $f, $f, 'apartment', 95000, 5000);
foreach ([1, 2] as $f) foreach ([1, 2, 3] as $n) $add(2, "$f$n", $f, 'apartment', 240000, 15000);
foreach (['V1', 'V2'] as $n) $add(3, $n, 0, 'house', 300000, 0);

$_SESSION = [];
$as = new ReflectionProperty(Auth::class, 'user');
$as->setValue(null, Db::one('SELECT * FROM users WHERE id=?', [$accountant]));
$names = ['Fatou N.', 'Ibrahima S.', 'Aminata D.', 'Ousmane B.', 'Khady F.', 'Moussa G.', 'Astou K.', 'Cheikh L.', 'Rokhaya T.', 'Komlan A.', 'Afi M.', 'Kossi E.', 'Dzifa H.', 'Ama O.', 'Kwame P.', 'Esi Q.', 'Yaw R.', 'Sékou C.', 'Oumou V.'];
$taken = ['B1@0', '101@0', '102@0', '103@0', '104@0', '201@0', '202@0', '204@0', '301@0', 'A0@1', 'B0@1', 'A1@1', 'C1@1', '11@2', '12@2', '21@2', '23@2', 'V1@3', 'V2@3'];
$leases = [];
foreach ($taken as $i => $key) {
    $country = ['SN', 'TG', 'GH', 'ML'][(int) explode('@', $key)[1]];
    $un = Db::one('SELECT * FROM units WHERE id=?', [$units[$key]]);
    $phone = Countries::get($country)['dial'] . sprintf('7000000%02d', $i);
    $tenant = Db::insert('tenants', ['name' => $names[$i], 'phone' => $phone, 'email' => "locataire$i@demo.test"]);
    if ($i === 1 || $i === 13) Db::update('tenants', $tenant, ['user_id' => $user($names[$i], "locataire$i@demo.test", 'tenant', Countries::get($country)['locale'], $phone)]);
    $from = date('Y-m-01', strtotime('first day of -3 months'));
    $id = Db::insert('leases', ['unit_id' => $un['id'], 'tenant_id' => $tenant, 'start_date' => $from, 'end_date' => $i === 4 ? date('Y-m-d', strtotime('+40 days')) : null, 'tracked_from' => $from, 'rent' => $un['rent'], 'charges' => $un['charges'], 'deposit' => $un['rent'], 'due_day' => 5]);
    Rent::fill(Db::one('SELECT * FROM leases WHERE id=?', [$id]));
    $leases[$i] = $id;
    $months = in_array($i, [5, 11], true) ? 2 : ($i === 1 || $i === 7 || $i === 15 ? 3 : 4);
    for ($m = 0; $m < $months; $m++) {
        $on = min(date('Y-m-04', strtotime("$from +$m months")), date('Y-m-d'));
        Rent::confirm(Db::insert('payments', ['lease_id' => $id, 'amount' => $un['rent'] + $un['charges'], 'method' => Rent::METHODS[$i % 3], 'paid_on' => $on, 'external_ref' => 'DEMO' . $id . $m, 'created_by' => $accountant]));
    }
}
$tenantUser = (int) Db::val("SELECT id FROM users WHERE email='locataire1@demo.test'");
Db::insert('payments', ['lease_id' => $leases[1], 'amount' => 193000, 'method' => 'mobile_money', 'paid_on' => date('Y-m-d'), 'external_ref' => 'MP240918', 'created_by' => $tenantUser]);
$tid = (int) Db::val('SELECT tenant_id FROM leases WHERE id=?', [$leases[1]]);
$req = Db::insert('requests', ['property_id' => $p[0], 'unit_id' => $units['101@0'], 'tenant_id' => $tid, 'category' => 'water', 'title' => 'Fuite sous l’évier de la cuisine', 'is_urgent' => 1, 'created_by' => $tenantUser]);
Db::insert('comments', ['request_id' => $req, 'user_id' => $tenantUser, 'body' => "L’eau coule depuis ce matin, même robinet fermé.\nJ’ai mis un seau en attendant."]);
$job = Db::insert('projects', ['property_id' => $p[0], 'title' => 'Peinture de la cage d’escalier', 'description' => 'Reprise des murs du rez-de-chaussée au troisième étage.', 'status' => 'active', 'lead_id' => $manager, 'due_date' => date('Y-m-d', strtotime('+30 days')), 'budget' => 850000, 'created_by' => $owner]);
foreach ([['Comparer trois devis', $manager, -10, true], ['Choisir la couleur avec le propriétaire', $manager, 3, false], ['Protéger les portes des logements', $tech, 8, false]] as [$t, $u, $d, $done]) Db::insert('tasks', ['project_id' => $job, 'title' => $t, 'assignee_id' => $u, 'due_date' => date('Y-m-d', strtotime("$d days")), 'done_at' => $done ? now() : null]);
Db::insert('expenses', ['property_id' => $p[0], 'project_id' => $job, 'label' => 'Peinture, 12 pots', 'category' => 'repair', 'payee' => 'Quincaillerie Démo', 'amount' => 264000, 'spent_on' => date('Y-m-d'), 'created_by' => $manager]);
Db::insert('news', ['property_id' => $p[0], 'title' => 'Coupure d’eau jeudi matin', 'body' => "La compagnie des eaux intervient dans la rue de 8 h à 12 h.\n\nPensez à remplir quelques bouteilles la veille.", 'is_pinned' => 1, 'created_by' => $manager]);
Db::q("UPDATE units SET in_works=1 WHERE id IN (?,?)", [$units['203@0'], $units['C2@1']]);

// Comptabilité : une dépense payée, quelques écritures et un versement au propriétaire.
Db::insert('expenses', ['property_id' => $p[0], 'label' => 'Gardiennage du mois', 'category' => 'security', 'payee' => 'Sécurité Démo', 'amount' => 90000, 'spent_on' => date('Y-m-05'), 'status' => 'paid', 'account_id' => $acc['Caisse Teranga'], 'created_by' => $manager, 'approved_by' => $owner]);
$entry = static fn(array $e) => Db::insert('entries', $e + ['country' => 'SN', 'party' => '', 'reference' => '', 'created_by' => $accountant]);
foreach ([1, 2, 3] as $m) {
    $on = date('Y-m-d', strtotime(date('Y-m-01') . " -$m months +27 days"));
    $entry(['property_id' => $p[0], 'on_date' => $on, 'direction' => 'out', 'category' => 'bank', 'label' => 'Frais de tenue de compte', 'amount' => 3500, 'account_id' => $acc['Banque']]);
    $entry(['property_id' => $p[0], 'on_date' => $on, 'direction' => 'out', 'category' => 'utilities', 'label' => 'Électricité des parties communes', 'party' => 'Compagnie Démo', 'amount' => 42000 + 1500 * $m, 'account_id' => $acc['Orange Money Teranga']]);
}
$entry(['property_id' => $p[0], 'on_date' => date('Y-m-d', strtotime('first day of last month +9 days')), 'direction' => 'out', 'category' => 'payout', 'label' => 'Versement mensuel au propriétaire', 'party' => 'Famille Démo', 'amount' => 1200000, 'account_id' => $acc['Banque']]);
$key = bin2hex(random_bytes(8));
foreach ([[$acc['Caisse Teranga'], 'out'], [$acc['Banque'], 'in']] as [$a, $dir]) $entry(['property_id' => $dir === 'out' ? $p[0] : null, 'on_date' => date('Y-m-d', strtotime('-3 days')), 'direction' => $dir, 'category' => 'transfer', 'label' => 'Dépôt de la caisse à la banque', 'amount' => 300000, 'account_id' => $a, 'transfer_key' => $key]);

// Versement des loyers sur le compte d'ANTA : fait et validé pour Teranga, en attente pour le Lac, à faire pour Palm Court.
setting('remit_info', "Banque Démo, compte ANTA immo\nRéférence à indiquer : nom du bien et mois");
setting('remit_account_id', (string) $acc['Banque']);
$remitDay = date('Y-m-d', min(time(), strtotime(date('Y-m-10'))));
$rk = bin2hex(random_bytes(8));
Db::insert('remittances', ['property_id' => $p[0], 'period' => date('Y-m-01'), 'amount' => 850000, 'paid_on' => $remitDay, 'reference' => 'VIR-DEMO-01', 'from_account_id' => $acc['Orange Money Teranga'],
    'status' => 'approved', 'created_by' => $manager, 'reviewed_by' => $owner, 'reviewed_at' => now(), 'transfer_key' => $rk]);
foreach ([[$acc['Orange Money Teranga'], 'out', $p[0]], [$acc['Banque'], 'in', null]] as [$a, $dir, $pid]) $entry(['property_id' => $pid, 'on_date' => $remitDay, 'direction' => $dir, 'category' => 'transfer', 'label' => 'Versement des loyers de Résidence Teranga', 'reference' => 'VIR-DEMO-01', 'amount' => 850000, 'account_id' => $a, 'transfer_key' => $rk]);
Db::insert('remittances', ['property_id' => $p[1], 'period' => date('Y-m-01'), 'amount' => 300000, 'paid_on' => $remitDay, 'reference' => 'FLOOZ-DEMO-7', 'from_account_id' => $acc['Flooz Immeuble du Lac'], 'created_by' => $manager]);
// Dépenses mensuelles : la demande du mois est déjà créée.
$rec = Db::insert('recurring_expenses', ['property_id' => $p[0], 'label' => 'Gardiennage du mois', 'category' => 'security', 'payee' => 'Sécurité Démo', 'amount' => 90000, 'day' => 5, 'last_period' => date('Y-m-01'), 'created_by' => $manager]);
Db::q("UPDATE expenses SET recurring_id=? WHERE label='Gardiennage du mois'", [$rec]);
Db::insert('recurring_expenses', ['property_id' => $p[2], 'label' => 'Cleaning of shared areas', 'category' => 'cleaning', 'payee' => 'Clean Demo', 'amount' => 45000, 'day' => 28, 'created_by' => $manager]);

// Un dossier d'entrée envoyé, pas encore rempli, pour un logement libre.
$free = (int) Db::val('SELECT un.id FROM units un LEFT JOIN leases l ON l.unit_id=un.id AND l.left_on IS NULL WHERE un.property_id=? AND l.id IS NULL AND un.in_works=0 ORDER BY un.id LIMIT 1', [$p[1]]);
if ($free) Db::insert('onboardings', Dossier::token() + ['unit_id' => $free, 'locale' => 'fr', 'name' => 'Kossi Démo', 'phone' => '+22890000000', 'start_date' => date('Y-m-01', strtotime('+1 month')),
    'rent' => 95000, 'charges' => 5000, 'deposit' => 190000, 'due_day' => 5, 'created_by' => $manager]);

// Support : une question d'un locataire.
$ticket = Db::insert('tickets', ['user_id' => $tenantUser, 'subject' => 'Je ne trouve pas ma quittance de mars', 'topic' => 'rent', 'context' => '/espace/loyer · Locataire']);
Db::insert('ticket_messages', ['ticket_id' => $ticket, 'user_id' => $tenantUser, 'body' => "Bonjour, j’ai payé en mars mais je ne vois pas la quittance.\nMerci."]);

// Les comptes d'essai ont déjà vu le guide de départ et les nouveautés.
Db::q('UPDATE users SET welcomed_at=?, seen_version=?', [now(), Guide::version()]);
echo "Données d'essai créées.\nComptes : admin@demo.test, proprietaire@demo.test, gestion@demo.test, compta@demo.test, technique@demo.test, intendance@demo.test, locataire1@demo.test, locataire13@demo.test\n";
if (!getenv('ANTA_DEMO_PASSWORD')) echo "Mot de passe commun : $password\n";
