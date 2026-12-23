<?php
declare(strict_types=1);

/** Comptabilité : vue d'ensemble, journal, résultat, comptes, relevé de gestion, exports. */
final class BooksController
{
    private static function properties(): array { return Access::properties(); }
    /** Biens proposés dans les listes ; « Hors bien » seulement pour qui voit tout. */
    public static function propertyOptions(bool $general = true): array
    {
        $o = array_column(self::properties(), 'name', 'id');
        return $general && Access::propertyIds() === null ? ['general' => t('Hors bien (frais généraux)')] + $o : $o;
    }

    public static function index(): void
    {
        $year = date('Y');
        page('books/index', t('Comptabilité'), [
            'accounts' => Ledger::accounts(),
            'monthly' => Ledger::monthly(date('Y-m')),
            'year' => Ledger::totals(['from' => "$year-01-01", 'to' => "$year-12-31", 'property' => '', 'category' => '', 'direction' => '', 'account' => 0, 'q' => '']),
            'props' => Ledger::byProperty("$year-01-01", "$year-12-31"),
            'recent' => Ledger::rows(['from' => '1990-01-01', 'to' => '2100-12-31', 'property' => '', 'category' => '', 'direction' => '', 'account' => 0, 'q' => ''], 1),
            'imports' => Db::val("SELECT COUNT(*) FROM imports WHERE status='draft' AND created_by=?", [Auth::id()]),
        ]);
    }
    public static function journal(): void
    {
        $f = Ledger::filters();
        $page = min(10000, max(1, (int) get_str('page') ?: 1));
        page('books/journal', t('Journal'), ['f' => $f, 'page' => $page, 'rows' => Ledger::rows($f, $page), 'totals' => Ledger::totals($f), 'props' => self::propertyOptions(), 'accounts' => Ledger::accounts(true)]);
    }
    public static function statement(): void
    {
        $year = max(2000, min((int) date('Y') + 1, (int) get_str('annee') ?: (int) date('Y')));
        $property = get_str('bien');
        if ($property !== 'general' && !ctype_digit($property)) $property = '';
        page('books/statement', t('Compte de résultat'), ['year' => $year, 'property' => $property, 'books' => Ledger::statement($year, $property), 'props' => self::propertyOptions()]);
    }
    /** Relevé de gestion pour un propriétaire : un bien, une période, prêt à imprimer. */
    public static function ownerStatement(): void
    {
        $f = Ledger::filters();
        $props = self::properties();
        if (!ctype_digit($f['property'])) $f['property'] = (string) ($props[0]['id'] ?? '');
        $p = $f['property'] !== '' ? Access::property((int) $f['property']) : null;
        $f['category'] = $f['direction'] = $f['q'] = '';
        $f['account'] = 0;
        $rows = $p ? array_reverse(Ledger::rows($f)) : [];
        page('books/owner', t('Relevé de gestion'), ['f' => $f, 'p' => $p, 'rows' => $rows, 'props' => array_column($props, 'name', 'id')], get_str('imprimer') ? 'paper' : 'app');
    }

