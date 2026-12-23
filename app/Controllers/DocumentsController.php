<?php
declare(strict_types=1);

final class DocumentsController
{
    public static function index(): void
    {
        page('documents/index', t('Documents'), ['props' => Access::properties(), 'leases' => self::leases(), 'rows' => Db::all('SELECT d.*, p.name AS property, t.name AS tenant, un.label FROM documents d JOIN properties p ON p.id=d.property_id
            LEFT JOIN leases l ON l.id=d.lease_id LEFT JOIN tenants t ON t.id=l.tenant_id LEFT JOIN units un ON un.id=l.unit_id WHERE ' . Access::scope('p.id') . ' ORDER BY d.id DESC LIMIT 300')]);
    }
    private static function leases(): array
    {
        $out = [];
        foreach (Db::all('SELECT l.id, t.name, un.label, p.name AS property FROM leases l JOIN tenants t ON t.id=l.tenant_id JOIN units un ON un.id=l.unit_id JOIN properties p ON p.id=un.property_id WHERE ' . Access::scope('p.id') . ' ORDER BY l.left_on IS NOT NULL, p.name, t.name') as $l) $out[$l['id']] = "{$l['name']} · {$l['property']} {$l['label']}";
        return $out;
    }
    public static function createForm(): void
    {
        $lease = (int) get_str('bail');
        page('documents/create', t('Préparer un document'), ['leases' => self::leases(), 'lease' => $lease, 'type' => get_str('type'), 'country' => $lease ? Rent::lease($lease)['country'] : null]);
    }
    public static function create(): void
    {
        $l = Rent::lease(input_int('lease_id'));
        $type = pick('type', array_keys(LegalTemplates::types($l['country'])));
        $locale = pick('locale', ['fr', 'en']);
        [$title, $body] = in_locale($locale, static fn() => [LegalTemplates::types($l['country'])[$type][0], LegalTemplates::build($type, $l)]);
        $id = Db::insert('documents', ['property_id' => $l['property_id'], 'lease_id' => $l['id'], 'type' => $type, 'title' => $title, 'locale' => $locale, 'body' => $body, 'created_by' => Auth::id()]);
        Audit::log('document.create', 'document', $id, ['type' => $type]);
        redirect("/documents/$id", t('Le brouillon est prêt. Relisez-le et complétez les parties entre crochets.'));
    }
    public static function upload(): void
    {
        $leaseId = input_int('lease_id') ?: null;
        $l = $leaseId ? Rent::lease($leaseId) : null;
        $pid = $l ? $l['property_id'] : Access::property(input_int('property_id'))['id'];
        $share = input('share') === '1';
        $title = need('title', t('Titre'), 150);
        $id = Db::tx(static function () use ($l, $leaseId, $pid, $share, $title): int {
            $file = Files::store('file', 'document', $pid, $l['tenant_id'] ?? null, $share) ?? throw new UserError(t('Choisissez un fichier à déposer.'));
            return Db::insert('documents', ['property_id' => $pid, 'lease_id' => $leaseId, 'type' => 'upload', 'title' => $title, 'locale' => locale(), 'file_id' => $file, 'shared_at' => $share ? now() : null, 'created_by' => Auth::id()]);
        });
        if ($share && $l) Notify::user($l['user_id'], 'Nouveau document : %s', [$title], '/espace/documents', true);
        Audit::log('document.upload', 'document', $id);
        redirect('/documents', t('Le document est déposé.'));
    }
    private static function find(int $id): array
    {
        $d = Db::one('SELECT * FROM documents WHERE id=?', [$id]);
        if (!$d || !Access::seesProperty($d['property_id'])) abort(404);
        return $d;
    }
    public static function edit(int $id): void
    {
        $d = self::find($id);
        if ($d['body'] === null) redirect('/fichiers/' . $d['file_id']);
        page('documents/edit', $d['title'], ['d' => $d, 'l' => Rent::lease($d['lease_id'])]);
    }
    private static function editable(array $d): void
    {
        if ($d['accepted_at']) throw new UserError(t('Le locataire a accepté ce document : il ne peut plus changer. Préparez-en un nouveau.'));
    }
    public static function save(int $id): void
    {
        $d = self::find($id);
        self::editable($d);
        if ($d['shared_at']) throw new UserError(t('Ce document est partagé avec le locataire. Retirez le partage avant de le modifier.'));
        Db::update('documents', $id, ['title' => need('title', t('Titre'), 150), 'body' => need('body', t('Texte'), 60000)]);
        redirect("/documents/$id", t('Le document est enregistré.'));
    }
    public static function share(int $id): void
    {
        $d = self::find($id);
        self::editable($d);
        if (!$d['shared_at'] && preg_match('/\[[^\]]+\]/', (string) $d['body'], $m)) throw new UserError(t('Il reste une partie à compléter : %s', $m[0]));
        $on = !$d['shared_at'];
        Db::tx(static function () use ($d, $id, $on): void {
            Db::update('documents', $id, ['shared_at' => $on ? now() : null]);
            if ($d['file_id']) Db::update('files', $d['file_id'], ['shared' => (int) $on]);
            Audit::log($on ? 'document.share' : 'document.unshare', 'document', $id);
        });
        if ($on && $d['lease_id']) Notify::user(Rent::lease($d['lease_id'])['user_id'], 'Nouveau document : %s', [$d['title']], '/espace/documents', true);
        redirect($d['body'] === null ? '/documents' : "/documents/$id", $on ? t('Le locataire voit maintenant ce document.') : t('Le locataire ne voit plus ce document.'), $on ? 'ok' : 'info');
    }
    public static function delete(int $id): void
    {
        $d = self::find($id);
        self::editable($d);
        if ($d['shared_at']) throw new UserError(t('Ce document est partagé avec le locataire. Retirez le partage avant de le supprimer.'));
        Db::q('DELETE FROM documents WHERE id=?', [$id]);
        Audit::log('document.delete', 'document', $id, ['title' => $d['title']]);
        redirect('/documents', t('Le document est supprimé.'));
    }
    /** Version à lire, imprimer ou accepter. */
    public static function read(int $id): void
    {
        $d = Db::one('SELECT * FROM documents WHERE id=?', [$id]) ?? abort(404);
        if ($d['body'] === null) abort(404);
        if (Auth::isTenant()) { if (!$d['shared_at']) abort(404); } else Access::need('documents.view');
        $l = Rent::lease($d['lease_id']);
        page('documents/read', $d['title'], ['d' => $d, 'l' => $l], 'paper');
    }
}
