<?php
declare(strict_types=1);
require __DIR__ . '/outils.php';
suite('securite');
require __DIR__ . '/../app/bootstrap.php';

// 1. En-têtes et fichiers fermés.
$v = new Visiteur();
$v->get('/connexion');
foreach (["content-security-policy: default-src 'self'; script-src 'self'; style-src 'self'", 'x-content-type-options: nosniff', 'x-frame-options: deny', 'httponly', 'samesite=lax', 'cache-control: no-store'] as $h) {
    ok(str_contains(strtolower($v->head), $h), "en-tête : $h");
}
ok(!preg_match('/<script(?![^>]*src=)|\sstyle=|\son[a-z]+=/i', $v->body), 'aucun code dans la page');
foreach (['/config/config.php', '/storage/logs/php.log', '/app/Auth.php', '/database/schema.sql', '/.git/config', '/..%2fconfig%2fconfig.php'] as $p) same(404, $v->get($p)->code, "fermé : $p");
ok(in_array($v->get('/installation')->code, [303, 404], true), 'installation fermée après le premier compte');

// 2. Connexion : même réponse pour un compte inconnu, blocage après six essais.
$try = static fn(Visiteur $x, string $id, string $pw): Visiteur => $x->post('/connexion', ['identifier' => $id, 'password' => $pw]);
$a = new Visiteur();
$a->get('/connexion');
$known = $try($a, 'compta@demo.test', 'mauvais-mot')->json;
same($known, $try($a, 'inconnu@demo.test', 'mauvais-mot')->json, 'compte inconnu : même réponse');
for ($i = 0; $i < 5; $i++) $try($a, 'compta@demo.test', 'mauvais-mot');
ok($try($a, 'compta@demo.test', MDP)->refused(), 'bloqué après six essais, même avec le bon mot de passe');
run('DELETE FROM attempts');
ok($try($a, "' OR 1=1 -- ", 'x')->refused(), 'injection SQL à la connexion');
ok($a->post('/connexion', ['identifier' => ['x'], 'password' => ['x']])->code !== 500, 'champs envoyés sous forme de tableau');
run('DELETE FROM attempts');

// 3. Sessions et mot de passe.
$u = new Visiteur();
$u->get('/connexion');
preg_match('/anta=([\w,-]+)/', $u->head, $m);
$u->post('/connexion', ['identifier' => 'gestion@demo.test', 'password' => MDP]);
ok($u->done(), 'connexion');
$old = curl_init($base . '/aujourdhui');
curl_setopt_array($old, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => 'anta=' . ($m[1] ?? '')]);
curl_exec($old);
ok(($m[1] ?? '') !== '' && curl_getinfo($old, CURLINFO_RESPONSE_CODE) === 303, 'identifiant de session d’avant connexion inutilisable');
$second = new Visiteur('gestion');
same(200, $second->get('/aujourdhui')->code, 'deuxième appareil connecté');
$u->get('/compte');
ok($u->post('/compte/mot-de-passe', ['current' => MDP, 'password' => 'court'])->refused(), 'mot de passe court');
ok($u->post('/compte/mot-de-passe', ['current' => MDP, 'password' => 'motdepasse2026'])->refused(), 'mot de passe trop facile');
ok($u->post('/compte/mot-de-passe', ['current' => 'faux', 'password' => 'une longue phrase simple'])->refused(), 'mot de passe actuel exigé');
ok($u->post('/compte/mot-de-passe', ['current' => MDP, 'password' => 'une longue phrase simple'])->done(), 'mot de passe changé');
same([200, 303], [$u->get('/aujourdhui')->code, $second->get('/aujourdhui')->code], 'autres appareils déconnectés');
$u->get('/compte');
$u->post('/deconnexion');
same(303, $u->get('/aujourdhui')->code, 'déconnexion');

