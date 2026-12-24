<?php
declare(strict_types=1);

/** Aide, premiers pas et nouveautés. Les textes longs sont dans app/help/<langue>.php. */
final class Guide
{
    public static function content(): array
    {
        static $cache = [];
        return $cache[locale()] ??= require ROOT . '/app/help/' . locale() . '.php';
    }
    public static function allowed(array $roles): bool
    {
        if (in_array('public', $roles, true)) return true;
        $u = Auth::user();
        if (!$u) return false;
        return in_array($u['role'], $roles, true) || in_array(Auth::isTenant() ? 'tenant' : 'staff', $roles, true);
    }
    /** Articles que la personne connectée (ou anonyme) peut lire. $whole : l'administrateur reçoit aussi ceux des locataires. */
    public static function articles(bool $whole = false): array
    {
        $whole = $whole && Access::can('admin');
        return array_filter(self::content()['articles'], static fn($a) => $whole || self::allowed($a['roles']));
    }
    public static function search(string $q): array
    {
        $words = array_filter(preg_split('/\s+/u', self::fold($q)), static fn($w) => mb_strlen($w) > 2);
        if (!$words) return [];
        $scored = [];
        foreach (self::articles() as $slug => $a) {
            $title = self::fold($a['title'] . ' ' . $a['summary']);
            $body = self::fold($a['body']);
            $score = 0;
            foreach ($words as $w) $score += (str_contains($title, $w) ? 3 : 0) + (str_contains($body, $w) ? 1 : 0);
            if ($score) $scored[$slug] = $score;
        }
        arsort($scored);
        return array_slice(array_keys($scored), 0, 6);
    }
    private static function fold(string $s): string
    {
        $s = mb_strtolower($s);
        return strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'ç' => 'c', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ù' => 'u', 'û' => 'u', '’' => "'"]);
    }

    /** Les étapes du guide de départ, chacune avec son dessin (app/scenes.php). */
    public static function tour(): array
    {
        $who = Auth::isTenant() ? 'tenant' : 'staff';
        $art = ['staff' => ['today', 'facade', 'link', 'money'], 'tenant' => ['rent', 'receipt', 'repair', 'folder']][$who];
        return array_map(static fn($s, $a) => ['title' => $s[0], 'text' => $s[1], 'art' => $a], self::content()['tour'][$who], $art);
    }

    // ── Nouveautés ─────────────────────────────────────────────────────────
    public static function updates(): array
    {
        $out = [];
        foreach (require ROOT . '/app/help/updates.php' as $v) {
            $items = array_values(array_filter($v['items'], static fn($i) => self::allowed($i['roles'])));
            if ($items) $out[] = ['version' => $v['version'], 'date' => $v['date'], 'items' => array_map(static fn($i) => ['title' => $i[locale()][0], 'text' => $i[locale()][1], 'link' => $i['link'], 'icon' => $i['icon'] ?? 'news', 'art' => $i['art'] ?? $i['icon'] ?? 'news'], $items)];
        }
        return $out;
    }
    public static function version(): string { return (require ROOT . '/app/help/updates.php')[0]['version']; }
    /** Nouveautés pas encore vues ; rien pour une personne qui vient d'arriver. */
    public static function unseen(): ?array
    {
        $u = Auth::user();
        if (!$u || !$u['welcomed_at'] || version_compare($u['seen_version'] ?: '0', self::version(), '>=')) return null;
        return self::updates()[0] ?? null;
    }

    // ── Premiers pas : calculés d'après ce qui existe vraiment ─────────────
    public static function checklist(): array
    {
        $u = Auth::user();
        if (!$u || $u['start_hidden']) return [];
        $steps = [];
        $add = static function (bool $done, string $title, string $url, string $cta) use (&$steps): void { $steps[] = compact('done', 'title', 'url', 'cta'); };
        if (Auth::isTenant()) {
            $t = Access::tenant();
            $add((bool) Db::val('SELECT 1 FROM documents d JOIN leases l ON l.id=d.lease_id WHERE l.tenant_id=? AND d.shared_at IS NOT NULL', [$t['id']]), t('Lire votre contrat'), '/espace/documents', t('Ouvrir'));
            $add($t['emergency_contact'] !== '', t('Indiquer une personne à prévenir'), '/compte', t('Compléter'));
            $add((bool) Db::val('SELECT 1 FROM payments y JOIN leases l ON l.id=y.lease_id WHERE l.tenant_id=?', [$t['id']]), t('Déclarer votre premier paiement'), '/espace/payer', t('Déclarer'));
        } else {
            $admin = $u['role'] === 'admin';
            if ($admin) $add(setting('company_email') !== '' && setting('company_address') !== '', t('Compléter les informations de votre organisation'), '/reglages', t('Compléter'));
            if (Access::can('properties.edit')) $add((bool) Db::val('SELECT 1 FROM properties WHERE ' . Access::scope('id') . ' LIMIT 1'), t('Ajouter votre premier bien et ses logements'), '/biens', t('Ajouter'));
            if (Access::can('tenants.edit')) $add((bool) Db::val('SELECT 1 FROM leases l JOIN units un ON un.id=l.unit_id WHERE ' . Access::scope('un.property_id') . ' LIMIT 1'), t('Accueillir un locataire avec le lien d’entrée'), '/dossiers/nouveau', t('Commencer'));
            if ($admin) $add((int) Db::val("SELECT COUNT(*) FROM users WHERE role<>'tenant'") > 1, t('Inviter votre équipe'), '/equipe', t('Inviter'));
            if (Access::can('books.edit')) $add((bool) Db::val('SELECT 1 FROM money_accounts LIMIT 1'), t('Créer vos comptes : caisse, Mobile Money, banque'), '/comptabilite/comptes', t('Créer'));
            $add(Mfa::has($u), t('Activer la double vérification'), '/compte', t('Activer'));
        }
        return array_filter($steps, static fn($s) => !$s['done']) ? $steps : [];
    }
}