    // ── Écritures ──────────────────────────────────────────────────────────
    /** Lit le formulaire d'écriture ; renvoie les colonnes et le bien. */
    private static function readEntry(): array
    {
        $direction = pick('direction', ['in', 'out']);
        $category = pick('category', array_keys(Ledger::categories($direction)));
        $where = input('property_id');
        $propertyId = null;
        if ($where === 'general') {
            if (Access::propertyIds() !== null) throw new UserError(t('Choisissez un bien dans la liste.'));
            $country = pick('country', Countries::codes());
        } else {
            $p = Access::property((int) $where ?: abort(400));
            $propertyId = (int) $p['id'];
            $country = $p['country'];
        }
        $amount = parse_money(need('amount', t('Montant')), $country);
        if ($amount <= 0) throw new UserError(t('Le montant doit être supérieur à zéro.'));
        $accountId = input_int('account_id') ?: null;
        if ($accountId && Ledger::account($accountId)['country'] !== $country) throw new UserError(t('Ce compte est dans une autre devise.'));
        $date = input_date('on_date', t('Date'));
        Ledger::guard($propertyId, $date);
        return ['property_id' => $propertyId, 'country' => $country, 'on_date' => $date, 'direction' => $direction, 'category' => $category, 'label' => need('label', t('Libellé')),
            'party' => input('party', 120), 'reference' => input('reference', 80), 'amount' => $amount, 'account_id' => $accountId];
    }
    public static function create(): void
    {
        $data = self::readEntry();
        $id = Db::tx(static function () use ($data): int {
            $id = Db::insert('entries', $data + ['created_by' => Auth::id(), 'file_id' => Files::store('file', 'entry', $data['property_id'], null, false)]);
            Audit::log('entry.create', 'entry', $id, ['amount' => $data['amount'], 'category' => $data['category']]);
            return $id;
        });
        redirect(back('/comptabilite/journal'), t('L’écriture est enregistrée.'));
    }
    public static function entry(string $ref): void
    {
        $row = Ledger::find($ref);
        page('books/entry', $row['label'], ['r' => $row, 'props' => self::propertyOptions(), 'accounts' => array_filter(Ledger::accounts(), static fn($a) => $a['country'] === $row['country']),
            'twin' => $row['transfer_key'] ? Db::one('SELECT e.*, a.name AS account FROM entries e LEFT JOIN money_accounts a ON a.id=e.account_id WHERE e.transfer_key=? AND e.id<>?', [$row['transfer_key'], $row['src_id']]) : null]);
    }
    public static function update(string $ref): void
    {
        $row = Ledger::find($ref);
        Ledger::guard($row['property_id'] ? (int) $row['property_id'] : null, $row['on_date']);
        if ($row['src'] !== 'e' || $row['transfer_key']) {
            // Loyer, dépense ou virement : seul le compte se change ici.
            $accountId = input_int('account_id') ?: null;
            if ($accountId && Ledger::account($accountId)['country'] !== $row['country']) throw new UserError(t('Ce compte est dans une autre devise.'));
            if ($row['transfer_key']) throw new UserError(t('Un virement se supprime puis se refait.'));
            Db::update($row['src'] === 'p' ? 'payments' : 'expenses', (int) $row['src_id'], ['account_id' => $accountId]);
        } else {
            $data = self::readEntry();
            Db::update('entries', (int) $row['src_id'], $data);
        }
        Audit::log('entry.update', 'entry', (int) $row['src_id'], ['ref' => $ref]);
        redirect("/comptabilite/ecritures/$ref", t('L’écriture est mise à jour.'));
    }
    public static function delete(string $ref): void
    {
        $row = Ledger::find($ref);
        if ($row['src'] !== 'e') throw new UserError(t('Un loyer ou une dépense s’annule depuis sa propre page.'));
        Ledger::guard($row['property_id'] ? (int) $row['property_id'] : null, $row['on_date']);
        Db::tx(static function () use ($row): void {
            $ids = $row['transfer_key'] ? Db::col('SELECT id FROM entries WHERE transfer_key=?', [$row['transfer_key']]) : [$row['src_id']];
            foreach ($ids as $id) {
                $fileId = Db::val('SELECT file_id FROM entries WHERE id=?', [$id]);
                Db::q('DELETE FROM entries WHERE id=?', [$id]);
                Files::remove($fileId ? (int) $fileId : null);
                Audit::log('entry.delete', 'entry', (int) $id, ['amount' => $row['amount'], 'label' => $row['label']]);
            }
        });
        redirect('/comptabilite/journal', t('L’écriture est supprimée.'));
    }