// 4. Double vérification.
same('287082', Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1), 'vecteur de référence RFC 6238');
$o = new Visiteur('proprietaire');
$o->post('/compte/double/commencer', ['current' => MDP]);
preg_match('/secret=([A-Z2-7]{32})/', $o->get('/compte')->body, $m);
$secret = $m[1] ?? str_repeat('A', 32);
ok(isset($m[1]), 'clé affichée');
ok($o->post('/compte/double/activer', ['code' => 'abcdef'])->refused(), 'mauvais code');
$step = intdiv(time(), 30);
ok($o->post('/compte/double/activer', ['code' => Totp::code($secret, $step)])->done(), 'activation');
preg_match('/<ul class="codes"[^>]*>(.*?)<\/ul>/s', $o->get('/compte')->body, $m);
preg_match_all('/<li>(?:<[^>]+>)?([0-9a-f -]{10,12})/', $m[1] ?? '', $codes);
same(10, count($codes[1]), 'dix codes de secours');
ok(!str_contains((string) val("SELECT totp_secret FROM users WHERE email='proprietaire@demo.test'"), $secret), 'clé chiffrée en base');
$o2 = new Visiteur('proprietaire');
same('/connexion/code', $o2->json['redirect'] ?? '', 'code demandé après le mot de passe');
same(303, $o2->get('/aujourdhui')->code, 'rien d’accessible avant le code');
$o2->get('/connexion/code');
ok($o2->post('/connexion/code', ['method' => 'app', 'code' => Totp::code($secret, $step)])->refused(), 'code déjà utilisé');
same(403, $o2->post('/connexion/code', ['method' => 'email', 'code' => '123456'])->code, 'méthode non activée refusée');
ok($o2->post('/connexion/code', ['method' => 'recovery', 'code' => $codes[1][0] ?? ''])->done() && $o2->get('/aujourdhui')->code === 200, 'code de secours accepté');
$o3 = new Visiteur('proprietaire');
$o3->get('/connexion/code');
ok($o3->post('/connexion/code', ['method' => 'recovery', 'code' => $codes[1][0] ?? ''])->refused(), 'code de secours déjà utilisé');
run('DELETE FROM attempts');

// 4 bis. Code par e-mail : envoyé, valable une fois, jamais gardé en clair.
$lastCode = static function (string $to): string {
    $files = glob(getenv('ANTA_OUTBOX') . '/*.txt') ?: [];
    rsort($files); // noms horodatés à la microseconde : du plus récent au plus ancien
    foreach ($files as $f) {
        $t = file_get_contents($f);
        if (str_contains($t, "À : $to") && preg_match('/Votre code ANTA immo : (\d{6})/', $t, $m)) return $m[1];
    }
    return '';
};
$g = new Visiteur('technique');
ok($g->post('/compte/double/email/commencer', ['current' => 'pas le bon'])->refused(), 'e-mail : mot de passe exigé');
ok($g->post('/compte/double/email/commencer', ['current' => MDP])->done(), 'e-mail : code envoyé');
$c1 = $lastCode('technique@demo.test');
ok(strlen($c1) === 6, 'e-mail : code reçu');
ok($g->post('/compte/double/email/activer', ['code' => $c1 === '000000' ? '111111' : '000000'])->refused(), 'e-mail : mauvais code');
ok($g->post('/compte/double/email/activer', ['code' => $c1])->done() && (int) val("SELECT mfa_email FROM users WHERE email='technique@demo.test'") === 1, 'e-mail : activé');
ok((int) val("SELECT COUNT(*) FROM users WHERE email='technique@demo.test' AND recovery_codes IS NOT NULL") === 1, 'e-mail : codes de secours créés');
$g2 = new Visiteur('technique');
same('/connexion/code', $g2->json['redirect'] ?? '', 'e-mail : code demandé à la connexion');
ok(str_contains($g2->get('/connexion/code')->body, 'te•'), 'e-mail : adresse masquée');
ok($g2->post('/connexion/code/email')->done(), 'e-mail : code de connexion envoyé');
ok($g2->post('/connexion/code/email')->refused(), 'e-mail : pas deux envois à la suite');
$c2 = $lastCode('technique@demo.test');
ok($c2 !== $c1 || $c2 === '', 'e-mail : nouveau code à chaque fois');
ok($g2->post('/connexion/code', ['method' => 'email', 'code' => $c1])->refused(), 'e-mail : ancien code refusé');
ok($g2->post('/connexion/code', ['method' => 'email', 'code' => $c2])->done() && $g2->get('/aujourdhui')->code === 200, 'e-mail : connexion');
ok(!str_contains((string) val("SELECT CONCAT_WS('|', recovery_codes, totp_secret) FROM users WHERE email='technique@demo.test'"), $c2), 'e-mail : code jamais en base');
ok((bool) array_filter(glob(getenv('ANTA_OUTBOX') . '/*.txt') ?: [], static fn($f) => str_contains(file_get_contents($f), 'Sécurité de votre compte')), 'e-mail : alerte de sécurité envoyée');
$r = new Visiteur();
$r->get('/mot-de-passe-oublie');
$r->post('/mot-de-passe-oublie', ['email' => 'technique@demo.test']);
// Le dernier e-mail de réinitialisation adressé à ce compte, pas simplement le dernier fichier.
$files = glob(getenv('ANTA_OUTBOX') . '/*.txt') ?: [];
rsort($files);
$m = [];
foreach ($files as $f) if (str_contains($t = file_get_contents($f), 'À : technique@demo.test') && preg_match('#/acces/([0-9a-f]{64})#', $t, $m)) break;
$r->get('/acces/' . ($m[1] ?? 'x'));
ok($r->post('/acces/' . ($m[1] ?? 'x'), ['password' => 'une nouvelle phrase solide'])->done() && $r->get('/aujourdhui')->code === 303, 'lien de réinitialisation : la double vérification reste exigée');
run('DELETE FROM attempts');

