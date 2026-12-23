<?php
declare(strict_types=1);

final class PublicController
{
    public static function home(): void
    {
        if (!Auth::user()) redirect(Db::val('SELECT 1 FROM users LIMIT 1') ? '/connexion' : '/installation');
        redirect(Auth::isTenant() ? '/espace' : '/aujourdhui');
    }
    public static function language(string $code): void
    {
        if (!in_array($code, ['fr', 'en'], true)) abort(404);
        if (!Auth::user()) $_SESSION['locale'] = $code;
        redirect(back('/'));
    }
    /** Page gardée sur l'appareil par sw.js et montrée sans réseau. */
    public static function offline(): void { page('public/offline', t('Pas de réseau'), [], 'offline'); }
    public static function legal(string $page): void
    {
        $doc = PlatformLegal::get($page) ?? abort(404);
        page('public/legal', $doc['title'], ['doc' => $doc], 'public');
    }
    /** Contrôle d'authenticité d'une quittance : informations minimales, nom du locataire masqué. */
    public static function verify(string $token): void
    {
        if (Auth::tooMany('verify:' . client_ip(), 60)) abort(404);
        Auth::hit('verify:' . client_ip());
        $r = preg_match('/^[a-f0-9]{32}$/', $token) ? Db::one('SELECT * FROM receipts WHERE token=?', [$token]) : null;
        page('public/verify', t('Vérifier une quittance'), ['r' => $r, 's' => $r ? json_decode($r['snapshot'], true) : null], 'public');
    }
}
