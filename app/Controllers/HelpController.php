<?php
declare(strict_types=1);

final class HelpController
{
    private static function layout(): string { return Auth::user() ? 'app' : 'public'; }

    public static function index(): void
    {
        $q = get_str('q');
        $all = Guide::articles();
        page('help/index', t('Aide et support'), ['q' => $q, 'found' => $q !== '' ? Guide::search($q) : null, 'articles' => $all, 'topics' => Guide::content()['topics'],
            'tickets' => Auth::user() ? (int) Db::val("SELECT COUNT(*) FROM tickets WHERE user_id=? AND status<>'closed'", [Auth::id()]) : 0], self::layout());
    }
    public static function article(string $slug): void
    {
        $a = Guide::articles()[$slug] ?? abort(404);
        $related = array_slice(array_filter(Guide::articles(), static fn($x, $k) => $x['topic'] === $a['topic'] && $k !== $slug, ARRAY_FILTER_USE_BOTH), 0, 4, true);
        page('help/article', $a['title'], ['a' => $a, 'slug' => $slug, 'related' => $related], self::layout());
    }
    /** Le guide complet en PDF, toujours à jour : il est fabriqué au moment du téléchargement. */
    public static function manual(): void
    {
        if (Auth::tooMany('manual:' . Auth::id(), 30, 5)) abort(429);
        Auth::hit('manual:' . Auth::id());
        $pdf = Manual::pdf();
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($pdf));
        header('Content-Disposition: attachment; filename="ANTA-immo-guide-' . Guide::version() . '.pdf"');
        echo $pdf;
    }
    /** Suggestions pendant la saisie d'un ticket. */
    public static function search(): void
    {
        if (Auth::tooMany('help:' . client_ip(), 120, 5)) send_json(['items' => []]);
        Auth::hit('help:' . client_ip());
        $all = Guide::articles();
        send_json(['items' => array_map(static fn($s) => ['url' => "/aide/$s", 'title' => $all[$s]['title'], 'text' => $all[$s]['summary'], 'icon' => icon('help')], Guide::search(get_str('q')))]);
    }

    public static function welcome(): void
    {
        page('help/welcome', t('Bienvenue'), ['slides' => Guide::tour()], 'focus');
    }
    public static function welcomed(): void
    {
        Db::update('users', Auth::id(), ['welcomed_at' => now(), 'seen_version' => Guide::version()]);
        redirect(Auth::isTenant() ? '/espace' : '/aujourdhui', t('C’est parti. Le guide reste disponible dans Aide et support.'));
    }
    public static function hideStart(): void
    {
        Db::update('users', Auth::id(), ['start_hidden' => 1]);
        redirect(back('/'), t('Les premiers pas sont masqués. Vous les retrouverez dans Aide et support.'), 'info');
    }
    public static function updates(): void
    {
        page('help/updates', t('Nouveautés'), ['versions' => Guide::updates()]);
    }
    public static function seen(): void
    {
        Db::update('users', Auth::id(), ['seen_version' => Guide::version(), 'start_hidden' => 0]);
        redirect(back('/'), null);
    }
}
