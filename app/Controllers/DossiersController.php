<?php
declare(strict_types=1);

/** Dossiers d'entrée, côté équipe. */
final class DossiersController
{
    public static function index(): void
    {
        page('dossiers/index', t('Dossiers d’entrée'), ['rows' => Dossier::all()]);
    }
    public static function createForm(): void
    {
        $free = array_filter(TenantsController::freeUnits(), static fn($u) => !Dossier::reserved($u['id']));
        page('dossiers/create', t('Envoyer un lien d’entrée'), ['units' => array_values($free), 'selected' => (int) get_str('logement')]);
    }
    public static function create(): void
    {
        $unit = TenantsController::pickUnit();
        $start = input_date('start_date', t('Date d’entrée'));
        $end = input_date('end_date', t('Fin du bail'), false);
        if ($start < date('Y-m-d', strtotime('-31 days'))) throw new UserError(t('La date d’entrée est trop ancienne. Pour une personne déjà dans le logement, utilisez « Installer un locataire ».'));
        if ($end && $end <= $start) throw new UserError(t('La fin du bail doit venir après la date d’entrée.'));
        $money = static fn(string $f): int => input($f) === '' ? 0 : parse_money(input($f), $unit['country']);
        $data = [
            'unit_id' => $unit['id'], 'locale' => pick('locale', ['fr', 'en']), 'name' => self::plain(need('name', t('Nom du locataire'), 120)),
            'phone' => clean_phone(input('phone', 30), $unit['country']), 'email' => clean_email(input('email')), 'start_date' => $start, 'end_date' => $end,
            'rent' => parse_money(need('rent', t('Loyer')), $unit['country']), 'charges' => $money('charges'), 'deposit' => $money('deposit'),
            'due_day' => max(1, min(28, input_int('due_day') ?: 5)), 'created_by' => Auth::id(),
        ];
        if ($data['rent'] <= 0) throw new UserError(t('Le loyer doit être supérieur à zéro.'));
        if (!$data['phone'] && !$data['email']) throw new UserError(t('Indiquez un téléphone ou un e-mail, pour pouvoir envoyer le lien.'));
        TenantsController::freeLogin($data['email'], $data['phone'], null);
        $id = Db::tx(static function () use ($data, $unit): int {
            Db::one('SELECT id FROM units WHERE id=? FOR UPDATE', [$unit['id']]);
            if (Dossier::reserved($unit['id'])) throw new UserError(t('Un dossier est déjà en cours pour ce logement.'));
            $id = Db::insert('onboardings', $data + Dossier::token());
            Audit::log('dossier.create', 'dossier', $id);
            return $id;
        });
        $sent = Dossier::mail(Dossier::find($id));
        $warning = Countries::depositWarning($unit['country'], $data['rent'], $data['deposit']);
        redirect("/dossiers/$id", ($sent ? t('Le lien est prêt. Un e-mail vient aussi de partir.') : t('Le lien est prêt. Envoyez-le par WhatsApp.')) . ($warning ? ' ' . $warning : ''), $warning ? 'info' : 'ok');
    }
    /** Les crochets et accolades servent aux modèles : ils sont retirés des textes saisis. */
    public static function plain(string $v): string { return trim(strtr($v, ['[' => '(', ']' => ')', '{' => '(', '}' => ')'])); }

