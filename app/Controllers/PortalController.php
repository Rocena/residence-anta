<?php
declare(strict_types=1);

/** Espace locataire : chaque requête part du bail de la personne connectée. */
final class PortalController
{
    private static function leases(): array
    {
        return array_map(static fn($id) => Rent::lease($id), Db::col('SELECT l.id FROM leases l JOIN tenants t ON t.id=l.tenant_id WHERE t.user_id=? ORDER BY l.left_on IS NULL DESC, l.start_date DESC', [Auth::id()]));
    }
    private static function current(): array
    {
        $all = self::leases() ?: abort(403);
        $wanted = (int) (get_str('bail') ?: input('lease_id'));
        foreach ($all as $l) if ($l['id'] === $wanted) return $l;
        return $all[0];
    }
    private static function rents(int $leaseId): array { return Rent::query('r.lease_id=?', [$leaseId], 'ORDER BY r.period DESC', false); }

    public static function home(): void
    {
        $l = self::current();
        $rents = self::rents($l['id']);
        $open = array_reverse(array_filter($rents, static fn($r) => Rent::status($r) !== 'paid'));
        page('portal/home', t('Accueil'), ['l' => $l, 'start' => Guide::checklist(), 'hasRents' => (bool) $rents, 'all' => self::leases(), 'open' => array_values($open), 'balance' => Rent::balance($l['id']),
            'pending' => Db::one("SELECT * FROM payments WHERE lease_id=? AND status='pending' ORDER BY id DESC LIMIT 1", [$l['id']]),
            'news' => NewsController::visible(2), 'requests' => self::myRequests(" AND q.status<>'resolved'")]);
    }
    public static function rent(): void
    {
        $l = self::current();
        page('portal/rent', t('Mon loyer'), ['l' => $l, 'rents' => self::rents($l['id']), 'payments' => TenantsController::payments($l['id']), 'balance' => Rent::balance($l['id'])]);
    }
    public static function payForm(): void
    {
        $l = self::current();
        page('portal/pay', t('Déclarer un paiement'), ['l' => $l, 'balance' => Rent::balance($l['id'])]);
    }
    public static function pay(): void
    {
        $l = self::current();
        $data = RentsController::readPayment($l);
        if ((int) Db::val("SELECT COUNT(*) FROM payments WHERE lease_id=? AND status='pending'", [$l['id']]) >= 3) throw new UserError(t('Vous avez déjà trois paiements en cours de vérification. Attendez leur confirmation.'));
        if ($data['method'] !== 'cash' && $data['external_ref'] === '' && ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new UserError(t('Ajoutez la référence du paiement ou une photo du reçu, pour que l’on puisse le retrouver.'));
        }
        $id = Db::tx(static function () use ($data, $l): int {
            $data['file_id'] = Files::store('proof', 'payment', $l['property_id'], $l['tenant_id'], true);
            $id = Db::insert('payments', $data);
            Audit::log('payment.declare', 'payment', $id, ['amount' => $data['amount']]);
            return $id;
        });
        Notify::staff($l['property_id'], 'rents.collect', 'Paiement à vérifier : %s', [$l['tenant']], '/loyers/a-verifier', true);
        redirect('/espace/loyer?bail=' . $l['id'], t('Merci. Votre paiement est transmis ; vous recevrez la quittance dès qu’il sera confirmé.'));
    }

    private static function myRequests(string $extra = ''): array
    {
        return Db::all("SELECT q.* FROM requests q WHERE q.tenant_id=? $extra ORDER BY q.updated_at DESC", [Access::tenant()['id']]);
    }
    private static function myRequest(int $id): array
    {
        return Db::one('SELECT * FROM requests WHERE id=? AND tenant_id=?', [$id, Access::tenant()['id']]) ?? abort(404);
    }
    public static function requests(): void { page('portal/requests', t('Mes demandes'), ['rows' => self::myRequests(), 'leases' => array_filter(self::leases(), static fn($l) => !$l['left_on'])]); }
    public static function createRequest(): void
    {
        if (Auth::tooMany('request:' . Auth::id(), 10, 60)) throw new UserError(t('Vous avez envoyé beaucoup de demandes. Attendez un peu avant d’en créer une autre.'));
        $l = self::current();
        $id = RequestsController::add($l['property_id'], $l['unit_id'], $l['tenant_id']);
        Auth::hit('request:' . Auth::id());
        redirect("/espace/demandes/$id", t('Votre demande est envoyée. Vous serez prévenu à chaque étape.'));
    }
    public static function request(int $id): void
    {
        $q = self::myRequest($id);
        page('portal/request', $q['title'], ['q' => $q, 'thread' => RequestsController::thread('request_id', $id, false)]);
    }
    public static function reply(int $id): void
    {
        $q = self::myRequest($id);
        Db::insert('comments', ['request_id' => $id, 'user_id' => Auth::id(), 'body' => need('body', t('Message'), 5000), 'file_id' => Files::store('file', 'request', $q['property_id'], $q['tenant_id'], true)]);
        // Répondre à une demande résolue la rouvre.
        Db::update('requests', $id, ['updated_at' => now(), 'status' => $q['status'] === 'resolved' ? 'in_progress' : $q['status']]);
        if ($q['assignee_id']) Notify::user($q['assignee_id'], 'Le locataire a répondu : %s', [$q['title']], "/demandes/$id");
        else Notify::staff($q['property_id'], 'requests.edit', 'Le locataire a répondu : %s', [$q['title']], "/demandes/$id");
        redirect("/espace/demandes/$id", t('Message envoyé.'));
    }
    public static function news(): void { page('portal/news', t('Nouvelles'), ['rows' => NewsController::visible()]); }

    public static function documents(): void
    {
        page('portal/documents', t('Mes documents'), [
            'docs' => Db::all('SELECT d.*, f.original_name FROM documents d LEFT JOIN files f ON f.id=d.file_id LEFT JOIN leases l ON l.id=d.lease_id WHERE d.shared_at IS NOT NULL AND (l.tenant_id=? OR (d.lease_id IS NULL AND ' . Access::scope('d.property_id') . ')) ORDER BY d.shared_at DESC', [Access::tenant()['id']]),
            'receipts' => Db::all('SELECT k.* FROM receipts k JOIN payments y ON y.id=k.payment_id JOIN leases l ON l.id=y.lease_id WHERE l.tenant_id=? AND k.voided_at IS NULL ORDER BY k.id DESC', [Access::tenant()['id']])]);
    }
    /** « Lu et accepté » : date, adresse IP et empreinte du texte sont conservées. */
    public static function accept(int $id): void
    {
        $d = Db::one('SELECT d.* FROM documents d JOIN leases l ON l.id=d.lease_id WHERE d.id=? AND d.shared_at IS NOT NULL AND l.tenant_id=?', [$id, Access::tenant()['id']]) ?? abort(404);
        if ($d['accepted_at'] || $d['body'] === null) redirect("/documents/$id/lire");
        if (input('agree') !== '1') throw new UserError(t('Cochez la case pour confirmer que vous avez lu le document.'));
        Db::update('documents', $id, ['accepted_at' => now(), 'accepted_by' => Auth::id(), 'accepted_ip' => client_ip(), 'body_hash' => hash('sha256', $d['body'])]);
        Audit::log('document.accept', 'document', $id, ['sha256' => hash('sha256', $d['body'])]);
        Notify::user($d['created_by'], 'Document accepté par le locataire : %s', [$d['title']], '/documents');
        redirect("/documents/$id/lire", t('Votre accord est enregistré.'));
    }
}