// 4 ter. Clé d'accès : un appareil simulé signe comme le ferait un téléphone.
$b64 = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$cbor = static function (mixed $v) use (&$cbor): string {
    $head = static function (int $major, int $n): string {
        if ($n < 24) return chr($major << 5 | $n);
        if ($n < 256) return chr($major << 5 | 24) . chr($n);
        if ($n < 65536) return chr($major << 5 | 25) . pack('n', $n);
        return chr($major << 5 | 26) . pack('N', $n);
    };
    if (is_int($v)) return $v >= 0 ? $head(0, $v) : $head(1, -1 - $v);
    if (is_string($v)) return $head(2, strlen($v)) . $v;
    if (array_is_list($v)) return $head(4, count($v)) . implode('', array_map($cbor, $v));
    $out = $head(5, count($v));
    foreach ($v as $k => $x) $out .= $cbor($k) . $cbor($x);
    return $out;
};
$rp = (string) parse_url($base, PHP_URL_HOST);
$cnf = getenv('OPENSSL_CONF') ?: dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
$device = openssl_pkey_new((is_file($cnf) ? ['config' => $cnf] : []) + ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$ec = openssl_pkey_get_details($device)['ec'];
$credId = random_bytes(32);
$c = new Visiteur('compta');
ok($c->post('/compte/cles/options', ['current' => 'pas le bon', 'name' => 'x'])->refused(), 'clé : mot de passe exigé');
$opt = $c->post('/compte/cles/options', ['current' => MDP, 'name' => 'Téléphone d’essai'])->json['publicKey'] ?? [];
same(['required', 'none'], [$opt['authenticatorSelection']['userVerification'] ?? '', $opt['attestation'] ?? ''], 'clé : vérification de la personne exigée');
ok(!str_contains(json_encode($opt['user'] ?? []), (string) val("SELECT id FROM users WHERE email='compta@demo.test'")) || strlen(base64_decode(strtr($opt['user']['id'] ?? '', '-_', '+/'))) === 16, 'clé : identifiant opaque');
$cose = $cbor([1 => 2, 3 => -7, -1 => 1, -2 => str_pad($ec['x'], 32, "\0", STR_PAD_LEFT), -3 => str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)]);
$reg = static fn(string $challenge, string $origin = '') => ['clientData' => $b64(json_encode(['type' => 'webauthn.create', 'challenge' => $challenge, 'origin' => $origin ?: $base])),
    'attestation' => $b64($cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => hash('sha256', $rp, true) . chr(0x45) . pack('N', 0) . str_repeat("\0", 16) . pack('n', 32) . $credId . $cose]))];
