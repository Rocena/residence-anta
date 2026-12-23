<?php
declare(strict_types=1);

final class Auth
{
    public const IDLE = 1800;        // 30 minutes sans activité
    private const ABSOLUTE = 43200;  // 12 heures au total
    private static ?array $user = null;

    public static function start(): void
    {
        $https = str_starts_with((string) config('url'), 'https://');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) self::ABSOLUTE);
        session_save_path(getenv('ANTA_SESSIONS') ?: ROOT . '/storage/sessions');
        session_name($https ? '__Host-anta' : 'anta');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();

        $s = $_SESSION;
        $expired = false;
        if (isset($s['uid'])) {
            $fresh = time() - $s['seen'] < self::IDLE && time() - $s['began'] < self::ABSOLUTE;
            $u = $fresh ? Db::one('SELECT * FROM users WHERE id=? AND is_active=1', [$s['uid']]) : null;
            if ($u && $u['session_version'] === $s['ver']) {
                self::$user = $u;
                // L'écran qui se met à jour tout seul ne compte pas comme une activité.
                if (!isset($_SERVER['HTTP_X_PASSIVE'])) $_SESSION['seen'] = time();
            } else {
                self::forget();
                $expired = !$fresh;
            }
        }
        locale(self::$user['locale'] ?? $_SESSION['locale'] ?? self::browserLocale());
        if ($expired) flash('info', t('Vous avez été déconnecté après un moment d’inactivité.'));
    }

    private static function browserLocale(): string
    {
        return str_starts_with(strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'fr'), 'en') ? 'en' : 'fr';
    }

    public static function user(): ?array { return self::$user; }
    public static function id(): int { return (int) (self::$user['id'] ?? 0); }
    /** Travail automatique : fait au nom de personne, pour que le visiteur reçoive aussi ses propres rappels. */
    public static function system(callable $fn): void
    {
        $user = self::$user;
        self::$user = null;
        try { $fn(); } finally { self::$user = $user; }
    }
    public static function isTenant(): bool { return (self::$user['role'] ?? '') === 'tenant'; }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION = ['uid' => $user['id'], 'ver' => $user['session_version'], 'began' => time(), 'seen' => time()];
        self::$user = $user;
        locale($user['locale']);
        Db::update('users', $user['id'], ['last_login_at' => now()]);
        Audit::log('login', 'user', $user['id']);
    }

    private static function forget(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        self::$user = null;
    }
    public static function logout(): void
    {
        if (self::$user) Audit::log('logout', 'user', self::id());
        $locale = locale();
        self::forget();
        $_SESSION['locale'] = $locale;
    }

    // ── Jeton anti-CSRF ───────────────────────────────────────────────────
    public static function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
    public static function checkCsrf(): void
    {
        $sent = $_POST['_csrf'] ?? '';
        if (!is_string($sent) || !hash_equals(self::csrf(), $sent)) {
            throw new UserError(t('La page est restée ouverte trop longtemps. Rechargez-la puis recommencez.'));
        }
    }

    // ── Mots de passe ─────────────────────────────────────────────────────
    public static function hash(string $password): string
    {
        return defined('PASSWORD_ARGON2ID') ? password_hash($password, PASSWORD_ARGON2ID) : password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }
    public static function verify(string $password, ?string $hash): bool
    {
        // Compte inconnu : un calcul équivalent est fait, pour que la durée ne révèle rien.
        if (!$hash) { self::hash(substr($password, 0, 72)); return false; }
        return password_verify($password, $hash);
    }
    public static function checkStrength(string $password, array $user): void
    {
        if (mb_strlen($password) < 10) throw new UserError(t('Le mot de passe doit avoir au moins 10 caractères. Une courte phrase fonctionne très bien.'));
        if (strlen($password) > 72) throw new UserError(t('Le mot de passe est trop long (72 caractères au maximum).'));
        $low = mb_strtolower($password);
        $tooEasy = count(array_unique(mb_str_split($low))) < 5;
        foreach (['password', 'motdepasse', 'mot de passe', '1234567', 'azertyuiop', 'qwertyuiop'] as $w) $tooEasy = $tooEasy || str_contains($low, $w);
        foreach ([explode('@', (string) $user['email'])[0], ltrim((string) $user['phone'], '+')] as $own) {
            $tooEasy = $tooEasy || (strlen($own) > 3 && str_contains($low, mb_strtolower($own)));
        }
        if ($tooEasy) throw new UserError(t('Ce mot de passe est trop facile à deviner. Choisissez-en un autre.'));
    }

    // ── Limitation des tentatives ─────────────────────────────────────────
    public static function tooMany(string $key, int $max, int $minutes = 15): bool
    {
        return (int) Db::val('SELECT COUNT(*) FROM attempts WHERE bucket=? AND at > ?', [hash('sha256', $key), date('Y-m-d H:i:s', time() - $minutes * 60)]) >= $max;
    }
    public static function hit(string $key): void
    {
        Db::insert('attempts', ['bucket' => hash('sha256', $key), 'at' => now()]);
    }

    // ── Invitations et réinitialisations ──────────────────────────────────
    public static function makeToken(int $userId, int $hours): string
    {
        $token = bin2hex(random_bytes(32));
        Db::q('UPDATE user_tokens SET used_at=? WHERE user_id=? AND used_at IS NULL', [now(), $userId]);
        Db::insert('user_tokens', ['user_id' => $userId, 'token_hash' => hash('sha256', $token), 'expires_at' => date('Y-m-d H:i:s', time() + $hours * 3600)]);
        return $token;
    }
    public static function findToken(string $token): ?array
    {
        return Db::one('SELECT u.*, k.id AS token_id FROM user_tokens k JOIN users u ON u.id=k.user_id
            WHERE k.token_hash=? AND k.used_at IS NULL AND k.expires_at > ? AND u.is_active=1', [hash('sha256', $token), now()]);
    }

    // ── Chiffrement des secrets enregistrés en base ───────────────────────
    private static function key(): string { return hash('sha256', (string) config('app_key'), true); }
    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $cipher);
    }
    public static function decrypt(string $stored): string
    {
        $raw = base64_decode($stored);
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if ($plain === false) throw new RuntimeException('Secret illisible : app_key a-t-elle changé ?');
        return $plain;
    }
}
