<?php
declare(strict_types=1);

/**
 * Petit banc d'essai sans dépendance. Chaque suite crée sa propre base « anta_test_<nom> »,
 * la remplit avec bin/demo.php, démarre un serveur local, puis efface tout.
 * Réglages : ANTA_TEST_HOST, ANTA_TEST_PORT, ANTA_TEST_USER, ANTA_TEST_PASS.
 */
const MDP = 'essai-local-anta';

function suite(string $name): void
{
    global $pdo, $base, $fails, $count;
    $fails = [];
    $count = 0;
    $dir = sys_get_temp_dir() . "/anta-test-$name-" . getmypid();
    foreach (['', '/sessions', '/files', '/outbox'] as $d) mkdir($dir . $d);
    $db = ['host' => getenv('ANTA_TEST_HOST') ?: '127.0.0.1', 'port' => (int) (getenv('ANTA_TEST_PORT') ?: 3306), 'name' => "anta_test_$name",
        'user' => getenv('ANTA_TEST_USER') ?: 'root', 'pass' => getenv('ANTA_TEST_PASS') ?: ''];
    $s = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
    fclose($s);
    $base = "http://127.0.0.1:$port";
    file_put_contents("$dir/config.php", '<?php return ' . var_export(['env' => 'local', 'url' => $base, 'timezone' => 'Africa/Dakar', 'db' => $db,
        'app_key' => bin2hex(random_bytes(20)), 'setup_key' => bin2hex(random_bytes(12)), 'mail' => ['mode' => 'log', 'from' => 'essai@demo.test']], true) . ';');
    $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['user'], $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    foreach (["DROP DATABASE IF EXISTS `{$db['name']}`", "CREATE DATABASE `{$db['name']}` CHARACTER SET utf8mb4", "USE `{$db['name']}`"] as $sql) $pdo->exec($sql);
    foreach (preg_split('/;\s*\n/', file_get_contents(__DIR__ . '/../database/schema.sql')) as $sql) if (trim($sql) !== '') $pdo->exec($sql);
    foreach (['ANTA_CONFIG' => "$dir/config.php", 'ANTA_SESSIONS' => "$dir/sessions", 'ANTA_FILES' => "$dir/files", 'ANTA_OUTBOX' => "$dir/outbox", 'ANTA_DEMO_PASSWORD' => MDP] as $k => $v) putenv("$k=$v");
    $php = [PHP_BINARY, ...(php_ini_loaded_file() ? ['-c', php_ini_loaded_file()] : [])];
    $log = ['file', "$dir/serveur.log", 'a'];
    $p = proc_open([...$php, __DIR__ . '/../bin/demo.php'], [1 => $log, 2 => $log], $x);
    if (proc_close($p) !== 0) exit("Les données d'essai n'ont pas pu être créées :\n" . file_get_contents("$dir/serveur.log"));
    $server = proc_open([...$php, '-S', "127.0.0.1:$port", '-t', __DIR__ . '/../public', __DIR__ . '/../public/index.php'], [1 => $log, 2 => $log], $x);
    for ($i = 0; $i < 60 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

    register_shutdown_function(static function () use ($server, $pdo, $db, $dir, $name): void {
        global $fails, $count;
        proc_terminate($server);
        proc_close($server);
        $pdo->exec("DROP DATABASE IF EXISTS `{$db['name']}`");
        foreach (['/sessions', '/files', '/outbox', ''] as $d) {
            foreach (glob("$dir$d/*") as $f) if (is_file($f)) @unlink($f);
            @rmdir($dir . $d);
        }
        $e = error_get_last();
        if ($e && ($e['type'] & (E_ERROR | E_PARSE | E_COMPILE_ERROR))) $fails[] = $e['message'];
        foreach ($fails as $f) echo "  ÉCHEC  $f\n";
        echo "$name : " . ($count - count($fails)) . "/$count vérifications réussies\n";
        exit($fails ? 1 : 0);
    });
}
function ok(bool $cond, string $what): void
{
    global $fails, $count;
    $count++;
    if (!$cond) $fails[] = $what;
}
function same(mixed $want, mixed $got, string $what): void
{
    ok($want === $got, $what . ' (attendu ' . json_encode($want, JSON_UNESCAPED_UNICODE) . ', obtenu ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ')');
}
function val(string $sql, array $p = []): mixed
{
    global $pdo;
    $s = $pdo->prepare($sql);
    $s->execute($p);
    return $s->fetchColumn();
}
function run(string $sql, array $p = []): void
{
    global $pdo;
    $pdo->prepare($sql)->execute($p);
}

/** Navigateur minimal : garde ses cookies et son jeton de formulaire. */
final class Visiteur
{
    private CurlHandle $c;
    public int $code = 0;
    public string $head = '';
    public string $body = '';
    public ?array $json = null;
    public string $to = '';
    private string $csrf = '';

    public function __construct(?string $login = null, string $password = MDP)
    {
        $this->c = curl_init();
        curl_setopt_array($this->c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEFILE => '']);
        if ($login) $this->login($login, $password);
    }
    public function login(string $login, string $password = MDP): void
    {
        $this->get('/connexion');
        $this->post('/connexion', ['identifier' => "$login@demo.test", 'password' => $password]);
        if ($this->done() && $this->json['redirect'] !== '/connexion/code') $this->get('/compte');
    }
    private function send(string $path, array $headers): self
    {
        global $base;
        curl_setopt($this->c, CURLOPT_URL, $base . $path);
        curl_setopt($this->c, CURLOPT_HTTPHEADER, $headers);
        $raw = (string) curl_exec($this->c);
        $this->code = curl_getinfo($this->c, CURLINFO_RESPONSE_CODE);
        $n = curl_getinfo($this->c, CURLINFO_HEADER_SIZE);
        $this->head = substr($raw, 0, $n);
        $this->body = substr($raw, $n);
        $json = json_decode($this->body, true);
        $this->json = is_array($json) ? $json : null;
        $this->to = preg_match('/^location: (\S+)/mi', $this->head, $m) ? $m[1] : '';
        if (preg_match('/name="_csrf" value="([^"]+)"/', $this->body, $m)) $this->csrf = $m[1];
        ok(!preg_match('/\b(Warning|Notice|Deprecated|Fatal error)\b:/', $this->body) && $this->code !== 500 && $this->code !== 0, "$path : erreur PHP ou serveur ($this->code)");
        return $this;
    }
    public function get(string $path): self
    {
        curl_setopt($this->c, CURLOPT_HTTPGET, true);
        return $this->send($path, []);
    }
    public function post(string $path, array $data = [], bool $csrf = true): self
    {
        if ($csrf) $data['_csrf'] = $this->csrf;
        $hasFile = (bool) array_filter($data, static fn($v) => $v instanceof CURLFile);
        curl_setopt_array($this->c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $hasFile ? $data : http_build_query($data)]);
        return $this->send($path, ['X-Requested-With: fetch', 'Expect:']);
    }
    public function refused(): bool { return $this->code === 422 && isset($this->json['error']); }
    public function done(): bool { return $this->code === 200 && isset($this->json['redirect']); }
}
