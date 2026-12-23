<?php
declare(strict_types=1);
require __DIR__ . '/outils.php';
suite('loyers');
require __DIR__ . '/../app/bootstrap.php';

// 1. Montants et téléphones saisis par des humains.
$parse = static function (string $in, string $c): int|string {
    try { return parse_money($in, $c); } catch (UserError) { return 'refusé'; }
};
foreach ([['125000', 'SN', 125000], ['125 000', 'SN', 125000], ['125.000', 'SN', 125000], ['125,000', 'TG', 125000], ["125\u{202F}000", 'ML', 125000],
    ['1 250,50', 'GH', 125050], ['1,250.50', 'GH', 125050], ['2400', 'GH', 240000], ['2,400', 'GH', 240000], ['0,5', 'GH', 50],
    ['abc', 'SN', 'refusé'], ['-500', 'SN', 'refusé'], ['12,5', 'SN', 'refusé'], ['', 'SN', 'refusé'], ['1e9', 'SN', 'refusé'], ['999999999999999', 'SN', 'refusé']] as [$in, $c, $want]) {
    same($want, $parse($in, $c), "montant « $in » ($c)");
}
foreach ([['77 123 45 67', 'SN', '+221771234567'], ['00228 90 12 34 56', 'TG', '+22890123456'], ['024 123 4567', 'GH', '+233241234567']] as [$in, $c, $want]) same($want, clean_phone($in, $c), "téléphone « $in »");

$staff = new Visiteur('compta');
$admin = new Visiteur('admin');
$manager = new Visiteur('gestion');
$owner = new Visiteur('proprietaire');
$tenant = new Visiteur('locataire1');
$today = date('Y-m-d');
$leaseOf = static fn(int $i): int => (int) val('SELECT l.id FROM leases l JOIN tenants t ON t.id=l.tenant_id WHERE t.email=?', ["locataire$i@demo.test"]);
$lease = $leaseOf(1);
$due = static fn(): int => (int) val('SELECT SUM(r.amount) - (SELECT COALESCE(SUM(a.amount),0) FROM allocations a JOIN rents x ON x.id=a.rent_id WHERE x.lease_id=?) FROM rents r WHERE r.lease_id=?', [$lease, $lease]);

// 2. Déclaration, confirmation, quittance.
same(193000, $due(), 'un mois dû au départ');
ok($tenant->post('/espace/payer', ['lease_id' => $lease, 'amount' => '193000', 'method' => 'transfer', 'paid_on' => $today])->refused(), 'virement sans référence ni preuve');
ok($tenant->post('/espace/payer', ['lease_id' => $lease, 'amount' => '193000', 'method' => 'cash', 'paid_on' => date('Y-m-d', strtotime('+2 days'))])->refused(), 'date future');
$p = (int) val("SELECT id FROM payments WHERE lease_id=? AND status='pending'", [$lease]);
ok($staff->post("/paiements/$p/confirmer")->done(), 'confirmation');
same(0, $due(), 'loyer réglé après confirmation');
ok($staff->post("/paiements/$p/confirmer")->refused(), 'double confirmation');
same(1, (int) val('SELECT COUNT(*) FROM receipts WHERE payment_id=? AND is_full=1', [$p]), 'une seule quittance');
$receipt = (int) val('SELECT id FROM receipts WHERE payment_id=?', [$p]);
$token = (string) val('SELECT token FROM receipts WHERE id=?', [$receipt]);
ok(str_contains($tenant->get("/quittances/$receipt")->body, 'Quittance de loyer'), 'quittance lisible par le locataire');
$public = new Visiteur();
ok(str_contains($public->get("/verifier/$token")->body, 'est authentique') && !str_contains($public->body, 'Ibrahima S.'), 'vérification publique, nom masqué');
ok(!str_contains($public->get('/verifier/' . str_repeat('a', 32))->body, 'est authentique'), 'faux lien de vérification');

// 3. Paiement partiel : les mois les plus anciens d'abord.
$late = $leaseOf(5);
ok($staff->post("/baux/$late/paiement", ['amount' => '200000', 'method' => 'cash', 'paid_on' => $today])->done(), 'paiement partiel');
$paid = array_map('intval', $pdo->query("SELECT (SELECT COALESCE(SUM(amount),0) FROM allocations WHERE rent_id=r.id) FROM rents r WHERE lease_id=$late ORDER BY period")->fetchAll(PDO::FETCH_COLUMN));
same([193000, 193000, 193000, 7000], $paid, 'répartition du paiement partiel');
ok(str_contains($staff->get('/quittances/' . val('SELECT MAX(id) FROM receipts'))->body, 'ne vaut pas quittance'), 'un reçu partiel n’est pas une quittance');

