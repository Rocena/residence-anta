<?php
declare(strict_types=1);
require __DIR__ . '/outils.php';
suite('acces');

$routes = require __DIR__ . '/../app/routes.php';
$sample = static fn(string $p): string => str_replace(['{id}', '{token}', '{page}', '{code}', '{ref}', '{slug}'], ['1', str_repeat('a', 64), 'mentions', 'fr', 'e1', 'quittance'], $p);
$today = date('Y-m-d');

// 1. Sans connexion, tout ce qui n'est pas public est fermé.
$anon = new Visiteur();
foreach ($routes as [$m, $p, $h, $a]) {
    if ($a === 'public') continue;
    if ($m === 'GET') ok($anon->get($sample($p))->code === 303 && $anon->to === '/connexion', "anonyme : GET $p");
    else same(401, $anon->post($sample($p))->code, "anonyme : POST $p");
}

// 2. Aucun envoi n'est accepté sans jeton anti-CSRF.
$admin = new Visiteur('admin');
$t1 = new Visiteur('locataire1');
$t2 = new Visiteur('locataire13');
foreach ($routes as [$m, $p]) {
    if ($m === 'POST') ok((str_starts_with($p, '/espace') ? $t1 : $admin)->post($sample($p), [], false)->refused(), "sans jeton : POST $p");
}

// 3. Droits écrits à la main, sans lire ceux du code :
//    A administrateur, P propriétaire, G gestionnaire, C comptable, I intendant, T technicien.
$pages = [
    '/aujourdhui' => 'APGCIT', '/biens' => 'APGCIT', '/locataires' => 'APGCI', '/locataires/installer' => 'AG', '/loyers' => 'APGC', '/loyers/a-verifier' => 'APGC',
    '/demandes' => 'APGIT', '/chantiers' => 'APGCIT', '/depenses' => 'APGCIT', '/documents' => 'APGC', '/documents/nouveau' => 'AG', '/nouvelles' => 'APGI',
    '/comptabilite' => 'APC', '/comptabilite/journal' => 'APC', '/comptabilite/resultat' => 'APC', '/comptabilite/comptes' => 'APC', '/comptabilite/releve' => 'APC', '/comptabilite/importer' => 'APC',
    '/versements' => 'APGCI', '/depenses/mensuelles' => 'APGC', '/loyers/recouvrement' => 'APGC',
    '/dossiers' => 'AG', '/dossiers/nouveau' => 'AG', '/aide' => 'APGCIT', '/support' => 'APGCIT', '/nouveautes' => 'APGCIT',
    '/rapports' => 'APGC', '/rapports/export?type=paiements' => 'APGC', '/equipe' => 'A', '/reglages' => 'A', '/journal' => 'A', '/espace' => '', '/espace/loyer' => '', '/compte' => 'APGCIT',
];
$posts = [
    '/biens' => 'AG', '/biens/1' => 'AG', '/biens/1/archiver' => 'A', '/logements/1' => 'AG', '/baux/1/paiement' => 'AGC', '/paiements/1/confirmer' => 'AGC', '/paiements/1/annuler' => 'AGC',
    '/loyers/relancer' => 'AGC', '/depenses/1/decider' => 'AP', '/depenses/1/payer' => 'AGC', '/documents/nouveau' => 'AG', '/nouvelles' => 'AG', '/equipe' => 'A', '/equipe/1' => 'A',
    '/reglages' => 'A', '/demandes/1' => 'AGIT', '/chantiers' => 'APG',
    '/comptabilite/ecritures' => 'APC', '/comptabilite/cloture' => 'AP', '/comptabilite/importer' => 'APC', '/dossiers/nouveau' => 'AG', '/dossiers/1/valider' => 'AG', '/support/1/suivi' => 'A',
    '/versements' => 'AGCI', '/versements/1/valider' => 'AP', '/versements/compte' => 'A', '/depenses/mensuelles' => 'AP', '/depenses/mensuelles/1' => 'AP', '/loyers/rappels-auto' => 'A',
];
$team = ['A' => $admin];
foreach (['P' => 'proprietaire', 'G' => 'gestion', 'C' => 'compta', 'I' => 'intendance', 'T' => 'technique'] as $k => $n) $team[$k] = new Visiteur($n);
foreach ($pages as $p => $who) foreach ($team as $k => $v) same(str_contains($who, $k) ? 200 : 403, $v->get($p)->code, "$k : GET $p");
foreach ($posts as $p => $who) foreach ($team as $k => $v) if (!str_contains($who, $k)) same(403, $v->post($p)->code, "$k : POST $p");

