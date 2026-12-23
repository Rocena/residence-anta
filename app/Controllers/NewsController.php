<?php
declare(strict_types=1);

final class NewsController
{
    /** Nouvelles visibles : celles d'un bien accessible, et celles adressées à tous. */
    public static function visible(int $limit = 100): array
    {
        return Db::all('SELECT n.*, p.name AS property, u.name AS author FROM news n LEFT JOIN properties p ON p.id=n.property_id JOIN users u ON u.id=n.created_by
            WHERE n.property_id IS NULL OR ' . Access::scope('n.property_id') . " ORDER BY n.is_pinned DESC, n.id DESC LIMIT $limit");
    }
    public static function index(): void { page('news/index', t('Nouvelles'), ['rows' => self::visible(), 'props' => Access::properties()]); }

    public static function create(): void
    {
        $pid = input_int('property_id') ?: null;
        if ($pid) Access::property($pid);
        elseif (Auth::user()['role'] !== 'admin') throw new UserError(t('Choisissez le bien concerné.'));
        $title = need('title', t('Titre'), 150);
        $id = Db::insert('news', ['property_id' => $pid, 'title' => $title, 'body' => need('body', t('Message'), 5000), 'is_pinned' => (int) (input('is_pinned') === '1'), 'created_by' => Auth::id()]);
        $users = Db::col('SELECT DISTINCT t.user_id FROM tenants t JOIN leases l ON l.tenant_id=t.id JOIN units un ON un.id=l.unit_id WHERE t.user_id IS NOT NULL AND l.left_on IS NULL' . ($pid ? ' AND un.property_id=' . $pid : ''));
        foreach ($users as $u) Notify::user((int) $u, 'Nouvelle de la résidence : %s', [$title], '/espace/nouvelles', true);
        Audit::log('news.create', 'news', $id);
        redirect('/nouvelles', count($users) === 1 ? t('Publié. 1 locataire est prévenu.') : t('Publié. %d locataires sont prévenus.', count($users)));
    }
    public static function delete(int $id): void
    {
        $n = Db::one('SELECT * FROM news WHERE id=?', [$id]) ?? abort(404);
        if ($n['property_id'] ? !Access::seesProperty($n['property_id']) : Auth::user()['role'] !== 'admin') abort(404);
        Db::q('DELETE FROM news WHERE id=?', [$id]);
        Audit::log('news.delete', 'news', $id, ['title' => $n['title']]);
        redirect('/nouvelles', t('La nouvelle est supprimée.'));
    }
}
