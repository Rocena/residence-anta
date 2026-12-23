<?php
declare(strict_types=1);

final class RentsController
{
    public static function index(): void
    {
        $state = in_array(get_str('etat'), ['late', 'due', 'paid'], true) ? get_str('etat') : 'all';
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', get_str('mois')) ? get_str('mois') . '-01' : date('Y-m-01');
        $propertyId = (int) get_str('bien');
        $filter = $propertyId ? ' AND p.id=' . $propertyId : '';
        // Les retards se regardent tous mois confondus ; le reste, mois par mois.
        $rows = $state === 'late'
            ? array_values(array_filter(Rent::late(), static fn($r) => !$propertyId || $r['property_id'] === $propertyId))
            : Rent::query('r.period=?' . $filter, [$month], 'ORDER BY p.name, LENGTH(un.label), un.label');
        if ($state === 'paid') $rows = array_values(array_filter($rows, static fn($r) => Rent::status($r) === 'paid'));
        if ($state === 'due') $rows = array_values(array_filter($rows, static fn($r) => Rent::status($r) !== 'paid'));
        $pending = (int) Db::val("SELECT COUNT(*) FROM payments y JOIN leases l ON l.id=y.lease_id JOIN units un ON un.id=l.unit_id WHERE y.status='pending' AND " . Access::scope('un.property_id'));
        page('rents/index', t('Loyers'), compact('rows', 'state', 'month', 'propertyId', 'pending') + ['props' => Access::properties()]);
    }