// 4. Un locataire n'entre jamais côté équipe.
foreach ($routes as [$m, $p, $h, $a]) {
    if (in_array($a, ['public', 'auth', 'tenant'], true)) continue;
    same(403, ($m === 'GET' ? $t1->get($sample($p)) : $t1->post($sample($p)))->code, "locataire : $m $p");
}

// 5. Biens non confiés : invisibles, même avec le bon numéro dans l'adresse.
$g = $team['G'];
$mali = (int) val("SELECT id FROM properties WHERE country='ML'");
$unit = (int) val('SELECT id FROM units WHERE property_id=?', [$mali]);
$lease = (int) val('SELECT id FROM leases WHERE unit_id=?', [$unit]);
$pay = (int) val('SELECT id FROM payments WHERE lease_id=? ORDER BY id LIMIT 1', [$lease]);
$receipt = (int) val('SELECT id FROM receipts WHERE payment_id=?', [$pay]);
$rent = (int) val('SELECT id FROM rents WHERE lease_id=?', [$lease]);
foreach (["/biens/$mali", "/logements/$unit", "/baux/$lease", "/quittances/$receipt"] as $p) same(404, $g->get($p)->code, "hors périmètre : GET $p");
ok(!str_contains($g->get("/documents/nouveau?bail=$lease")->body, 'Djoliba'), 'hors périmètre : liste des baux');
foreach (["/biens/$mali" => ['name' => 'X', 'address' => 'X', 'city' => 'X', 'country' => 'ML'], "/baux/$lease/paiement" => ['amount' => '1000', 'method' => 'cash', 'paid_on' => $today],
    "/baux/$lease/depart" => ['left_on' => $today], "/paiements/$pay/annuler" => ['reason' => 'x'], "/echeances/$rent" => ['amount' => '1'], "/baux/$lease/inviter" => []] as $p => $d) {
    same(404, $g->post($p, $d)->code, "hors périmètre : POST $p");
}
foreach (['/nouvelles' => ['property_id' => $mali, 'title' => 'x', 'body' => 'x'], '/depenses' => ['property_id' => $mali, 'label' => 'x', 'category' => 'repair', 'amount' => '10', 'spent_on' => $today],
    '/documents/nouveau' => ['lease_id' => $lease, 'type' => 'lease', 'locale' => 'fr'], '/chantiers' => ['property_id' => $mali, 'title' => 'x']] as $p => $d) ok(!$g->post($p, $d)->done(), "hors périmètre : création $p");
ok(!$g->post('/nouvelles', ['property_id' => '', 'title' => 'x', 'body' => 'x'])->done(), 'nouvelle générale réservée à l’administrateur');
$admin->get('/rapports/export?type=paiements');
ok(str_contains($admin->body, 'Djoliba'), 'export complet pour l’administrateur');
ok(!str_contains($g->get('/rapports/export?type=paiements')->body, 'Djoliba'), 'export limité pour la gestion');
ok(str_contains($admin->get('/recherche?q=Oumou')->body, 'Oumou'), 'recherche complète pour l’administrateur');
ok(!str_contains($g->get('/recherche?q=Oumou')->body, 'Oumou'), 'recherche limitée pour la gestion');