ok($c->post('/compte/cles', $reg($opt['challenge'] ?? '', 'https://faux-site.example'))->refused(), 'clé : autre site refusé');
$opt = $c->post('/compte/cles/options', ['current' => MDP, 'name' => 'Téléphone d’essai'])->json['publicKey'] ?? [];
ok($c->post('/compte/cles', $reg($b64(random_bytes(32))))->refused(), 'clé : défi inventé refusé');
$opt = $c->post('/compte/cles/options', ['current' => MDP, 'name' => 'Téléphone d’essai'])->json['publicKey'] ?? [];
ok($c->post('/compte/cles', $reg($opt['challenge'] ?? ''))->done(), 'clé : enregistrée');
ok($c->post('/compte/cles', $reg($opt['challenge'] ?? ''))->refused(), 'clé : défi utilisable une seule fois');
$sign = static function (string $challenge, int $count, int $flags = 0x05, string $type = 'webauthn.get') use ($b64, $rp, $base, $device, $credId): array {
    $auth = hash('sha256', $rp, true) . chr($flags) . pack('N', $count);
    $client = json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $base]);
    openssl_sign($auth . hash('sha256', $client, true), $sig, $device, OPENSSL_ALGO_SHA256);
    return ['id' => $b64($credId), 'clientData' => $b64($client), 'authData' => $b64($auth), 'signature' => $b64($sig)];
};
$n = new Visiteur();
$n->get('/connexion');
$ch = static fn(Visiteur $v): string => $v->post('/connexion/cle/options')->json['publicKey']['challenge'] ?? '';
ok($n->post('/connexion/cle', $sign($ch($n), 1, 0x01))->refused(), 'clé : sans empreinte ni code, refusée');
$bad = $sign($ch($n), 1);
$bad['signature'] = $b64(random_bytes(70));
ok($n->post('/connexion/cle', $bad)->refused(), 'clé : signature fausse refusée');
ok($n->post('/connexion/cle', $sign($ch($n), 1, 0x05, 'webauthn.create'))->refused(), 'clé : mauvais type refusé');
ok($n->post('/connexion/cle', $sign($ch($n), 1))->done() && $n->get('/aujourdhui')->code === 200, 'clé : connexion sans mot de passe');
$n2 = new Visiteur();
$n2->get('/connexion');
ok($n2->post('/connexion/cle', $sign($ch($n2), 1))->refused(), 'clé : compteur rejoué refusé (copie de la clé)');
$o5 = new Visiteur('proprietaire');
$o5->get('/connexion/code');
ok($o5->post('/connexion/cle', $sign($ch($o5), 5))->refused() && $o5->get('/aujourdhui')->code === 303, 'clé : celle d’un autre compte refusée à la deuxième étape');
$k = (int) val('SELECT id FROM passkeys ORDER BY id DESC LIMIT 1');
same(404, (new Visiteur('locataire1'))->post("/compte/cles/$k/retirer", ['current' => MDP])->code, 'clé : personne ne retire la clé d’un autre');
run('DELETE FROM attempts');

// 4 quater. E-mails aux moments importants : envoyés, puis coupés dans Mon compte. La notification reste dans l'application.
$mails = static fn(): int => count(array_filter(glob(getenv('ANTA_OUTBOX') . '/*.txt') ?: [], static fn($f) => str_contains($x = file_get_contents($f), 'À : locataire1@demo.test') && str_contains($x, 'Réponse à votre demande')));
$notes = static fn(): int => (int) val("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='locataire1@demo.test' AND n.message LIKE 'Réponse%'");
$lt = new Visiteur('locataire1');
$ls = (int) val("SELECT l.id FROM leases l JOIN tenants t ON t.id=l.tenant_id WHERE t.email='locataire1@demo.test'");
ok($lt->post('/espace/demandes', ['lease_id' => $ls, 'category' => 'water', 'title' => 'Robinet', 'body' => 'Il goutte'])->done(), 'alerte : demande créée');
$rq = (int) val('SELECT MAX(id) FROM requests');
$ad = new Visiteur('admin');
[$m0, $n0] = [$mails(), $notes()];
ok($ad->post("/demandes/$rq/repondre", ['body' => 'Nous passons demain'])->done(), 'alerte : réponse envoyée');
same([$m0 + 1, $n0 + 1], [$mails(), $notes()], 'alerte : e-mail et notification');
$lt->get('/compte');
ok($lt->post('/compte', ['name' => 'Locataire Un', 'locale' => 'fr'])->done(), 'alerte : e-mails coupés');
ok($ad->post("/demandes/$rq/repondre", ['body' => 'C’est réparé'])->done(), 'alerte : deuxième réponse');
same([$m0 + 1, $n0 + 2], [$mails(), $notes()], 'alerte : plus d’e-mail, la notification reste');
ok($ad->post("/demandes/$rq/repondre", ['body' => 'Note', 'is_internal' => '1'])->done() && $notes() === $n0 + 2, 'alerte : note interne jamais envoyée au locataire');

