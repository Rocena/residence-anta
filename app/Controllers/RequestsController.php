<?php
declare(strict_types=1);

final class RequestsController
{
    public static function index(): void
    {
        $state = in_array(get_str('etat'), ['resolved', 'mine'], true) ? get_str('etat') : 'open';
        $where = ['open' => "q.status<>'resolved'", 'resolved' => "q.status='resolved'", 'mine' => "q.status<>'resolved' AND q.assignee_id=" . Auth::id()][$state];
        page('requests/index', t('Demandes'), ['state' => $state, 'props' => Access::properties(), 'rows' => Db::all(
            "SELECT q.*, p.name AS property, un.label, t.name AS tenant, u.name AS assignee FROM requests q JOIN properties p ON p.id=q.property_id LEFT JOIN units un ON un.id=q.unit_id
             LEFT JOIN tenants t ON t.id=q.tenant_id LEFT JOIN users u ON u.id=q.assignee_id WHERE $where AND " . Access::scope('p.id') . ' ORDER BY q.is_urgent DESC, q.updated_at DESC LIMIT 200')]);
    }
    public static function create(): void
    {
        $p = Access::property(input_int('property_id'));
        $id = self::add($p['id'], null, null);
        redirect("/demandes/$id", t('La demande est créée.'));
    }
    /** Création commune à l'équipe et aux locataires. */
    public static function add(int $propertyId, ?int $unitId, ?int $tenantId): int
    {
        $category = pick('category', array_keys(labels('category')));
        // Sans sujet écrit, la catégorie choisie en image sert de titre.
        $title = input('title', 150) ?: label('category', $category);
        $data = ['property_id' => $propertyId, 'unit_id' => $unitId, 'tenant_id' => $tenantId, 'category' => $category,
            'title' => $title, 'is_urgent' => (int) (input('is_urgent') === '1'), 'created_by' => Auth::id()];
        $id = Db::tx(static function () use ($data, $propertyId, $tenantId): int {
            $id = Db::insert('requests', $data);
            self::say($id, $propertyId, $tenantId);
            return $id;
        });
        // Une seule personne suit ce bien, en plus des administrateurs : la demande lui revient d'office.
        $team = array_filter(Access::staffOf($propertyId, 'requests.edit'), static fn($u) => $u['role'] !== 'admin');
        if ($tenantId && count($team) === 1 && setting('auto_followups') !== '0') Db::update('requests', $id, ['assignee_id' => current($team)['id']]);
        Notify::staff($propertyId, 'requests.edit', $data['is_urgent'] ? 'Demande urgente : %s' : 'Nouvelle demande : %s', [$title], "/demandes/$id", (bool) $data['is_urgent']);
        return $id;
    }
    /** Ajoute un message : un texte, une photo ou la voix. Un seul des trois suffit. */
    public static function say(int $id, int $propertyId, ?int $tenantId, bool $internal = false): void
    {
        $body = input('body', 5000);
        $photo = Files::store('file', 'request', $propertyId, $tenantId, !$internal);
        try { $voice = Files::store('voice', 'request', $propertyId, $tenantId, !$internal, true); }
        catch (Throwable $e) { Files::remove($photo); throw $e; } // rien ne reste d'un envoi refusé
        $files = array_values(array_filter([$photo, $voice]));
        if ($body === '' && !$files) throw new UserError(t('Écrivez un message, prenez une photo ou enregistrez votre voix.'));
        foreach ($files ?: [null] as $i => $file) Db::insert('comments', ['request_id' => $id, 'user_id' => Auth::id(), 'body' => $i ? '' : $body, 'is_internal' => (int) $internal, 'file_id' => $file]);
    }
    private static function find(int $id): array
    {
        $q = Db::one('SELECT q.*, p.name AS property, un.label, t.name AS tenant, t.phone, t.user_id AS tenant_user FROM requests q JOIN properties p ON p.id=q.property_id
            LEFT JOIN units un ON un.id=q.unit_id LEFT JOIN tenants t ON t.id=q.tenant_id WHERE q.id=?', [$id]);
        if (!$q || !Access::seesProperty($q['property_id'])) abort(404);
        return $q;
    }
    public static function thread(string $column, int $id, bool $internal = true): array
    {
        return Db::all("SELECT c.*, u.name AS author, u.role, f.original_name, f.mime FROM comments c JOIN users u ON u.id=c.user_id LEFT JOIN files f ON f.id=c.file_id WHERE c.$column=?" . ($internal ? '' : ' AND c.is_internal=0') . ' ORDER BY c.id', [$id]);
    }
    public static function show(int $id): void
    {
        $q = self::find($id);
        page('requests/show', $q['title'], ['q' => $q, 'thread' => self::thread('request_id', $id), 'staff' => Access::staffOf($q['property_id'], 'requests.edit')]);
    }
    public static function update(int $id): void
    {
        $q = self::find($id);
        $status = pick('status', array_keys(labels('request')));
        $who = Access::pickStaff('assignee_id', $q['property_id']);
        Db::update('requests', $id, ['status' => $status, 'assignee_id' => $who, 'is_urgent' => (int) (input('is_urgent') === '1'), 'updated_at' => now()]);
        Audit::log('request.update', 'request', $id, ['status' => $status]);
        if ($who !== $q['assignee_id']) Notify::user($who, 'On vous a confié : %s', [$q['title']], "/demandes/$id", true);
        if ($status !== $q['status']) Notify::user($q['tenant_user'], $status === 'resolved' ? 'Demande résolue : %s' : 'Votre demande avance : %s', [$q['title']], "/espace/demandes/$id", $status === 'resolved');
        redirect("/demandes/$id", t('La demande est mise à jour.'));
    }
    public static function reply(int $id): void
    {
        $q = self::find($id);
        $internal = input('is_internal') === '1' || !$q['tenant_id'];
        self::say($id, $q['property_id'], $q['tenant_id'], $internal);
        Db::update('requests', $id, ['updated_at' => now(), 'status' => $q['status'] === 'new' ? 'in_progress' : $q['status']]);
        if (!$internal) Notify::user($q['tenant_user'], 'Réponse à votre demande : %s', [$q['title']], "/espace/demandes/$id", true);
        redirect("/demandes/$id", $internal ? t('Note ajoutée. Le locataire ne la voit pas.') : t('Réponse envoyée.'));
    }
    public static function toProject(int $id): void
    {
        $q = self::find($id);
        if ($q['project_id']) redirect('/chantiers/' . $q['project_id']);
        $pid = Db::tx(static function () use ($q, $id): int {
            $pid = Db::insert('projects', ['property_id' => $q['property_id'], 'title' => $q['title'], 'description' => t('Créé depuis la demande n° %d.', $id), 'lead_id' => $q['assignee_id'], 'created_by' => Auth::id()]);
            Db::update('requests', $id, ['project_id' => $pid, 'status' => 'in_progress', 'updated_at' => now()]);
            return $pid;
        });
        redirect("/chantiers/$pid", t('Le chantier est créé. Ajoutez les tâches et le budget.'));
    }
}
