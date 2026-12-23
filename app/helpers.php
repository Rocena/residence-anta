<?php
declare(strict_types=1);

/** Erreur destinée à l'utilisateur : son message est affiché tel quel. */
final class UserError extends RuntimeException {}
final class HttpError extends RuntimeException {}

function abort(int $status): never { throw new HttpError('', $status); }
function e(mixed $v): string { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path): string { return rtrim((string) config('url'), '/') . $path; }
function now(): string { return date('Y-m-d H:i:s'); }
function is_ajax(): bool { return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'; }
function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }

// ── Langue ────────────────────────────────────────────────────────────────
function locale(?string $set = null): string
{
    static $locale = 'fr';
    if ($set !== null && in_array($set, ['fr', 'en'], true)) $locale = $set;
    return $locale;
}

/** Le français sert de clé ; l'anglais est dans app/lang/en.php. */
function t(string $fr, mixed ...$args): string
{
    static $en = null;
    $s = $fr;
    if (locale() === 'en') {
        $en ??= require __DIR__ . '/lang/en.php';
        $s = $en[$fr] ?? $fr;
    }
    return $args ? vsprintf($s, $args) : $s;
}

/** Exécute $fn dans la langue d'un destinataire. */
function in_locale(string $locale, callable $fn): mixed
{
    $previous = locale();
    locale($locale);
    try { return $fn(); } finally { locale($previous); }
}

// ── Dates ─────────────────────────────────────────────────────────────────
function month_names(): array
{
    return locale() === 'en'
        ? ['January','February','March','April','May','June','July','August','September','October','November','December']
        : ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
}
function fdate(?string $d): string
{
    if (!$d) return '';
    $ts = strtotime($d);
    return (int) date('j', $ts) . ' ' . month_names()[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}
function fmonth(string $d): string
{
    $ts = strtotime($d);
    return month_names()[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}
function fdatetime(string $d): string { return fdate($d) . ', ' . date('H:i', strtotime($d)); }
function valid_date(string $d, string $min = '1990-01-01'): bool
{
    $x = DateTime::createFromFormat('!Y-m-d', $d);
    return $x !== false && $x->format('Y-m-d') === $d && $d >= $min && $d <= '2100-12-31';
}

// ── Argent ────────────────────────────────────────────────────────────────
function money(int|string $minor, string $country, bool $unit = true): string
{
    $c = Countries::get($country);
    $en = locale() === 'en';
    $n = number_format((int) $minor / 10 ** $c['decimals'], $c['decimals'], $en ? '.' : ',', $en ? ',' : "\u{A0}");
    return $unit ? $n . "\u{A0}" . $c['symbol'] : $n;
}
/** « 125 000 », « 1,250.50 » ou « 1250,5 » vers la plus petite unité. */
function parse_money(string $input, string $country): int
{
    $dec = Countries::get($country)['decimals'];
    $s = preg_replace('/[\s\x{A0}\x{202F}]/u', '', $input) ?? '';
    if ($dec === 0) {
        $s = preg_replace('/[.,](?=\d{3}(\D|$))/', '', $s);
    } else {
        if (str_contains($s, ',') && str_contains($s, '.')) {
            $s = strrpos($s, ',') > strrpos($s, '.') ? str_replace('.', '', $s) : str_replace(',', '', $s);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+$/', $s)) {
            $s = str_replace(',', '', $s);
        }
        $s = str_replace(',', '.', $s);
    }
    if (!preg_match($dec ? '/^\d{1,11}(\.\d{1,' . $dec . '})?$/' : '/^\d{1,12}$/', $s)) {
        throw new UserError(t('Le montant « %s » n’est pas lisible. Écrivez-le en chiffres, par exemple 125000.', $input));
    }
    [$int, $frac] = array_pad(explode('.', $s), 2, '');
    return (int) ($int . str_pad($frac, $dec, '0'));
}

// ── Lecture des formulaires ───────────────────────────────────────────────
function input(string $name, int $max = 190): string
{
    $v = $_POST[$name] ?? '';
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) abort(400);
    $v = trim(str_replace("\0", '', $v));
    if (mb_strlen($v) > $max) throw new UserError(t('Un des textes est trop long (%d caractères au maximum).', $max));
    return $v;
}
function need(string $name, string $label, int $max = 190): string
{
    $v = input($name, $max);
    if ($v === '') throw new UserError(t('Il manque une information : %s.', $label));
    return $v;
}
function pick(string $name, array $allowed): string
{
    $v = input($name);
    if (!in_array($v, array_map('strval', $allowed), true)) throw new UserError(t('Choisissez une option dans la liste.'));
    return $v;
}
function input_date(string $name, string $label, bool $required = true, string $min = '1990-01-01'): ?string
{
    $v = input($name);
    if ($v === '' && !$required) return null;
    if (!valid_date($v, $min)) throw new UserError(t('Il manque une information : %s.', $label));
    return $v;
}
function input_int(string $name): int { return max(0, (int) input($name)); }
function get_str(string $name): string
{
    $v = $_GET[$name] ?? '';
    return is_string($v) && mb_check_encoding($v, 'UTF-8') ? mb_substr(trim($v), 0, 100) : '';
}

function clean_email(string $v): ?string
{
    if ($v === '') return null;
    if (!filter_var($v, FILTER_VALIDATE_EMAIL)) throw new UserError(t('L’adresse e-mail n’est pas valide.'));
    return mb_strtolower($v);
}
/** Numéro au format international ; l'indicatif du pays est ajouté si besoin. */
function clean_phone(string $v, ?string $country = null): ?string
{
    if ($v === '') return null;
    $s = preg_replace('/[^\d+]/', '', $v);
    if (str_starts_with($s, '00')) $s = '+' . substr($s, 2);
    if (!str_starts_with($s, '+')) {
        if ($country === null) throw new UserError(t('Écrivez le téléphone avec l’indicatif, par exemple +221 77 123 45 67.'));
        $s = Countries::get($country)['dial'] . ($country === 'GH' ? ltrim($s, '0') : $s);
    }
    if (!preg_match('/^\+\d{8,15}$/', $s)) throw new UserError(t('Le numéro de téléphone n’est pas valide.'));
    return $s;
}

// ── Réponses ──────────────────────────────────────────────────────────────
function flash(string $type, string $message): void { $_SESSION['flash'] = [$type, $message]; }

function redirect(string $path, ?string $message = null, string $type = 'ok'): never
{
    if (is_ajax()) send_json(['redirect' => $path, 'message' => $message, 'type' => $type]);
    if ($message !== null) flash($type, $message);
    header('Location: ' . $path, true, 303);
    exit;
}
function send_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    exit;
}
/** Page précédente, seulement si elle appartient au site. */
function back(string $fallback): string
{
    $ref = parse_url($_SERVER['HTTP_REFERER'] ?? '');
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (!$ref || ($ref['host'] ?? '') . (isset($ref['port']) ? ':' . $ref['port'] : '') !== $host) return $fallback;
    $path = $ref['path'] ?? '/';
    if (!str_starts_with($path, '/') || str_starts_with($path, '//')) return $fallback;
    return $path . (isset($ref['query']) ? '?' . $ref['query'] : '');
}