// 6. Entre locataires.
$tenantLease = "SELECT l.id FROM leases l JOIN tenants t ON t.id=l.tenant_id WHERE t.email='locataire1@demo.test'";
$lease1 = (int) val($tenantLease);
$mine = (int) val("SELECT k.id FROM receipts k JOIN payments y ON y.id=k.payment_id WHERE y.lease_id=?", [$lease1]);
same(200, $t1->get("/quittances/$mine")->code, 'sa propre quittance');
same(404, $t2->get("/quittances/$mine")->code, 'quittance d’un autre locataire');
same(200, $t1->get('/espace/demandes/1')->code, 'sa propre demande');
same(404, $t2->get('/espace/demandes/1')->code, 'demande d’un autre locataire');
same(404, $t2->post('/espace/demandes/1', ['body' => 'x'])->code, 'réponse à la demande d’un autre locataire');
$t2->post('/espace/payer', ['lease_id' => $lease1, 'amount' => '100', 'method' => 'cash', 'paid_on' => $today]);
same(1, (int) val("SELECT COUNT(*) FROM payments WHERE lease_id=? AND status='pending'", [$lease1]), 'paiement sur le bail d’un autre locataire');
ok(str_contains($t1->get('/espace/nouvelles')->body, 'Coupure d’eau'), 'nouvelle de sa résidence');
ok(!str_contains($t2->get('/espace/nouvelles')->body, 'Coupure d’eau'), 'nouvelle d’une autre résidence');
$n = (int) val("SELECT id FROM notifications WHERE user_id<>(SELECT id FROM users WHERE email='locataire13@demo.test') LIMIT 1");
ok($n > 0, 'une notification existe');
same(404, $t2->get("/notifications/$n")->code, 'notification d’une autre personne');

// 7. Notes internes et leurs pièces jointes.
$pdf = sys_get_temp_dir() . '/anta-note-' . getmypid() . '.pdf';
file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
ok($g->post('/demandes/1/repondre', ['body' => 'SECRET-EQUIPE', 'is_internal' => '1', 'file' => new CURLFile($pdf, 'application/pdf', 'note.pdf')])->done(), 'note interne ajoutée');
unlink($pdf);
$note = (int) val('SELECT MAX(id) FROM files');
ok(str_contains($team['T']->get('/demandes/1')->body, 'SECRET-EQUIPE'), 'note interne visible par l’équipe');
ok(!str_contains($t1->get('/espace/demandes/1')->body, 'SECRET-EQUIPE'), 'note interne cachée au locataire');
same([200, 404, 404], [$team['T']->get("/fichiers/$note")->code, $t1->get("/fichiers/$note")->code, $team['I']->get("/fichiers/$note")->code], 'pièce jointe interne : équipe du bien seulement');

// 8. Comptes.
$me = (int) val("SELECT id FROM users WHERE email='admin@demo.test'");
ok($admin->post("/equipe/$me", ['name' => 'A', 'email' => 'admin@demo.test', 'role' => 'manager', 'is_active' => '1'])->refused(), 'un administrateur garde ses droits');
$tech = (int) val("SELECT id FROM users WHERE email='technique@demo.test'");
ok($admin->post("/equipe/$tech", ['name' => 'Issa', 'email' => 'technique@demo.test', 'role' => 'technician'])->done(), 'fermeture d’un compte');
same(303, $team['T']->get('/aujourdhui')->code, 'compte fermé : session coupée aussitôt');