    public static function review(): void
    {
        $rows = Db::all("SELECT y.*, t.name AS tenant, un.label, p.name AS property, p.country, f.original_name, f.mime FROM payments y
            JOIN leases l ON l.id=y.lease_id JOIN tenants t ON t.id=l.tenant_id JOIN units un ON un.id=l.unit_id JOIN properties p ON p.id=un.property_id LEFT JOIN files f ON f.id=y.file_id
            WHERE y.status='pending' AND " . Access::scope('p.id') . ' ORDER BY y.id');
        foreach ($rows as &$r) $r['balance'] = Rent::balance($r['lease_id']);
        page('rents/review', t('Paiements à vérifier'), ['rows' => $rows]);
    }

    /** Champs communs au gestionnaire et au locataire. */
    public static function readPayment(array $lease): array
    {
        $amount = parse_money(need('amount', t('Montant')), $lease['country']);
        if ($amount <= 0) throw new UserError(t('Le montant doit être supérieur à zéro.'));
        $on = input_date('paid_on', t('Date du paiement'));
        if ($on > date('Y-m-d')) throw new UserError(t('La date du paiement ne peut pas être dans le futur.'));
        return ['lease_id' => $lease['id'], 'amount' => $amount, 'method' => pick('method', Rent::METHODS), 'paid_on' => $on, 'external_ref' => input('external_ref', 80), 'created_by' => Auth::id()];
    }

    public static function record(int $leaseId): void
    {
        $l = Rent::lease($leaseId);
        $data = self::readPayment($l);
        $receipt = Db::tx(static function () use ($data, $l): array {
            $data['file_id'] = Files::store('proof', 'payment', $l['property_id'], $l['tenant_id'], true);
            return Rent::confirm(Db::insert('payments', $data));
        });
        self::tellTenant($l, $receipt);
        redirect("/baux/$leaseId", t('Paiement enregistré. La quittance %s est prête.', $receipt['number']));
    }

    private static function payment(int $id): array
    {
        $y = Db::one('SELECT * FROM payments WHERE id=?', [$id]) ?? abort(404);
        return [$y, Rent::lease($y['lease_id'])];
    }
    private static function tellTenant(array $l, array $receipt): void
    {
        if (!$l['user_id']) return;
        Notify::user($l['user_id'], 'Votre paiement est confirmé. Quittance %s.', [$receipt['number']], '/quittances/' . $receipt['id']);
        $u = Db::one('SELECT email, locale FROM users WHERE id=?', [$l['user_id']]);
        in_locale($u['locale'], static fn() => Notify::mail($u['email'], t('Votre paiement est confirmé'), t('Bonjour %s. Votre paiement est confirmé. Votre quittance est ici : %s', $l['tenant'], url('/quittances/' . $receipt['id']))));
    }

    public static function confirm(int $id): void
    {
        [$y, $l] = self::payment($id);
        if ($y['created_by'] === Auth::id()) throw new UserError(t('Vous ne pouvez pas confirmer un paiement que vous avez déclaré vous-même.'));
        $receipt = Rent::confirm($id);
        self::tellTenant($l, $receipt);
        redirect('/loyers/a-verifier', t('Paiement confirmé. La quittance %s est envoyée.', $receipt['number']));
    }
    public static function reject(int $id): void
    {
        [, $l] = self::payment($id);
        $reason = need('reason', t('Raison'), 255);
        $n = Db::q("UPDATE payments SET status='rejected', reason=?, reviewed_by=?, reviewed_at=? WHERE id=? AND status='pending'", [$reason, Auth::id(), now(), $id])->rowCount();
        if (!$n) throw new UserError(t('Ce paiement a déjà été traité.'));
        Audit::log('payment.reject', 'payment', $id, ['reason' => $reason]);
        Notify::user($l['user_id'], 'Votre paiement n’a pas pu être confirmé : %s', [$reason], '/espace/loyer', true);
        redirect('/loyers/a-verifier', t('Le locataire est prévenu.'), 'info');
    }
    public static function void(int $id): void
    {
        [, $l] = self::payment($id);
        $reason = need('reason', t('Raison'), 255);
        Rent::cancel($id, $reason);
        Notify::user($l['user_id'], 'Un paiement a été annulé : %s', [$reason], '/espace/loyer', true);
        redirect('/baux/' . $l['id'], t('Le paiement est annulé et sa quittance n’est plus valable.'), 'info');
    }

    /** Corrige une échéance (mois incomplet, remise accordée) tant qu'elle n'est pas réglée. */
    public static function adjust(int $id): void
    {
        $r = Rent::query('r.id=?', [$id])[0] ?? abort(404);
        $amount = parse_money(need('amount', t('Montant')), $r['country']);
        Db::tx(static function () use ($r, $id, $amount): void {
            Db::one('SELECT id FROM leases WHERE id=? FOR UPDATE', [$r['lease_id']]);
            $paid = (int) Db::val('SELECT COALESCE(SUM(amount),0) FROM allocations WHERE rent_id=?', [$id]);
            if ($paid > 0) throw new UserError(t('Ce mois est déjà payé, en tout ou en partie. Annulez d’abord le paiement.'));
            Db::update('rents', $id, ['amount' => $amount]);
            Audit::log('rent.adjust', 'rent', $id, ['avant' => $r['amount'], 'apres' => $amount]);
        });
        redirect('/baux/' . $r['lease_id'], t('Le montant de %s est corrigé.', fmonth($r['period'])));
    }

    /** Relance tous les retards visibles en une fois, sans répéter avant trois jours. */
    public static function remind(): void
    {
        $sent = 0;
        $by = [];
        foreach (Rent::late() as $r) {
            if ($r['reminded_at'] && $r['reminded_at'] > date('Y-m-d H:i:s', strtotime('-3 days'))) continue;
            $by[$r['lease_id']][] = $r;
        }
        foreach ($by as $rows) {
            $r = $rows[0];
            $locale = $r['tenant_user'] ? Db::val('SELECT locale FROM users WHERE id=?', [$r['tenant_user']]) : Countries::get($r['country'])['locale'];
            $mailed = in_locale($locale, static fn() => Notify::mail($r['email'], t('Rappel de loyer'), self::reminderText($rows)));
            if ($r['tenant_user']) Notify::user($r['tenant_user'], 'Rappel : un loyer est en retard.', [], '/espace/loyer');
            if (!$mailed && !$r['tenant_user']) continue;
            foreach ($rows as $x) Db::update('rents', $x['id'], ['reminded_at' => now()]);
            $sent++;
        }
        Audit::log('rent.remind', '', null, ['locataires' => $sent]);
        redirect('/loyers?etat=late', $sent === 0 ? t('Aucune relance à envoyer : elles datent de moins de trois jours, ou il manque un e-mail.') : ($sent === 1 ? t('1 locataire relancé.') : t('%d locataires relancés.', $sent)), $sent ? 'ok' : 'info');
    }
    /** Recouvrement : qui doit quoi, depuis quand, et l'étape suivante conseillée. */
    public static function recovery(): void
    {
        $today = date('Y-m-d');
        $by = [];
        foreach (Rent::late() as $r) {
            $k = $r['lease_id'];
            $days = (int) ((strtotime($today) - strtotime($r['due_date'])) / 86400);
            $by[$k] ??= $r + ['due' => 0, 'months' => [], 'days' => 0];
            $by[$k]['due'] += $r['amount'] - (int) $r['paid'];
            $by[$k]['months'][] = $r;
            $by[$k]['days'] = max($by[$k]['days'], $days);
            $by[$k]['last'] = max($by[$k]['last'] ?? '', (string) $r['reminded_at'], (string) $r['auto_reminded']);
        }
        $cases = array_values($by);
        usort($cases, static fn($a, $b) => $b['days'] <=> $a['days'] ?: $b['due'] <=> $a['due']);
        // Taux du mois et ancienneté, par devise : jamais d'addition entre devises.
        $cur = [];
        foreach (Rent::query('r.period = ?', [date('Y-m-01')], '') as $r) {
            $c = Ledger::currency($r['country']);
            $cur[$c] ??= ['country' => $r['country'], 'due' => 0, 'paid' => 0, 'arrears' => 0, 'aging' => [0, 0, 0, 0]];
            $cur[$c]['due'] += $r['amount'];
            $cur[$c]['paid'] += min((int) $r['paid'], (int) $r['amount']);
        }
        foreach ($cases as $x) foreach ($x['months'] as $r) {
            $c = Ledger::currency($r['country']);
            $cur[$c] ??= ['country' => $r['country'], 'due' => 0, 'paid' => 0, 'arrears' => 0, 'aging' => [0, 0, 0, 0]];
            $d = (int) ((strtotime($today) - strtotime($r['due_date'])) / 86400);
            $cur[$c]['arrears'] += $r['amount'] - (int) $r['paid'];
            $cur[$c]['aging'][$d <= 30 ? 0 : ($d <= 60 ? 1 : ($d <= 90 ? 2 : 3))] += $r['amount'] - (int) $r['paid'];
        }
        page('rents/recovery', t('Recouvrement'), ['cases' => $cases, 'cur' => $cur]);
    }
    public static function autoReminders(): void
    {
        setting('auto_reminders', input('on') === '1' ? '1' : '0');
        Audit::log('settings.auto_reminders', 'settings', null, ['on' => input('on')]);
        redirect('/loyers/recouvrement', input('on') === '1' ? t('Les rappels automatiques sont activés.') : t('Les rappels automatiques sont arrêtés.'));
    }
    /** Étape conseillée selon l'ancienneté du retard. */
    public static function nextStep(int $days): array
    {
        return match (true) {
            $days <= 7 => ['remind', t('Rappel amical par WhatsApp')],
            $days <= 30 => ['call', t('Appeler et proposer une date')],
            $days <= 60 => ['plan', t('Proposer un échéancier écrit')],
            default => ['notice', t('Envoyer une mise en demeure')],
        };
    }
    public static function reminderText(array $rows): string
    {
        $r = $rows[0];
        $due = array_sum(array_map(static fn($x) => $x['amount'] - (int) $x['paid'], $rows));
        return t('Bonjour %s. Sauf erreur de notre part, il reste %s à régler pour le logement %s (%s). Si vous venez de payer, envoyez simplement la preuve depuis votre espace ANTA immo. Merci.',
            $r['tenant'], money($due, $r['country']), $r['label'], implode(', ', array_map(static fn($x) => fmonth($x['period']), $rows)));
    }

    public static function receipt(int $id): void
    {
        $r = Db::one('SELECT k.*, y.lease_id FROM receipts k JOIN payments y ON y.id=k.payment_id WHERE k.id=?', [$id]) ?? abort(404);
        if (!Auth::isTenant()) Access::need('rents.view');
        Rent::lease($r['lease_id']);
        page('rents/receipt', $r['number'], ['r' => $r, 's' => json_decode($r['snapshot'], true)], 'paper');
    }
}
