<?php
declare(strict_types=1);

// Serveur de développement : laisse passer les fichiers statiques.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) && $_SERVER['REQUEST_URI'] !== '/') return false;

require __DIR__ . '/../app/bootstrap.php';

header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; font-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(self), geolocation=(), payment=()');
header('Cross-Origin-Opener-Policy: same-origin');
header('Cross-Origin-Resource-Policy: same-origin');
header('Cache-Control: no-store');
header_remove('X-Powered-By');
if (str_starts_with((string) config('url'), 'https://')) header('Strict-Transport-Security: max-age=31536000');

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$method = $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'];

try {
    if (!config()) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit("ANTA immo n'est pas encore configurée : copiez config/config.example.php vers config/config.php.");
    }
    Updates::run();
    if ($method === 'GET') Rent::daily(true);
    Auth::start();

    // [méthode, chemin, action, accès]
    // Accès : public, auth (toute personne connectée), tenant, ou une permission de l'équipe.
    $match = null;
    foreach (require ROOT . '/app/routes.php' as [$m, $pattern, $handler, $access]) {
        if ($m === $method && preg_match('#^' . preg_replace('/\{(\w+)\}/', '([A-Za-z0-9-]{1,80})', $pattern) . '$#', $path, $args)) {
            $match = [$handler, $access, array_slice($args, 1)];
            break;
        }
    }
    if (!$match) abort(404);
    [$handler, $access, $args] = $match;

    if ($access !== 'public') {
        if (!Auth::user()) {
            if (is_ajax()) send_json(['redirect' => '/connexion', 'full' => true], 401);
            if ($method === 'GET') $_SESSION['next'] = $path;
            redirect('/connexion');
        }
        if ($access === 'tenant' && !Auth::isTenant()) abort(403);
        if ($access !== 'auth' && $access !== 'tenant') Access::need($access);
        if (!Auth::isTenant()) {
            if (setting('require_2fa') === '1' && !Mfa::has(Auth::user()) && !str_starts_with($path, '/compte') && $path !== '/deconnexion') {
                redirect('/compte', t('Pour protéger l’argent et les données, activez d’abord la double vérification.'), 'info');
            }
        }
    }
    // Première visite : le guide de départ passe avant l'accueil.
    if ($method === 'GET' && Auth::user() && !Auth::user()['welcomed_at'] && in_array($path, ['/aujourdhui', '/espace'], true)) redirect('/bienvenue');
    if ($method === 'POST') {
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) throw new UserError(t('Le fichier est trop lourd (8 Mo au maximum).'));
        Auth::checkCsrf();
    }
    [$class, $fn] = explode('::', $handler);
    $class::$fn(...array_map(static fn($a) => ctype_digit($a) && strlen($a) < 10 ? (int) $a : $a, $args));
} catch (UserError $e) {
    if (is_ajax()) send_json(['error' => $e->getMessage()], 422);
    flash('error', $e->getMessage());
    redirect(back('/'));
} catch (Throwable $e) {
    $code = $e instanceof HttpError ? $e->getCode() : ($e instanceof TypeError && str_contains($e->getMessage(), 'Argument #') && str_contains($e->getFile(), 'Controller') ? 404 : 500);
    if ($code === 500) error_log((string) $e);
    $text = match ($code) {
        403 => t('Votre rôle ne donne pas accès à cette page. Demandez à un administrateur si vous en avez besoin.'),
        404 => t('Cette page n’existe pas, ou vous n’y avez pas accès.'),
        400 => t('La demande est incomplète. Rechargez la page puis recommencez.'),
        429 => t('Trop d’essais. Attendez quelques minutes puis recommencez.'),
        default => t('Un problème est survenu de notre côté. Rien n’a été enregistré. Réessayez dans un instant.'),
    };
    if (is_ajax()) send_json(['error' => $text], $code);
    http_response_code($code);
    if ($code === 500 && !Auth::user()) { header('Content-Type: text/plain; charset=utf-8'); exit($text); }
    page('public/error', t('Page indisponible'), ['text' => $text], 'public');
}