// 4 quinquies. Une question avant chaque action importante.
$has = static fn(string $html): bool => str_contains($html, 'id="confirm"');
$te = $ad->get('/equipe')->body;
ok($has($te) && substr_count($te, 'data-ask=') > 10, 'confirmation : accès de l’équipe');
ok(preg_match('#action="/deconnexion"[^>]*data-confirm#', $te) === 1, 'confirmation : déconnexion');
ok(preg_match('#action="/loyers/rappels-auto"[^>]*data-confirm#', $ad->get('/loyers/recouvrement')->body) === 1, 'confirmation : rappels automatiques');

// 5. Invitation : une fois, conditions obligatoires.
$admin = new Visiteur('admin');
ok($admin->post('/equipe', ['name' => '<script>alert(1)</script>', 'email' => 'nouveau@demo.test', 'role' => 'caretaker', 'locale' => 'fr', 'properties' => [1]])->done(), 'personne ajoutée');
$page = $admin->get('/equipe')->body;
ok(!str_contains($page, '<script>alert(1)') && str_contains($page, '&lt;script&gt;'), 'nom piégé affiché sans danger');
preg_match('#/acces/([0-9a-f]{64})#', $page, $m);
$tok = $m[1] ?? 'x';
same([0, 1], [(int) val('SELECT COUNT(*) FROM user_tokens WHERE token_hash=?', [$tok]), (int) val('SELECT COUNT(*) FROM user_tokens WHERE token_hash=?', [hash('sha256', $tok)])], 'lien jamais conservé en clair');
$n = new Visiteur();
preg_match_all('/name="(\w+)" value="1"/', $n->get("/acces/$tok")->body, $boxes);
ok($n->post("/acces/$tok", ['password' => 'une phrase bien longue'])->refused(), 'conditions d’utilisation obligatoires');
ok($n->post("/acces/$tok", ['password' => 'une phrase bien longue'] + array_fill_keys($boxes[1], '1'))->done(), 'mot de passe choisi');
same(1, (int) val("SELECT COUNT(DISTINCT user_id) FROM consents WHERE user_id=(SELECT id FROM users WHERE email='nouveau@demo.test')"), 'consentement conservé');
$n2 = new Visiteur();
ok(!str_contains($n2->get("/acces/$tok")->body, 'type="password"'), 'lien déjà utilisé');
run('UPDATE user_tokens SET used_at=NULL, expires_at=DATE_SUB(NOW(), INTERVAL 1 DAY)');
ok(!str_contains($n2->get("/acces/$tok")->body, 'type="password"'), 'lien expiré');

// 6. Fichiers.
$t = new Visiteur('locataire1');
$lease = (int) val("SELECT l.id FROM leases l JOIN tenants t ON t.id=l.tenant_id WHERE t.email='locataire1@demo.test'");
$tmp = sys_get_temp_dir() . '/anta-envoi-' . getmypid();
$files = (int) val('SELECT COUNT(*) FROM files');
$send = static function (string $content, string $name, string $mime) use ($t, $tmp, $lease): Visiteur {
    file_put_contents($tmp, $content);
    return $t->post('/espace/demandes', ['lease_id' => $lease, 'category' => 'water', 'title' => 'Essai', 'body' => 'Essai', 'file' => new CURLFile($tmp, $mime, $name)]);
};
foreach ([['<?php echo 1;', 'photo.jpg', 'image/jpeg'], ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'a.svg', 'image/svg+xml'],
    ['<html><script>1</script>', 'a.pdf', 'application/pdf'], ["MZ\x90\0\3\0\0\0", 'a.png', 'image/png']] as [$c, $name, $mime]) ok($send($c, $name, $mime)->refused(), "fichier déguisé : $name");