// 9. Dossier d'entrée : lien, dossier, contrat signé des deux côtés, compte créé.
$g = $team['G'];
$teranga = (int) val("SELECT id FROM properties WHERE name='Résidence Teranga'");
$free = (int) val('SELECT un.id FROM units un LEFT JOIN leases l ON l.unit_id=un.id AND l.left_on IS NULL LEFT JOIN onboardings o ON o.unit_id=un.id AND o.status IN (\'sent\',\'filled\',\'approved\') WHERE un.property_id=? AND l.id IS NULL AND o.id IS NULL ORDER BY un.id LIMIT 1', [$teranga]);
ok($free > 0, 'un logement libre pour le dossier');
$form = ['unit_id' => $free, 'name' => 'Mariam Essai', 'phone' => '77 111 22 33', 'email' => 'mariam@demo.test', 'locale' => 'fr', 'start_date' => date('Y-m-01'), 'rent' => '185000', 'charges' => '8000', 'deposit' => '370000', 'due_day' => '5'];
ok($g->post('/dossiers/nouveau', $form)->done(), 'lien d’entrée créé par la gestion');
$did = (int) val('SELECT MAX(id) FROM onboardings');
ok(preg_match('#/entree/([a-f0-9]{64})#', $g->get("/dossiers/$did")->body, $m) === 1, 'le lien est affiché à la gestion');
$token = $m[1] ?? '';
ok(!str_contains((string) val('SELECT token_secret FROM onboardings WHERE id=?', [$did]), $token) && val('SELECT token_hash FROM onboardings WHERE id=?', [$did]) === hash('sha256', $token), 'le jeton n’est gardé que chiffré et haché');
ok(!$admin->post('/locataires/installer', ['unit_id' => $free, 'name' => 'X', 'start_date' => $today, 'rent' => '1'])->done(), 'logement réservé par le dossier');
same(404, (new Visiteur())->get('/entree/' . str_repeat('b', 64))->code, 'lien inconnu');
$new = new Visiteur();
same(200, $new->get("/entree/$token")->code, 'le futur locataire ouvre son lien sans compte');
ok($g->post("/entree/$token", ['step' => 'identite', 'name' => 'X', 'birth_date' => '1990-01-01', 'id_type' => 'card', 'id_number' => '1', 'occupants' => '1'])->refused(), 'la gestion ne remplit pas le dossier à la place du locataire');
ok($new->post("/entree/$token", ['step' => 'identite', 'name' => 'Mariam Essai', 'birth_date' => date('Y-m-d', strtotime('-16 years')), 'id_type' => 'card', 'id_number' => 'A1', 'occupants' => '1'])->refused(), 'moins de 18 ans refusé');
$new->get("/entree/$token?etape=identite");
ok($new->post("/entree/$token", ['step' => 'identite', 'name' => 'Mariam Essai', 'birth_date' => '1992-04-03', 'id_type' => 'card', 'id_number' => 'SN-778899', 'occupation' => 'Infirmière', 'occupants' => '2'])->done(), 'étape identité');
ok(!str_contains((string) val('SELECT answers FROM onboardings WHERE id=?', [$did]), 'SN-778899'), 'réponses chiffrées dans la base');
ok($new->post("/entree/$token", ['step' => 'contact', 'phone' => '77 111 22 33', 'email' => 'mariam@demo.test', 'emergency_name' => 'Awa Essai', 'emergency_phone' => '77 999 88 77'])->done(), 'étape contacts');
$pdf = sys_get_temp_dir() . '/anta-id-' . getmypid() . '.pdf';
file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
ok($new->post("/entree/$token", ['step' => 'piece', 'front' => new CURLFile($pdf, 'application/pdf', 'carte.pdf')])->done(), 'pièce d’identité envoyée');
unlink($pdf);
$idFile = (int) val('SELECT id_file FROM onboardings WHERE id=?', [$did]);
same([200, 404, 404, 404], [$g->get("/fichiers/$idFile")->code, $team['C']->get("/fichiers/$idFile")->code, $team['I']->get("/fichiers/$idFile")->code, $t1->get("/fichiers/$idFile")->code], 'pièce d’identité : gestion du bien seulement');
ok($new->post("/entree/$token/envoyer", ['true' => '1'])->done() && val('SELECT status FROM onboardings WHERE id=?', [$did]) === 'filled', 'dossier envoyé');
ok($new->post("/entree/$token", ['step' => 'identite', 'name' => 'Autre', 'birth_date' => '1990-01-01', 'id_type' => 'card', 'id_number' => '1', 'occupants' => '1'])->refused(), 'dossier envoyé : plus modifiable');
$page = $g->get("/dossiers/$did")->body;
$blanks = [];
if (preg_match_all('/name="(blank\d+)"/', $page, $bm)) foreach ($bm[1] as $b) $blanks[$b] = 'Valeur de test';
ok($g->post("/dossiers/$did/contrat", $blanks)->done(), 'contrat complété par la gestion');
preg_match('/name="hash" value="([a-f0-9]{64})"/', $g->get("/dossiers/$did")->body, $hm);
ok($g->post("/dossiers/$did/valider", ['hash' => str_repeat('0', 64), 'agree' => '1'])->refused(), 'signature du bailleur refusée si le texte a changé');
ok($g->post("/dossiers/$did/valider", ['hash' => $hm[1] ?? '', 'agree' => '1'])->done() && val('SELECT status FROM onboardings WHERE id=?', [$did]) === 'approved', 'signé pour le bailleur');
ok(str_contains($new->get("/entree/$token")->body, 'Valeur de test'), 'le locataire lit le contrat complété');
$hash = (string) val('SELECT contract_hash FROM onboardings WHERE id=?', [$did]);
ok($new->post("/entree/$token/signer", ['hash' => $hash, 'signed_name' => 'Quelqu’un d’autre', 'read' => '1', 'agree' => '1'])->refused(), 'nom différent refusé');
ok($new->post("/entree/$token/signer", ['hash' => $hash, 'signed_name' => 'Mariam Essai', 'read' => '1'])->refused(), 'accord obligatoire');
ok($new->post("/entree/$token/signer", ['hash' => $hash, 'signed_name' => 'mariam essai', 'read' => '1', 'agree' => '1', 'drawing' => '<script>'])->refused(), 'dessin non conforme refusé');
ok($new->post("/entree/$token/signer", ['hash' => $hash, 'signed_name' => 'mariam essai', 'read' => '1', 'agree' => '1', 'drawing' => 'M10 10 L40 30 L80 20'])->done() && str_starts_with($new->json['redirect'], '/acces/'), 'contrat signé par le locataire');
$st = $pdo->prepare('SELECT * FROM onboardings WHERE id=?'); $st->execute([$did]); $o = $st->fetch();
ok($o['status'] === 'signed' && $o['lease_id'] && $o['document_id'] && $o['signed_ip'] !== '', 'preuves de signature enregistrées');
same(1, (int) val("SELECT COUNT(*) FROM users u JOIN tenants t ON t.user_id=u.id JOIN leases l ON l.tenant_id=t.id WHERE l.id=? AND u.role='tenant' AND u.password_hash IS NULL", [$o['lease_id']]), 'compte locataire créé, mot de passe à choisir');
same($o['contract_hash'], val('SELECT body_hash FROM documents WHERE id=? AND accepted_at IS NOT NULL', [$o['document_id']]), 'contrat signé rangé avec son empreinte');
ok((int) val('SELECT COUNT(*) FROM rents WHERE lease_id=?', [$o['lease_id']]) >= 1, 'premières échéances créées');
ok(str_contains($g->get('/documents/' . $o['document_id'] . '/lire')->body, 'Preuve de signature'), 'certificat de signature lisible');
ok($new->post("/entree/$token/signer", ['hash' => $hash, 'signed_name' => 'Mariam Essai', 'read' => '1', 'agree' => '1'])->refused() || $new->code === 404, 'lien déjà utilisé');

