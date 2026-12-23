<?php
declare(strict_types=1);

/** Règles des loyers : échéances, encaissements, quittances. */
final class Rent
{
    public const METHODS = ['mobile_money', 'transfer', 'cash', 'cheque', 'card'];

    /** Sous-requête : total confirmé par échéance. */
    public const PAID = '(SELECT COALESCE(SUM(a.amount),0) FROM allocations a WHERE a.rent_id=r.id)';

    /** Requête commune, toujours limitée aux biens visibles par la personne connectée. */
    public static function query(string $where = '1=1', array $params = [], string $tail = 'ORDER BY r.period DESC, p.name, un.label', bool $scoped = true): array
    {
        $scope = $scoped ? Access::scope('p.id') : '1=1';
        return Db::all('SELECT r.*, ' . self::PAID . " AS paid,
                (SELECT COUNT(*) FROM payments y WHERE y.lease_id=l.id AND y.status='pending') AS pending,
                l.tenant_id, l.unit_id, t.name AS tenant, t.phone, t.email, t.user_id AS tenant_user, un.label, p.id AS property_id, p.name AS property, p.country
            FROM rents r JOIN leases l ON l.id=r.lease_id JOIN tenants t ON t.id=l.tenant_id
            JOIN units un ON un.id=l.unit_id JOIN properties p ON p.id=un.property_id
            WHERE ($where) AND $scope $tail", $params);
    }
    public static function status(array $r): string
    {
        if ($r['paid'] >= $r['amount']) return 'paid';
        if ($r['due_date'] < date('Y-m-d')) return 'late';
        return $r['paid'] > 0 ? 'partial' : 'due';
    }
    public static function late(): array
    {
        return self::query('r.due_date < ? AND ' . self::PAID . ' < r.amount', [date('Y-m-d')], 'ORDER BY r.due_date');
    }

    private static function createFor(array $lease, string $period): void
    {
        $day = min((int) $lease['due_day'], (int) date('t', strtotime($period)));
        Db::q('INSERT IGNORE INTO rents (lease_id, period, amount, due_date) VALUES (?,?,?,?)',
            [$lease['id'], $period, $lease['rent'] + $lease['charges'], substr($period, 0, 8) . sprintf('%02d', $day)]);
    }
    /** Crée les échéances manquantes d'un bail jusqu'au mois en cours. */
    public static function fill(array $lease): void
    {
        $period = date('Y-m-01', strtotime($lease['tracked_from']));
        $last = date('Y-m-01', strtotime(min($lease['left_on'] ?? '9999-12-31', date('Y-m-d'))));
        for ($i = 0; $period <= $last && $i < 240; $i++) {
            self::createFor($lease, $period);
            $period = date('Y-m-01', strtotime("$period +1 month"));
        }
    }
    /** Travail quotidien : lancé à la première visite du jour, même celle d'un locataire, ou par bin/cron.php.
     *  $later : les rappels et les e-mails partent une fois la page envoyée, pour ne pas faire attendre. */
    public static function daily(bool $later = false): void
    {
        $today = date('Y-m-d');
        if (setting('last_daily') === $today) return;
        // Deux visites au même instant : une seule fait le travail.
        Db::q("INSERT IGNORE INTO settings (name, value) VALUES ('last_daily', '')");
        if (!Db::q("UPDATE settings SET value=? WHERE name='last_daily' AND value<>?", [$today, $today])->rowCount()) return;
        try {
            foreach (Db::all('SELECT * FROM leases WHERE left_on IS NULL') as $lease) self::fill($lease);
        } catch (Throwable $e) {
            setting('last_daily', '');
            throw $e;
        }
        $rest = static fn() => Auth::system(static function (): void {
            Db::q('DELETE FROM attempts WHERE at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
            Db::q('DELETE FROM user_tokens WHERE expires_at < ?', [date('Y-m-d H:i:s', time() - 30 * 86400)]);
            Db::q('DELETE FROM notifications WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 180 * 86400)]);
            // Une tâche en panne ne bloque pas les autres.
            foreach ([Dossier::purge(...), Control::recurring(...), Control::remindRemittance(...), Control::remindTenants(...), Control::followUps(...), Control::weekly(...)] as $task) {
                try { $task(); } catch (Throwable $e) { error_log((string) $e); }
            }
        });
        if (!$later) { $rest(); return; }
        register_shutdown_function(static function () use ($rest): void {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            ignore_user_abort(true);
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            $rest();
        });
    }

    /** Reste dû aujourd'hui sur un bail (mois en cours compris). */
    public static function balance(int $leaseId): int
    {
        return (int) Db::val('SELECT COALESCE(SUM(r.amount - ' . self::PAID . '),0) FROM rents r WHERE r.lease_id=? AND r.period <= ?', [$leaseId, date('Y-m-01')]);
    }

    /**
     * Confirme un paiement : l'argent règle d'abord les mois les plus anciens,
     * puis les mois à venir (12 au maximum). Le reçu est créé dans la même opération.
     */
    public static function confirm(int $paymentId): array
    {
        return Db::tx(static function () use ($paymentId): array {
            $pay = Db::one('SELECT * FROM payments WHERE id=? FOR UPDATE', [$paymentId]);
            if (!$pay || $pay['status'] !== 'pending') throw new UserError(t('Ce paiement a déjà été traité.'));
            $lease = Db::one('SELECT * FROM leases WHERE id=? FOR UPDATE', [$pay['lease_id']]);
            $left = (int) $pay['amount'];
            $lines = [];
            $full = true;
            $future = 0;
            $next = null;
            while ($left > 0) {
                $open = Db::all('SELECT r.*, ' . self::PAID . ' AS paid FROM rents r WHERE r.lease_id=? AND ' . self::PAID . ' < r.amount ORDER BY r.period', [$lease['id']]);
                foreach ($open as $r) {
                    if ($left <= 0) break;
                    $part = min($left, $r['amount'] - (int) $r['paid']);
                    Db::insert('allocations', ['payment_id' => $paymentId, 'rent_id' => $r['id'], 'amount' => $part]);
                    $remaining = $r['amount'] - (int) $r['paid'] - $part;
                    $full = $full && $remaining === 0;
                    $lines[] = ['period' => $r['period'], 'amount' => $part, 'remaining' => $remaining];
                    $left -= $part;
                }
                if ($left > 0) {
                    if ($lease['left_on'] || ++$future > 12 || $lease['rent'] + $lease['charges'] <= 0) throw new UserError(t('Ce montant dépasse ce qui peut être réglé d’avance (12 mois au maximum).'));
                    $last = Db::val('SELECT MAX(period) FROM rents WHERE lease_id=?', [$lease['id']]);
                    $next = $last ? date('Y-m-01', strtotime("$last +1 month")) : date('Y-m-01', strtotime($lease['tracked_from']));
                    self::createFor($lease, $next);
                }
            }
            $i = Db::one('SELECT t.name AS tenant, un.label, p.* FROM leases l JOIN tenants t ON t.id=l.tenant_id JOIN units un ON un.id=l.unit_id JOIN properties p ON p.id=un.property_id WHERE l.id=?', [$lease['id']]);
            Ledger::guard((int) $i['id'], $pay['paid_on']);
            // Le compte de trésorerie est choisi d'office d'après le moyen de paiement ; il se change dans la comptabilité.
            Db::update('payments', $paymentId, ['status' => 'confirmed', 'reviewed_by' => Auth::id(), 'reviewed_at' => now(),
                'account_id' => $pay['account_id'] ?? Ledger::defaultAccount((int) $i['id'], $i['country'], $pay['method'])]);
            // Copie figée : la quittance ne change pas si le bien ou le locataire est modifié plus tard.
            $snapshot = [
                'tenant' => $i['tenant'], 'unit' => $i['label'], 'property' => $i['name'], 'address' => $i['address'], 'city' => $i['city'], 'country' => $i['country'],
                'landlord' => $i['landlord_name'] ?: setting('company_name'), 'landlord_contact' => $i['landlord_contact'],
                'rent' => $lease['rent'], 'charges' => $lease['charges'], 'amount' => $pay['amount'], 'method' => $pay['method'], 'paid_on' => $pay['paid_on'],
                'external_ref' => $pay['external_ref'], 'lines' => $lines,
            ];
            $receipt = [
                'payment_id' => $paymentId, 'number' => sprintf('ANTA-%s-%05d', date('Y'), next_number('receipt-' . date('Y'))), 'token' => bin2hex(random_bytes(16)),
                'is_full' => (int) $full, 'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'issued_at' => now(),
            ];
            $receipt['id'] = Db::insert('receipts', $receipt);
            Audit::log('payment.confirm', 'payment', $paymentId, ['amount' => $pay['amount'], 'receipt' => $receipt['number']]);
            return $receipt;
        });
    }

    /** Annule un paiement confirmé par erreur. Le reçu reste visible, marqué comme annulé. */
    public static function cancel(int $paymentId, string $reason): void
    {
        Db::tx(static function () use ($paymentId, $reason): void {
            $pay = Db::one('SELECT * FROM payments WHERE id=? FOR UPDATE', [$paymentId]);
            if (!$pay || $pay['status'] !== 'confirmed') throw new UserError(t('Ce paiement a déjà été traité.'));
            Ledger::guard((int) Db::val('SELECT un.property_id FROM leases l JOIN units un ON un.id=l.unit_id WHERE l.id=?', [$pay['lease_id']]), $pay['paid_on']);
            Db::q('DELETE FROM allocations WHERE payment_id=?', [$paymentId]);
            Db::q('UPDATE receipts SET voided_at=? WHERE payment_id=?', [now(), $paymentId]);
            Db::update('payments', $paymentId, ['status' => 'voided', 'reason' => $reason]);
            Audit::log('payment.void', 'payment', $paymentId, ['amount' => $pay['amount'], 'reason' => $reason]);
        });
    }

    /** Bail avec locataire, logement et bien ; 404 s'il n'est pas visible. */
    public static function lease(int $id): array
    {
        $l = Db::one('SELECT l.*, t.name AS tenant, t.phone, t.email, t.user_id, t.notes, t.emergency_contact, un.label, un.type AS unit_type, p.id AS property_id, p.name AS property,
                p.address, p.city, p.country, p.landlord_name, p.landlord_contact, p.payment_info
            FROM leases l JOIN tenants t ON t.id=l.tenant_id JOIN units un ON un.id=l.unit_id JOIN properties p ON p.id=un.property_id WHERE l.id=?', [$id]);
        if (!$l) abort(404);
        if (Auth::isTenant() ? $l['user_id'] !== Auth::id() : !Access::seesProperty($l['property_id'])) abort(404);
        return $l;
    }
}
