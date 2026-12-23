<?php
declare(strict_types=1);

final class HomeController
{
    /** L'accueil répond à une seule question : que dois-je faire maintenant ? */
    public static function index(): void
    {
        $props = Access::properties();
        $todo = [];
        $add = static function (string $ico, string $tone, string $title, string $text, string $url, string $cta) use (&$todo): void {
            $todo[] = compact('ico', 'tone', 'title', 'text', 'url', 'cta');
        };
        $scope = Access::scope('un.property_id');

        if (Access::can('rents.collect')) {
            $n = (int) Db::val("SELECT COUNT(*) FROM payments y JOIN leases l ON l.id=y.lease_id JOIN units un ON un.id=l.unit_id WHERE y.status='pending' AND $scope");
            if ($n) $add('money', 'warn', $n === 1 ? t('1 paiement à vérifier') : t('%d paiements à vérifier', $n), t('Comparez avec votre compte, puis confirmez. La quittance part toute seule.'), '/loyers/a-verifier', t('Vérifier'));
        }
        if (Access::can('tenants.edit') && ($n = Dossier::toReview())) $add('pen', 'warn', $n === 1 ? t('1 dossier d’entrée à vérifier') : t('%d dossiers d’entrée à vérifier', $n), t('Contrôlez l’identité, puis signez le contrat.'), '/dossiers', t('Vérifier'));
        if (Access::can('admin') && ($n = (int) Db::val("SELECT COUNT(*) FROM tickets WHERE status='open'"))) $add('help', 'warn', $n === 1 ? t('1 demande de support') : t('%d demandes de support', $n), t('Une personne a besoin d’aide pour utiliser ANTA immo.'), '/support?vue=tous', t('Répondre'));
        // Versement des loyers sur le compte d'ANTA : au plus tard le 15.
        if (Access::can('remit.send') || Access::can('remit.approve')) {
            $wait = $todoRemit = [];
            foreach (Access::properties() as $p) {
                $s = Control::remitState((int) $p['id']);
                if (in_array($s, ['missing', 'late'], true)) $todoRemit[$s][] = $p['name'];
                if ($s === 'pending') $wait[] = $p['name'];
            }
            $left = Control::DEADLINE - (int) date('j');
            if (Access::can('remit.send') && ($names = [...($todoRemit['late'] ?? []), ...($todoRemit['missing'] ?? [])]))
                $add('up', isset($todoRemit['late']) ? 'bad' : 'warn', isset($todoRemit['late']) ? t('Versement du 15 en retard') : ($left === 0 ? t('Versement des loyers à faire aujourd’hui') : t('Versement des loyers avant le 15 : encore %d jours', $left)),
                    implode(', ', $names), '/versements', t('Déclarer le versement'));
            elseif (Access::can('expenses.approve') && isset($todoRemit['late'])) $add('up', 'bad', t('Versement du 15 non fait'), implode(', ', $todoRemit['late']), '/versements', t('Voir'));
            if ($wait && Access::can('remit.approve')) $add('up', 'warn', count($wait) === 1 ? t('1 versement à valider') : t('%d versements à valider', count($wait)), implode(', ', $wait), '/versements', t('Vérifier'));
        }
        $late = Access::can('rents.view') ? Rent::late() : [];
        if ($late) {
            $people = count(array_unique(array_column($late, 'lease_id')));
            $add('alert', 'bad', $people === 1 ? t('1 locataire en retard') : t('%d locataires en retard', $people), t('Le plus ancien : %s, %s.', $late[0]['tenant'], fmonth($late[0]['period'])), '/loyers/recouvrement', t('Voir et relancer'));
        }
        if (Access::can('requests.edit')) {
            foreach (Db::all("SELECT q.*, p.name AS property FROM requests q JOIN properties p ON p.id=q.property_id WHERE q.status<>'resolved' AND (q.is_urgent=1 OR q.status='new' OR q.assignee_id=?) AND " . Access::scope('p.id') . ' ORDER BY q.is_urgent DESC, q.created_at LIMIT 5', [Auth::id()]) as $q) {
                $add('request', $q['is_urgent'] ? 'bad' : 'warn', ($q['is_urgent'] ? t('Urgent') . ' : ' : '') . $q['title'], $q['property'] . ' · ' . fdate($q['created_at']), '/demandes/' . $q['id'], t('Répondre'));
            }
        }
        if (Access::can('expenses.approve')) {
            $n = (int) Db::val("SELECT COUNT(*) FROM expenses WHERE status='pending' AND " . Access::scope('property_id'));
            if ($n) $add('expense', 'warn', $n === 1 ? t('1 dépense à approuver') : t('%d dépenses à approuver', $n), t('Elles attendent votre accord avant paiement.'), '/depenses?etat=pending', t('Décider'));
        }
        foreach (Db::all('SELECT k.*, j.title AS project, p.name AS property FROM tasks k JOIN projects j ON j.id=k.project_id JOIN properties p ON p.id=j.property_id WHERE k.assignee_id=? AND k.done_at IS NULL AND ' . Access::scope('p.id') . ' ORDER BY k.due_date IS NULL, k.due_date LIMIT 5', [Auth::id()]) as $k) {
            $isLate = $k['due_date'] && $k['due_date'] < date('Y-m-d');
            $add('works', $isLate ? 'bad' : 'info', $k['title'], $k['project'] . ($k['due_date'] ? ' · ' . t('pour le %s', fdate($k['due_date'])) : ''), '/chantiers/' . $k['project_id'], t('Ouvrir'));
        }
        if (Access::can('tenants.edit')) {
            foreach (Db::all("SELECT l.id, l.end_date, t.name, un.label FROM leases l JOIN tenants t ON t.id=l.tenant_id JOIN units un ON un.id=l.unit_id WHERE l.left_on IS NULL AND l.end_date BETWEEN ? AND ? AND $scope ORDER BY l.end_date LIMIT 3", [date('Y-m-d'), date('Y-m-d', strtotime('+60 days'))]) as $l) {
                $add('clock', 'info', t('Fin de bail : %s', $l['name']), t('Logement %s, le %s.', $l['label'], fdate($l['end_date'])), '/baux/' . $l['id'], t('Préparer'));
            }
        }

        page('home/index', t('Aujourd’hui'), ['todo' => $todo, 'start' => Guide::checklist(), 'props' => $props,
            'units' => self::unitStates(), 'totals' => Access::can('rents.view') ? self::monthTotals() : []]);
    }

