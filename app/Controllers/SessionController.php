<?php
declare(strict_types=1);

final class SessionController
{
    public static function form(): void
    {
        if (Auth::user()) redirect('/');
        page('session/login', t('Connexion'), [], 'door');
    }

    public static function login(): void
    {
        $id = need('identifier', t('Téléphone ou e-mail'));
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        // Le téléphone se compare sans espaces ni tirets.
        $login = str_contains($id, '@') ? mb_strtolower($id) : preg_replace(['/[^\d+]/', '/^00/'], ['', '+'], $id);
        $ip = client_ip();
        if (Auth::tooMany("login:$login:$ip", 6) || Auth::tooMany("login:$login", 40) || Auth::tooMany("ip:$ip", 60)) {
            throw new UserError(t('Trop d’essais. Attendez 15 minutes puis recommencez.'));
        }
        $user = self::find($login);
        if (!Auth::verify($password, $user['password_hash'] ?? null)) {
            foreach (["login:$login:$ip", "login:$login", "ip:$ip"] as $k) Auth::hit($k);
            throw new UserError(t('L’identifiant ou le mot de passe ne correspond pas. Vérifiez-les, ou demandez un nouveau mot de passe.'));
        }
        if (Mfa::has($user)) {
            session_regenerate_id(true);
            $_SESSION['second'] = ['uid' => $user['id'], 'at' => time()];
            redirect('/connexion/code');
        }
        self::enter($user);
    }

    /** Retrouve le compte. Un numéro écrit sans indicatif est essayé pour chaque pays ; s'il correspond à deux comptes, il faut l'indicatif. */
    private static function find(string $login): ?array
    {
        $try = [$login];
        if (preg_match('/^\d{7,10}$/', $login)) foreach (Countries::codes() as $k) $try[] = Countries::get($k)['dial'] . ($k === 'GH' ? ltrim($login, '0') : $login);
        $in = implode(',', array_fill(0, count($try), '?'));
        $rows = Db::all("SELECT * FROM users WHERE is_active=1 AND (email=? OR phone IN ($in)) LIMIT 2", [$login, ...$try]);
        return count($rows) === 1 ? $rows[0] : null;
    }
    private static function enter(array $user): never
    {
        unset($_SESSION['second'], $_SESSION['mailcode'], $_SESSION['webauthn']);
        $next = $_SESSION['next'] ?? '/';
        Auth::login($user);
        redirect(str_starts_with($next, '/') && !str_starts_with($next, '//') ? $next : '/');
    }

    private static function second(): array
    {
        $s = $_SESSION['second'] ?? null;
        if (!$s || time() - $s['at'] > 600) redirect('/connexion');
        return Db::one('SELECT * FROM users WHERE id=? AND is_active=1', [$s['uid']]) ?? redirect('/connexion');
    }
    public static function codeForm(): void
    {
        $user = self::second();
        $methods = Mfa::methods($user);
        $way = get_str('methode');
        // Par défaut : la méthode la plus sûre que la personne a activée.
        if (!in_array($way, [...$methods, 'recovery'], true)) $way = $methods[0] ?? 'recovery';
        page('session/code', t('Double vérification'), ['methods' => $methods, 'way' => $way, 'mail' => $user['email'] ? Mfa::maskEmail($user['email']) : '',
            'sent' => ($_SESSION['mailcode']['uid'] ?? 0) === (int) $user['id']], 'door');
    }
    public static function sendCode(): void
    {
        $user = self::second();
        if (!in_array('email', Mfa::methods($user), true)) abort(403);
        Mfa::sendMail($user, 'login');
        redirect('/connexion/code?methode=email', t('Le code est parti. Regardez aussi dans les courriers indésirables.'));
    }
    public static function code(): void
    {
        $user = self::second();
        $key = 'totp:' . $user['id'];
        if (Auth::tooMany($key, 6)) throw new UserError(t('Trop d’essais. Attendez 15 minutes puis recommencez.'));
        $code = strtolower(preg_replace('/[\s-]/', '', input('code')));
        $way = pick('method', ['app', 'email', 'recovery']);
        $methods = Mfa::methods($user);
        if ($way !== 'recovery' && !in_array($way, $methods, true)) abort(403);
        $ok = Db::tx(static function () use ($user, $code, $way): bool {
            $u = Db::one('SELECT * FROM users WHERE id=? FOR UPDATE', [$user['id']]);
            if ($way === 'app') {
                if (!preg_match('/^\d{6}$/', $code)) return false;
                $step = Totp::check(Auth::decrypt($u['totp_secret']), $code, $u['totp_last_step']);
                if ($step !== null) Db::update('users', $u['id'], ['totp_last_step' => $step]);
                return $step !== null;
            }
            if ($way === 'email') return preg_match('/^\d{6}$/', $code) === 1 && Mfa::checkMail($u, 'login', $code);
            return $code !== '' && Mfa::useRecovery($u, $code);
        });
        if (!$ok) {
            Auth::hit($key);
            throw new UserError(t('Ce code n’est pas valide ou a déjà servi. Attendez le prochain code puis réessayez.'));
        }
        self::enter($user);
    }