same($files, (int) val('SELECT COUNT(*) FROM files'), 'aucun fichier refusé conservé');
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
ok($send($png, '../../évier<b>.png', 'image/png')->done(), 'vraie photo acceptée');
unlink($tmp);
$f = (int) val('SELECT MAX(id) FROM files');
$t->get("/fichiers/$f");
ok($t->code === 200 && $t->body === $png && str_contains(strtolower($t->head), 'nosniff') && str_contains($t->head, "default-src 'none'"), 'photo servie sans pouvoir exécuter de code');
ok(!preg_match('#[/\\\\<]#', (string) val('SELECT original_name FROM files WHERE id=?', [$f])), 'nom de fichier nettoyé');
same(404, (new Visiteur('locataire13'))->get("/fichiers/$f")->code, 'photo fermée à un autre locataire');

// 6 bis. Messages vocaux : un vrai son, réservé aux personnes concernées, lu par morceaux.
$webm = "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04\x42\x85\x81\x02";
$files = (int) val('SELECT COUNT(*) FROM files');
$tmp .= '-voix';
$speak = static function (string $content, array $more = []) use ($t, $tmp, $lease): Visiteur {
    file_put_contents($tmp, $content);
    return $t->post('/espace/demandes', ['lease_id' => $lease, 'category' => 'power', 'voice' => new CURLFile($tmp, 'audio/webm', 'message-vocal.webm')] + $more);
};
file_put_contents("$tmp.png", $png);
ok($speak('<html><script>1</script>')->refused() && $speak($png)->refused(), 'voix : faux son refusé');
ok($speak('MZ', ['file' => new CURLFile("$tmp.png", 'image/png', 'a.png')])->refused(), 'voix : photo jointe à un faux son refusée aussi');
same($files, (int) val('SELECT COUNT(*) FROM files'), 'voix : rien de conservé après un refus');
ok($send($webm, 'photo.webm', 'video/webm')->refused(), 'voix : un son n’est pas accepté à la place d’une photo');
ok($speak($webm)->done(), 'voix : demande sans texte acceptée');
$f = (int) val('SELECT MAX(id) FROM files');
same(['audio/webm', 'Électricité'], [val('SELECT mime FROM files WHERE id=?', [$f]), val('SELECT title FROM requests ORDER BY id DESC LIMIT 1')], 'voix : type du son et titre tiré de la catégorie');
ok(str_contains($admin->get('/demandes/' . val('SELECT MAX(id) FROM requests'))->body, "<audio class=\"voice-play\""), 'voix : l’équipe peut écouter');
ok($admin->get("/fichiers/$f")->body === $webm && str_contains($admin->head, 'Accept-Ranges: bytes'), 'voix : son envoyé en entier');
same(404, (new Visiteur('locataire13'))->get("/fichiers/$f")->code, 'voix : fermée à un autre locataire');
ok($t->post('/espace/demandes', ['lease_id' => $lease, 'category' => 'water'])->refused(), 'demande vide refusée');
foreach ([$tmp, "$tmp.png"] as $x) if (is_file($x)) unlink($x);

// 6 ter. Confort de lecture et numéro sans indicatif.
ok($t->post('/affichage/texte', ['size' => 'huge'])->done() && str_contains($t->get('/espace')->body, 'data-text="huge"'), 'grand texte enregistré dans le compte');
ok($t->post('/affichage/texte', ['size' => '"><b>'])->refused(), 'taille de texte inconnue refusée');
$phone = (string) val("SELECT phone FROM users WHERE phone LIKE '+221%' OR phone LIKE '+228%' ORDER BY id LIMIT 1");
if ($phone === '') { $phone = '+221771112233'; run("UPDATE users SET phone='+221771112233' WHERE email='locataire1@demo.test'"); }
run('DELETE FROM attempts');
$p1 = new Visiteur(); $p1->get('/connexion');
ok($p1->post('/connexion', ['identifier' => substr($phone, 4), 'password' => MDP])->done(), 'connexion avec le numéro habituel');
run("UPDATE users SET phone=? WHERE email='locataire13@demo.test'", ['+223' . substr($phone, 4)]);
$p2 = new Visiteur(); $p2->get('/connexion');
ok($p2->post('/connexion', ['identifier' => substr($phone, 4), 'password' => MDP])->refused(), 'même numéro dans deux pays : l’indicatif est demandé');
ok($p2->post('/connexion', ['identifier' => $phone, 'password' => MDP])->done(), 'même numéro dans deux pays : connexion avec l’indicatif');

