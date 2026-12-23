<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/notifications.php';
require_once __DIR__.'/watch.php';

set_exception_handler(static function (Throwable $e): never {
    fwrite(STDERR, 'Veille '.get_class($e).' '.basename($e->getFile()).' L'.$e->getLine().PHP_EOL);
    exit(1);
});
$mode = $argv[1] ?? '';
if ($mode === '--check') {
    foreach (WATCH_SOURCES as $category => $_) {
        $items = watchItems($category, downloadSource($category));
        echo $category.' '.count($items).PHP_EOL;
    }
    exit(0);
}
if ($mode !== '--run') {
    fwrite(STDERR, "Utilisation : php cron.php --check | --run\n");
    exit(2);
}
umask(0077);
$dir = config()['data_dir'] ?: dirname(__DIR__, 2).'/.hawkesbury';
if (!is_file($dir.'/agence.sqlite')) {
    fwrite(STDERR, "Base de l’application introuvable.\n");
    exit(1);
}
$lock = fopen($dir.'/watch.lock', 'c');
if (!$lock) {
    exit(1);
}
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}
$db = db();
initializePush($db);
initializeWatch($db);
$failed = false;
foreach (WATCH_SOURCES as $category => $_) {
    $result = runSource($db, $category, 'downloadSource');
    echo gmdate('c').' '.$category.' '.json_encode($result, JSON_UNESCAPED_UNICODE).PHP_EOL;
    if (isset($result['error']) || $result['failed']) {
        $failed = true;
    }
}
exit($failed ? 1 : 0);