    // ── Clé d'accès : deuxième étape, ou connexion sans mot de passe ──────
    public static function passkeyOptions(): void
    {
        $s = $_SESSION['second'] ?? null;
        if ($s && time() - $s['at'] <= 600) {
            $user = self::second();
            send_json(WebAuthn::getOptions($user, 'second:' . $user['id']));
        }
        if (Auth::tooMany('passkey:' . client_ip(), 30)) throw new UserError(t('Trop d’essais. Attendez 15 minutes puis recommencez.'));
        send_json(WebAuthn::getOptions(null, 'login'));
    }
    public static function passkey(): void
    {
        $ip = client_ip();
        if (Auth::tooMany('passkey:' . $ip, 30)) throw new UserError(t('Trop d’essais. Attendez 15 minutes puis recommencez.'));
        $s = $_SESSION['second'] ?? null;
        $second = $s && time() - $s['at'] <= 600;
        $purpose = $second ? 'second:' . $s['uid'] : 'login';
        try {
            $key = WebAuthn::verify($purpose, WebAuthn::unb64(input('id', 400)), WebAuthn::unb64(input('clientData', 4000)), WebAuthn::unb64(input('authData', 4000)), WebAuthn::unb64(input('signature', 1000)), $second ? (int) $s['uid'] : null);
        } catch (UserError $e) {
            Auth::hit('passkey:' . $ip);
            throw $e;
        }
        if ($second && (int) $key['user_id'] !== (int) $s['uid']) { Auth::hit('passkey:' . $ip); throw new UserError(t('Cette clé d’accès appartient à un autre compte.')); }
        $user = Db::one('SELECT * FROM users WHERE id=? AND is_active=1', [$key['user_id']]);
        if (!$user) throw new UserError(t('Ce compte n’est plus actif.'));
        session_regenerate_id(true);
        Audit::log('login.passkey', 'user', (int) $user['id']);
        self::enter($user);
    }

    public static function logout(): void
    {
        Auth::logout();
        redirect('/connexion', t('Vous êtes déconnecté. À bientôt.'));
    }

    public static function forgotForm(): void { page('session/forgot', t('Mot de passe oublié'), [], 'door'); }
    public static function forgot(): void
    {
        $email = clean_email(need('email', t('E-mail')));
        $ip = client_ip();
        if (!Auth::tooMany("forgot:$email", 3, 60) && !Auth::tooMany("forgot-ip:$ip", 15, 60)) {
            Auth::hit("forgot:$email");
            Auth::hit("forgot-ip:$ip");
            $u = Db::one('SELECT * FROM users WHERE email=? AND is_active=1', [$email]);
            if ($u) {
                $link = url('/acces/' . Auth::makeToken($u['id'], 1));
                in_locale($u['locale'], static fn() => Notify::mail($email, t('Choisir un nouveau mot de passe'),
                    t('Bonjour %s. Ouvrez ce lien pour choisir un nouveau mot de passe ; il fonctionne pendant une heure : %s', $u['name'], $link) . "\n\n" . t('Si vous n’avez rien demandé, ignorez ce message.')));
            }
        }
        // Même réponse dans tous les cas, pour ne pas révéler quels comptes existent.
        redirect('/connexion', t('Si un compte existe avec cette adresse, un lien vient d’être envoyé. Pensez à regarder dans les indésirables.'), 'info');
    }

    private static function fromToken(string $token): array
    {
        $key = 'token:' . client_ip();
        if (Auth::tooMany($key, 30)) abort(404);
        $u = Auth::findToken($token);
        if (!$u) {
            Auth::hit($key);
            redirect('/connexion', t('Ce lien a expiré ou a déjà servi. Demandez-en un nouveau.'), 'error');
        }
        return $u;
    }
    public static function accessForm(string $token): void
    {
        $u = self::fromToken($token);
        if (!isset($_SESSION['locale'])) locale($u['locale']);
        page('session/access', t('Choisir un mot de passe'), ['u' => $u, 'token' => $token, 'first' => !$u['password_hash']], 'door');
    }
    public static function access(string $token): void
    {
        $u = self::fromToken($token);
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        Auth::checkStrength($password, $u);
        $first = !$u['password_hash'];
        if ($first && input('terms') !== '1') throw new UserError(t('Pour continuer, acceptez les conditions d’utilisation.'));
        Db::tx(static function () use ($u, $password, $first): void {
            if (!Db::q('UPDATE user_tokens SET used_at=? WHERE id=? AND used_at IS NULL', [now(), $u['token_id']])->rowCount()) {
                throw new UserError(t('Ce lien a expiré ou a déjà servi. Demandez-en un nouveau.'));
            }
            Db::update('users', $u['id'], ['password_hash' => Auth::hash($password), 'session_version' => $u['session_version'] + 1]);
            if ($first) foreach (['terms', 'privacy'] as $doc) Db::insert('consents', ['user_id' => $u['id'], 'document' => $doc, 'version' => PlatformLegal::VERSION, 'accepted_at' => now(), 'ip' => client_ip()]);
            Audit::log('password.set', 'user', $u['id']);
        });
        $u = Db::one('SELECT * FROM users WHERE id=?', [$u['id']]);
        if (!$first) Mfa::alert($u, t('Le mot de passe de votre compte vient d’être changé.'));
        // La double vérification reste exigée : le lien reçu par e-mail ne suffit pas à entrer.
        if (Mfa::has($u)) redirect('/connexion', t('Votre mot de passe est enregistré. Vous pouvez vous connecter.'));
        self::enter($u);
    }
}
