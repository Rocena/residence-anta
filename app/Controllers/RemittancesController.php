<?php
declare(strict_types=1);

/** Versement des loyers sur le compte d'ANTA, au plus tard le 15, avec preuve, puis validation. */
final class RemittancesController
{
    public static function index(): void
    {
        $props = array_values(array_filter(Access::properties(), static fn($p) => Control::hasLeases((int) $p['id'])));
        foreach ($props as &$p) {
            $p['state'] = Control::remitState((int) $p['id']);
            $p['current'] = Control::remittance((int) $p['id']);
            $p['collected'] = Control::collected((int) $p['id']);
        }
        unset($p);
        page('remittances/index', t('Versements'), ['props' => $props, 'accounts' => Ledger::accounts(),
            'rows' => Db::all('SELECT m.*, pr.name AS property, pr.country, u.name AS author, r.name AS reviewer, f.original_name FROM remittances m JOIN properties pr ON pr.id=m.property_id JOIN users u ON u.id=m.created_by
                LEFT JOIN users r ON r.id=m.reviewed_by LEFT JOIN files f ON f.id=m.file_id WHERE ' . Access::scope('pr.id') . ' ORDER BY m.period DESC, m.id DESC LIMIT 120')]);
    }
    public static function create(): void
    {
        $p = Access::property(input_int('property_id'));
        $period = Control::period();
        // Le premier versement du mois ouvre les dépenses ; d'autres peuvent suivre.
        if (Db::val("SELECT 1 FROM remittances WHERE property_id=? AND status='pending'", [$p['id']])) throw new UserError(t('Un versement attend déjà sa validation pour ce bien.'));
        $amount = input('amount') === '' ? 0 : parse_money(input('amount'), $p['country']);
        $from = input_int('from_account_id') ?: null;
        if ($from && Ledger::account($from)['country'] !== $p['country']) throw new UserError(t('Ce compte est dans une autre devise.'));
        $data = ['property_id' => $p['id'], 'period' => $period, 'amount' => $amount, 'paid_on' => input_date('paid_on', t('Date du versement'), true, date('Y-m-01', strtotime('-1 month'))),
            'reference' => input('reference', 80), 'from_account_id' => $from, 'created_by' => Auth::id()];
        $id = Db::tx(static function () use ($data, $p): int {
            $file = Files::store('file', 'remit', (int) $p['id'], null, false);
            if (!$file && $data['amount'] > 0) throw new UserError(t('Ajoutez la preuve du versement : reçu, capture Mobile Money ou bordereau.'));
            $id = Db::insert('remittances', $data + ['file_id' => $file]);
            Audit::log('remittance.create', 'remittance', $id, ['amount' => $data['amount']]);
            return $id;
        });
        Notify::staff((int) $p['id'], 'remit.approve', 'Versement à valider : %s, %s', [$p['name'], money($amount, $p['country'])], '/versements', true);
        redirect('/versements', t('Le versement est envoyé pour validation.'));
    }
    public static function decide(int $id): void
    {
        $m = Db::one('SELECT * FROM remittances WHERE id=?', [$id]);
        if (!$m || !Access::seesProperty((int) $m['property_id'])) abort(404);
        if ($m['status'] !== 'pending') throw new UserError(t('Ce versement a déjà été traité.'));
        if ((int) $m['created_by'] === Auth::id()) throw new UserError(t('Une autre personne doit valider votre propre versement.'));
        $yes = input('decision') === 'yes';
        $reason = $yes ? '' : need('reason', t('Raison'), 255);
        $p = Access::property((int) $m['property_id']);
        Db::tx(static function () use ($m, $id, $yes, $reason, $p): void {
            $key = null;
            $to = (int) setting('remit_account_id');
            // Validé : l'argent passe du compte de l'intendant au compte d'ANTA, sans changer le résultat.
            if ($yes && $m['from_account_id'] && $to && $m['amount'] > 0 && Db::val('SELECT country FROM money_accounts WHERE id=?', [$to]) === $p['country']) {
                $key = bin2hex(random_bytes(8));
                foreach ([[(int) $m['from_account_id'], 'out', $p['id']], [$to, 'in', Db::val('SELECT property_id FROM money_accounts WHERE id=?', [$to])]] as [$a, $dir, $prop]) {
                    Db::insert('entries', ['property_id' => $prop, 'country' => $p['country'], 'on_date' => $m['paid_on'], 'direction' => $dir, 'category' => 'transfer',
                        'label' => t('Versement des loyers de %s, %s', $p['name'], fmonth($m['period'])), 'reference' => $m['reference'], 'amount' => $m['amount'], 'account_id' => $a, 'transfer_key' => $key, 'created_by' => Auth::id()]);
                }
            }
            Db::update('remittances', $id, ['status' => $yes ? 'approved' : 'rejected', 'reason' => $reason, 'reviewed_by' => Auth::id(), 'reviewed_at' => now(), 'transfer_key' => $key]);
            Audit::log($yes ? 'remittance.approve' : 'remittance.reject', 'remittance', $id, ['amount' => $m['amount']]);
        });
        Notify::user((int) $m['created_by'], $yes ? 'Versement validé : %s' : 'Versement refusé : %s', [$yes ? $p['name'] : $p['name'] . ' · ' . $reason], '/versements', true);
        redirect('/versements', $yes ? t('Versement validé. Les demandes de dépenses sont ouvertes pour ce bien.') : t('Versement refusé. La personne est prévenue.'));
    }
    /** Où verser : texte affiché à l'intendant et compte d'arrivée dans la comptabilité. */
    public static function settings(): void
    {
        $to = input_int('remit_account_id');
        if ($to) Ledger::account($to);
        setting('remit_info', input('remit_info', 500));
        setting('remit_account_id', $to ? (string) $to : '');
        redirect('/versements', t('Les informations du compte ANTA sont enregistrées.'));
    }
}
