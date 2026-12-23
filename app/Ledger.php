<?php
declare(strict_types=1);

/**
 * Comptabilité de trésorerie, bien par bien.
 * Le journal réunit trois sources sans les recopier : paiements confirmés (p), dépenses payées (x) et écritures saisies ou importées (e).
 * Montants en plus petite unité ; une devise n'est jamais additionnée à une autre.
 */
final class Ledger
{
    /** Catégorie => [sens, entre dans le résultat, compte SYSCOHADA indicatif]. */
    public const CATEGORIES = [
        'rent' => ['in', true, '706'],
        'income' => ['in', true, '707'],
        'contribution' => ['in', false, '46'],
        'loan_in' => ['in', false, '16'],
        'deposit_in' => ['in', false, '165'],
        'repair' => ['out', true, '624'],
        'utilities' => ['out', true, '605'],
        'cleaning' => ['out', true, '624'],
        'security' => ['out', true, '628'],
        'salary' => ['out', true, '66'],
        'tax' => ['out', true, '64'],
        'insurance' => ['out', true, '625'],
        'management' => ['out', true, '632'],
        'bank' => ['out', true, '631'],
        'other' => ['out', true, '638'],
        'loan_out' => ['out', false, '16'],
        'deposit_out' => ['out', false, '165'],
        'payout' => ['out', false, '46'],
        'transfer' => ['both', false, '585'],
    ];
    public const PAGE = 50;

    public static function currency(string $country): string { return Countries::get($country)['symbol']; }
    public static function decimals(string $country): int { return Countries::get($country)['decimals']; }
    /** Un pays représentatif par devise, pour formater les montants. */
    public static function currencies(): array
    {
        $out = [];
        foreach (Countries::codes() as $c) $out[self::currency($c)] ??= $c;
        return $out;
    }
    /** Catégories proposées pour un sens, avec leur libellé. */
    public static function categories(?string $direction = null): array
    {
        $out = [];
        foreach (self::CATEGORIES as $k => [$dir]) if ($k !== 'transfer' && ($direction === null || $dir === $direction)) $out[$k] = label('ledger', $k);
        return $out;
    }
    public static function inResult(string $category): bool { return self::CATEGORIES[$category][1] ?? false; }
    public static function code(string $category, string $direction): string
    {
        return $category === 'other' && $direction === 'in' ? '707' : (self::CATEGORIES[$category][2] ?? '');
    }