    /** État de chaque logement visible, groupé par bien. */
    public static function unitStates(?int $propertyId = null): array
    {
        $rows = Db::all('SELECT un.*, l.id AS lease_id, t.name AS tenant,
                (SELECT COUNT(*) FROM rents r WHERE r.lease_id=l.id AND r.due_date < ? AND r.amount > (SELECT COALESCE(SUM(a.amount),0) FROM allocations a WHERE a.rent_id=r.id)) AS late,
                (SELECT COUNT(*) FROM rents r WHERE r.lease_id=l.id AND r.due_date >= ? AND r.period <= ? AND r.amount > (SELECT COALESCE(SUM(a.amount),0) FROM allocations a WHERE a.rent_id=r.id)) AS due
            FROM units un LEFT JOIN leases l ON l.unit_id=un.id AND l.left_on IS NULL LEFT JOIN tenants t ON t.id=l.tenant_id
            WHERE ' . Access::scope('un.property_id') . ($propertyId ? ' AND un.property_id=' . $propertyId : '') . ' ORDER BY LENGTH(un.label), un.label', [date('Y-m-d'), date('Y-m-d'), date('Y-m-01')]);
        // Les rôles sans accès aux loyers voient seulement « occupé » ou « libre ».
        $money = Access::can('rents.view');
        $people = Access::can('tenants.view');
        $out = [];
        foreach ($rows as $u) {
            $u['state'] = !$u['lease_id'] ? ($u['in_works'] ? 'works' : 'vacant') : (!$money ? 'occupied' : ($u['late'] ? 'late' : ($u['due'] ? 'due' : 'paid')));
            if (!$people) $u['tenant'] = null;
            $out[$u['property_id']][] = $u;
        }
        return $out;
    }

    /** Encaissements du mois, par devise : des devises différentes ne s'additionnent jamais. */
    private static function monthTotals(): array
    {
        $out = [];
        foreach (Rent::query('r.period=?', [date('Y-m-01')]) as $r) {
            $k = Countries::get($r['country'])['symbol'];
            $out[$k] ??= ['country' => $r['country'], 'expected' => 0, 'paid' => 0];
            $out[$k]['expected'] += $r['amount'];
            $out[$k]['paid'] += (int) $r['paid'];
        }
        return $out;
    }

    public static function search(): void
    {
        $q = get_str('q');
        if (mb_strlen($q) < 2) send_json(['items' => []]);
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $items = [];
        $scope = Access::scope('p.id');
        if (Access::can('tenants.view')) {
            foreach (Db::all("SELECT l.id, t.name, un.label, p.name AS property FROM leases l JOIN tenants t ON t.id=l.tenant_id JOIN units un ON un.id=l.unit_id JOIN properties p ON p.id=un.property_id WHERE $scope AND (t.name LIKE ? OR t.phone LIKE ? OR t.email LIKE ?) ORDER BY l.left_on IS NULL DESC, t.name LIMIT 6", [$like, $like, $like]) as $r) {
                $items[] = ['icon' => 'people', 'title' => $r['name'], 'text' => $r['property'] . ' · ' . $r['label'], 'url' => '/baux/' . $r['id']];
            }
        }
        foreach (Db::all("SELECT un.id, un.label, p.name FROM units un JOIN properties p ON p.id=un.property_id WHERE $scope AND (un.label LIKE ? OR p.name LIKE ? OR p.city LIKE ?) ORDER BY p.name, un.label LIMIT 5", [$like, $like, $like]) as $r) {
            $items[] = ['icon' => 'building', 'title' => t('Logement %s', $r['label']), 'text' => $r['name'], 'url' => '/logements/' . $r['id']];
        }
        if (Access::can('requests.view')) {
            foreach (Db::all("SELECT q.id, q.title, p.name FROM requests q JOIN properties p ON p.id=q.property_id WHERE $scope AND q.title LIKE ? ORDER BY q.id DESC LIMIT 4", [$like]) as $r) {
                $items[] = ['icon' => 'request', 'title' => $r['title'], 'text' => $r['name'], 'url' => '/demandes/' . $r['id']];
            }
        }
        foreach (Db::all("SELECT j.id, j.title, p.name FROM projects j JOIN properties p ON p.id=j.property_id WHERE $scope AND j.title LIKE ? ORDER BY j.id DESC LIMIT 4", [$like]) as $r) {
            $items[] = ['icon' => 'works', 'title' => $r['title'], 'text' => $r['name'], 'url' => '/chantiers/' . $r['id']];
        }
        foreach ($items as &$i) $i['icon'] = icon($i['icon']);
        send_json(['items' => $items]);
    }
}