// 10. Comptabilité : droits, clôture, export et import.
$c = $team['C'];
$entry = ['direction' => 'out', 'category' => 'bank', 'property_id' => $teranga, 'label' => 'Frais ESSAI-BANQUE', 'amount' => '2500', 'on_date' => $today];
ok($c->post('/comptabilite/ecritures', $entry)->done(), 'écriture ajoutée par la comptabilité');
ok($c->post('/comptabilite/ecritures', ['category' => 'rent'] + $entry)->refused(), 'catégorie incohérente avec le sens');
ok($c->post('/comptabilite/ecritures', ['property_id' => $mali + 1000] + $entry)->code === 404, 'bien inconnu');
ok(!$c->post('/comptabilite/ecritures', ['property_id' => 'general', 'country' => 'SN'] + $entry)->done(), 'écriture hors bien réservée à qui voit tout');
$ref = 'e' . val("SELECT id FROM entries WHERE label='Frais ESSAI-BANQUE'");
same(200, $team['P']->get("/comptabilite/ecritures/$ref")->code, 'le propriétaire voit l’écriture');
same(403, $g->get("/comptabilite/ecritures/$ref")->code, 'la gestion n’entre pas en comptabilité');
ok(str_contains($c->get('/comptabilite/export?format=csv&du=1990-01-01')->body, 'ESSAI-BANQUE') && str_contains($c->head, 'text/csv'), 'export CSV');
ok(str_starts_with($c->get('/comptabilite/export?format=xlsx&du=1990-01-01')->body, 'PK') && str_contains($c->head, 'spreadsheetml'), 'export Excel');
ok($team['C']->post('/comptabilite/cloture', ['closed_until' => $today])->code === 403, 'clôture réservée au propriétaire');
ok($team['P']->post('/comptabilite/cloture', ['closed_until' => date('Y-m-d', strtotime('-1 day')), 'property_id' => $teranga])->done(), 'période clôturée');
ok($c->post('/comptabilite/ecritures', ['on_date' => date('Y-m-d', strtotime('-2 days'))] + $entry)->refused(), 'écriture refusée dans une période close');
ok($c->post("/comptabilite/ecritures/$ref/supprimer")->done(), 'écriture du jour toujours supprimable');
run('UPDATE properties SET closed_until=NULL');
$csv = sys_get_temp_dir() . '/anta-import-' . getmypid() . '.csv';
file_put_contents($csv, "Date;Libellé;Montant\n03/02/2026;Loyer IMPORT-UN;150 000\n04/02/2026;=HYPERLINK(\"http://x\");-12 500\n05/02/2026;Ligne sans montant;\n03/02/2026;Loyer IMPORT-UN;150 000\n");
ok($c->post('/comptabilite/importer', ['property_id' => $teranga, 'file' => new CURLFile($csv, 'text/csv', 'releve.csv')])->done(), 'fichier CSV lu');
unlink($csv);
$imp = (int) val('SELECT MAX(id) FROM imports');
ok(in_array($g->get("/comptabilite/importer/$imp")->code, [403, 404], true), 'import invisible hors comptabilité');
$body = $c->get("/comptabilite/importer/$imp")->body;
ok(str_contains($body, 'Montant illisible'), 'ligne illisible signalée');
ok($c->post("/comptabilite/importer/$imp/valider")->done(), 'import validé');
same(3, (int) val('SELECT COUNT(*) FROM entries WHERE import_id=?', [$imp]), 'lignes lisibles importées, y compris le doublon interne au fichier');
ok(str_starts_with((string) val("SELECT label FROM entries WHERE import_id=? AND direction='out'", [$imp]), '='), 'texte gardé tel quel en base');
ok(!str_contains($c->get('/comptabilite/export?format=csv&du=1990-01-01')->body, ';=HYPERLINK'), 'formule neutralisée à l’export');
$csv2 = sys_get_temp_dir() . '/anta-import2-' . getmypid() . '.csv';
file_put_contents($csv2, "Date;Libellé;Montant\n03/02/2026;Loyer IMPORT-UN;150 000\n");
$c->post('/comptabilite/importer', ['property_id' => $teranga, 'file' => new CURLFile($csv2, 'text/csv', 'releve2.csv')]);
unlink($csv2);
$imp2 = (int) val('SELECT MAX(id) FROM imports');
ok(str_contains($c->get("/comptabilite/importer/$imp2")->body, 'Déjà au journal'), 'doublon repéré au second import');
ok($c->post("/comptabilite/importer/$imp/annuler")->done() && (int) val('SELECT COUNT(*) FROM entries WHERE import_id=?', [$imp]) === 0, 'import défait');