// 7. Textes et exports piégés.
$evil = '"><img src=x onerror=alert(1)>';
ok($t->post('/espace/demandes', ['lease_id' => $lease, 'category' => 'water', 'title' => $evil, 'body' => "$evil\n[x](javascript:alert(1))"])->done(), 'demande piégée enregistrée');
$q = (int) val('SELECT MAX(id) FROM requests');
foreach (["/demandes/$q", '/demandes', '/aujourdhui', '/logements/' . val('SELECT unit_id FROM requests WHERE id=?', [$q])] as $p) ok(!str_contains($admin->get($p)->body, '<img src=x'), "texte piégé neutralisé : $p");
run("UPDATE tenants SET name='=HYPERLINK(\"http://mal\")' WHERE email='locataire0@demo.test'");
$csv = $admin->get('/rapports/export?type=paiements&de=' . date('Y-m', strtotime('first day of -3 months')) . '&a=' . date('Y-m'))->body;
ok(str_contains($csv, 'HYPERLINK') && !preg_match('/(^|[;,\n])"?=HYPERLINK/', $csv), 'formule neutralisée dans l’export');

// 8. Langue et mot de passe oublié.
ok(str_contains($v->get('/langue/en')->get('/connexion')->body, 'Open my space'), 'version anglaise');
$r = $v->post('/mot-de-passe-oublie', ['email' => 'inconnu@demo.test'])->body;
same($r, $v->post('/mot-de-passe-oublie', ['email' => 'intendance@demo.test'])->body, 'mot de passe oublié : même réponse');

// 9. Double vérification obligatoire pour l'équipe.
run("INSERT INTO settings (name, value) VALUES ('require_2fa','1') ON DUPLICATE KEY UPDATE value='1'");
$c = new Visiteur('intendance');
$c->get('/aujourdhui');
same([303, '/compte'], [$c->code, $c->to], 'équipe guidée vers la double vérification');
same(200, $t->get('/espace')->code, 'locataires non concernés');

// 10. Première installation : clé exigée, rien n'est créé tant qu'il manque une information, puis la page se ferme.
foreach (['SET FOREIGN_KEY_CHECKS=0', 'DELETE FROM users', 'SET FOREIGN_KEY_CHECKS=1', 'DELETE FROM attempts', "DELETE FROM settings WHERE name='require_2fa'"] as $sql) run($sql);
$i = new Visiteur();
same(200, $i->get('/installation')->code, 'page d’installation ouverte sans compte');
$form = ['name' => 'Première Personne', 'company' => 'Essai', 'email' => 'premier@demo.test', 'password' => 'une phrase bien longue', 'setup_key' => config('setup_key')];
ok($i->post('/installation', ['setup_key' => 'mauvaise'] + $form)->refused(), 'mauvaise clé d’installation');
ok($i->post('/installation', ['company' => ''] + $form)->refused() && (int) val('SELECT COUNT(*) FROM users') === 0, 'formulaire incomplet : aucun compte créé');
ok($i->post('/installation', $form)->done() && $i->get('/aujourdhui')->code === 303 && $i->get('/bienvenue')->code === 200, 'premier administrateur connecté, accueilli par le guide');
same(404, (new Visiteur())->get('/installation')->code, 'page d’installation fermée ensuite');

