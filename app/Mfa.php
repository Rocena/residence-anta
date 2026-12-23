<?php
declare(strict_types=1);

/**
 * Double vérification : clé d'accès, application d'authentification, code par e-mail, et codes de secours.
 * Chaque ajout ou retrait est signalé par e-mail : si ce n'était pas vous, vous le savez tout de suite.
 */
final class Mfa
{
    private const MAIL_TTL = 600;

    /** Méthodes actives, de la plus sûre à la moins sûre. */
    public static function methods(array $u): array
    {
        $m = [];
        if ((int) Db::val('SELECT COUNT(*) FROM passkeys WHERE user_id=?', [$u['id']]) > 0) $m[] = 'passkey';
        if (!empty($u['totp_secret'])) $m[] = 'app';
        if (!empty($u['mfa_email']) && !empty($u['email'])) $m[] = 'email';
        return $m;
    }
    public static function has(array $u): bool { return self::methods($u) !== []; }

    /** Codes de secours : créés avec la première méthode, montrés une seule fois. */
    public static function ensureCodes(int $userId, bool $renew = false): void
    {
        if (!$renew && Db::val('SELECT recovery_codes FROM users WHERE id=?', [$userId])) return;
        $codes = array_map(static fn() => implode('-', str_split(bin2hex(random_bytes(5)), 5)), range(1, 10));
        Db::update('users', $userId, ['recovery_codes' => json_encode(array_map(static fn($c) => hash('sha256', str_replace('-', '', $c)), $codes))]);
        $_SESSION['recovery_show'] = $codes;
    }
    /** Plus aucune méthode : les codes de secours n'ont plus de sens. */
    public static function cleanup(int $userId): void
    {
        $u = Db::one('SELECT * FROM users WHERE id=?', [$userId]);
        if ($u && !self::has($u)) Db::update('users', $userId, ['recovery_codes' => null]);
    }
    public static function useRecovery(array $u, string $code): bool
    {
        $codes = json_decode($u['recovery_codes'] ?: '[]', true);
        $i = array_search(hash('sha256', str_replace('-', '', $code)), $codes, true);
        if ($i === false) return false;
        unset($codes[$i]);
        Db::update('users', (int) $u['id'], ['recovery_codes' => json_encode(array_values($codes))]);
        Audit::log('2fa.recovery_used', 'user', (int) $u['id'], ['left' => count($codes)]);
        self::alert($u, t('Un code de secours vient d’être utilisé pour entrer dans votre compte. Il vous en reste %d.', count($codes)));
        return true;
    }

    // ── Code par e-mail ──────────────────────────────────────────────────
    /** Envoie un code à 6 chiffres, valable 10 minutes. Gardé seulement sous forme d'empreinte. */
    public static function sendMail(array $u, string $purpose): void
    {
        if (!$u['email']) throw new UserError(t('Ajoutez d’abord une adresse e-mail à votre compte.'));
        $key = 'mailcode:' . $u['id'];
        if (Auth::tooMany($key, 5)) throw new UserError(t('Trop de codes envoyés. Attendez 15 minutes puis recommencez.'));
        $last = $_SESSION['mailcode']['at'] ?? 0;
        if (($_SESSION['mailcode']['uid'] ?? 0) === (int) $u['id'] && time() - $last < 45) throw new UserError(t('Un code vient d’être envoyé. Attendez une minute avant d’en demander un autre.'));
        Auth::hit($key);
        $code = sprintf('%06d', random_int(0, 999999));
        $_SESSION['mailcode'] = ['uid' => (int) $u['id'], 'p' => $purpose, 'h' => self::digest($code, (int) $u['id']), 'at' => time(), 'tries' => 0];
        in_locale($u['locale'] ?: 'fr', static fn() => Notify::mail($u['email'], t('Votre code ANTA immo : %s', $code),
            t('Bonjour %s. Voici votre code : %s. Il est valable 10 minutes. Ne le donnez à personne : notre équipe ne vous le demandera jamais. Si vous n’avez rien demandé, changez votre mot de passe.', $u['name'], $code)));
    }
    public static function checkMail(array $u, string $purpose, string $code): bool
    {
        $s = $_SESSION['mailcode'] ?? null;
        if (!$s || $s['uid'] !== (int) $u['id'] || $s['p'] !== $purpose || time() - $s['at'] > self::MAIL_TTL || $s['tries'] >= 5) {
            unset($_SESSION['mailcode']);
            return false;
        }
        if (!hash_equals($s['h'], self::digest($code, (int) $u['id']))) {
            $_SESSION['mailcode']['tries']++;
            return false;
        }
        unset($_SESSION['mailcode']);
        return true;
    }
    private static function digest(string $code, int $uid): string { return hash_hmac('sha256', "$uid:$code", (string) config('app_key')); }
    /** Adresse à moitié cachée, pour dire où part le code. */
    public static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($name, 0, 2) . str_repeat('•', max(2, min(6, mb_strlen($name) - 2))) . '@' . $domain;
    }

    /** Avertit la personne d'un changement de sécurité sur son compte. */
    public static function alert(array $u, string $text): void
    {
        if (!$u['email']) return;
        in_locale($u['locale'] ?: 'fr', static fn() => Notify::mail($u['email'], t('Sécurité de votre compte'), $text . "\n\n" . t('Si ce n’était pas vous, changez votre mot de passe tout de suite et prévenez l’administrateur.')));
    }
}