// 4. Avance limitée à douze mois.
ok($staff->post("/baux/$lease/paiement", ['amount' => (string) (193000 * 13), 'method' => 'cash', 'paid_on' => $today])->refused(), 'avance de 13 mois');
same(4, (int) val('SELECT COUNT(*) FROM rents WHERE lease_id=?', [$lease]), 'rien n’est créé après un refus');
ok($staff->post("/baux/$lease/paiement", ['amount' => (string) (193000 * 2), 'method' => 'cash', 'paid_on' => $today])->done(), 'deux mois d’avance');
same([6, 0], [(int) val('SELECT COUNT(*) FROM rents WHERE lease_id=?', [$lease]), $due()], 'mois à venir créés et réglés');

// 5. Annulation.
ok($admin->post("/paiements/$p/annuler", ['reason' => 'Erreur de compte'])->done(), 'annulation');
same(193000, $due(), 'le loyer redevient dû');
ok(str_contains($public->get("/verifier/$token")->body, 'a été annulée'), 'quittance annulée pour le public');
ok($admin->post("/paiements/$p/annuler", ['reason' => 'x'])->refused(), 'double annulation');

// 6. Garde-fous d'encaissement.
run("INSERT INTO payments (lease_id, amount, method, paid_on, created_by, status) SELECT ?, 1000, 'cash', CURDATE(), id, 'pending' FROM users WHERE email='compta@demo.test'", [$lease]);
ok($staff->post('/paiements/' . val('SELECT MAX(id) FROM payments') . '/confirmer')->refused(), 'confirmer sa propre déclaration');
$done = (int) val('SELECT a.rent_id FROM allocations a JOIN rents r ON r.id=a.rent_id WHERE r.lease_id=? LIMIT 1', [$late]);
ok($staff->post("/echeances/$done", ['amount' => '10'])->refused(), 'modifier une échéance payée');

// 7. Dépenses : quatre yeux.
ok($admin->post('/depenses', ['property_id' => 1, 'label' => 'Pompe', 'category' => 'repair', 'amount' => '50 000', 'spent_on' => $today])->done(), 'dépense demandée');
$x = (int) val('SELECT MAX(id) FROM expenses');
ok($admin->post("/depenses/$x/decider", ['decision' => 'yes'])->refused(), 'approuver sa propre dépense');
ok($staff->post("/depenses/$x/payer")->refused(), 'payer avant approbation');
ok($owner->post("/depenses/$x/decider", ['decision' => 'yes'])->done() && $staff->post("/depenses/$x/payer")->done(), 'approbation puis paiement');

// 8. Arrivée et départ.
$new = ['unit_id' => (int) val("SELECT id FROM units WHERE label='302'"), 'name' => 'Nouvelle Personne', 'phone' => '77 555 44 33', 'email' => '', 'start_date' => $today,
    'rent' => '185000', 'charges' => '8000', 'deposit' => '370000', 'due_day' => '5'];
ok($manager->post('/locataires/installer', $new)->done(), 'locataire installé');
$l = (int) val('SELECT MAX(id) FROM leases');
same([1, '+221775554433'], [(int) val('SELECT COUNT(*) FROM rents WHERE lease_id=?', [$l]), val('SELECT phone FROM tenants ORDER BY id DESC LIMIT 1')], 'premier loyer créé, téléphone complété');
ok($manager->post('/locataires/installer', ['phone' => '77 555 44 34'] + $new)->refused(), 'logement déjà occupé');
ok($manager->post("/baux/$l/depart", ['left_on' => $today])->done(), 'départ');
ok($manager->post("/baux/$l/depart", ['left_on' => $today])->refused(), 'double départ');

// 9. Le travail quotidien peut être rejoué sans doublon.
$before = (int) val('SELECT COUNT(*) FROM rents');
run("DELETE FROM settings WHERE name='last_daily'");
$admin->get('/aujourdhui');
same([$before, $today], [(int) val('SELECT COUNT(*) FROM rents'), val("SELECT value FROM settings WHERE name='last_daily'")], 'échéances sans doublon');

