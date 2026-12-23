<?php
declare(strict_types=1);

/** Support : une personne écrit à l'administration ; seuls les administrateurs voient tous les tickets. */
final class SupportController
{
    public static function index(): void
    {
        $all = Access::can('admin') && get_str('vue') === 'tous';
        $state = in_array(get_str('etat'), ['open', 'working', 'waiting', 'closed'], true) ? get_str('etat') : '';
        $where = ($all ? '1=1' : 'k.user_id=' . Auth::id()) . ($state ? " AND k.status='$state'" : '');
        page('support/index', t('Support'), ['all' => $all, 'state' => $state, 'rows' => Db::all("SELECT k.*, u.name AS author, u.role, a.name AS assignee FROM tickets k JOIN users u ON u.id=k.user_id LEFT JOIN users a ON a.id=k.assignee_id
            WHERE $where ORDER BY FIELD(k.status,'open','working','waiting','closed'), k.updated_at DESC LIMIT 200")]);
    }
    public static function createForm(): void
    {
        page('support/create', t('Écrire au support'), ['from' => get_str('page')]);
    }
    public static function create(): void
    {
        if (Auth::tooMany('ticket:' . Auth::id(), 10, 60)) throw new UserError(t('Vous avez déjà écrit plusieurs fois cette heure-ci. Nous répondons au plus vite.'));
        $subject = need('subject', t('Sujet'), 150);
        $body = need('body', t('Message'), 5000);
        $context = mb_substr(implode(' · ', array_filter([input('page', 190), label('role', Auth::user()['role']), Guide::version(), mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200)])), 0, 500);
        $id = Db::tx(static function () use ($subject, $body, $context): int {
            Auth::hit('ticket:' . Auth::id());
            $id = Db::insert('tickets', ['user_id' => Auth::id(), 'subject' => $subject, 'topic' => pick('topic', array_keys(labels('topic'))), 'context' => $context]);
            Db::insert('ticket_messages', ['ticket_id' => $id, 'user_id' => Auth::id(), 'body' => $body, 'file_id' => Files::store('file', 'support', null, null, false)]);
            Audit::log('ticket.create', 'ticket', $id);
            return $id;
        });
        foreach (Db::col("SELECT id FROM users WHERE role='admin' AND is_active=1") as $admin) Notify::user($admin, 'Nouveau ticket de support : %s', [$subject], "/support/$id", true);
        redirect("/support/$id", t('Votre message est envoyé. Vous serez prévenu dès qu’une réponse arrive.'));
    }
    private static function find(int $id): array
    {
        $k = Db::one('SELECT k.*, u.name AS author, u.role, u.email, u.phone FROM tickets k JOIN users u ON u.id=k.user_id WHERE k.id=?', [$id]);
        if (!$k || ($k['user_id'] !== Auth::id() && !Access::can('admin'))) abort(404);
        return $k;
    }
    public static function show(int $id): void
    {
        $k = self::find($id);
        $admin = Access::can('admin');
        $thread = Db::all('SELECT m.*, u.name AS author, u.role, f.original_name FROM ticket_messages m JOIN users u ON u.id=m.user_id LEFT JOIN files f ON f.id=m.file_id WHERE m.ticket_id=?' . ($admin ? '' : ' AND m.is_internal=0') . ' ORDER BY m.id', [$id]);
        page('support/show', $k['subject'], ['k' => $k, 'thread' => $thread, 'admin' => $admin, 'admins' => $admin ? Db::all("SELECT id, name FROM users WHERE role='admin' AND is_active=1 ORDER BY name") : []]);
    }
    public static function reply(int $id): void
    {
        $k = self::find($id);
        $mine = $k['user_id'] === Auth::id();
        $internal = !$mine && input('is_internal') === '1';
        $body = need('body', t('Message'), 5000);
        Db::tx(static function () use ($k, $id, $body, $internal, $mine): void {
            Db::insert('ticket_messages', ['ticket_id' => $id, 'user_id' => Auth::id(), 'body' => $body, 'is_internal' => (int) $internal, 'file_id' => Files::store('file', 'support', null, null, false)]);
            // Une réponse de la personne rouvre le ticket ; une réponse du support attend la sienne.
            $status = $internal ? $k['status'] : ($mine ? 'open' : 'waiting');
            Db::update('tickets', $id, ['status' => $status, 'updated_at' => now()] + ($mine || $internal || $k['assignee_id'] ? [] : ['assignee_id' => Auth::id()]));
        });
        if (!$internal) {
            if ($mine) { foreach ($k['assignee_id'] ? [$k['assignee_id']] : Db::col("SELECT id FROM users WHERE role='admin' AND is_active=1") as $a) Notify::user($a, 'Réponse au ticket : %s', [$k['subject']], "/support/$id"); }
            else Notify::user($k['user_id'], 'Le support vous a répondu : %s', [$k['subject']], "/support/$id", true);
        }
        redirect("/support/$id", $internal ? t('Note interne ajoutée.') : t('Message envoyé.'));
    }
    public static function close(int $id): void
    {
        $k = self::find($id);
        Db::update('tickets', $id, ['status' => 'closed', 'updated_at' => now()]);
        Audit::log('ticket.close', 'ticket', $id);
        if ($k['user_id'] !== Auth::id()) Notify::user($k['user_id'], 'Ticket réglé : %s', [$k['subject']], "/support/$id");
        redirect("/support/$id", t('Le ticket est marqué comme réglé. Répondez si le problème revient.'));
    }
    public static function manage(int $id): void
    {
        $k = self::find($id);
        $assignee = input_int('assignee_id') ?: null;
        if ($assignee && !Db::val("SELECT 1 FROM users WHERE id=? AND role='admin' AND is_active=1", [$assignee])) throw new UserError(t('Choisissez une option dans la liste.'));
        Db::update('tickets', $id, ['status' => pick('status', array_keys(labels('ticket'))), 'assignee_id' => $assignee, 'updated_at' => now()]);
        Audit::log('ticket.update', 'ticket', $id);
        redirect("/support/$id", t('Le suivi est mis à jour.'));
    }
}
