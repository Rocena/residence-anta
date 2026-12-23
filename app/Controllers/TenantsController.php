<?php
declare(strict_types=1);

final class TenantsController
{
    public static function index(): void
    {
        $left = get_str('etat') === 'partis';
        $rows = Db::all('SELECT l.*, t.name AS tenant, t.phone, t.email, t.user_id, u.last_login_at, un.label, p.name AS property, p.country
            FROM leases l JOIN tenants t ON t.id=l.tenant_id LEFT JOIN users u ON u.id=t.user_id JOIN units un ON un.id=l.unit_id JOIN properties p ON p.id=un.property_id
            WHERE l.left_on IS ' . ($left ? 'NOT NULL' : 'NULL') . ' AND ' . Access::scope('p.id') . ' ORDER BY p.name, LENGTH(un.label), un.label');
        page('tenants/index', t('Locataires'), ['rows' => $rows, 'left' => $left]);
    }

    public static function freeUnits(): array
    {
        return Db::all('SELECT un.*, p.name AS property, p.country FROM units un JOIN properties p ON p.id=un.property_id
            WHERE p.archived_at IS NULL AND ' . Access::scope('p.id') . ' AND NOT EXISTS (SELECT 1 FROM leases l WHERE l.unit_id=un.id AND l.left_on IS NULL) ORDER BY p.name, LENGTH(un.label), un.label');
    }
    private static function knownTenants(): array
    {
        return Db::all('SELECT DISTINCT t.id, t.name FROM tenants t JOIN leases l ON l.tenant_id=t.id JOIN units un ON un.id=l.unit_id WHERE ' . Access::scope('un.property_id') . ' ORDER BY t.name');
    }
    public static function createForm(): void
    {
        page('tenants/create', t('Installer un locataire'), ['units' => self::freeUnits(), 'known' => self::knownTenants(), 'selected' => (int) get_str('logement')]);
    }

    /** Logement choisi dans un formulaire : libre et visible par la personne connectée. */
    public static function pickUnit(): array
    {
        $unit = Db::one('SELECT un.*, p.country, p.name AS property FROM units un JOIN properties p ON p.id=un.property_id WHERE un.id=? AND p.archived_at IS NULL', [input_int('unit_id')]);
        if (!$unit || !Access::seesProperty($unit['property_id'])) throw new UserError(t('Choisissez un logement libre.'));
        if (Db::val('SELECT 1 FROM leases WHERE unit_id=? AND left_on IS NULL', [$unit['id']])) throw new UserError(t('Ce logement vient d’être attribué à quelqu’un d’autre.'));
        return $unit;
    }
    /** Locataire, bail et première échéance en un seul geste. */
    public static function create(): void
    {
        $unit = self::pickUnit();
        $unitId = $unit['id'];
        if (Dossier::reserved($unitId)) throw new UserError(t('Un dossier d’entrée est en cours pour ce logement. Terminez-le ou annulez-le d’abord.'));
        $known = input_int('tenant_id');
        if ($known && !in_array($known, array_column(self::knownTenants(), 'id'), true)) abort(404);
        $person = $known ? null : [
            'name' => need('name', t('Nom du locataire'), 120), 'email' => clean_email(input('email')), 'phone' => clean_phone(input('phone', 30), $unit['country']),
            'emergency_contact' => input('emergency_contact'),
        ];
        if ($person && !$person['email'] && !$person['phone']) throw new UserError(t('Indiquez un téléphone ou un e-mail, pour que le locataire puisse se connecter.'));
        $start = input_date('start_date', t('Date d’entrée'));
        $end = input_date('end_date', t('Fin du bail'), false);
        if ($end && $end <= $start) throw new UserError(t('La fin du bail doit venir après la date d’entrée.'));
        $money = static fn(string $f): int => input($f) === '' ? 0 : parse_money(input($f), $unit['country']);
        $lease = [
            'unit_id' => $unitId, 'start_date' => $start, 'end_date' => $end,
            // Pour un locataire déjà en place, le suivi démarre ce mois-ci : pas de faux impayés.
            'tracked_from' => max(date('Y-m-01', strtotime($start)), input('history') === '1' ? '1990-01-01' : date('Y-m-01')),
            'rent' => parse_money(need('rent', t('Loyer')), $unit['country']), 'charges' => $money('charges'), 'deposit' => $money('deposit'),
            'due_day' => max(1, min(28, input_int('due_day') ?: 5)),
        ];
        if ($lease['rent'] <= 0) throw new UserError(t('Le loyer doit être supérieur à zéro.'));
        $id = Db::tx(static function () use ($unitId, $known, $person, $lease): int {
            Db::one('SELECT id FROM units WHERE id=? FOR UPDATE', [$unitId]);
            if (Db::val('SELECT 1 FROM leases WHERE unit_id=? AND left_on IS NULL', [$unitId])) throw new UserError(t('Ce logement vient d’être attribué à quelqu’un d’autre.'));
            $tenantId = $known ?: Db::insert('tenants', $person);
            $id = Db::insert('leases', $lease + ['tenant_id' => $tenantId]);
            Db::update('units', $unitId, ['in_works' => 0]);
            Rent::fill(Db::one('SELECT * FROM leases WHERE id=?', [$id]));
            Audit::log('lease.create', 'lease', $id);
            return $id;
        });
        $warning = Countries::depositWarning($unit['country'], $lease['rent'], $lease['deposit']);
        redirect("/baux/$id", t('Le locataire est installé.') . ($warning ? ' ' . $warning : ''), $warning ? 'info' : 'ok');
    }

    public static function show(int $id): void
    {
        $l = Rent::lease($id);
        $invite = $_SESSION['invite'][$id] ?? null;
        unset($_SESSION['invite'][$id]);
        $money = Access::can('rents.view');
        page('tenants/show', $l['tenant'], ['l' => $l, 'invite' => $invite,
            'rents' => $money ? Rent::query('r.lease_id=?', [$id]) : [],
            'payments' => $money ? self::payments($id) : [],
            'balance' => $money ? Rent::balance($id) : 0,
            'documents' => Access::can('documents.view') ? Db::all('SELECT * FROM documents WHERE lease_id=? ORDER BY id DESC', [$id]) : [],
            'requests' => Access::can('requests.view') ? Db::all('SELECT * FROM requests WHERE tenant_id=? AND property_id=? ORDER BY id DESC LIMIT 8', [$l['tenant_id'], $l['property_id']]) : [],
            'account' => $l['user_id'] ? Db::one('SELECT password_hash IS NOT NULL AS active, last_login_at FROM users WHERE id=?', [$l['user_id']]) : null]);
    }
    public static function payments(int $leaseId): array
    {
        return Db::all('SELECT y.*, k.id AS receipt_id, k.number, k.is_full, k.voided_at, f.original_name FROM payments y LEFT JOIN receipts k ON k.payment_id=y.id LEFT JOIN files f ON f.id=y.file_id WHERE y.lease_id=? ORDER BY y.id DESC', [$leaseId]);
    }

    public static function update(int $id): void
    {
        $l = Rent::lease($id);
        $email = clean_email(input('email'));
        $phone = clean_phone(input('phone', 30), $l['country']);
        if (!$email && !$phone) throw new UserError(t('Indiquez un téléphone ou un e-mail, pour que le locataire puisse se connecter.'));
        $name = need('name', t('Nom du locataire'), 120);
        Db::tx(static function () use ($l, $id, $email, $phone, $name): void {
            Db::update('tenants', $l['tenant_id'], ['name' => $name, 'email' => $email, 'phone' => $phone, 'emergency_contact' => input('emergency_contact'), 'notes' => input('notes', 3000)]);
            if ($l['user_id']) {
                self::freeLogin($email, $phone, $l['user_id']);
                Db::update('users', $l['user_id'], ['email' => $email, 'phone' => $phone, 'name' => $name]);
            }
            $changes = ['rent' => parse_money(need('rent', t('Loyer')), $l['country']), 'charges' => input('charges') === '' ? 0 : parse_money(input('charges'), $l['country']),
                'due_day' => max(1, min(28, input_int('due_day') ?: 5)), 'end_date' => input_date('end_date', t('Fin du bail'), false)];
            if ($changes['rent'] <= 0) throw new UserError(t('Le loyer doit être supérieur à zéro.'));
            Db::update('leases', $id, $changes);
            Audit::log('lease.update', 'lease', $id, ['avant' => array_intersect_key($l, $changes), 'apres' => $changes]);
        });
        redirect("/baux/$id", t('Les informations sont enregistrées. Un nouveau loyer s’applique à partir du mois prochain.'));
    }
    public static function freeLogin(?string $email, ?string $phone, ?int $except): void
    {
        if (Db::val('SELECT 1 FROM users WHERE id<>? AND ((email IS NOT NULL AND email=?) OR (phone IS NOT NULL AND phone=?))', [$except ?? 0, $email, $phone])) {
            throw new UserError(t('Un autre compte utilise déjà cet e-mail ou ce téléphone.'));
        }
    }

    /** Crée l'accès du locataire et un lien à usage unique, à envoyer par e-mail ou WhatsApp. */
    public static function invite(int $id): void
    {
        $l = Rent::lease($id);
        $userId = $l['user_id'];
        if (!$userId) {
            self::freeLogin($l['email'], $l['phone'], null);
            $userId = Db::tx(static function () use ($l): int {
                $uid = Db::insert('users', ['name' => $l['tenant'], 'email' => $l['email'], 'phone' => $l['phone'], 'role' => 'tenant', 'locale' => Countries::get($l['country'])['locale']]);
                Db::update('tenants', $l['tenant_id'], ['user_id' => $uid]);
                return $uid;
            });
        }
        $link = url('/acces/' . Auth::makeToken($userId, 72));
        $locale = Db::val('SELECT locale FROM users WHERE id=?', [$userId]);
        $text = in_locale($locale, static fn() => t('Bonjour %s. Voici votre accès à ANTA immo pour suivre votre loyer, vos quittances et vos demandes. Ce lien fonctionne pendant 3 jours : %s', $l['tenant'], $link));
        $sent = in_locale($locale, static fn() => Notify::mail($l['email'], t('Votre accès à ANTA immo'), $text));
        $_SESSION['invite'][$id] = ['link' => $link, 'text' => $text, 'sent' => $sent];
        Audit::log('tenant.invite', 'lease', $id);
        redirect("/baux/$id", t('Le lien d’accès est prêt.'));
    }

    public static function leave(int $id): void
    {
        $l = Rent::lease($id);
        if ($l['left_on']) throw new UserError(t('Le départ est déjà enregistré.'));
        $on = input_date('left_on', t('Date de départ'));
        if ($on < $l['start_date']) throw new UserError(t('Le départ ne peut pas être avant l’entrée.'));
        if ($on > date('Y-m-d')) throw new UserError(t('Enregistrez le départ le jour où les clés sont rendues.'));
        Db::tx(static function () use ($id, $on): void {
            Db::update('leases', $id, ['left_on' => $on]);
            // Les mois après le départ, jamais payés, sont retirés.
            Db::q('DELETE FROM rents WHERE lease_id=? AND period > ? AND NOT EXISTS (SELECT 1 FROM allocations a WHERE a.rent_id=rents.id)', [$id, date('Y-m-01', strtotime($on))]);
            Audit::log('lease.end', 'lease', $id, ['left_on' => $on]);
        });
        redirect("/baux/$id", t('Le départ est enregistré. Pensez à l’état des lieux et au solde de la caution.'));
    }
}