// 10. Documents : crochets bloquants, partage, accord figé.
ok($manager->post('/documents/nouveau', ['lease_id' => $lease, 'type' => 'lease', 'locale' => 'fr'])->done(), 'bail préparé');
$d = (int) val('SELECT MAX(id) FROM documents');
same(404, $tenant->get("/documents/$d/lire")->code, 'brouillon invisible pour le locataire');
same(1, preg_match('/\[[^\]]+\]/', (string) val('SELECT body FROM documents WHERE id=?', [$d])), 'le modèle signale ce qui reste à compléter');
ok($manager->post("/documents/$d/partager")->refused(), 'partage bloqué tant qu’il reste des crochets');
ok($manager->post("/documents/$d", ['title' => 'Bail', 'body' => "## Article 1\nTexte complet."])->done() && $manager->post("/documents/$d/partager")->done(), 'document complété et partagé');
ok($manager->post("/documents/$d", ['title' => 'Bail', 'body' => 'Autre'])->refused(), 'modifier un document partagé');
ok($tenant->post("/espace/documents/$d/accepter")->refused(), 'accord sans case cochée');
ok($tenant->post("/espace/documents/$d/accepter", ['agree' => '1'])->done(), 'accord du locataire');
same(hash('sha256', (string) val('SELECT body FROM documents WHERE id=?', [$d])), val('SELECT body_hash FROM documents WHERE id=?', [$d]), 'empreinte du texte accepté');
ok($manager->post("/documents/$d/partager")->refused() && $manager->post("/documents/$d/supprimer")->refused(), 'document accepté figé');

// 11. Tous les modèles se préparent, dans les deux langues et les quatre pays.
foreach (['SN', 'TG', 'ML', 'GH'] as $c) {
    $id = (int) val('SELECT l.id FROM leases l JOIN units u ON u.id=l.unit_id JOIN properties p ON p.id=u.property_id WHERE p.country=? LIMIT 1', [$c]);
    foreach (['fr', 'en'] as $lang) foreach (array_keys(LegalTemplates::types($c)) as $type) {
        ok($admin->post('/documents/nouveau', ['lease_id' => $id, 'type' => $type, 'locale' => $lang])->done(), "modèle $type $c $lang");
    }
}