function setting(string $name, ?string $set = null): string
{
    static $cache = null;
    $cache ??= array_column(Db::all('SELECT name, value FROM settings'), 'value', 'name');
    if ($set !== null) {
        Db::q('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [$name, $set]);
        $cache[$name] = $set;
    }
    return $cache[$name] ?? '';
}
/** Numéro continu, sans doublon même si deux personnes agissent en même temps. */
function next_number(string $counter): int
{
    Db::q('INSERT INTO counters (name, value) VALUES (?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE value=LAST_INSERT_ID(value+1)', [$counter]);
    return (int) Db::pdo()->lastInsertId();
}

/** Taille du texte : normal, large ou huge. Même règle que le thème : le compte d'abord, sinon l'appareil. */
function text_size(): string
{
    $s = Auth::user()['text_size'] ?? 'normal';
    if ($s === 'normal') $s = $_COOKIE['text'] ?? 'normal';
    return in_array($s, ['normal', 'large', 'huge'], true) ? $s : 'normal';
}
/** Thème d'affichage : auto (celui de l'appareil), light ou dark. */
function theme(): string
{
    // Le choix du compte l'emporte ; s'il est « automatique », celui fait sur cet appareil (avant connexion) s'applique.
    $t = Auth::user()['theme'] ?? 'auto';
    if ($t === 'auto') $t = $_COOKIE['theme'] ?? 'auto';
    return in_array($t, ['auto', 'light', 'dark'], true) ? $t : 'auto';
}
