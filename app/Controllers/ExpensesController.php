<?php
declare(strict_types=1);

final class ExpensesController
{
    public static function index(): void
    {
        $state = in_array(get_str('etat'), ['pending', 'approved', 'paid'], true) ? get_str('etat') : 'all';
        $where = $state === 'all' ? '1=1' : "x.status='$state'";
        // Sans accès aux comptes, chacun voit seulement ses propres demandes.
        if (!Access::can('expenses.view')) $where .= ' AND x.created_by=' . Auth::id();
        $props = Access::properties();
        // Depuis un chantier : le formulaire s'ouvre déjà rempli.
        $from = null;
        if ($jid = (int) get_str('chantier')) {
            $from = Db::one('SELECT j.id, j.title, j.budget, j.property_id, p.country, (SELECT COALESCE(SUM(amount),0) FROM expenses x WHERE x.project_id=j.id AND x.status<>\'rejected\') AS used
                FROM projects j JOIN properties p ON p.id=j.property_id WHERE j.id=? AND ' . Access::scope('p.id'), [$jid]);
        }
        $blocked = array_values(array_filter($props, static fn($p) => !Control::canSpend((int) $p['id'])));
        page('expenses/index', t('Dépenses'), ['state' => $state, 'props' => $props, 'from' => $from, 'blocked' => $blocked,
            'projects' => Db::all("SELECT j.id, j.title, p.name AS property FROM projects j JOIN properties p ON p.id=j.property_id WHERE j.status<>'done' AND " . Access::scope('p.id') . ' ORDER BY p.name, j.title'),
            'rows' => Db::all("SELECT x.*, p.name AS property, p.country, u.name AS author, j.title AS project, f.original_name FROM expenses x JOIN properties p ON p.id=x.property_id JOIN users u ON u.id=x.created_by
                LEFT JOIN projects j ON j.id=x.project_id LEFT JOIN files f ON f.id=x.file_id WHERE $where AND " . Access::scope('p.id') . " ORDER BY FIELD(x.status,'pending','approved','paid','rejected'), x.spent_on DESC LIMIT 300")]);
    }
    public static function create(): void
    {
        $projectId = input_int('project_id') ?: null;
        $p = Access::property(input_int('property_id'));
        if ($projectId && !Db::val('SELECT 1 FROM projects WHERE id=? AND property_id=?', [$projectId, $p['id']])) throw new UserError(t('Ce chantier ne concerne pas le bien choisi.'));
        $label = need('label', t('Objet'), 150);
        $data = ['property_id' => $p['id'], 'project_id' => $projectId, 'label' => $label, 'category' => pick('category', array_keys(labels('expense_category'))), 'payee' => input('payee', 120),
            'amount' => parse_money(need('amount', t('Montant')), $p['country']), 'spent_on' => input_date('spent_on', t('Date')), 'created_by' => Auth::id()];
        if ($data['amount'] <= 0) throw new UserError(t('Le montant doit être supérieur à zéro.'));
        // Pas de demande avant le premier versement du mois sur le compte d'ANTA, sauf urgence justifiée.
        if (!Control::canSpend((int) $p['id'])) {
            if (input('is_urgent') !== '1') throw new UserError(t('Le versement des loyers de %s sur le compte d’ANTA n’est pas encore validé. Seule une urgence peut être demandée avant.', $p['name']));
            $data['is_urgent'] = 1;
            $data['urgent_reason'] = need('urgent_reason', t('Pourquoi c’est urgent'), 255);
        }
        $flags = Control::expenseFlags($data, $p);
        if (in_array('duplicate', array_map(static fn($f) => explode(':', $f)[0], $flags), true) && input('same_ok') !== '1')
            throw new UserError(t('Une dépense du même montant existe déjà pour ce bien ces deux derniers mois. Vérifiez la liste. Si ce n’est pas un doublon, cochez « Ce n’est pas un doublon » et envoyez à nouveau.'));
        $data['flags'] = implode(',', $flags);
        $id = Db::tx(static function () use ($data, $p): int {
            $id = Db::insert('expenses', $data + ['file_id' => Files::store('file', 'expense', $p['id'], null, false)]);
            Audit::log('expense.create', 'expense', $id, ['amount' => $data['amount'], 'flags' => $data['flags']]);
            return $id;
        });
        Notify::staff($p['id'], 'expenses.approve', !empty($data['is_urgent']) ? 'Dépense urgente à approuver : %s' : 'Dépense à approuver : %s', [$label], '/depenses?etat=pending', true);
        Control::alert((int) $p['id'], $flags, $label, '/depenses?etat=pending');
        redirect('/depenses', t('La dépense est envoyée pour approbation.'));
    }

    // ── Dépenses mensuelles (gardiennage, électricité des parties communes…) ──
    public static function recurringIndex(): void
    {
        page('expenses/recurring', t('Dépenses mensuelles'), ['props' => Access::properties(),
            'rows' => Db::all('SELECT r.*, p.name AS property, p.country FROM recurring_expenses r JOIN properties p ON p.id=r.property_id WHERE ' . Access::scope('p.id') . ' ORDER BY r.is_active DESC, p.name, r.label')]);
    }
    public static function recurringSave(?int $id = null): void
    {
        $old = null;
        if ($id) {
            $old = Db::one('SELECT * FROM recurring_expenses WHERE id=?', [$id]);
            if (!$old || !Access::seesProperty((int) $old['property_id'])) abort(404);
        }
        $p = Access::property($old ? (int) $old['property_id'] : input_int('property_id'));
        $data = ['label' => need('label', t('Objet'), 150), 'category' => pick('category', array_keys(labels('expense_category'))), 'payee' => input('payee', 120),
            'amount' => parse_money(need('amount', t('Montant')), $p['country']), 'day' => max(1, min(28, input_int('day') ?: 1)), 'is_active' => $old && input('is_active') !== '1' ? 0 : 1];
        if ($data['amount'] <= 0) throw new UserError(t('Le montant doit être supérieur à zéro.'));
        if ($old) {
            Db::update('recurring_expenses', $id, $data + ['updated_at' => now()]);
            Audit::log('recurring.update', 'recurring', $id, ['from' => (int) $old['amount'], 'to' => $data['amount']]);
            // Tout changement de montant est signalé aux administrateurs.
            if ((int) $old['amount'] !== $data['amount']) foreach (Db::all("SELECT id FROM users WHERE role='admin' AND is_active=1") as $u)
                Notify::user((int) $u['id'], 'Montant mensuel modifié par %s : %s, %s → %s', [Auth::user()['name'], $data['label'], money((int) $old['amount'], $p['country']), money($data['amount'], $p['country'])], '/depenses/mensuelles', true);
        } else {
            $id = Db::insert('recurring_expenses', $data + ['property_id' => $p['id'], 'created_by' => Auth::id(), 'last_period' => input('start') === 'next' ? Control::period() : null]);
            Audit::log('recurring.create', 'recurring', $id, ['amount' => $data['amount']]);
            Control::recurring();
        }
        redirect('/depenses/mensuelles', t('La dépense mensuelle est enregistrée.'));
    }
    private static function find(int $id): array
    {
        $x = Db::one('SELECT * FROM expenses WHERE id=?', [$id]);
        if (!$x || !Access::seesProperty($x['property_id'])) abort(404);
        return $x;
    }
    public static function decide(int $id): void
    {
        $x = self::find($id);
        // Règle des quatre yeux : l'argent demandé par une personne est approuvé par une autre.
        if ($x['created_by'] === Auth::id() && count(Access::staffOf($x['property_id'], 'expenses.approve')) > 1) throw new UserError(t('Une autre personne doit approuver votre propre dépense.'));
        $yes = pick('decision', ['yes', 'no']) === 'yes';
        $reason = $yes ? '' : need('reason', t('Raison'), 255);
        $n = Db::q("UPDATE expenses SET status=?, reason=?, approved_by=? WHERE id=? AND status='pending'", [$yes ? 'approved' : 'rejected', $reason, Auth::id(), $id])->rowCount();
        if (!$n) throw new UserError(t('Cette dépense a déjà été traitée.'));
        Audit::log($yes ? 'expense.approve' : 'expense.reject', 'expense', $id, ['amount' => $x['amount']]);
        Notify::user($x['created_by'], $yes ? 'Dépense approuvée : %s' : 'Dépense refusée : %s', [$x['label']], '/depenses', true);
        redirect('/depenses', $yes ? t('Dépense approuvée.') : t('Dépense refusée.'));
    }
    public static function pay(int $id): void
    {
        $x = self::find($id);
        $p = Access::property((int) $x['property_id']);
        Ledger::guard((int) $p['id'], $x['spent_on']);
        $accountId = input_int('account_id') ?: Ledger::defaultAccount((int) $p['id'], $p['country']);
        if ($accountId && Ledger::account($accountId)['country'] !== $p['country']) throw new UserError(t('Ce compte est dans une autre devise.'));
        if (!Db::q("UPDATE expenses SET status='paid', account_id=? WHERE id=? AND status='approved'", [$accountId, $id])->rowCount()) throw new UserError(t('Cette dépense doit d’abord être approuvée.'));
        Audit::log('expense.pay', 'expense', $id, ['amount' => $x['amount']]);
        redirect('/depenses', t('La dépense est marquée comme payée.'));
    }
}