// 12. Versement du 15 : preuve, validation par une autre personne, puis dépenses ouvertes.
$care = new Visiteur('intendance');
$palm = (int) val("SELECT id FROM properties WHERE name='Palm Court'");
$proof = tempnam(sys_get_temp_dir(), 'pdf');
file_put_contents($proof, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
$spend = ['property_id' => $palm, 'label' => 'Peinture du hall', 'category' => 'repair', 'amount' => '500', 'spent_on' => $today];
ok($manager->post('/depenses', $spend)->refused(), 'dépense refusée avant le versement du mois');
ok($manager->post('/depenses', $spend + ['is_urgent' => '1'])->refused(), 'urgence sans raison');
ok($manager->post('/depenses', ['label' => 'Fuite d’eau', 'is_urgent' => '1', 'urgent_reason' => 'Le tuyau principal fuit'] + $spend)->done() && (int) val('SELECT is_urgent FROM expenses ORDER BY id DESC LIMIT 1') === 1, 'urgence acceptée et marquée');
ok($owner->post('/depenses/mensuelles', ['property_id' => $palm, 'label' => 'Jardinier', 'category' => 'cleaning', 'amount' => '200', 'day' => '1'])->done(), 'dépense mensuelle ajoutée');
$rec = (int) val('SELECT MAX(id) FROM recurring_expenses');
same(1, (int) val('SELECT COUNT(*) FROM expenses WHERE recurring_id=?', [$rec]), 'demande mensuelle créée sans attendre le versement');
same(403, $manager->post("/depenses/mensuelles/$rec", ['label' => 'Jardinier', 'category' => 'cleaning', 'amount' => '900', 'day' => '1', 'is_active' => '1'])->code, 'le gestionnaire ne change pas un montant mensuel');
ok($owner->post("/depenses/mensuelles/$rec", ['label' => 'Jardinier', 'category' => 'cleaning', 'amount' => '250', 'day' => '1', 'is_active' => '1'])->done()
    && (int) val("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.role='admin' AND n.message LIKE 'Montant mensuel modifié%'") === 1, 'changement de montant signalé aux administrateurs');
ok($care->post('/versements', ['property_id' => $palm, 'amount' => '1 000', 'paid_on' => $today])->refused(), 'versement sans preuve');
ok($care->post('/versements', ['property_id' => $palm, 'amount' => '1 000', 'paid_on' => $today, 'reference' => 'MOMO-1', 'file' => new CURLFile($proof, 'application/pdf', 'recu.pdf')])->done(), 'versement déclaré par l’intendant');
$m = (int) val('SELECT MAX(id) FROM remittances');
ok($care->post('/versements', ['property_id' => $palm, 'amount' => '5', 'paid_on' => $today, 'file' => new CURLFile($proof, 'application/pdf', 'recu.pdf')])->refused(), 'un seul versement en attente par bien');
same([403, 403], [$care->post("/versements/$m/valider", ['decision' => 'yes'])->code, $manager->post("/versements/$m/valider", ['decision' => 'yes'])->code], 'validation réservée à l’administration et au propriétaire');
ok($manager->post('/depenses', $spend)->refused(), 'toujours fermé tant que le versement n’est pas validé');
ok($owner->post("/versements/$m/valider", ['decision' => 'yes'])->done() && val('SELECT status FROM remittances WHERE id=?', [$m]) === 'approved', 'versement validé par le propriétaire');
ok($manager->post('/depenses', $spend)->done(), 'dépenses ouvertes après validation');
$djoliba = (int) val("SELECT id FROM properties WHERE name='Villa Djoliba'");
$admin->post('/versements', ['property_id' => $djoliba, 'amount' => '1 000', 'paid_on' => $today, 'file' => new CURLFile($proof, 'application/pdf', 'recu.pdf')]);
ok($admin->post('/versements/' . val('SELECT MAX(id) FROM remittances') . '/valider', ['decision' => 'yes'])->refused(), 'personne ne valide son propre versement');

// 13. Signaux pour l'administration : doublon et coût inhabituel.
$twice = ['property_id' => 1, 'label' => 'Réparation portail', 'category' => 'repair', 'payee' => 'Soudeur Démo', 'amount' => '77 777', 'spent_on' => $today];
ok($manager->post('/depenses', $twice)->done(), 'première dépense');
ok($manager->post('/depenses', ['label' => 'Portail réparé'] + $twice)->refused(), 'doublon arrêté');
ok($manager->post('/depenses', ['label' => 'Portail réparé', 'same_ok' => '1'] + $twice)->done() && str_starts_with((string) val('SELECT flags FROM expenses ORDER BY id DESC LIMIT 1'), 'duplicate:'), 'doublon confirmé mais signalé');
$ins = $pdo->prepare("INSERT INTO expenses (property_id, label, category, payee, amount, spent_on, status, created_by) VALUES (1, ?, 'cleaning', '', 10000, ?, 'paid', 1)");
foreach ([1, 2, 3] as $i) $ins->execute(["Ménage $i", $today]);
ok($manager->post('/depenses', ['property_id' => 1, 'label' => 'Grand ménage', 'category' => 'cleaning', 'amount' => '30 000', 'spent_on' => $today])->done()
    && val('SELECT flags FROM expenses ORDER BY id DESC LIMIT 1') === 'costly:200', 'coût inhabituel signalé (+200 %)');
ok((int) val("SELECT COUNT(*) FROM notifications WHERE message LIKE 'À contrôler%'") >= 2, 'administration prévenue des signaux');
ok(str_contains($owner->get('/depenses?etat=pending')->body, 'plus cher que d’habitude'), 'signal écrit en toutes lettres');
ok(!str_contains((new Visiteur('technique'))->get('/depenses')->body, 'plus cher que d’habitude'), 'signaux cachés à qui ne voit pas les comptes');

// 14. Recouvrement.
ok($manager->get('/loyers/recouvrement')->code === 200 && str_contains($manager->body, 'jours de retard'), 'retards classés par ancienneté');
same(403, $care->get('/loyers/recouvrement')->code, 'recouvrement fermé à l’intendant');

// Automatisation : rappels rattrapés, jamais en double, jamais si un paiement attend ; suivi ; point de la semaine ; écran vivant.
$again = static function (): void { run("DELETE FROM settings WHERE name IN ('last_daily','last_weekly')"); (new Visiteur())->get('/connexion'); };
$r = (int) val('SELECT r.id FROM rents r JOIN leases l ON l.id=r.lease_id WHERE l.left_on IS NULL AND NOT EXISTS (SELECT 1 FROM allocations a WHERE a.rent_id=r.id) AND NOT EXISTS (SELECT 1 FROM payments y WHERE y.lease_id=l.id AND y.status=\'pending\') ORDER BY r.id DESC LIMIT 1');
$set = static fn(string $due, ?string $done) => run('UPDATE rents SET due_date=?, auto_reminded=? WHERE id=?', [date('Y-m-d', strtotime($due)), $done, $r]);
$got = static fn() => val('SELECT auto_reminded FROM rents WHERE id=?', [$r]);
$set('-5 days', null); $again();
same(date('Y-m-d'), $got(), 'rappel manqué rattrapé deux jours plus tard, même à la visite d’un inconnu');
$set('-5 days', $y = date('Y-m-d', strtotime('-1 day'))); $again();
same($y, $got(), 'pas de second rappel pour la même étape');
$set('-1 day', null); $again();
same(null, $got(), 'pas de rappel avant trois jours de retard');
$pl = (int) val('SELECT lease_id FROM rents WHERE id=?', [$r]);
run("INSERT INTO payments (lease_id, amount, method, paid_on, status, created_by, created_at) VALUES (?, 100, 'cash', ?, 'pending', 1, ?)", [$pl, date('Y-m-d'), date('Y-m-d H:i:s', strtotime('-3 days'))]);
$set('-5 days', null); $again();
same(null, $got(), 'pas de rappel tant qu’un paiement déclaré attend');
$n = static fn() => (int) val("SELECT COUNT(*) FROM notifications WHERE message LIKE 'Paiement en attente depuis%'");
$one = $n(); $again();
ok($one > 0 && $one === $n(), 'paiement qui attend : rappelé une fois à l’équipe, pas chaque jour');
run("REPLACE INTO settings (name, value) VALUES ('auto_reminders', '0')"); run("DELETE FROM payments WHERE lease_id=? AND status='pending'", [$pl]); $again();
same(null, $got(), 'rappels coupés dans les réglages');
run("DELETE FROM settings WHERE name='auto_reminders'");
$weekly = (bool) array_filter(glob(getenv('ANTA_OUTBOX') . '/*.txt'), static fn($f) => str_contains((string) file_get_contents($f), 'Votre semaine en bref'));
same((int) date('N') <= 3, $weekly, 'point de la semaine envoyé en début de semaine seulement');
$sig = static fn(Visiteur $v): string => (string) ($v->get('/direct')->json['sig'] ?? '');
$a = $sig($admin); $b = $sig($tenant);
same([$a, $b], [$sig($admin), $sig($tenant)], 'écran vivant : rien ne change sans raison');
run("INSERT INTO audit_log (action, ip, at) VALUES ('essai', '-', NOW())");
ok($a !== $sig($admin) && $b === $sig($tenant), 'écran vivant : l’équipe voit le changement, le locataire non concerné non');
same(303, (new Visiteur())->get('/direct')->code, 'écran vivant fermé sans connexion');


// Une demande de locataire va d'office à la personne qui suit seule le bien ; à plusieurs, chacun choisit.
[$al, $pid] = array_map('intval', explode(',', (string) val('SELECT CONCAT(l.id, ",", un.property_id) FROM leases l JOIN units un ON un.id=l.unit_id JOIN tenants t ON t.id=l.tenant_id JOIN users u ON u.id=t.user_id WHERE l.left_on IS NULL AND u.email=\'locataire1@demo.test\' LIMIT 1')));
$team = "FROM users u JOIN user_properties x ON x.user_id=u.id WHERE x.property_id=$pid AND u.is_active=1 AND u.role IN ('manager','caretaker','technician')";
$who = (int) val("SELECT MIN(u.id) $team");
$other = (int) val("SELECT COUNT(*) $team") - 1;
$ask = static function () use ($tenant, $al): ?int { $tenant->get('/espace/demandes'); $tenant->post('/espace/demandes', ['lease_id' => $al, 'category' => 'water', 'title' => 'Fuite', 'body' => 'Sous l’évier']); $x = val('SELECT assignee_id FROM requests ORDER BY id DESC LIMIT 1'); return $x === null ? null : (int) $x; };
if ($other > 0) same(null, $ask(), 'plusieurs personnes suivent le bien : personne n’est désigné d’office');
run("DELETE x FROM user_properties x JOIN users u ON u.id=x.user_id WHERE x.property_id=? AND u.id<>? AND u.role IN ('manager','caretaker','technician')", [$pid, $who]);
same($who, $ask(), 'une seule personne suit le bien : la demande lui revient');
