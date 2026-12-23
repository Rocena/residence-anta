<?php
declare(strict_types=1);

/** Jour, nuit ou automatique : gardé sur l'appareil, et dans le compte si l'on est connecté. */
final class ThemeController
{
    private static function remember(string $name, string $value): void
    {
        setcookie($name, $value, ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => str_starts_with((string) config('url'), 'https://'), 'httponly' => true, 'samesite' => 'Lax']);
    }
    public static function text(): void
    {
        $s = pick('size', ['normal', 'large', 'huge']);
        self::remember('text', $s);
        if (Auth::user()) Db::update('users', Auth::id(), ['text_size' => $s]);
        redirect(back('/'), t('Taille du texte enregistrée.'));
    }
    public static function set(): void
    {
        $t = pick('theme', ['auto', 'light', 'dark']);
        self::remember('theme', $t);
        if (Auth::user()) Db::update('users', Auth::id(), ['theme' => $t]);
        redirect(back('/'), t('Affichage enregistré.'));
    }
}
