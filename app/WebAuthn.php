<?php
declare(strict_types=1);

/**
 * Clés d'accès (WebAuthn, norme W3C) sans bibliothèque : empreinte, visage, code du téléphone ou clé USB.
 * On demande « attestation: none » : on vérifie la signature de chaque connexion, pas la marque de l'appareil.
 * Algorithmes acceptés : ES256 (-7) et RS256 (-257).
 */
final class WebAuthn
{
    private const TIMEOUT = 300;

    public static function rpId(): string { return (string) parse_url((string) config('url'), PHP_URL_HOST); }
    public static function origin(): string
    {
        $u = parse_url((string) config('url'));
        return $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    }
    public static function b64(string $bin): string { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
    public static function unb64(string $s): string
    {
        $bin = base64_decode(strtr($s, '-_', '+/'), true);
        if ($bin === false) throw new UserError(t('La clé d’accès n’a pas répondu correctement. Réessayez.'));
        return $bin;
    }
    private static function challenge(string $purpose): string
    {
        $c = random_bytes(32);
        $_SESSION['webauthn'] = ['c' => $c, 'p' => $purpose, 'at' => time()];
        return self::b64($c);
    }
    /** Le défi ne sert qu'une fois, pour l'usage prévu et pendant 5 minutes. */
    private static function takeChallenge(string $purpose): string
    {
        $w = $_SESSION['webauthn'] ?? null;
        unset($_SESSION['webauthn']);
        if (!$w || $w['p'] !== $purpose || time() - $w['at'] > self::TIMEOUT) throw new UserError(t('La demande a expiré. Recommencez.'));
        return $w['c'];
    }

    // ── Enregistrer une clé ──────────────────────────────────────────────
    public static function createOptions(array $user): array
    {
        $exclude = array_map(static fn($id) => ['type' => 'public-key', 'id' => self::b64($id)], Db::col('SELECT credential_id FROM passkeys WHERE user_id=?', [$user['id']]));
        return ['publicKey' => [
            'challenge' => self::challenge('create:' . $user['id']),
            'rp' => ['id' => self::rpId(), 'name' => 'ANTA immo'],
            // Identifiant opaque : ni e-mail ni numéro dans la clé.
            'user' => ['id' => self::b64(substr(hash_hmac('sha256', 'passkey-user:' . $user['id'], (string) config('app_key'), true), 0, 16)), 'name' => $user['email'] ?: $user['phone'], 'displayName' => $user['name']],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
            'attestation' => 'none', 'timeout' => self::TIMEOUT * 1000, 'excludeCredentials' => $exclude,
        ]];
    }
    public static function register(array $user, string $clientDataJson, string $attestationObject, string $name): int
    {
        $challenge = self::takeChallenge('create:' . $user['id']);
        self::checkClient($clientDataJson, 'webauthn.create', $challenge);
        $att = Cbor::decode($attestationObject);
        if (!is_array($att) || !isset($att['authData']) || !is_string($att['authData'])) self::fail();
        $a = self::authData($att['authData']);
        if (!($a['flags'] & 0x40) || $a['credId'] === null) self::fail();
        if (Db::val('SELECT 1 FROM passkeys WHERE credential_id=?', [$a['credId']])) throw new UserError(t('Cette clé d’accès est déjà enregistrée.'));
        [$pem, $alg] = self::coseToPem($a['coseKey']);
        $id = Db::insert('passkeys', ['user_id' => $user['id'], 'credential_id' => $a['credId'], 'public_key' => $pem, 'algorithm' => $alg, 'sign_count' => $a['count'], 'name' => $name]);
        Audit::log('passkey.add', 'user', (int) $user['id'], ['passkey' => $id]);
        return $id;
    }

    // ── Se connecter avec une clé ────────────────────────────────────────
    /** $user null : connexion sans mot de passe, l'appareil propose ses clés. */
    public static function getOptions(?array $user, string $purpose): array
    {
        $allow = $user ? array_map(static fn($id) => ['type' => 'public-key', 'id' => self::b64($id)], Db::col('SELECT credential_id FROM passkeys WHERE user_id=?', [$user['id']])) : [];
        return ['publicKey' => ['challenge' => self::challenge($purpose), 'rpId' => self::rpId(), 'userVerification' => 'required', 'timeout' => self::TIMEOUT * 1000, 'allowCredentials' => $allow]];
    }
    /** Vérifie la signature et rend la clé utilisée (avec son propriétaire). */
    public static function verify(string $purpose, string $credId, string $clientDataJson, string $authData, string $signature, ?int $userId = null): array
    {
        $challenge = self::takeChallenge($purpose);
        self::checkClient($clientDataJson, 'webauthn.get', $challenge);
        $key = Db::one('SELECT * FROM passkeys WHERE credential_id=?', [$credId]);
        if (!$key) throw new UserError(t('Cette clé d’accès n’est pas connue ici. Connectez-vous avec votre mot de passe.'));
        if ($userId !== null && (int) $key['user_id'] !== $userId) throw new UserError(t('Cette clé d’accès appartient à un autre compte.'));
        $a = self::authData($authData);
        $ok = openssl_verify($authData . hash('sha256', $clientDataJson, true), $signature, $key['public_key'], OPENSSL_ALGO_SHA256);
        if ($ok !== 1) self::fail();
        // Un compteur qui recule trahit une copie de la clé.
        if (($a['count'] > 0 || $key['sign_count'] > 0) && $a['count'] <= (int) $key['sign_count']) {
            Audit::log('passkey.clone', 'user', (int) $key['user_id'], ['passkey' => $key['id']]);
            self::fail();
        }
        Db::update('passkeys', (int) $key['id'], ['sign_count' => $a['count'], 'last_used_at' => now()]);
        return $key;
    }

    private static function checkClient(string $json, string $type, string $challenge): void
    {
        $c = json_decode($json, true);
        if (!is_array($c) || ($c['type'] ?? '') !== $type || !hash_equals(self::b64($challenge), (string) ($c['challenge'] ?? '')) || ($c['origin'] ?? '') !== self::origin()) self::fail();
        if (!empty($c['crossOrigin'])) self::fail();
    }
    /** Données de l'appareil : site, présence et vérification de la personne, compteur, clé publique. */
    private static function authData(string $d): array
    {
        if (strlen($d) < 37 || !hash_equals(hash('sha256', self::rpId(), true), substr($d, 0, 32))) self::fail();
        $flags = ord($d[32]);
        // UP (présence) et UV (empreinte, visage ou code) sont exigés.
        if (($flags & 0x05) !== 0x05) self::fail();
        $out = ['flags' => $flags, 'count' => unpack('N', substr($d, 33, 4))[1], 'credId' => null, 'coseKey' => null];
        if ($flags & 0x40) {
            if (strlen($d) < 55) self::fail();
            $len = unpack('n', substr($d, 53, 2))[1];
            if ($len < 16 || $len > 255 || strlen($d) < 55 + $len) self::fail();
            $out['credId'] = substr($d, 55, $len);
            $out['coseKey'] = Cbor::decode(substr($d, 55 + $len), true);
        }
        return $out;
    }
    /** Clé COSE vers PEM, pour openssl. */
    private static function coseToPem(mixed $k): array
    {
        if (!is_array($k)) self::fail();
        $alg = $k[3] ?? null;
        if ($alg === -7 && ($k[1] ?? null) === 2 && ($k[-1] ?? null) === 1 && strlen($k[-2] ?? '') === 32 && strlen($k[-3] ?? '') === 32) {
            $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $k[-2] . $k[-3];
        } elseif ($alg === -257 && ($k[1] ?? null) === 3 && is_string($k[-1] ?? null) && is_string($k[-2] ?? null) && strlen($k[-1]) >= 256) {
            $int = static fn(string $b) => "\x02" . self::len(strlen($b = (ord($b[0]) & 0x80 ? "\x00" . $b : $b))) . $b;
            $rsa = "\x30" . self::len(strlen($seq = $int($k[-1]) . $int($k[-2]))) . $seq;
            $algId = hex2bin('300d06092a864886f70d0101010500');
            $bits = "\x03" . self::len(strlen($rsa) + 1) . "\x00" . $rsa;
            $der = "\x30" . self::len(strlen($algId . $bits)) . $algId . $bits;
        } else {
            throw new UserError(t('Ce type de clé d’accès n’est pas pris en charge.'));
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        if (!openssl_pkey_get_public($pem)) self::fail();
        return [$pem, $alg];
    }
    private static function len(int $n): string
    {
        if ($n < 128) return chr($n);
        $b = ltrim(pack('N', $n), "\x00");
        return chr(0x80 | strlen($b)) . $b;
    }
    private static function fail(): never { throw new UserError(t('La clé d’accès n’a pas pu être vérifiée. Réessayez.')); }
}
