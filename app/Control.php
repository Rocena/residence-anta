<?php
declare(strict_types=1);

/**
 * Contrôle de l'argent : versement des loyers avant le 15, dépenses mensuelles,
 * signaux pour l'administration (doublon, coût inhabituel, budget dépassé) et relances automatiques.
 */
final class Control
{
    public const DEADLINE = 15;
    /** Coût jugé inhabituel au-delà de la médiane des cas comparables × ce facteur. */
    private const COSTLY = 1.3;

    public static function period(): string { return date('Y-m-01'); }

    // ── Versement du 15 ────────────────────────────────────────────────────
    /** Un bien est concerné dès qu'il a au moins un bail en cours. */
    public static function hasLeases(int $propertyId): bool
    {
        return (bool) Db::val('SELECT 1 FROM leases l JOIN units un ON un.id=l.unit_id WHERE un.property_id=? AND l.left_on IS NULL LIMIT 1', [$propertyId]);
    }
    /** Dernier versement du mois pour un bien (validé de préférence). */
    public static function remittance(int $propertyId, ?string $period = null): ?array
    {
        return Db::one("SELECT * FROM remittances WHERE property_id=? AND period=? AND status<>'rejected' ORDER BY status='approved' DESC, id DESC LIMIT 1", [$propertyId, $period ?? self::period()]);
    }
    /** État du versement du mois : done, pending, missing, late, none (aucun bail). */
    public static function remitState(int $propertyId): string
    {
        if (!self::hasLeases($propertyId)) return 'none';
        $r = self::remittance($propertyId);
        if ($r) return $r['status'] === 'approved' ? 'done' : 'pending';
        return (int) date('j') > self::DEADLINE ? 'late' : 'missing';
    }
    /** Loyers encaissés (paiements confirmés) depuis le début du mois : le montant proposé. */
    public static function collected(int $propertyId): int
    {
        return (int) Db::val("SELECT COALESCE(SUM(y.amount),0) FROM payments y JOIN leases l ON l.id=y.lease_id JOIN units un ON un.id=l.unit_id
            WHERE un.property_id=? AND y.status='confirmed' AND y.paid_on BETWEEN ? AND ?", [$propertyId, self::period(), date('Y-m-d')]);
    }
    /** Une demande de dépense ordinaire attend le versement validé du mois, sauf urgence. */
    public static function canSpend(int $propertyId): bool
    {
        return in_array(self::remitState($propertyId), ['done', 'none'], true);
    }

    // ── Signaux sur une dépense ────────────────────────────────────────────
    /** Codes : duplicate:ID, costly:POURCENT, over_budget, urgent. */
    public static function expenseFlags(array $x, array $p): array
    {
        $flags = [];
        if (!empty($x['is_urgent'])) $flags[] = 'urgent';
        // Même bien, même montant, à moins de 60 jours, et même bénéficiaire ou objet presque identique.
        $from = date('Y-m-d', strtotime($x['spent_on'] . ' -60 days'));
        $to = date('Y-m-d', strtotime($x['spent_on'] . ' +60 days'));
        foreach (Db::all("SELECT id, label, payee FROM expenses WHERE property_id=? AND amount=? AND status<>'rejected' AND spent_on BETWEEN ? AND ? AND id<>? AND recurring_id IS NULL",
            [$p['id'], $x['amount'], $from, $to, $x['id'] ?? 0]) as $o) {
            similar_text(mb_strtolower($o['label']), mb_strtolower($x['label']), $pct);
            if ($pct >= 75 || ($x['payee'] !== '' && mb_strtolower($o['payee']) === mb_strtolower($x['payee']))) { $flags[] = 'duplicate:' . $o['id']; break; }
        }
        // Comparé aux dépenses de la même catégorie, dans la même devise, sur deux ans.
        $countries = array_filter(Countries::codes(), static fn($c) => Ledger::currency($c) === Ledger::currency($p['country']));
        $past = array_map('intval', Db::col('SELECT x.amount FROM expenses x JOIN properties pr ON pr.id=x.property_id WHERE x.category=? AND x.status IN (\'approved\',\'paid\') AND x.recurring_id IS NULL
            AND x.spent_on >= ? AND x.id<>? AND pr.country IN (' . implode(',', array_fill(0, count($countries), '?')) . ')', [$x['category'], date('Y-m-d', strtotime('-2 years')), $x['id'] ?? 0, ...$countries]));
        $median = self::median($past);
        if (count($past) >= 3 && $median > 0 && $x['amount'] > $median * self::COSTLY) $flags[] = 'costly:' . (int) round(($x['amount'] / $median - 1) * 100);
        if (!empty($x['project_id'])) {
            $budget = (int) Db::val('SELECT budget FROM projects WHERE id=?', [$x['project_id']]);
            $spent = (int) Db::val("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE project_id=? AND status<>'rejected' AND id<>?", [$x['project_id'], $x['id'] ?? 0]);
            if ($budget > 0 && $spent + $x['amount'] > $budget) $flags[] = 'over_budget';
        }
        return $flags;
    }
    /** Un chantier plus cher que les chantiers précédents (même devise). */
    public static function projectFlags(int $budget, array $p, int $projectId = 0): array
    {
        if ($budget <= 0) return [];
        $countries = array_filter(Countries::codes(), static fn($c) => Ledger::currency($c) === Ledger::currency($p['country']));
        $past = array_map('intval', Db::col('SELECT j.budget FROM projects j JOIN properties pr ON pr.id=j.property_id WHERE j.budget>0 AND j.id<>? AND pr.country IN (' . implode(',', array_fill(0, count($countries), '?')) . ')', [$projectId, ...$countries]));
        $median = self::median($past);
        return count($past) >= 3 && $median > 0 && $budget > $median * self::COSTLY ? ['costly:' . (int) round(($budget / $median - 1) * 100)] : [];
    }
    private static function median(array $v): float
    {
        if (!$v) return 0;
        sort($v);
        $n = count($v);
        return $n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
    }
    /** Textes lisibles des signaux, pour l'administration. */
    public static function describe(string $flags): array
    {
        $out = [];
        foreach (array_filter(explode(',', $flags)) as $f) {
            [$k, $v] = array_pad(explode(':', $f, 2), 2, '');
            $out[$k] = match ($k) {
                'duplicate' => t('Doublon possible d’une autre dépense'),
                'costly' => t('%d %% plus cher que d’habitude', (int) $v),
                'over_budget' => t('Dépasse le budget du chantier'),
                'urgent' => t('Urgence, avant le versement du mois'),
                default => $k,
            };
        }
        return $out;
    }
    /** Prévient les administrateurs et le propriétaire du bien d'un signal. */
    public static function alert(int $propertyId, array $flags, string $what, string $url): void
    {
        $serious = array_filter($flags, static fn($f) => $f !== 'urgent');
        if (!$serious) return;
        $text = implode(' · ', self::describe(implode(',', $serious)));
        foreach (Access::staffOf($propertyId, 'expenses.approve') as $u) Notify::user((int) $u['id'], 'À contrôler : %s (%s)', [$what, $text], $url, true);
    }

    // ── Chaque jour ────────────────────────────────────────────────────────
    /** Crée les demandes de dépenses mensuelles du mois, au jour prévu. */
    public static function recurring(): void
    {
        $period = self::period();
        foreach (Db::all('SELECT * FROM recurring_expenses WHERE is_active=1 AND (last_period IS NULL OR last_period < ?) AND day <= ?', [$period, (int) date('j')]) as $r) {
            Db::tx(static function () use ($r, $period): void {
                if (!Db::q('UPDATE recurring_expenses SET last_period=? WHERE id=? AND (last_period IS NULL OR last_period < ?)', [$period, $r['id'], $period])->rowCount()) return;
                $day = min((int) $r['day'], (int) date('t'));
                $id = Db::insert('expenses', ['property_id' => $r['property_id'], 'recurring_id' => $r['id'], 'label' => $r['label'], 'category' => $r['category'], 'payee' => $r['payee'],
                    'amount' => $r['amount'], 'spent_on' => date('Y-m-') . sprintf('%02d', $day), 'created_by' => $r['created_by']]);
                Audit::log('expense.recurring', 'expense', $id, ['amount' => $r['amount']]);
                Notify::staff((int) $r['property_id'], 'expenses.approve', 'Dépense mensuelle à approuver : %s', [$r['label']], '/depenses?etat=pending', true);
            });
        }
    }
    /** Rappel au responsable les 10, 13 et 15 ; retard signalé à l'administration le 16. */
    public static function remindRemittance(): void
    {
        $day = (int) date('j');
        if (!in_array($day, [10, 13, self::DEADLINE, self::DEADLINE + 1], true)) return;
        foreach (Db::all('SELECT * FROM properties WHERE archived_at IS NULL') as $p) {
            if (!self::hasLeases((int) $p['id']) || self::remittance((int) $p['id'])) continue;
            if ($day <= self::DEADLINE) Notify::staff((int) $p['id'], 'remit.send', 'Versement des loyers à faire avant le 15 : %s', [$p['name']], '/versements', true);
            else Notify::staff((int) $p['id'], 'expenses.approve', 'Versement du 15 non fait : %s', [$p['name']], '/versements', true);
        }
    }
    /** Relances automatiques aux locataires : 3 jours avant l'échéance, puis 3 et 10 jours après.
     *  Un jour sans visite ne fait perdre aucun rappel. Rien si un paiement déclaré attend d'être vérifié. */
    public static function remindTenants(): void
    {
        if (setting('auto_reminders') === '0') return;
        $today = date('Y-m-d');
        $day = static fn(int $n): string => date('Y-m-d', strtotime("$n days"));
        $since = static fn(int $n): string => "(r.auto_reminded IS NULL OR r.auto_reminded < DATE_ADD(r.due_date, INTERVAL $n DAY))";
        $rows = Rent::query(Rent::PAID . ' < r.amount AND ((r.due_date > ? AND r.due_date <= ? AND ' . $since(-3) . ') OR (r.due_date > ? AND r.due_date <= ? AND ' . $since(3) . ') OR (r.due_date > ? AND r.due_date <= ? AND ' . $since(10) . '))',
            [$today, $day(3), $day(-10), $day(-3), $day(-20), $day(-10)], 'ORDER BY r.due_date', false);
        foreach ($rows as $r) {
            if ($r['pending']) continue;
            $before = $r['due_date'] > $today;
            if ($r['tenant_user']) Notify::user((int) $r['tenant_user'], $before ? 'Votre loyer arrive à échéance le %s.' : 'Rappel : un loyer est en retard.', $before ? [fdate($r['due_date'])] : [], '/espace/loyer');
            $locale = $r['tenant_user'] ? (string) Db::val('SELECT locale FROM users WHERE id=?', [$r['tenant_user']]) : Countries::get($r['country'])['locale'];
            if ($r['email']) in_locale($locale, static fn() => Notify::mail($r['email'], $before ? t('Votre loyer arrive à échéance') : t('Rappel de loyer'), $before
                ? t('Bonjour %s. Votre loyer de %s pour le logement %s est à régler avant le %s. Après paiement, déclarez-le depuis votre espace ANTA immo. Merci.', $r['tenant'], money($r['amount'] - (int) $r['paid'], $r['country']), $r['label'], fdate($r['due_date']))
                : RentsController::reminderText([$r])));
            Db::update('rents', (int) $r['id'], ['auto_reminded' => $today]);
        }
    }
    /** Ce qui attend depuis trop longtemps est rappelé aux bonnes personnes, sans répéter le même rappel chaque jour. */
    public static function followUps(): void
    {
        if (setting('auto_followups') === '0') return;
        $ago = static fn(int $n): string => date('Y-m-d H:i:s', time() - $n * 86400);
        foreach (Db::all("SELECT DISTINCT p.id, p.name FROM payments y JOIN leases l ON l.id=y.lease_id JOIN units un ON un.id=l.unit_id JOIN properties p ON p.id=un.property_id WHERE y.status='pending' AND y.created_at < ?", [$ago(2)]) as $p)
            Notify::nudge((int) $p['id'], 'rents.collect', 3, 'Paiement en attente depuis plus de 2 jours : %s', [$p['name']], '/loyers/a-verifier');
        foreach (Db::all("SELECT id, property_id, title, is_urgent FROM requests WHERE status='new' AND created_at < IF(is_urgent=1, ?, ?)", [$ago(1), $ago(3)]) as $q)
            Notify::nudge((int) $q['property_id'], 'requests.edit', $q['is_urgent'] ? 1 : 3, 'Demande toujours sans réponse : %s', [$q['title']], '/demandes/' . $q['id'], (bool) $q['is_urgent']);
        foreach (Db::all("SELECT property_id, label FROM expenses WHERE status='pending' AND created_at < ?", [$ago(3)]) as $x)
            Notify::nudge((int) $x['property_id'], 'expenses.approve', 7, 'Dépense toujours à approuver : %s', [$x['label']], '/depenses?etat=pending');
        foreach (Db::all('SELECT l.id, l.end_date, un.property_id, t.name FROM leases l JOIN tenants t ON t.id=l.tenant_id JOIN units un ON un.id=l.unit_id WHERE l.left_on IS NULL AND l.end_date BETWEEN ? AND ?', [date('Y-m-d'), date('Y-m-d', strtotime('+60 days'))]) as $l)
            Notify::nudge((int) $l['property_id'], 'tenants.edit', 90, 'Fin de bail bientôt : %s, le %s', [$l['name'], fdate($l['end_date'])], '/baux/' . $l['id'], true);
    }
    /** Le point de la semaine, par e-mail aux administrateurs, le lundi (ou au premier passage avant jeudi). */
    public static function weekly(): void
    {
        $week = date('o-W');
        if (setting('auto_weekly') === '0' || (int) date('N') > 3 || setting('last_weekly') === $week) return;
        setting('last_weekly', $week);
        $from = date('Y-m-d H:i:s', strtotime('-7 days'));
        $in = [];
        foreach (Db::all("SELECT p.country, SUM(y.amount) AS total FROM payments y JOIN leases l ON l.id=y.lease_id JOIN units un ON un.id=l.unit_id JOIN properties p ON p.id=un.property_id WHERE y.status='confirmed' AND y.reviewed_at >= ? GROUP BY p.country", [$from]) as $r) {
            $k = Countries::get($r['country'])['symbol'];
            $in[$k] = ['country' => $r['country'], 'total' => ($in[$k]['total'] ?? 0) + (int) $r['total']];
        }
        $late = count(array_unique(array_column(Rent::query('r.due_date < ? AND ' . Rent::PAID . ' < r.amount', [date('Y-m-d')], '', false), 'lease_id')));
        $wait = (int) Db::val("SELECT COUNT(*) FROM payments WHERE status='pending'");
        $open = (int) Db::val("SELECT COUNT(*) FROM requests WHERE status<>'resolved'");
        foreach (Db::all("SELECT name, email, locale FROM users WHERE role='admin' AND is_active=1 AND mail_alerts=1 AND email IS NOT NULL AND email<>''") as $u) {
            in_locale($u['locale'] ?: 'fr', static fn() => Notify::mail($u['email'], t('Votre semaine en bref'), t('Bonjour %s', explode(' ', $u['name'])[0]) . ",\n\n" . implode("\n", [
                '- ' . t('Loyers reçus en 7 jours : %s', $in ? implode(' + ', array_map(static fn($x) => money($x['total'], $x['country']), $in)) : t('aucun')),
                '- ' . t('Paiements à vérifier : %d', $wait),
                '- ' . t('Locataires en retard : %d', $late),
                '- ' . t('Demandes en cours : %d', $open),
            ]) . "\n\n" . t('Pour voir le détail : %s', url('/aujourdhui')) . "\n\n" . t('Vous pouvez arrêter cet e-mail dans les Réglages.')));
        }
    }
}
