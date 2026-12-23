<?php
declare(strict_types=1);

/** Jour, nuit ou automatique : gardé sur l'appareil, et dans le compte si l'on est connecté. */
final class ThemeController
{
    public static function set(): void
    {
        $t = pick('theme', ['auto', 'light', 'dark']);
        setcookie('theme', $t, ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => str_starts_with((string) config('url'), 'https://'), 'httponly' => true, 'samesite' => 'Lax']);
        if (Auth::user()) Db::update('users', Auth::id(), ['theme' => $t]);
        redirect(back('/'), t('Affichage enregistré.'));
    }
}
