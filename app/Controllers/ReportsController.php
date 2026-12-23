<?php
declare(strict_types=1);

final class ReportsController
{
    private static function range(): array
    {
        $ok = static fn(string $v): bool => (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v);
        $from = $ok(get_str('de')) ? get_str('de') : date('Y-01');
        $to = $ok(get_str('a')) ? get_str('a') : date('Y-m');
        if ($to < $from) [$from, $to] = [$to, $from];
        return [$from . '-01', date('Y-m-t', strtotime("$to-01"))];
    }
    public static function index(): void
    {
        [$from, $to] = self::range();
        $rows = [];
        foreach (Access::properties() as $p) {
            $args = [$p['id'], $from, $to];
            $expected = (int) Db::val('SELECT COALESCE(SUM(r.amount),0) FROM rents r JOIN leases l ON l.id=r.lease_id JOIN units un ON un.id=l.unit_id WHERE un.property_id=? AND r.period BETWEEN ? AND ?', $args);
            $onRents = (int) Db::val('SELECT COALESCE(SUM(a.amount),0) FROM allocations a JOIN rents r ON r.id=a.rent_id JOIN leases l ON l.id=r.lease_id JOIN units un ON un.id=l.unit_id WHERE un.property_id=? AND r.period BETWEEN ? AND ?', $args);
            $cashed = (int) Db::val("SELECT COALESCE(SUM(y.amount),0) FROM payments y JOIN leases l ON l.id=y.lease_id JOIN units un ON un.id=l.unit_id WHERE y.status='confirmed' AND un.property_id=? AND y.paid_on BETWEEN ? AND ?", $args);
            $spent = (int) Db::val("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE status='paid' AND property_id=? AND spent_on BETWEEN ? AND ?", $args);
            $u = Db::one('SELECT COUNT(*) AS total, COALESCE(SUM(EXISTS(SELECT 1 FROM leases l WHERE l.unit_id=un.id AND l.left_on IS NULL)),0) AS taken FROM units un WHERE property_id=?', [$p['id']]);
            $rows[] = ['p' => $p, 'expected' => $expected, 'onRents' => $onRents, 'cashed' => $cashed, 'spent' => $spent, 'units' => (int) $u['total'], 'taken' => (int) $u['taken']];
        }
        page('reports/index', t('Rapports'), compact('rows', 'from', 'to'));
    }

    /** Export tableur. Les cellules qui ressemblent à une formule sont neutralisées. */
    public static function export(): void
    {
        [$from, $to] = self::range();
        $type = get_str('type') === 'depenses' ? 'depenses' : 'paiements';
        $scope = Access::scope('p.id');
        if ($type === 'paiements') {
            $head = [t('Date'), t('Bien'), t('Logement'), t('Locataire'), t('Montant'), t('Devise'), t('Moyen'), t('Référence'), t('Quittance')];
            $rows = array_map(static fn($r) => [$r['paid_on'], $r['property'], $r['label'], $r['tenant'], self::plain($r), Countries::get($r['country'])['symbol'], label('method', $r['method']), $r['external_ref'], $r['number']],
                Db::all("SELECT y.*, t.name AS tenant, un.label, p.name AS property, p.country, k.number FROM payments y JOIN leases l ON l.id=y.lease_id JOIN tenants t ON t.id=l.tenant_id JOIN units un ON un.id=l.unit_id JOIN properties p ON p.id=un.property_id
                    LEFT JOIN receipts k ON k.payment_id=y.id WHERE y.status='confirmed' AND y.paid_on BETWEEN ? AND ? AND $scope ORDER BY y.paid_on", [$from, $to]));
        } else {
            $head = [t('Date'), t('Bien'), t('Objet'), t('Catégorie'), t('Payé à'), t('Montant'), t('Devise'), t('État')];
            $rows = array_map(static fn($r) => [$r['spent_on'], $r['property'], $r['label'], label('expense_category', $r['category']), $r['payee'], self::plain($r), Countries::get($r['country'])['symbol'], label('expense', $r['status'])],
                Db::all("SELECT x.*, p.name AS property, p.country FROM expenses x JOIN properties p ON p.id=x.property_id WHERE x.spent_on BETWEEN ? AND ? AND $scope ORDER BY x.spent_on", [$from, $to]));
        }
        Audit::log('export', $type, null, ['de' => $from, 'a' => $to, 'lignes' => count($rows)]);
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"anta-$type-$from-$to.csv\"");
        $out = fopen('php://output', 'w');
        fwrite($out, "\u{FEFF}");
        foreach ([$head, ...$rows] as $row) fputcsv($out, array_map([self::class, 'safe'], $row), ';', '"', '');
    }
    private static function plain(array $r): string
    {
        $d = Countries::get($r['country'])['decimals'];
        return number_format($r['amount'] / 10 ** $d, $d, locale() === 'en' ? '.' : ',', '');
    }
    public static function safe(mixed $v): string
    {
        $v = (string) $v;
        return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
    }
}