// 11. Support : chacun ne voit que ses tickets ; les notes internes restent internes.
ok($t1->post('/support', ['subject' => 'Écran blanc TICKET-ESSAI', 'topic' => 'display', 'body' => 'La page reste blanche.'])->done(), 'ticket envoyé par un locataire');
$tk = (int) val('SELECT MAX(id) FROM tickets');
same([200, 200, 404, 404], [$t1->get("/support/$tk")->code, $admin->get("/support/$tk")->code, $t2->get("/support/$tk")->code, $g->get("/support/$tk")->code], 'ticket : son auteur et l’administration seulement');
ok($admin->post("/support/$tk", ['body' => 'NOTE-INTERNE-SUPPORT', 'is_internal' => '1'])->done(), 'note interne du support');
ok(!str_contains($t1->get("/support/$tk")->body, 'NOTE-INTERNE-SUPPORT'), 'note interne cachée à l’auteur');
ok($t1->post("/support/$tk", ['body' => 'Merci', 'is_internal' => '1'])->done() && (int) val('SELECT is_internal FROM ticket_messages WHERE ticket_id=? ORDER BY id DESC LIMIT 1', [$tk]) === 0, 'l’auteur ne peut pas écrire de note interne');
ok(!str_contains($g->get('/support?vue=tous')->body, 'TICKET-ESSAI'), 'liste de tous les tickets réservée à l’administration');
ok(str_contains($admin->get('/support?vue=tous')->body, 'TICKET-ESSAI'), 'l’administration voit tous les tickets');
ok($t1->get('/aide')->code === 200 && !str_contains($t1->body, 'Importer un fichier Excel'), 'aide adaptée au rôle');
foreach (['admin' => $admin, 'locataire' => $t1, 'intendant' => $team['I']] as $k => $v) ok($v->get('/aide/guide.pdf')->code === 200 && str_starts_with($v->body, '%PDF-') && str_ends_with(trim($v->body), '%%EOF'), "guide PDF : $k");
$marks = static fn(Visiteur $v): string => implode("\n", array_map(static fn($h) => iconv('UTF-16BE', 'UTF-8', substr(hex2bin($h), 2)), preg_match_all('/Title<([0-9A-F]+)>/', $v->get('/aide/guide.pdf')->body, $m) ? $m[1] : []));
$whole = $marks($admin);
foreach ((require __DIR__ . '/../app/help/fr.php')['articles'] as $a) ok(str_contains($whole, $a['title']), 'guide PDF complet : ' . $a['title']);
ok(str_contains($marks($t1), 'Déclarer un paiement de loyer') && !str_contains($marks($t1), 'Importer un fichier') && !str_contains($marks($t1), 'Qui fait quoi'), 'guide PDF du locataire : rien de l’équipe');
ok(!str_contains($marks($team['I']), 'comptabilité de vos biens'), 'guide PDF de l’intendant : sans la comptabilité');
ok((new Visiteur())->get('/aide/guide.pdf')->code !== 200, 'guide PDF : connexion demandée');
ok(str_contains((new Visiteur())->get('/aide/mot-de-passe-oublie')->body, 'Mot de passe oublié') && (new Visiteur())->get('/aide/importer')->code === 404, 'articles publics lisibles sans compte, les autres non');