    // ── Le journal ─────────────────────────────────────────────────────────
    /** Requête unique sur les trois sources. Les colonnes sont les mêmes partout. */
    private static function union(): string
    {
        $payments = "SELECT CONCAT('p', y.id) AS ref, 'p' AS src, y.id AS src_id, un.property_id, pr.country, y.paid_on AS on_date, 'in' AS direction, 'rent' AS category,
                CONCAT(t.name, ' · ', un.label) AS label, t.name AS party, y.external_ref AS reference, y.amount, y.account_id, y.file_id, NULL AS import_id, NULL AS transfer_key, y.created_by
            FROM payments y JOIN leases l ON l.id=y.lease_id JOIN tenants t ON t.id=l.tenant_id JOIN units un ON un.id=l.unit_id JOIN properties pr ON pr.id=un.property_id WHERE y.status='confirmed'";
        $expenses = "SELECT CONCAT('x', x.id), 'x', x.id, x.property_id, pr.country, x.spent_on, 'out', x.category, x.label, x.payee, '', x.amount, x.account_id, x.file_id, NULL, NULL, x.created_by
            FROM expenses x JOIN properties pr ON pr.id=x.property_id WHERE x.status='paid'";
        $entries = "SELECT CONCAT('e', e.id), 'e', e.id, e.property_id, e.country, e.on_date, e.direction, e.category, e.label, e.party, e.reference, e.amount, e.account_id, e.file_id, e.import_id, e.transfer_key, e.created_by FROM entries e";
        return "($payments UNION ALL $expenses UNION ALL $entries)";
    }
    /** Ce que la personne voit : ses biens, et les écritures générales si elle voit tout ou les a saisies. */
    private static function visible(string $alias = 'j'): string
    {
        $general = Access::propertyIds() === null ? '1=1' : "$alias.created_by=" . (int) Auth::id();
        return "(" . Access::scope("$alias.property_id") . " OR ($alias.property_id IS NULL AND $general))";
    }
    /** Filtres lus dans l'adresse, nettoyés. */
    public static function filters(): array
    {
        $year = date('Y');
        $f = [
            'from' => valid_date(get_str('du'), '1990-01-01') ? get_str('du') : "$year-01-01",
            'to' => valid_date(get_str('au'), '1990-01-01') ? get_str('au') : "$year-12-31",
            'property' => get_str('bien'),
            'category' => array_key_exists(get_str('categorie'), self::CATEGORIES) ? get_str('categorie') : '',
            'direction' => in_array(get_str('sens'), ['in', 'out'], true) ? get_str('sens') : '',
            'account' => (int) get_str('compte') ?: 0,
            'q' => mb_substr(get_str('q'), 0, 80),
        ];
        if ($f['property'] !== 'general' && !ctype_digit($f['property'])) $f['property'] = '';
        if ($f['from'] > $f['to']) [$f['from'], $f['to']] = [$f['to'], $f['from']];
        return $f;
    }
    private static function where(array $f, array &$args): string
    {
        $w = [self::visible(), 'j.on_date BETWEEN ? AND ?'];
        $args = [$f['from'], $f['to']];
        if ($f['property'] === 'general') $w[] = 'j.property_id IS NULL';
        elseif ($f['property'] !== '') { $w[] = 'j.property_id=?'; $args[] = (int) $f['property']; }
        if ($f['category'] !== '') { $w[] = 'j.category=?'; $args[] = $f['category']; }
        if ($f['direction'] !== '') { $w[] = 'j.direction=?'; $args[] = $f['direction']; }
        if ($f['account']) { $w[] = 'j.account_id=?'; $args[] = $f['account']; }
        if ($f['q'] !== '') { $w[] = '(j.label LIKE ? OR j.party LIKE ? OR j.reference LIKE ?)'; array_push($args, ...array_fill(0, 3, '%' . addcslashes($f['q'], '%_\\') . '%')); }
        return implode(' AND ', $w);
    }
    public static function rows(array $f, ?int $page = null): array
    {
        $args = [];
        $where = self::where($f, $args);
        $limit = $page === null ? ' LIMIT 20000' : ' LIMIT ' . self::PAGE . ' OFFSET ' . (min(10000, max(1, $page)) - 1) * self::PAGE;
        return Db::all('SELECT j.*, pr.name AS property, a.name AS account FROM ' . self::union() . " j LEFT JOIN properties pr ON pr.id=j.property_id LEFT JOIN money_accounts a ON a.id=j.account_id
            WHERE $where ORDER BY j.on_date DESC, j.ref DESC$limit", $args);
    }
    /** Nombre de lignes et totaux par devise pour les filtres. */
    public static function totals(array $f): array
    {
        $args = [];
        $where = self::where($f, $args);
        $out = ['count' => 0, 'by' => []];
        foreach (Db::all('SELECT j.country, j.direction, j.category, COUNT(*) n, SUM(j.amount) s FROM ' . self::union() . " j WHERE $where GROUP BY j.country, j.direction, j.category", $args) as $r) {
            $out['count'] += (int) $r['n'];
            $cur = self::currency($r['country']);
            $out['by'][$cur] ??= ['country' => $r['country'], 'n' => 0, 'in' => 0, 'out' => 0, 'income' => 0, 'expense' => 0];
            $out['by'][$cur]['n'] += (int) $r['n'];
            $out['by'][$cur][$r['direction']] += (int) $r['s'];
            if (self::inResult($r['category'])) $out['by'][$cur][$r['direction'] === 'in' ? 'income' : 'expense'] += (int) $r['s'];
        }
        return $out;
    }
    public static function find(string $ref): array
    {
        if (!preg_match('/^([pxe])(\d{1,10})$/', $ref, $m)) abort(404);
        $row = Db::one('SELECT j.*, pr.name AS property, a.name AS account, u.name AS author, f.original_name FROM ' . self::union() . " j LEFT JOIN properties pr ON pr.id=j.property_id
            LEFT JOIN money_accounts a ON a.id=j.account_id LEFT JOIN users u ON u.id=j.created_by LEFT JOIN files f ON f.id=j.file_id WHERE j.src=? AND j.src_id=? AND " . self::visible(), [$m[1], (int) $m[2]]);
        return $row ?: abort(404);
    }

    // ── Vue d'ensemble ─────────────────────────────────────────────────────
    /** Recettes et dépenses du résultat, par devise et par mois, sur douze mois glissants. */
    public static function monthly(string $toMonth): array
    {
        $from = date('Y-m-01', strtotime("$toMonth-01 -11 months"));
        $to = date('Y-m-t', strtotime("$toMonth-01"));
        $out = [];
        foreach (Db::all("SELECT j.country, DATE_FORMAT(j.on_date,'%Y-%m') m, j.direction, j.category, SUM(j.amount) s FROM " . self::union() . ' j WHERE ' . self::visible() . ' AND j.on_date BETWEEN ? AND ? GROUP BY 1,2,3,4', [$from, $to]) as $r) {
            if (!self::inResult($r['category'])) continue;
            $cur = self::currency($r['country']);
            if (!isset($out[$cur])) {
                $out[$cur] = ['country' => $r['country'], 'months' => []];
                for ($i = 11; $i >= 0; $i--) $out[$cur]['months'][date('Y-m', strtotime("$toMonth-01 -$i months"))] = ['in' => 0, 'out' => 0];
            }
            $out[$cur]['months'][$r['m']][$r['direction']] += (int) $r['s'];
        }
        return $out;
    }
    /** Résultat par bien et par devise sur une période. */
    public static function byProperty(string $from, string $to): array
    {
        $out = [];
        foreach (Db::all('SELECT j.property_id, pr.name, j.country, j.direction, j.category, SUM(j.amount) s FROM ' . self::union() . ' j LEFT JOIN properties pr ON pr.id=j.property_id WHERE ' . self::visible() . ' AND j.on_date BETWEEN ? AND ? GROUP BY 1,2,3,4,5 ORDER BY pr.name', [$from, $to]) as $r) {
            $k = ($r['property_id'] ?? 0) . '-' . self::currency($r['country']);
            $out[$k] ??= ['id' => $r['property_id'], 'name' => $r['name'] ?? t('Hors bien'), 'country' => $r['country'], 'income' => 0, 'expense' => 0, 'payout' => 0];
            if (self::inResult($r['category'])) $out[$k][$r['direction'] === 'in' ? 'income' : 'expense'] += (int) $r['s'];
            elseif ($r['category'] === 'payout') $out[$k]['payout'] += (int) $r['s'];
        }
        return array_values($out);
    }
    /** Compte de résultat : catégorie × mois, par devise. */
    public static function statement(int $year, string $property): array
    {
        $f = ['from' => "$year-01-01", 'to' => "$year-12-31", 'property' => $property, 'category' => '', 'direction' => '', 'account' => 0, 'q' => ''];
        $args = [];
        $where = self::where($f, $args);
        $out = [];
        foreach (Db::all("SELECT j.country, j.direction, j.category, MONTH(j.on_date) m, SUM(j.amount) s FROM " . self::union() . " j WHERE $where GROUP BY 1,2,3,4", $args) as $r) {
            if (!self::inResult($r['category'])) continue;
            $cur = self::currency($r['country']);
            $out[$cur] ??= ['country' => $r['country'], 'in' => [], 'out' => []];
            $out[$cur][$r['direction']][$r['category']] ??= array_fill(1, 12, 0);
            $out[$cur][$r['direction']][$r['category']][(int) $r['m']] += (int) $r['s'];
        }
        return $out;
    }

    // ── Comptes ────────────────────────────────────────────────────────────
    public static function accounts(bool $withArchived = false): array
    {
        $rows = Db::all('SELECT a.*, pr.name AS property FROM money_accounts a LEFT JOIN properties pr ON pr.id=a.property_id WHERE (' . Access::scope('a.property_id') . ' OR a.property_id IS NULL)'
            . ($withArchived ? '' : ' AND a.archived_at IS NULL') . ' ORDER BY a.archived_at IS NOT NULL, a.country, a.name');
        if (!$rows) return [];
        $moves = [];
        foreach (Db::all('SELECT j.account_id, j.direction, SUM(j.amount) s FROM ' . self::union() . ' j WHERE j.account_id IN (' . implode(',', array_map('intval', array_column($rows, 'id'))) . ') GROUP BY 1,2') as $m) {
            $moves[$m['account_id']][$m['direction']] = (int) $m['s'];
        }
        foreach ($rows as &$a) $a['balance'] = (int) $a['opening'] + ($moves[$a['id']]['in'] ?? 0) - ($moves[$a['id']]['out'] ?? 0);
        return $rows;
    }
    public static function account(int $id): array
    {
        $a = Db::one('SELECT * FROM money_accounts WHERE id=? AND (' . Access::scope('property_id') . ' OR property_id IS NULL)', [$id]);
        return $a ?: throw new UserError(t('Choisissez un compte dans la liste.'));
    }
    /** Compte choisi d'office : celui du bien, sinon un compte général du même pays, selon le moyen de paiement. */
    public static function defaultAccount(?int $propertyId, string $country, string $method = ''): ?int
    {
        $kind = match ($method) { 'cash' => 'cash', 'mobile_money' => 'mobile', '' => null, default => 'bank' };
        $id = Db::val('SELECT id FROM money_accounts WHERE archived_at IS NULL AND country=? AND (property_id=? OR property_id IS NULL)' . ($kind ? ' AND kind=?' : '') . ' ORDER BY property_id IS NULL, id LIMIT 1',
            array_merge([$country, $propertyId], $kind ? [$kind] : []));
        return $id ? (int) $id : null;
    }

    // ── Clôture ────────────────────────────────────────────────────────────
    public static function closedUntil(?int $propertyId): ?string
    {
        $d = $propertyId ? Db::val('SELECT closed_until FROM properties WHERE id=?', [$propertyId]) : setting('books_closed');
        return $d ?: null;
    }
    /** Refuse toute écriture datée dans une période clôturée. */
    public static function guard(?int $propertyId, string $date): void
    {
        $closed = self::closedUntil($propertyId);
        if ($closed && $date <= $closed) throw new UserError(t('La période jusqu’au %s est clôturée. Choisissez une date après cette clôture.', fdate($closed)));
    }

    // ── Lecture des montants et des dates venus d'un fichier ───────────────
    /** « 1 234,56 », « -1,234.56 », « (500) », « 25 000 FCFA » → plus petite unité, avec signe ; null si illisible. */
    public static function number(string $v, int $decimals): ?int
    {
        $v = str_replace(["\u{00A0}", "\u{202F}", ' ', "'"], '', trim($v));
        $neg = false;
        if (preg_match('/^\((.*)\)$/', $v, $m)) { $v = $m[1]; $neg = true; }
        $v = preg_replace('/[^\d,.\-+]/u', '', $v);
        if (str_starts_with($v, '-')) { $neg = !$neg; $v = substr($v, 1); }
        elseif (str_ends_with($v, '-')) { $neg = !$neg; $v = substr($v, 0, -1); }
        $v = ltrim($v, '+');
        if ($v === '' || !preg_match('/^[\d.,]+$/', $v)) return null;
        $comma = strrpos($v, ',');
        $dot = strrpos($v, '.');
        $sep = $comma !== false && $dot !== false ? ($comma > $dot ? ',' : '.') : ($comma !== false ? ',' : ($dot !== false ? '.' : ''));
        // Un seul séparateur suivi d'exactement trois chiffres : c'est un séparateur de milliers.
        if ($sep !== '' && substr_count($v, $sep) === 1 && strlen($v) - strrpos($v, $sep) - 1 === 3 && ($comma === false || $dot === false)) $sep = '';
        if ($sep !== '' && substr_count($v, $sep) > 1) $sep = '';
        [$int, $frac] = $sep === '' ? [str_replace([',', '.'], '', $v), ''] : [str_replace([',', '.'], '', substr($v, 0, strrpos($v, $sep))), substr($v, strrpos($v, $sep) + 1)];
        if ($int === '' && $frac === '') return null;
        if (strlen($int) > 15) return null;
        $minor = (int) $int * 10 ** $decimals + (int) round((float) ('0.' . ($frac ?: '0')) * 10 ** $decimals);
        return $neg ? -$minor : $minor;
    }
    /** Date d'un relevé : jj/mm/aaaa, aaaa-mm-jj, jj.mm.aa, ou numéro de jour Excel. */
    public static function date(string $v, bool $monthFirst = false): ?string
    {
        $v = trim($v);
        if (preg_match('/^\d{5}(\.\d+)?$/', $v) && (float) $v > 20000 && (float) $v < 80000) return gmdate('Y-m-d', (int) round(((float) $v - 25569) * 86400));
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/', $v, $m)) [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})/', $v, $m)) {
            [$a, $b, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if ($y < 100) $y += $y > 69 ? 1900 : 2000;
            [$d, $mo] = $monthFirst || $b > 12 ? [$b, $a] : [$a, $b];
        } else return null;
        if (!checkdate($mo, $d, $y) || $y < 1990 || $y > (int) date('Y') + 1) return null;
        return sprintf('%04d-%02d-%02d', $y, $mo, $d);
    }
    /** Catégorie reconnue dans un texte libre (clé ou libellé, dans une langue ou l'autre). */
    public static function guessCategory(string $text, string $direction): string
    {
        $text = mb_strtolower(trim($text));
        if ($text !== '') {
            foreach (self::CATEGORIES as $k => [$dir]) {
                if ($k === 'transfer' || ($dir !== $direction)) continue;
                $names = [$k, mb_strtolower(label('ledger', $k)), mb_strtolower(in_locale('en', static fn() => label('ledger', $k))), mb_strtolower(in_locale('fr', static fn() => label('ledger', $k)))];
                if (in_array($text, $names, true)) return $k;
            }
        }
        return $direction === 'in' ? 'income' : 'other';
    }
}
