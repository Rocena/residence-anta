<?php
declare(strict_types=1);

/**
 * Import d'un relevé ou d'un tableau : envoi, choix des colonnes, aperçu, validation, annulation.
 * Le fichier n'est pas gardé : seules ses lignes lues sont conservées le temps de l'import.
 */
final class ImportsController
{
    private const MAX = 5 * 1024 * 1024;
    private const FIELDS = ['date', 'label', 'amount', 'in', 'out', 'party', 'reference', 'category'];

    public static function index(): void
    {
        page('books/imports', t('Importer un fichier'), ['props' => BooksController::propertyOptions(), 'accounts' => Ledger::accounts(),
            'imports' => Db::all('SELECT i.*, pr.name AS property, u.name AS author FROM imports i LEFT JOIN properties pr ON pr.id=i.property_id JOIN users u ON u.id=i.created_by
                WHERE (' . Access::scope('i.property_id') . ' OR (i.property_id IS NULL AND i.created_by=?)) ORDER BY i.id DESC LIMIT 30', [Auth::id()])]);
    }
    public static function template(): void
    {
        $c = Countries::codes()[0];
        $country = Access::properties()[0]['country'] ?? $c;
        $d = Ledger::decimals($country);
        Sheet::xlsx('anta-modele-import', t('Modèle'), [
            [t('Date'), t('Libellé'), t('Montant'), t('Catégorie'), t('Tiers'), t('Référence')],
            [['date' => date('Y-m-05')], t('Loyer de mars, porte 2'), [150000 * 10 ** $d, $d], label('ledger', 'rent'), 'Awa Diallo', 'MM-4821'],
            [['date' => date('Y-m-09')], t('Réparation de la pompe'), [-35000 * 10 ** $d, $d], label('ledger', 'repair'), t('Plomberie du Centre'), 'F-118'],
        ], [12, 34, 14, 22, 24, 14]);
    }
    private static function find(int $id): array
    {
        $i = Db::one('SELECT * FROM imports WHERE id=?', [$id]);
        if (!$i || !(($i['property_id'] && Access::seesProperty((int) $i['property_id'])) || $i['created_by'] === Auth::id())) abort(404);
        return $i;
    }
    public static function upload(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) throw new UserError(t('Choisissez un fichier.'));
        if (is_array($f['error']) || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new UserError(t('Le fichier n’a pas pu être reçu. Réessayez.'));
        if ($f['size'] > self::MAX) throw new UserError(t('Le fichier est trop lourd (5 Mo au maximum).'));
        if (!preg_match('/\.(csv|txt|xlsx)$/i', (string) $f['name'])) throw new UserError(t('Envoyez un fichier Excel (.xlsx) ou CSV.'));
        $where = input('property_id');
        $propertyId = null;
        if ($where === 'general') {
            if (Access::propertyIds() !== null) throw new UserError(t('Choisissez un bien dans la liste.'));
            $country = pick('country', Countries::codes());
        } else {
            $p = Access::property((int) $where ?: abort(400));
            [$propertyId, $country] = [(int) $p['id'], $p['country']];
        }
        $accountId = input_int('account_id') ?: null;
        if ($accountId && Ledger::account($accountId)['country'] !== $country) throw new UserError(t('Ce compte est dans une autre devise.'));
        $rows = Sheet::read($f['tmp_name'], (string) $f['name']);
        $id = Db::insert('imports', ['name' => mb_substr(basename((string) $f['name']), 0, 190), 'content' => json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'mapping' => json_encode(self::guess($rows)), 'country' => $country, 'property_id' => $propertyId, 'account_id' => $accountId, 'line_count' => count($rows), 'created_by' => Auth::id()]);
        Audit::log('import.upload', 'import', $id, ['lines' => count($rows)]);
        redirect("/comptabilite/importer/$id", t('Fichier lu : %d lignes. Vérifiez les colonnes.', count($rows)));
    }
    /** Devine les colonnes d'après la première ligne. */
    private static function guess(array $rows): array
    {
        $words = ['date' => ['date', 'jour', 'valeur', 'value date', 'opération'], 'label' => ['libellé', 'libelle', 'description', 'détail', 'designation', 'désignation', 'motif', 'narration', 'details'],
            'amount' => ['montant', 'amount', 'somme'], 'in' => ['crédit', 'credit', 'entrée', 'entree', 'recette', 'in', 'encaissement'], 'out' => ['débit', 'debit', 'sortie', 'dépense', 'depense', 'out', 'décaissement'],
            'party' => ['tiers', 'bénéficiaire', 'beneficiaire', 'payee', 'nom', 'client', 'fournisseur'], 'reference' => ['référence', 'reference', 'réf', 'ref', 'n°', 'transaction'], 'category' => ['catégorie', 'categorie', 'category', 'nature', 'type']];
        $m = array_fill_keys(self::FIELDS, '');
        $header = array_map(static fn($v) => mb_strtolower(trim((string) $v)), $rows[0]);
        foreach ($words as $field => $list) {
            foreach ($header as $i => $h) {
                if ($h !== '' && !in_array((string) $i, $m, true) && array_filter($list, static fn($w) => $h === $w || str_starts_with($h, $w . ' ') || str_contains($h, $w))) { $m[$field] = (string) $i; break; }
            }
        }
        $m['header'] = $m['date'] !== '' || $m['label'] !== '' ? '1' : '0';
        $m['month_first'] = '0';
        $m['flip'] = '0';
        return $m;
    }
    /** Lignes prêtes à enregistrer, avec leur état : ok, doublon ou erreur. */
    private static function preview(array $i): array
    {
        $rows = json_decode((string) $i['content'], true) ?: [];
        $m = json_decode((string) $i['mapping'], true) ?: [];
        if (($m['header'] ?? '0') === '1') array_shift($rows);
        $d = Ledger::decimals($i['country']);
        $col = static fn(array $r, string $k) => ($m[$k] ?? '') !== '' ? (string) ($r[(int) $m[$k]] ?? '') : '';
        $out = [];
        foreach ($rows as $n => $r) {
            $date = Ledger::date($col($r, 'date'), ($m['month_first'] ?? '0') === '1');
            if (($m['amount'] ?? '') !== '') $amount = Ledger::number($col($r, 'amount'), $d);
            else {
                $in = Ledger::number($col($r, 'in'), $d) ?? 0;
                $outv = Ledger::number($col($r, 'out'), $d) ?? 0;
                $amount = ($in || $outv) ? abs($in) - abs($outv) : null;
            }
            if ($amount !== null && ($m['flip'] ?? '0') === '1') $amount = -$amount;
            $dir = $amount !== null && $amount < 0 ? 'out' : 'in';
            $label = mb_substr($col($r, 'label') ?: $col($r, 'party') ?: t('Sans libellé'), 0, 190);
            $error = !$date ? t('Date illisible') : ($amount === null ? t('Montant illisible') : ($amount === 0 ? t('Montant nul') : ''));
            $out[] = ['line' => $n + 1 + (($m['header'] ?? '0') === '1' ? 1 : 0), 'on_date' => $date, 'direction' => $dir, 'amount' => $amount === null ? 0 : abs($amount), 'label' => $label,
                'party' => mb_substr($col($r, 'party'), 0, 120), 'reference' => mb_substr($col($r, 'reference'), 0, 80), 'category' => Ledger::guessCategory($col($r, 'category'), $dir), 'state' => $error ? 'error' : 'ok', 'error' => $error];
        }
        // Doublons : même date, même sens et même montant déjà au journal pour ce bien (ou ce compte), ou deux fois dans le fichier.
        $dates = array_filter(array_column($out, 'on_date'));
        if ($dates) {
            $f = ['from' => min($dates), 'to' => max($dates), 'property' => $i['property_id'] ? (string) $i['property_id'] : 'general', 'category' => '', 'direction' => '', 'account' => 0, 'q' => ''];
            $known = [];
            foreach (Ledger::rows($f) as $r) if ((int) $r['import_id'] !== (int) $i['id']) $known[$r['on_date'] . $r['direction'] . $r['amount']] = ($known[$r['on_date'] . $r['direction'] . $r['amount']] ?? 0) + 1;
            $seen = [];
            foreach ($out as &$l) {
                if ($l['state'] !== 'ok') continue;
                $k = $l['on_date'] . $l['direction'] . $l['amount'];
                $seen[$k] = ($seen[$k] ?? 0) + 1;
                if ($seen[$k] <= ($known[$k] ?? 0)) { $l['state'] = 'duplicate'; $l['error'] = t('Déjà au journal'); }
            }
        }
        return $out;
    }
    public static function show(int $id): void
    {
        $i = self::find($id);
        $rows = json_decode((string) $i['content'], true) ?: [];
        $lines = $i['status'] === 'draft' ? self::preview($i) : [];
        page('books/import', $i['name'], ['i' => $i, 'm' => json_decode((string) $i['mapping'], true), 'head' => array_slice($rows, 0, 4), 'width' => count($rows[0] ?? []), 'lines' => $lines,
            'count' => array_count_values(array_column($lines, 'state')), 'done' => $i['status'] === 'draft' ? 0 : (int) Db::val('SELECT COUNT(*) FROM entries WHERE import_id=?', [$id])]);
    }
    public static function map(int $id): void
    {
        $i = self::find($id);
        if ($i['status'] !== 'draft') throw new UserError(t('Cet import est déjà terminé.'));
        $width = count((json_decode((string) $i['content'], true) ?: [[]])[0]);
        $m = [];
        foreach (self::FIELDS as $k) {
            $v = input("col_$k");
            if ($v !== '' && (!ctype_digit($v) || (int) $v >= $width)) abort(400);
            $m[$k] = $v;
        }
        if ($m['date'] === '') throw new UserError(t('Indiquez la colonne de la date.'));
        if ($m['amount'] === '' && $m['in'] === '' && $m['out'] === '') throw new UserError(t('Indiquez la colonne du montant, ou les colonnes des entrées et des sorties.'));
        $m['header'] = input('header') === '1' ? '1' : '0';
        $m['month_first'] = input('month_first') === '1' ? '1' : '0';
        $m['flip'] = input('flip') === '1' ? '1' : '0';
        Db::update('imports', $id, ['mapping' => json_encode($m)]);
        redirect("/comptabilite/importer/$id#apercu", t('Aperçu mis à jour.'));
    }
    public static function commit(int $id): void
    {
        $i = self::find($id);
        $n = Db::tx(static function () use ($i, $id): int {
            if (Db::val('SELECT status FROM imports WHERE id=? FOR UPDATE', [$id]) !== 'draft') throw new UserError(t('Cet import est déjà terminé.'));
            $n = 0;
            $categories = $_POST['category'] ?? [];
            foreach (self::preview($i) as $k => $l) {
                if ($l['state'] !== 'ok') continue;
                Ledger::guard($i['property_id'] ? (int) $i['property_id'] : null, $l['on_date']);
                $cat = is_array($categories) && is_string($categories[$k] ?? null) && array_key_exists($categories[$k], Ledger::categories($l['direction'])) ? $categories[$k] : $l['category'];
                Db::insert('entries', ['property_id' => $i['property_id'], 'country' => $i['country'], 'on_date' => $l['on_date'], 'direction' => $l['direction'], 'category' => $cat, 'label' => $l['label'],
                    'party' => $l['party'], 'reference' => $l['reference'], 'amount' => $l['amount'], 'account_id' => $i['account_id'], 'import_id' => $id, 'created_by' => Auth::id()]);
                $n++;
            }
            if (!$n) throw new UserError(t('Aucune ligne à importer.'));
            Db::update('imports', $id, ['status' => 'done', 'content' => null]);
            Audit::log('import.commit', 'import', $id, ['lines' => $n]);
            return $n;
        });
        redirect("/comptabilite/importer/$id", t('%d écritures ajoutées au journal.', $n));
    }
    public static function undo(int $id): void
    {
        $i = self::find($id);
        Db::tx(static function () use ($i, $id): void {
            if ($i['status'] === 'done') {
                $closed = Ledger::closedUntil($i['property_id'] ? (int) $i['property_id'] : null);
                if ($closed && Db::val('SELECT 1 FROM entries WHERE import_id=? AND on_date<=? LIMIT 1', [$id, $closed])) throw new UserError(t('Une partie de cet import est dans une période clôturée : il ne peut plus être annulé.'));
                Db::q('DELETE FROM entries WHERE import_id=?', [$id]);
            } elseif ($i['status'] !== 'draft') throw new UserError(t('Cet import est déjà annulé.'));
            Db::update('imports', $id, ['status' => 'undone', 'content' => null]);
            Audit::log('import.undo', 'import', $id);
        });
        redirect('/comptabilite/importer', $i['status'] === 'done' ? t('L’import est annulé : ses écritures sont retirées du journal.') : t('L’import est abandonné.'));
    }
}
