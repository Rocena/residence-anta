<?php
declare(strict_types=1);

/**
 * Dossier d'entrée : lien envoyé → informations et pièce d'identité → contrôle → contrat signé → compte ouvert.
 * Le lien est un secret de 256 bits ; les réponses sont chiffrées en base et effacées si le dossier n'aboutit pas.
 */
final class Dossier
{
    public const DAYS = 14;
    private const LIVE = "o.status IN ('sent','filled','approved')";
    private const SELECT = 'SELECT o.*, un.label, un.type AS unit_type, un.property_id, p.name AS property, p.address, p.city, p.country, p.landlord_name, p.landlord_contact, p.payment_info, u.name AS author
        FROM onboardings o JOIN units un ON un.id=o.unit_id JOIN properties p ON p.id=un.property_id JOIN users u ON u.id=o.created_by';

    private static function ready(?array $d): ?array
    {
        if (!$d) return null;
        $d['answers'] = $d['answers'] ? json_decode(Auth::decrypt($d['answers']), true) : [];
        $d['state'] = in_array($d['status'], ['sent', 'filled', 'approved'], true) && $d['expires_at'] < now() ? 'expired' : $d['status'];
        return $d;
    }
    /** Dossier vu par l'équipe. */
    public static function find(int $id): array
    {
        $d = self::ready(Db::one(self::SELECT . ' WHERE o.id=?', [$id]));
        if (!$d || !Access::seesProperty($d['property_id'])) abort(404);
        return $d;
    }
    /** Dossier ouvert par le lien. */
    public static function byToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
        $d = self::ready(Db::one(self::SELECT . ' WHERE o.token_hash=?', [hash('sha256', $token)]));
        return $d && $d['status'] !== 'cancelled' ? $d : null;
    }
    public static function all(): array
    {
        return array_map([self::class, 'ready'], Db::all(self::SELECT . ' WHERE ' . Access::scope('un.property_id') . " ORDER BY FIELD(o.status,'filled','approved','sent','signed','cancelled'), o.updated_at DESC LIMIT 200"));
    }
    public static function toReview(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM onboardings o JOIN units un ON un.id=o.unit_id WHERE o.status='filled' AND " . Access::scope('un.property_id'));
    }
    /** Un logement ne peut avoir qu'un dossier en cours. */
    public static function reserved(int $unitId): bool
    {
        return (bool) Db::val('SELECT 1 FROM onboardings o WHERE o.unit_id=? AND o.expires_at > ? AND ' . self::LIVE, [$unitId, now()]);
    }

    public static function token(): array
    {
        $token = bin2hex(random_bytes(32));
        return ['token_hash' => hash('sha256', $token), 'token_secret' => Auth::encrypt($token), 'expires_at' => date('Y-m-d H:i:s', time() + self::DAYS * 86400)];
    }
    public static function link(array $d): string { return url('/entree/' . Auth::decrypt($d['token_secret'])); }

    /** Message prêt à envoyer, dans la langue du locataire. */
    public static function message(array $d): string
    {
        $link = self::link($d);
        return in_locale($d['locale'], static fn() => $d['status'] === 'approved'
            ? t('Bonjour %s. Votre contrat pour le logement %s (%s) est prêt. Lisez-le et signez-le en ligne : %s', $d['name'], $d['label'], $d['property'], $link)
            : ($d['fix_note'] !== ''
                ? t('Bonjour %s. Il manque un détail dans votre dossier pour le logement %s (%s) : %s Corrigez-le ici : %s', $d['name'], $d['label'], $d['property'], $d['fix_note'], $link)
                : t('Bonjour %s. Bienvenue ! Préparez votre entrée dans le logement %s (%s) : vos informations, votre contrat puis votre espace locataire. Comptez cinq minutes, avec votre pièce d’identité. Lien personnel, valable %d jours : %s', $d['name'], $d['label'], $d['property'], self::DAYS, $link)));
    }
    public static function mail(array $d): bool
    {
        return in_locale($d['locale'], static fn() => Notify::mail($d['email'], $d['status'] === 'approved' ? t('Votre contrat est prêt à signer') : t('Préparez votre entrée dans le logement'), self::message($d)));
    }

    public static function update(array $d, array $data): void
    {
        if (isset($data['answers'])) $data['answers'] = Auth::encrypt(json_encode($data['answers'], JSON_UNESCAPED_UNICODE));
        Db::update('onboardings', $d['id'], $data + ['updated_at' => now()]);
    }

    /** Ce qui manque encore avant l'envoi du dossier. */
    public static function missing(array $d): array
    {
        $a = $d['answers'];
        $out = [];
        if (($a['birth_date'] ?? '') === '' || ($a['id_number'] ?? '') === '') $out['identite'] = t('votre identité');
        if (!$d['phone'] || ($a['emergency_phone'] ?? '') === '') $out['contact'] = t('vos contacts');
        if (!$d['id_file']) $out['piece'] = t('la photo de votre pièce d’identité');
        return $out;
    }

    /** Texte du contrat, avec les parties entre crochets qui restent à compléter. */
    public static function draft(array $d): string
    {
        $a = $d['answers'];
        return in_locale($d['locale'], static function () use ($d, $a): string {
            $identity = array_filter([
                ($a['birth_date'] ?? '') ? t('né(e) le %s', fdate($a['birth_date'])) : '',
                ($a['id_number'] ?? '') ? mb_strtolower(label('id_type', $a['id_type'])) . ' ' . $a['id_number'] : '',
            ]);
            $body = LegalTemplates::build('lease', ['id' => 0, 'tenant' => $d['name'], 'left_on' => null, 'identity' => implode(', ', $identity)] + $d);
            return $d['end_date'] ? $body : preg_replace('/\[date de fin[^\]]*\]|\[end date[^\]]*\]/u', t('durée indéterminée'), $body);
        });
    }
    public static function blanks(string $body): array
    {
        preg_match_all('/\[([^\[\]\n]{2,120})\]/u', $body, $m);
        return array_values(array_unique($m[1]));
    }
    /** Les réponses habituelles de l'organisation sont retenues, par pays et par langue. */
    public static function memory(array $d, string $blank): string
    {
        return 'clause:' . $d['country'] . ':' . $d['locale'] . ':' . substr(hash('sha256', $blank), 0, 24);
    }

    /**
     * Signature du locataire : le bail, le document et le compte sont créés dans la même opération.
     * Renvoie un jeton pour choisir le mot de passe.
     */
    public static function sign(array $d, string $name, string $drawing): string
    {
        $userId = Db::tx(static function () use ($d, $name, $drawing): int {
            $now = Db::one('SELECT * FROM onboardings WHERE id=? FOR UPDATE', [$d['id']]);
            if ($now['status'] !== 'approved' || $now['contract_hash'] !== $d['contract_hash']) throw new UserError(t('Le contrat vient de changer. Rechargez la page et relisez-le.'));
            Db::one('SELECT id FROM units WHERE id=? FOR UPDATE', [$d['unit_id']]);
            if (Db::val('SELECT 1 FROM leases WHERE unit_id=? AND left_on IS NULL', [$d['unit_id']])) throw new UserError(t('Ce logement vient d’être attribué à quelqu’un d’autre.'));
            TenantsController::freeLogin($d['email'], $d['phone'], null);
            $a = $d['answers'];
            $uid = Db::insert('users', ['name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone'], 'role' => 'tenant', 'locale' => locale()]);
            $tenant = Db::insert('tenants', ['user_id' => $uid, 'name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone'],
                'emergency_contact' => mb_substr(trim(($a['emergency_name'] ?? '') . ' ' . ($a['emergency_phone'] ?? '')), 0, 190)]);
            $lease = Db::insert('leases', ['unit_id' => $d['unit_id'], 'tenant_id' => $tenant, 'start_date' => $d['start_date'], 'end_date' => $d['end_date'],
                'tracked_from' => max(date('Y-m-01', strtotime($d['start_date'])), date('Y-m-01')), 'rent' => $d['rent'], 'charges' => $d['charges'], 'deposit' => $d['deposit'], 'due_day' => $d['due_day']]);
            Db::update('units', $d['unit_id'], ['in_works' => 0]);
            Rent::fill(Db::one('SELECT * FROM leases WHERE id=?', [$lease]));
            $title = in_locale($d['locale'], static fn() => LegalTemplates::types($d['country'])['lease'][0]);
            $doc = Db::insert('documents', ['property_id' => $d['property_id'], 'lease_id' => $lease, 'type' => 'lease', 'title' => $title, 'locale' => $d['locale'], 'body' => $d['contract'],
                'shared_at' => now(), 'accepted_at' => now(), 'accepted_by' => $uid, 'accepted_ip' => client_ip(), 'body_hash' => $d['contract_hash'], 'created_by' => $d['approved_by']]);
            foreach (['id_file', 'id_file_back'] as $f) if ($d[$f]) Db::update('files', $d[$f], ['tenant_id' => $tenant]);
            self::update($d, ['status' => 'signed', 'signed_name' => $name, 'signed_drawing' => $drawing, 'signed_at' => now(), 'signed_ip' => client_ip(),
                'signed_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), 'lease_id' => $lease, 'document_id' => $doc]);
            Audit::log('dossier.sign', 'dossier', $d['id'], ['empreinte' => $d['contract_hash']]);
            Notify::staff($d['property_id'], 'tenants.edit', 'Contrat signé : %s', [$d['name']], '/dossiers/' . $d['id'], true);
            return $uid;
        });
        return Auth::makeToken($userId, 72);
    }

    /** Dossiers annulés ou oubliés depuis 30 jours : réponses et pièces d'identité effacées. */
    public static function purge(): void
    {
        $old = date('Y-m-d H:i:s', time() - 30 * 86400);
        foreach (Db::all("SELECT o.id, o.id_file, o.id_file_back FROM onboardings o WHERE (o.answers IS NOT NULL OR o.id_file IS NOT NULL) AND ((o.status='cancelled' AND o.updated_at < ?) OR (" . self::LIVE . ' AND o.expires_at < ?))', [$old, $old]) as $d) self::forget($d);
    }
    public static function forget(array $d): void
    {
        Db::update('onboardings', $d['id'], ['answers' => null, 'id_file' => null, 'id_file_back' => null, 'contract' => null]);
        Files::remove($d['id_file']);
        Files::remove($d['id_file_back']);
    }
}
