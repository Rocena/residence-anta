<?php
declare(strict_types=1);

final class TeamController
{
    public static function index(): void
    {
        $users = Db::all("SELECT * FROM users WHERE role<>'tenant' ORDER BY is_active DESC, name");
        foreach ($users as &$u) $u['properties'] = array_map('intval', Db::col('SELECT property_id FROM user_properties WHERE user_id=?', [$u['id']]));
        unset($u);
        $invite = $_SESSION['team_invite'] ?? null;
        unset($_SESSION['team_invite']);
        page('team/index', t('Équipe'), ['users' => $users, 'props' => Access::properties(), 'invite' => $invite]);
    }
    private static function properties(): array
    {
        $ids = $_POST['properties'] ?? [];
        if (!is_array($ids)) abort(400);
        $ids = array_map('intval', array_filter($ids, 'is_string'));
        return array_values(array_intersect($ids, array_column(Access::properties(), 'id')));
    }
    private static function assign(int $userId, array $ids): void
    {
        Db::q('DELETE FROM user_properties WHERE user_id=?', [$userId]);
        foreach ($ids as $p) Db::insert('user_properties', ['user_id' => $userId, 'property_id' => $p]);
    }
    private static function unique(?string $email, ?string $phone, int $except = 0): void
    {
        if (Db::val('SELECT 1 FROM users WHERE id<>? AND ((email IS NOT NULL AND email=?) OR (phone IS NOT NULL AND phone=?))', [$except, $email, $phone])) throw new UserError(t('Un autre compte utilise déjà cet e-mail ou ce téléphone.'));
    }
    public static function create(): void
    {
        $data = ['name' => need('name', t('Nom complet'), 120), 'email' => clean_email(need('email', t('E-mail'))), 'phone' => clean_phone(input('phone', 30)), 'role' => pick('role', Access::ROLES), 'locale' => pick('locale', ['fr', 'en'])];
        self::unique($data['email'], $data['phone']);
        $id = Db::tx(static function () use ($data): int {
            $id = Db::insert('users', $data);
            self::assign($id, self::properties());
            Audit::log('user.create', 'user', $id, ['role' => $data['role']]);
            return $id;
        });
        self::sendInvite($id);
        redirect('/equipe', t('%s fait partie de l’équipe. Envoyez-lui son lien d’accès.', $data['name']));
    }
    private static function sendInvite(int $id): void
    {
        $u = Db::one("SELECT * FROM users WHERE id=? AND role<>'tenant' AND is_active=1", [$id]) ?? abort(404);
        $link = url('/acces/' . Auth::makeToken($id, 72));
        $text = in_locale($u['locale'], static fn() => t('Bonjour %s. Voici votre accès à ANTA immo. Ce lien fonctionne pendant 3 jours : %s', $u['name'], $link));
        $sent = in_locale($u['locale'], static fn() => Notify::mail($u['email'], t('Votre accès à ANTA immo'), $text));
        $_SESSION['team_invite'] = ['name' => $u['name'], 'phone' => $u['phone'], 'link' => $link, 'text' => $text, 'sent' => $sent];
        Audit::log('user.invite', 'user', $id);
    }
    public static function invite(int $id): void
    {
        self::sendInvite($id);
        redirect('/equipe', t('Le lien d’accès est prêt.'));
    }
    public static function update(int $id): void
    {
        $u = Db::one("SELECT * FROM users WHERE id=? AND role<>'tenant'", [$id]) ?? abort(404);
        $data = ['name' => need('name', t('Nom complet'), 120), 'email' => clean_email(need('email', t('E-mail'))), 'phone' => clean_phone(input('phone', 30)), 'role' => pick('role', Access::ROLES), 'is_active' => (int) (input('is_active') === '1')];
        self::unique($data['email'], $data['phone'], $id);
        if ($id === Auth::id() && ($data['role'] !== 'admin' || !$data['is_active'])) throw new UserError(t('Vous ne pouvez pas retirer vos propres droits. Demandez à un autre administrateur.'));
        Db::tx(static function () use ($id, $u, $data): void {
            // Un changement de droits déconnecte la personne immédiatement.
            $changed = $u['role'] !== $data['role'] || $u['is_active'] !== $data['is_active'];
            Db::update('users', $id, $data + ['session_version' => $u['session_version'] + ($changed ? 1 : 0)]);
            self::assign($id, self::properties());
            if (input('reset_2fa') === '1' && $id !== Auth::id()) {
                Db::update('users', $id, ['totp_secret' => null, 'totp_last_step' => null, 'mfa_email' => 0, 'recovery_codes' => null, 'session_version' => $u['session_version'] + 1]);
                Db::q('DELETE FROM passkeys WHERE user_id=?', [$id]);
                Audit::log('2fa.reset', 'user', $id);
                Mfa::alert($u, t('Un administrateur a retiré la double vérification de votre compte. Activez-la de nouveau à votre prochaine connexion.'));
            }
            Audit::log('user.update', 'user', $id, ['role' => $data['role'], 'actif' => $data['is_active']]);
        });
        redirect('/equipe', t('Les droits de %s sont enregistrés.', $data['name']));
    }

    public const COMPANY = ['company_name', 'company_address', 'company_number', 'company_email', 'company_phone', 'company_director', 'company_host'];
    public static function settings(): void { page('team/settings', t('Réglages')); }
    public static function saveSettings(): void
    {
        need('company_name', t('Nom de votre organisation'), 120);
        foreach (self::COMPANY as $k) setting($k, $k === 'company_email' ? (string) clean_email(input($k)) : input($k, 300));
        $force = input('require_2fa') === '1' ? '1' : '0';
        if ($force === '1' && !Mfa::has(Auth::user())) throw new UserError(t('Activez d’abord la double vérification sur votre propre compte.'));
        setting('require_2fa', $force);
        Audit::log('settings.update');
        redirect('/reglages', t('Les réglages sont enregistrés.'));
    }
    public static function saveAuto(): void
    {
        foreach (['auto_reminders', 'auto_followups', 'auto_weekly'] as $k) setting($k, input($k) === '1' ? '1' : '0');
        Audit::log('settings.auto');
        redirect('/reglages', t('Les réglages sont enregistrés.'));
    }
    public static function audit(): void
    {
        $page = min(10000, max(1, (int) get_str('page')));
        page('team/audit', t('Journal'), ['page' => $page, 'rows' => Db::all('SELECT a.*, u.name FROM audit_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 51 OFFSET ' . ($page - 1) * 50)]);
    }
}
