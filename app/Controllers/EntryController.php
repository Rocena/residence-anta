<?php
declare(strict_types=1);

/** Dossier d'entrée, côté futur locataire : ouvert par le lien reçu, sans compte. */
final class EntryController
{
    private const STEPS = ['identite', 'contact', 'piece', 'verifier'];

    private static function staff(): bool { return Auth::user() !== null && !Auth::isTenant(); }

    private static function open(string $token): array
    {
        if (Auth::tooMany('entry:' . client_ip(), 60)) abort(429);
        $d = Dossier::byToken($token);
        if (!$d) { Auth::hit('entry:' . client_ip()); abort(404); }
        if (!isset($_SESSION['locale']) && !Auth::user()) locale($d['locale']);
        return $d;
    }
    private static function writable(string $token, string $state): array
    {
        $d = self::open($token);
        if (self::staff()) throw new UserError(t('Vous regardez ce dossier avec un compte de l’équipe. Seul le locataire peut le remplir.'));
        if ($d['state'] !== $state) throw new UserError(t('Cette étape est déjà passée, ou le lien a expiré. Rechargez la page.'));
        return $d;
    }

    public static function show(string $token): void
    {
        $d = self::open($token);
        $step = get_str('etape');
        if ($d['state'] === 'signed') {
            // Contrat signé mais mot de passe pas encore choisi : on reprend où la personne s'est arrêtée.
            $u = Db::one('SELECT u.* FROM users u JOIN tenants t ON t.user_id=u.id JOIN leases l ON l.tenant_id=t.id WHERE l.id=?', [$d['lease_id']]);
            if ($u && !$u['password_hash'] && !self::staff() && $d['signed_at'] > date('Y-m-d H:i:s', time() - 7 * 86400)) redirect('/acces/' . Auth::makeToken($u['id'], 72));
            page('entry/state', t('Dossier terminé'), ['d' => $d], 'door');
        }
        if ($d['state'] === 'expired' || $d['state'] === 'filled') page('entry/state', $d['state'] === 'expired' ? t('Lien expiré') : t('Dossier envoyé'), ['d' => $d], 'door');
        if ($d['state'] === 'approved') page('entry/sign', t('Votre contrat'), ['d' => $d, 'token' => $token], 'entry');
        if (!$d['opened_at'] && !self::staff()) Dossier::update($d, ['opened_at' => now()]);
        if (!in_array($step, self::STEPS, true)) $step = $d['answers'] || $d['fix_note'] !== '' ? 'verifier' : 'accueil';
        page('entry/form', t('Votre entrée dans le logement'), ['d' => $d, 'token' => $token, 'step' => $step, 'steps' => self::STEPS, 'missing' => Dossier::missing($d)], 'door');
    }

    public static function save(string $token): void
    {
        $d = self::writable($token, 'sent');
        $a = $d['answers'];
        $text = static fn(string $f, string $label, int $max): string => DossiersController::plain(need($f, $label, $max));
        $step = pick('step', self::STEPS);
        if ($step === 'identite') {
            $birth = input_date('birth_date', t('Date de naissance'), true, '1900-01-01');
            if ($birth > date('Y-m-d', strtotime('-18 years'))) throw new UserError(t('Il faut avoir 18 ans pour signer un contrat. Vérifiez la date de naissance.'));
            $name = $text('name', t('Nom complet'), 120);
            $a = ['birth_date' => $birth, 'id_type' => pick('id_type', array_keys(labels('id_type'))), 'id_number' => $text('id_number', t('Numéro de la pièce'), 60),
                'occupation' => DossiersController::plain(input('occupation', 120)), 'occupants' => max(1, min(30, input_int('occupants')))] + $a;
            Dossier::update($d, ['name' => $name, 'answers' => $a]);
        } elseif ($step === 'contact') {
            $phone = clean_phone(need('phone', t('Téléphone'), 30), $d['country']);
            $email = clean_email(input('email'));
            TenantsController::freeLogin($email, $phone, null);
            $a = ['emergency_name' => $text('emergency_name', t('Personne à prévenir'), 120), 'emergency_phone' => clean_phone(need('emergency_phone', t('Son téléphone'), 30), $d['country'])] + $a;
            Dossier::update($d, ['phone' => $phone, 'email' => $email, 'answers' => $a]);
        } elseif ($step === 'piece') {
            if (Auth::tooMany('entry-file:' . $d['id'], 12, 60)) throw new UserError(t('Trop d’envois. Attendez une heure puis recommencez.'));
            Auth::hit('entry-file:' . $d['id']);
            $old = [];
            Db::tx(static function () use ($d, &$old): void {
                $set = [];
                foreach (['front' => 'id_file', 'back' => 'id_file_back'] as $field => $column) {
                    $file = Files::store($field, 'identity', $d['property_id'], null, false);
                    if ($file) { $set[$column] = $file; $old[] = $d[$column]; }
                }
                if (!$set && !$d['id_file']) throw new UserError(t('Ajoutez une photo ou un PDF de votre pièce d’identité.'));
                if ($set) Dossier::update($d, $set);
            });
            foreach ($old as $f) Files::remove($f);
        }
        $next = input('edit') === '1' ? 'verifier' : (self::STEPS[array_search($step, self::STEPS, true) + 1] ?? 'verifier');
        redirect("/entree/$token?etape=$next");
    }

    public static function send(string $token): void
    {
        $d = self::writable($token, 'sent');
        if ($m = Dossier::missing($d)) throw new UserError(t('Il manque encore : %s.', implode(', ', $m)));
        if (input('true') !== '1') throw new UserError(t('Confirmez que vos informations sont exactes.'));
        Dossier::update($d, ['status' => 'filled', 'filled_at' => now(), 'fix_note' => '']);
        Audit::log('dossier.fill', 'dossier', $d['id']);
        Notify::staff($d['property_id'], 'tenants.edit', 'Dossier à vérifier : %s', [$d['name']], '/dossiers/' . $d['id'], true);
        redirect("/entree/$token", t('Merci. Votre dossier est envoyé.'));
    }

    public static function sign(string $token): void
    {
        $d = self::writable($token, 'approved');
        if (!hash_equals($d['contract_hash'], input('hash'))) throw new UserError(t('Le contrat vient de changer. Rechargez la page et relisez-le.'));
        $name = need('signed_name', t('Votre nom complet'), 120);
        $words = static fn(string $s): array => array_filter(preg_split('/[^\p{L}]+/u', mb_strtolower($s)));
        if (array_diff($words($d['name']), $words($name))) throw new UserError(t('Écrivez votre nom exactement comme dans le contrat : %s.', $d['name']));
        if (input('read') !== '1' || input('agree') !== '1') throw new UserError(t('Cochez les deux cases pour signer.'));
        // Tracé de la signature : seulement des traits et des nombres.
        $drawing = input('drawing', 30000);
        if (!preg_match('/^[ML0-9 .]*$/', $drawing)) throw new UserError(t('La signature n’est pas lisible. Effacez-la et recommencez.'));
        redirect('/acces/' . Dossier::sign($d, $name, $drawing), t('Votre contrat est signé. Dernière étape : votre mot de passe.'));
    }
}
