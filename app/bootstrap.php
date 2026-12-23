<?php
declare(strict_types=1);

const ROOT = __DIR__ . '/..';

spl_autoload_register(static function (string $class): void {
    if (!preg_match('/^[A-Za-z]+$/', $class)) return;
    foreach ([__DIR__ . "/$class.php", __DIR__ . "/Controllers/$class.php"] as $file) {
        if (is_file($file)) { require $file; return; }
    }
});
require __DIR__ . '/helpers.php';
require __DIR__ . '/ui.php';
require __DIR__ . '/scenes.php';

function config(?string $key = null): mixed
{
    static $config = null;
    if ($config === null) {
        $file = getenv('ANTA_CONFIG') ?: ROOT . '/config/config.php';
        $config = is_file($file) ? require $file : [];
    }
    if ($key === null) return $config;
    $value = $config;
    foreach (explode('.', $key) as $part) $value = is_array($value) ? ($value[$part] ?? null) : null;
    return $value;
}

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT . '/storage/logs/php.log');
date_default_timezone_set(config('timezone') ?: 'UTC');
mb_internal_encoding('UTF-8');
set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    if (!(error_reporting() & $no)) return false;
    throw new ErrorException($msg, 0, $no, $file, $line);
});
