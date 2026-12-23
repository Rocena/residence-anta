<?php
declare(strict_types=1);

final class ProjectsController
{
    public static function index(): void
    {
        $done = get_str('etat') === 'done';
        page('projects/index', t('Chantiers'), ['done' => $done, 'props' => Access::properties(), 'rows' => Db::all(
            "SELECT j.*, p.name AS property, p.country, u.name AS lead_name, (SELECT COUNT(*) FROM tasks k WHERE k.project_id=j.id) AS total, (SELECT COUNT(*) FROM tasks k WHERE k.project_id=j.id AND k.done_at IS NOT NULL) AS finished
             FROM projects j JOIN properties p ON p.id=j.property_id LEFT JOIN users u ON u.id=j.lead_id WHERE j.status" . ($done ? "='done'" : "<>'done'") . ' AND ' . Access::scope('p.id') . ' ORDER BY j.due_date IS NULL, j.due_date, j.id DESC')]);
    }
    private static function find(int $id): array
    {
        $j = Db::one('SELECT j.*, p.name AS property, p.country FROM projects j JOIN properties p ON p.id=j.property_id WHERE j.id=?', [$id]);
        if (!$j || !Access::seesProperty($j['property_id'])) abort(404);
        return $j;
    }
    private static function read(array $p): array
    {
        return ['title' => need('title', t('Nom du chantier'), 150), 'description' => input('description', 5000), 'due_date' => input_date('due_date', t('Fin prévue'), false),
            'budget' => input('budget') === '' ? 0 : parse_money(input('budget'), $p['country']), 'lead_id' => Access::pickStaff('lead_id', $p['id'])];
    }
    public static function create(): void
    {
        $p = Access::property(input_int('property_id'));
        $data = self::read($p);
        $flags = Control::projectFlags((int) $data['budget'], $p);
        $id = Db::insert('projects', $data + ['property_id' => $p['id'], 'created_by' => Auth::id(), 'flags' => implode(',', $flags)]);
        Audit::log('project.create', 'project', $id, ['budget' => $data['budget']]);
        Notify::user($data['lead_id'], 'On vous a confié : %s', [$data['title']], "/chantiers/$id", true);
        Control::alert((int) $p['id'], $flags, $data['title'], "/chantiers/$id");
        redirect("/chantiers/$id", $data['budget'] > 0 && Access::can('expenses.add') ? t('Le chantier est créé. Demandez maintenant la dépense prévue.') : t('Le chantier est créé. Ajoutez les premières tâches.'));
    }
    public static function show(int $id): void
    {
        $j = self::find($id);
        page('projects/show', $j['title'], ['j' => $j, 'staff' => Access::staffOf($j['property_id']), 'thread' => RequestsController::thread('project_id', $id),
            'tasks' => Db::all('SELECT k.*, u.name AS assignee FROM tasks k LEFT JOIN users u ON u.id=k.assignee_id WHERE k.project_id=? ORDER BY k.done_at IS NOT NULL, k.due_date IS NULL, k.due_date, k.id', [$id]),
            'expenses' => Access::can('expenses.view') ? Db::all('SELECT * FROM expenses WHERE project_id=? ORDER BY spent_on DESC', [$id]) : null]);
    }
    public static function update(int $id): void
    {
        $j = self::find($id);
        $data = self::read(['id' => $j['property_id'], 'country' => $j['country']]) + ['status' => pick('status', array_keys(labels('project')))];
        if ((int) $data['budget'] > (int) $j['budget']) {
            $flags = Control::projectFlags((int) $data['budget'], ['country' => $j['country']], $id);
            $data['flags'] = implode(',', $flags);
            Control::alert((int) $j['property_id'], $flags, $data['title'], "/chantiers/$id");
        }
        Db::update('projects', $id, $data);
        Audit::log('project.update', 'project', $id, ['status' => $data['status'], 'budget' => $data['budget']]);
        if ($data['lead_id'] !== $j['lead_id']) Notify::user($data['lead_id'], 'On vous a confié : %s', [$data['title']], "/chantiers/$id", true);
        redirect("/chantiers/$id", t('Le chantier est enregistré.'));
    }
    public static function addTask(int $id): void
    {
        $j = self::find($id);
        $title = need('title', t('Tâche'));
        $who = Access::pickStaff('assignee_id', $j['property_id']);
        Db::insert('tasks', ['project_id' => $id, 'title' => $title, 'assignee_id' => $who, 'due_date' => input_date('due_date', t('Pour le'), false)]);
        if ($j['status'] === 'planned') Db::update('projects', $id, ['status' => 'active']);
        Notify::user($who, 'Nouvelle tâche pour vous : %s', [$title], "/chantiers/$id", true);
        redirect("/chantiers/$id", t('Tâche ajoutée.'));
    }
    public static function toggleTask(int $id): void
    {
        $k = Db::one('SELECT * FROM tasks WHERE id=?', [$id]) ?? abort(404);
        $j = self::find($k['project_id']);
        $done = !$k['done_at'];
        Db::update('tasks', $id, ['done_at' => $done ? now() : null, 'done_by' => $done ? Auth::id() : null]);
        if ($done) Notify::user($j['lead_id'], 'Tâche terminée : %s', [$k['title']], '/chantiers/' . $j['id']);
        redirect('/chantiers/' . $j['id'], $done ? t('Tâche terminée.') : t('Tâche rouverte.'));
    }
    public static function comment(int $id): void
    {
        $j = self::find($id);
        Db::insert('comments', ['project_id' => $id, 'user_id' => Auth::id(), 'body' => need('body', t('Message'), 5000), 'is_internal' => 1, 'file_id' => Files::store('file', 'project', $j['property_id'], null, false)]);
        $people = array_unique(array_filter([...Db::col('SELECT DISTINCT user_id FROM comments WHERE project_id=?', [$id]), ...Db::col('SELECT DISTINCT assignee_id FROM tasks WHERE project_id=?', [$id]), $j['lead_id'], $j['created_by']]));
        foreach ($people as $u) Notify::user((int) $u, 'Nouveau message dans : %s', [$j['title']], "/chantiers/$id");
        redirect("/chantiers/$id", t('Message envoyé à l’équipe.'));
    }
}
