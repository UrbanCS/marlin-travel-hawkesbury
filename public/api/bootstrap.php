<?php
declare(strict_types=1);

ini_set('display_errors', '0');
date_default_timezone_set('America/Toronto');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');
header('Cross-Origin-Resource-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

function respond(array $result): never
{
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function fail(int $status, string $message): never
{
    if (PHP_SAPI === 'cli') {
        throw new RuntimeException($message, $status);
    }
    http_response_code($status);
    respond(['error' => $message]);
}

set_exception_handler(static function (Throwable $error): never {
    // Ne jamais journaliser la requête, une clé ou une adresse d'abonnement.
    error_log('Hawkesbury '.get_class($error).' '.basename($error->getFile()).' L'.$error->getLine());
    fail(503, 'Service temporairement indisponible. Veuillez réessayer plus tard.');
});

function config(): array
{
    static $config;
    if (!isset($config)) {
        $config = require __DIR__.'/config.php';
        $config['password_hash'] = getenv('MARLIN_ADMIN_HASH') ?: $config['password_hash'];
        $config['data_dir'] = getenv('MARLIN_DATA_DIR') ?: $config['data_dir'];
    }
    return $config;
}

function db(): PDO
{
    static $db;
    if (isset($db)) {
        return $db;
    }
    $root = PHP_SAPI === 'cli' ? dirname(__DIR__) : (realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: dirname(__DIR__));
    $path = config()['data_dir'] ?: dirname($root).'/.hawkesbury';
    umask(0077);
    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('Dossier privé indisponible');
    }
    $path = realpath($path);
    if (!$path || str_starts_with(strtolower($path.DIRECTORY_SEPARATOR), strtolower($root.DIRECTORY_SEPARATOR))) {
        throw new RuntimeException('Chemin privé invalide');
    }
    $db = new PDO('sqlite:'.$path.'/agence.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $db->exec('PRAGMA foreign_keys=ON');
    $db->exec('CREATE TABLE IF NOT EXISTS attempts (
        bucket TEXT PRIMARY KEY, hits INTEGER NOT NULL, reset_at INTEGER NOT NULL
    )');
    return $db;
}

function attemptBucket(string $name): string
{
    return hash('sha256', $name.'|'.($_SERVER['REMOTE_ADDR'] ?? ''));
}

function limit(string $name, int $attempts, int $seconds): void
{
    $now = time();
    $bucket = attemptBucket($name);
    $db = db();
    $db->prepare('DELETE FROM attempts WHERE reset_at <= ?')->execute([$now]);
    $q = $db->prepare('INSERT INTO attempts (bucket,hits,reset_at) VALUES (?,1,?)
        ON CONFLICT(bucket) DO UPDATE SET hits=hits+1');
    $q->execute([$bucket, $now + $seconds]);
    $q = $db->prepare('SELECT hits,reset_at FROM attempts WHERE bucket=?');
    $q->execute([$bucket]);
    $row = $q->fetch();
    if ($row && $row['hits'] > $attempts) {
        header('Retry-After: '.max(1, $row['reset_at'] - $now));
        fail(429, 'Trop de tentatives. Veuillez réessayer plus tard.');
    }
}

function payload(): array
{
    static $body;
    if (isset($body)) {
        return $body;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        fail(405, 'Méthode non permise.');
    }
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($type !== 'application/json') {
        fail(415, 'Données JSON attendues.');
    }
    $raw = file_get_contents('php://input', false, null, 0, 16385);
    if (strlen($raw) > 16384) {
        fail(413, 'Requête trop longue.');
    }
    $body = json_decode($raw, true, 12);
    if (!is_array($body) || !str_starts_with(ltrim($raw), '{')) {
        fail(400, 'Requête invalide.');
    }
    return $body;
}

function isAdmin(): bool
{
    $session = $_SESSION['admin'] ?? null;
    if (!$session || $session['login'] < time() - 28800 || $session['last'] < time() - 1800
        || !hash_equals($session['key'], hash('sha256', config()['password_hash']))) {
        unset($_SESSION['admin']);
        return false;
    }
    $_SESSION['admin']['last'] = time();
    return true;
}

function requireAdmin(): void
{
    if (!isAdmin()) {
        fail(401, 'Veuillez vous connecter à l’espace agence.');
    }
}

if (PHP_SAPI === 'cli') {
    return;
}
$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
$local = PHP_SAPI === 'cli-server' && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/D', $host);
$secure = !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
if (!$secure && !$local) {
    fail(403, 'Connexion HTTPS requise.');
}
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','POST'], true)) {
    fail(405, 'Méthode non permise.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $origin = ($secure ? 'https://' : 'http://').$host;
    if (strtolower($_SERVER['HTTP_ORIGIN'] ?? '') !== $origin
        || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {
        fail(403, 'Origine de la requête refusée.');
    }
    payload();
}
session_name('HawkesburySID');
if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_COOKIE[session_name()])) {
    session_cache_limiter('');
    if (!session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'cookie_secure' => $secure,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Strict',
        'cookie_path' => '/',
        'gc_maxlifetime' => 1800,
    ])) {
        fail(503, 'Impossible de démarrer la session.');
    }
}
