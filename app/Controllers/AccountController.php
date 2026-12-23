<?php
declare(strict_types=1);

final class AccountController
{
    public static function show(): void
    {
        $codes = $_SESSION['recovery_show'] ?? null;
        unset($_SESSION['recovery_show']);
        page('account/show', t('Mon compte'), ['u' => Auth::user(), 'pending' => $_SESSION['totp_new'] ?? null, 'codes' => $codes, 'mailNew' => isset($_SESSION['mail_new']), 'methods' => Mfa::methods(Auth::user()),
            'keys' => Db::all('SELECT id, name, created_at, last_used_at FROM passkeys WHERE user_id=? ORDER BY id', [Auth::id()])]);
    }
    private static function confirmPassword(): void
    {
        $key = 'reauth:' . Auth::id();
        if (Auth::tooMany($key, 6)) throw new UserError(t('Trop d’essais. Attendez 15 minutes puis recommencez.'));
        if (!Auth::verify(is_string($_POST['current'] ?? null) ? $_POST['current'] : '', Auth::user()['password_hash'])) {
            Auth::hit($key);
            throw new UserError(t('Votre mot de passe actuel n’est pas le bon.'));
        }
    }
    public static function save(): void
    {
        Db::update('users', Auth::id(), ['name' => need('name', t('Nom complet'), 120), 'locale' => pick('locale', ['fr', 'en']), 'mail_alerts' => input('mail_alerts') === '1' ? 1 : 0]);
        locale(input('locale'));
        if (Auth::isTenant()) Db::update('tenants', Access::tenant()['id'], ['emergency_contact' => input('emergency_contact')]);
        redirect('/compte', t('Vos informations sont enregistrées.'));
    }
    public static function password(): void
    {
        self::confirmPassword();
        $new = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $u = Auth::user();
        Auth::checkStrength($new, $u);
        // Les autres appareils sont déconnectés.
        Db::update('users', $u['id'], ['password_hash' => Auth::hash($new), 'session_version' => $u['session_version'] + 1]);
        session_regenerate_id(true);
        $_SESSION['ver'] = $u['session_version'] + 1;
        Audit::log('password.change', 'user', $u['id']);
        Mfa::alert($u, t('Le mot de passe de votre compte vient d’être changé.'));
        redirect('/compte', t('Votre mot de passe est changé. Vos autres appareils ont été déconnectés.'));
    }
    public static function totpStart(): void
    {
        self::confirmPassword();
        $_SESSION['totp_new'] = Totp::newSecret();
        redirect('/compte');
    }
    public static function totpEnable(): void
    {
        $secret = $_SESSION['totp_new'] ?? null;
        if (!$secret) redirect('/compte');
        $step = Totp::check($secret, preg_replace('/\s/', '', input('code')));
        if ($step === null) throw new UserError(t('Ce code n’est pas valide. Vérifiez que l’heure de votre téléphone est automatique.'));
        Db::update('users', Auth::id(), ['totp_secret' => Auth::encrypt($secret), 'totp_last_step' => $step]);
        unset($_SESSION['totp_new']);
        Mfa::ensureCodes(Auth::id());
        Audit::log('2fa.enable', 'user', Auth::id(), ['method' => 'app']);
        Mfa::alert(Auth::user(), t('Une application d’authentification a été ajoutée à votre compte.'));
        redirect('/compte#double', t('L’application d’authentification est active.'));
    }
    public static function totpDisable(): void
    {
        self::confirmPassword();
        Db::update('users', Auth::id(), ['totp_secret' => null, 'totp_last_step' => null]);
        Mfa::cleanup(Auth::id());
        Audit::log('2fa.disable', 'user', Auth::id(), ['method' => 'app']);
        Mfa::alert(Auth::user(), t('L’application d’authentification a été retirée de votre compte.'));
        redirect('/compte#double', t('L’application d’authentification est retirée.'), 'info');
    }
    // ── Code par e-mail ─────────────────────────────────────────────────
    public static function mailStart(): void
    {
        self::confirmPassword();
        Mfa::sendMail(Auth::user(), 'enable');
        $_SESSION['mail_new'] = time();
        redirect('/compte#double', t('Un code est parti vers %s.', Mfa::maskEmail((string) Auth::user()['email'])));
    }
    public static function mailEnable(): void
    {
        if (!isset($_SESSION['mail_new'])) redirect('/compte');
        $key = 'mailenable:' . Auth::id();
        if (Auth::tooMany($key, 6)) throw new UserError(t('Trop d’essais. Attendez 15 minutes puis recommencez.'));
        if (!Mfa::checkMail(Auth::user(), 'enable', preg_replace('/\s/', '', input('code')))) {
            Auth::hit($key);
            throw new UserError(t('Ce code n’est pas valide ou a expiré. Demandez-en un nouveau.'));
        }
        unset($_SESSION['mail_new']);
        Db::update('users', Auth::id(), ['mfa_email' => 1]);
        Mfa::ensureCodes(Auth::id());
        Audit::log('2fa.enable', 'user', Auth::id(), ['method' => 'email']);
        Mfa::alert(Auth::user(), t('Le code par e-mail a été activé sur votre compte.'));
        redirect('/compte#double', t('Le code par e-mail est actif.'));
    }
    public static function mailDisable(): void
    {
        self::confirmPassword();
        Db::update('users', Auth::id(), ['mfa_email' => 0]);
        Mfa::cleanup(Auth::id());
        Audit::log('2fa.disable', 'user', Auth::id(), ['method' => 'email']);
        Mfa::alert(Auth::user(), t('Le code par e-mail a été retiré de votre compte.'));
        redirect('/compte#double', t('Le code par e-mail est retiré.'), 'info');
    }
    public static function recoveryNew(): void
    {
        self::confirmPassword();
        if (!Mfa::has(Auth::user())) throw new UserError(t('Activez d’abord une méthode de double vérification.'));
        Mfa::ensureCodes(Auth::id(), true);
        Audit::log('2fa.recovery_new', 'user', Auth::id());
        Mfa::alert(Auth::user(), t('De nouveaux codes de secours ont été créés. Les anciens ne marchent plus.'));
        redirect('/compte#double', t('Voici vos nouveaux codes de secours. Les anciens ne marchent plus.'));
    }
    // ── Clés d'accès ────────────────────────────────────────────────────
    public static function passkeyOptions(): void
    {
        self::confirmPassword();
        $_SESSION['passkey_name'] = input('name', 80) ?: t('Clé d’accès');
        send_json(WebAuthn::createOptions(Auth::user()));
    }
    public static function passkeyAdd(): void
    {
        if (!isset($_SESSION['passkey_name'])) throw new UserError(t('La demande a expiré. Recommencez.'));
        if ((int) Db::val('SELECT COUNT(*) FROM passkeys WHERE user_id=?', [Auth::id()]) >= 10) throw new UserError(t('Dix clés d’accès au plus. Retirez-en une d’abord.'));
        WebAuthn::register(Auth::user(), WebAuthn::unb64(input('clientData', 4000)), WebAuthn::unb64(input('attestation', 8000)), $_SESSION['passkey_name']);
        unset($_SESSION['passkey_name']);
        Mfa::ensureCodes(Auth::id());
        Mfa::alert(Auth::user(), t('Une clé d’accès a été ajoutée à votre compte.'));
        redirect('/compte#double', t('La clé d’accès est enregistrée. Vous pouvez l’utiliser à la prochaine connexion.'));
    }
    public static function passkeyRemove(int $id): void
    {
        self::confirmPassword();
        if (!Db::q('DELETE FROM passkeys WHERE id=? AND user_id=?', [$id, Auth::id()])->rowCount()) abort(404);
        Mfa::cleanup(Auth::id());
        Audit::log('passkey.remove', 'user', Auth::id(), ['passkey' => $id]);
        Mfa::alert(Auth::user(), t('Une clé d’accès a été retirée de votre compte.'));
        redirect('/compte#double', t('La clé d’accès est retirée.'), 'info');
    }
    /** Droit d'accès : copie des données personnelles de la personne connectée. */
    public static function export(): void
    {
        self::confirmPassword();
        $id = Auth::id();
        $data = ['compte' => Db::one('SELECT name, email, phone, role, locale, last_login_at, created_at FROM users WHERE id=?', [$id]),
            'consentements' => Db::all('SELECT document, version, accepted_at FROM consents WHERE user_id=?', [$id]),
            'messages' => Db::all('SELECT body, created_at FROM comments WHERE user_id=? AND is_internal=0', [$id])];
        if (Auth::isTenant()) {
            $t = Access::tenant();
            $data['locataire'] = ['name' => $t['name'], 'email' => $t['email'], 'phone' => $t['phone'], 'emergency_contact' => $t['emergency_contact']];
            $data['baux'] = Db::all('SELECT p.name, un.label, l.start_date, l.end_date, l.left_on, l.rent, l.charges, l.deposit FROM leases l JOIN units un ON un.id=l.unit_id JOIN properties p ON p.id=un.property_id WHERE l.tenant_id=?', [$t['id']]);
            $data['paiements'] = Db::all('SELECT y.amount, y.method, y.paid_on, y.external_ref, y.status FROM payments y JOIN leases l ON l.id=y.lease_id WHERE l.tenant_id=?', [$t['id']]);
            $data['demandes'] = Db::all('SELECT title, category, status, created_at FROM requests WHERE tenant_id=?', [$t['id']]);
        }
        Audit::log('data.export', 'user', $id);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="anta-mes-donnees.json"');
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
    public static function notifications(): void
    {
        page('account/notifications', t('Notifications'), ['items' => Db::all('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 60', [Auth::id()])]);
    }
    /** Interrogée toutes les 20 secondes par les écrans ouverts : très légère. */
    public static function live(): void { send_json(Notify::pulse()); }
    public static function openNotification(int $id): void
    {
        $n = Db::one('SELECT * FROM notifications WHERE id=? AND user_id=?', [$id, Auth::id()]) ?? abort(404);
        if (!$n['read_at']) Db::update('notifications', $id, ['read_at' => now()]);
        redirect($n['url']);
    }
    public static function readAll(): void
    {
        Db::q('UPDATE notifications SET read_at=? WHERE user_id=? AND read_at IS NULL', [now(), Auth::id()]);
        redirect('/notifications');
    }
}