// 9. Tableurs : lecture prudente des fichiers envoyés.
$xlsx = sys_get_temp_dir() . '/anta-sheet-' . getmypid() . '.xlsx';
$sheet = '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>Date</t></is></c><c r="B1" t="inlineStr"><is><t>Montant</t></is></c></row><row r="2"><c r="A2"><v>46056</v></c><c r="B2"><v>-1250.5</v></c></row></sheetData></worksheet>';
file_put_contents($xlsx, Sheet::zip(['xl/worksheets/sheet1.xml' => $sheet]));
$rows = Sheet::read($xlsx, 'essai.xlsx');
same([['Date', 'Montant'], ['46056', '-1250.5']], $rows, 'lecture d’un .xlsx sans extension zip');
same('2026-02-03', Ledger::date('46056'), 'date au format Excel');
file_put_contents($xlsx, Sheet::zip(['xl/worksheets/sheet1.xml' => '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><worksheet><sheetData><row><c r="A1" t="inlineStr"><is><t>&e;</t></is></c></row></sheetData></worksheet>']));
$refused = false;
try { Sheet::read($xlsx, 'piege.xlsx'); } catch (UserError) { $refused = true; }
ok($refused, 'entités XML externes refusées');
// Bombe de décompression : 40 Mo de zéros annoncés.
$zip = Sheet::zip(['xl/worksheets/sheet1.xml' => str_repeat('0', 40 * 1024 * 1024)]);
file_put_contents($xlsx, $zip);
$refused = false;
try { Sheet::read($xlsx, 'bombe.xlsx'); } catch (UserError) { $refused = true; }
ok($refused && strlen($zip) < 200000, 'archive trop grosse une fois ouverte refusée');
unlink($xlsx);
same([150000, -125050, 125050, -500, 1234567, null], [Ledger::number('150 000', 0), Ledger::number('-1 250,50', 2), Ledger::number('1,250.50', 2), Ledger::number('(500)', 0), Ledger::number('1.234.567', 0), Ledger::number('abc', 0)], 'montants lus dans tous les formats courants');
same(['2026-02-03', '2026-03-02', null], [Ledger::date('03/02/2026'), Ledger::date('03/02/2026', true), Ledger::date('31/02/2026')], 'dates jour/mois et mois/jour, date impossible refusée');
same(array_keys(require __DIR__ . '/../app/help/fr.php'), array_keys(require __DIR__ . '/../app/help/en.php'), 'aide : mêmes parties en français et en anglais');
same(array_keys((require __DIR__ . '/../app/help/fr.php')['articles']), array_keys((require __DIR__ . '/../app/help/en.php')['articles']), 'aide : mêmes articles dans les deux langues');
[$mf, $me] = [require __DIR__ . '/../app/help/manual-fr.php', require __DIR__ . '/../app/help/manual-en.php'];
$shape = static fn(array $m): array => array_map(static fn($c) => [array_diff_key($c, ['title' => 1, 'body' => 1]), preg_match_all('/^(##|-) /m', $c['body'])], $m['chapters']);
same($shape($mf), $shape($me), 'guide PDF : mêmes chapitres dans les deux langues');
same(array_values($mf['access']), array_values($me['access']), 'guide PDF : mêmes droits dans les deux langues');
$v = new Visiteur();
for ($i = 0; $i < 61; $i++) $v->get('/entree/' . str_repeat('c', 64));
same(429, $v->code, 'liens d’entrée : essais limités');

// Application installée : la page gardée hors connexion ne contient rien de personnel, et rien d'autre n'est gardé.
$v = new Visiteur();
$v->get('/hors-connexion');
ok($v->code === 200 && str_contains($v->body, 'data-retry') && !str_contains($v->body, 'csrf') && !str_contains($v->body, 'class="app"'), 'page hors connexion publique et sans donnée');
$sw = (string) file_get_contents(__DIR__ . '/../public/sw.js');
ok(substr_count($sw, 'cache.put(') === 2 && str_contains($sw, "startsWith('/assets/')") && !preg_match('#fichiers|espace|loyers#', $sw), 'hors connexion : seuls l’habillage et la page sans réseau sont gardés');
$m = json_decode((string) file_get_contents(__DIR__ . '/../public/assets/app.webmanifest'), true);
$sizes = array_map(static fn($i) => (string) implode('x', array_slice(getimagesize(__DIR__ . '/../public/assets/' . strtok($i['src'], '?')), 0, 2)) === $i['sizes'], $m['icons']);
ok($m['display'] === 'standalone' && $m['start_url'] === '/' && !in_array(false, $sizes, true), 'application installable : icônes présentes, à la bonne taille');