    // ── Comptes et virements ───────────────────────────────────────────────
    public static function accounts(): void
    {
        page('books/accounts', t('Comptes'), ['accounts' => Ledger::accounts(true), 'props' => self::propertyOptions(false)]);
    }
    private static function readAccount(): array
    {
        $where = input('property_id');
        $propertyId = $where === '' ? null : (int) Access::property((int) $where)['id'];
        if (!$propertyId && Access::propertyIds() !== null) throw new UserError(t('Choisissez un bien dans la liste.'));
        $country = $propertyId ? Access::property($propertyId)['country'] : pick('country', Countries::codes());
        $opening = input('opening') === '' ? 0 : parse_money(input('opening'), $country);
        return ['name' => need('name', t('Nom du compte'), 80), 'kind' => pick('kind', array_keys(labels('account_kind'))), 'country' => $country, 'property_id' => $propertyId, 'opening' => $opening];
    }
    public static function addAccount(): void
    {
        $data = self::readAccount();
        $id = Db::insert('money_accounts', $data + ['created_by' => Auth::id()]);
        Audit::log('account.create', 'account', $id);
        redirect('/comptabilite/comptes', t('Le compte est créé.'));
    }
    public static function updateAccount(int $id): void
    {
        $a = Ledger::account($id);
        if (input('archive') === '1') {
            Db::update('money_accounts', $id, ['archived_at' => $a['archived_at'] ? null : now()]);
            redirect('/comptabilite/comptes', $a['archived_at'] ? t('Le compte est de nouveau utilisé.') : t('Le compte est rangé. Son historique reste dans le journal.'));
        }
        $data = self::readAccount();
        if ($data['country'] !== $a['country'] && Db::val('SELECT 1 FROM entries WHERE account_id=? UNION SELECT 1 FROM payments WHERE account_id=? UNION SELECT 1 FROM expenses WHERE account_id=? LIMIT 1', [$id, $id, $id])) {
            throw new UserError(t('Ce compte a déjà des mouvements : sa devise ne peut plus changer.'));
        }
        Db::update('money_accounts', $id, $data);
        Audit::log('account.update', 'account', $id);
        redirect('/comptabilite/comptes', t('Le compte est mis à jour.'));
    }
    public static function transfer(): void
    {
        $from = Ledger::account(input_int('from_id') ?: abort(400));
        $to = Ledger::account(input_int('to_id') ?: abort(400));
        if ($from['id'] === $to['id']) throw new UserError(t('Choisissez deux comptes différents.'));
        if ($from['country'] !== $to['country'] && Ledger::currency($from['country']) !== Ledger::currency($to['country'])) throw new UserError(t('Les deux comptes doivent être dans la même devise.'));
        $amount = parse_money(need('amount', t('Montant')), $from['country']);
        if ($amount <= 0) throw new UserError(t('Le montant doit être supérieur à zéro.'));
        $date = input_date('on_date', t('Date'));
        Ledger::guard($from['property_id'], $date);
        Ledger::guard($to['property_id'], $date);
        $key = bin2hex(random_bytes(8));
        $label = input('label') ?: t('Virement de %s vers %s', $from['name'], $to['name']);
        Db::tx(static function () use ($from, $to, $amount, $date, $key, $label): void {
            foreach ([[$from, 'out'], [$to, 'in']] as [$a, $dir]) {
                Db::insert('entries', ['property_id' => $a['property_id'], 'country' => $a['country'], 'on_date' => $date, 'direction' => $dir, 'category' => 'transfer', 'label' => $label,
                    'amount' => $amount, 'account_id' => $a['id'], 'transfer_key' => $key, 'created_by' => Auth::id()]);
            }
            Audit::log('account.transfer', 'account', $from['id'], ['to' => $to['id'], 'amount' => $amount]);
        });
        redirect('/comptabilite/comptes', t('Le virement est enregistré.'));
    }
    public static function close(): void
    {
        $date = input_date('closed_until', t('Date de clôture'));
        if ($date > date('Y-m-d')) throw new UserError(t('On ne clôture qu’une période passée.'));
        $where = input('property_id');
        $ids = $where === '' ? array_column(self::properties(), 'id') : [(int) Access::property((int) $where)['id']];
        foreach ($ids as $id) Db::update('properties', (int) $id, ['closed_until' => $date]);
        if ($where === '' && Access::propertyIds() === null) setting('books_closed', $date);
        Audit::log('books.close', 'property', $ids ? (int) $ids[0] : null, ['until' => $date, 'properties' => $ids]);
        redirect('/comptabilite/comptes', t('La période jusqu’au %s est clôturée.', fdate($date)));
    }

    // ── Export ─────────────────────────────────────────────────────────────
    public static function export(): void
    {
        $f = Ledger::filters();
        $rows = Ledger::rows($f);
        $xlsx = get_str('format') !== 'csv';
        $head = [t('Date'), t('Bien'), t('Sens'), t('Catégorie'), t('Compte SYSCOHADA (indicatif)'), t('Libellé'), t('Tiers'), t('Référence'), t('Compte de trésorerie'), t('Recette'), t('Dépense'), t('Devise'), t('N° d’écriture')];
        $out = [$head];
        foreach ($rows as $r) {
            $m = [(int) $r['amount'], Ledger::decimals($r['country'])];
            $out[] = [$xlsx ? ['date' => $r['on_date']] : $r['on_date'], $r['property'] ?? t('Hors bien'), $r['direction'] === 'in' ? t('Recette') : t('Dépense'), label('ledger', $r['category']),
                Ledger::code($r['category'], $r['direction']), $r['label'], $r['party'], $r['reference'], $r['account'] ?? '', $r['direction'] === 'in' ? $m : '', $r['direction'] === 'out' ? $m : '', Ledger::currency($r['country']), $r['ref']];
        }
        Audit::log('books.export', 'books', null, ['lines' => count($rows), 'from' => $f['from'], 'to' => $f['to']]);
        $name = 'anta-journal-' . $f['from'] . '-' . $f['to'];
        $xlsx ? Sheet::xlsx($name, t('Journal'), $out, [11, 22, 10, 22, 12, 36, 22, 16, 20, 14, 14, 8, 10]) : Sheet::csv($name, $out);
    }
}