    public static function show(int $id): void
    {
        $d = Dossier::find($id);
        $draft = $d['status'] === 'filled' ? ($d['contract'] ?? Dossier::draft($d)) : null;
        $files = [];
        foreach (['id_file', 'id_file_back'] as $f) if ($d[$f]) $files[] = Db::one('SELECT * FROM files WHERE id=?', [$d[$f]]);
        page('dossiers/show', $d['name'], ['d' => $d, 'blanks' => $draft ? Dossier::blanks($draft) : [], 'files' => $files]);
    }
    private static function expect(array $d, array $states, string $message): void
    {
        if (!in_array($d['state'], $states, true)) throw new UserError($message);
    }
    /** Nouveau lien : l'ancien cesse de fonctionner. */
    public static function renew(int $id): void
    {
        $d = Dossier::find($id);
        self::expect($d, ['sent', 'filled', 'approved', 'expired'], t('Ce dossier est terminé.'));
        if ($d['state'] === 'expired' && Dossier::reserved($d['unit_id'])) throw new UserError(t('Un dossier est déjà en cours pour ce logement.'));
        Dossier::update($d, Dossier::token());
        Audit::log('dossier.renew', 'dossier', $id);
        $sent = Dossier::mail(Dossier::find($id));
        redirect("/dossiers/$id", $sent ? t('Nouveau lien prêt. Un e-mail vient aussi de partir.') : t('Nouveau lien prêt. L’ancien ne fonctionne plus.'));
    }
    public static function askFix(int $id): void
    {
        $d = Dossier::find($id);
        self::expect($d, ['filled', 'approved'], t('Le locataire n’a pas encore envoyé ses informations.'));
        Dossier::update($d, ['status' => 'sent', 'fix_note' => self::plain(need('note', t('Ce qu’il faut corriger'), 500)), 'contract' => null, 'contract_hash' => null]);
        Audit::log('dossier.fix', 'dossier', $id);
        Dossier::mail(Dossier::find($id));
        redirect("/dossiers/$id", t('Le dossier est rouvert. Prévenez le locataire par WhatsApp.'));
    }
    /** Contrat : les blancs sont remplis, puis le texte peut être retouché. */
    public static function contract(int $id): void
    {
        $d = Dossier::find($id);
        self::expect($d, ['filled'], t('Le contrat ne peut plus changer à cette étape.'));
        $body = input('body', 60000);
        if ($body === '') {
            $body = $d['contract'] ?? Dossier::draft($d);
            $fill = [];
            foreach (Dossier::blanks($body) as $i => $blank) {
                $v = self::plain(need("blank$i", $blank, 400));
                $fill["[$blank]"] = $v;
                setting(Dossier::memory($d, $blank), $v);
            }
            $body = strtr($body, $fill);
        }
        Dossier::update($d, ['contract' => $body]);
        redirect("/dossiers/$id", t('Le contrat est prêt. Relisez-le avant de signer.'));
    }
    public static function approve(int $id): void
    {
        $d = Dossier::find($id);
        self::expect($d, ['filled'], t('Ce dossier a déjà été traité.'));
        if (!$d['contract']) throw new UserError(t('Préparez d’abord le contrat.'));
        if ($left = Dossier::blanks($d['contract'])) throw new UserError(t('Il reste une partie à compléter : %s', "[$left[0]]"));
        if (input('agree') !== '1') throw new UserError(t('Cochez la case pour signer au nom du bailleur.'));
        $hash = hash('sha256', $d['contract']);
        // Le texte signé est exactement celui qui était affiché.
        if (!hash_equals($hash, input('hash'))) throw new UserError(t('Le contrat vient de changer. Rechargez la page et relisez-le.'));
        TenantsController::freeLogin($d['email'], $d['phone'], null);
        Dossier::update($d, ['status' => 'approved', 'contract_hash' => $hash, 'approved_by' => Auth::id(), 'approved_name' => Auth::user()['name'], 'approved_at' => now(), 'fix_note' => '', 'expires_at' => date('Y-m-d H:i:s', time() + Dossier::DAYS * 86400)]);
        Audit::log('dossier.approve', 'dossier', $id, ['empreinte' => $hash]);
        $sent = Dossier::mail(Dossier::find($id));
        redirect("/dossiers/$id", $sent ? t('Signé pour le bailleur. Un e-mail vient aussi de partir.') : t('Signé pour le bailleur. Prévenez le locataire par WhatsApp.'));
    }
    public static function cancel(int $id): void
    {
        $d = Dossier::find($id);
        self::expect($d, ['sent', 'filled', 'approved', 'expired'], t('Ce dossier est terminé.'));
        Db::tx(static function () use ($d, $id): void {
            Dossier::update($d, ['status' => 'cancelled']);
            Dossier::forget($d);
            Audit::log('dossier.cancel', 'dossier', $id);
        });
        redirect('/dossiers', t('Le dossier est annulé. Les informations et les pièces sont effacées.'));
    }
}
