<?php
declare(strict_types=1);

require_once __DIR__.'/bootstrap.php';

$action = $_GET['action'] ?? 'feed';
$isGet = $_SERVER['REQUEST_METHOD'] === 'GET';
if ($isGet !== in_array($action, ['feed','admin'], true)) {
    fail(405, 'Méthode non permise.');
}

if ($action === 'login') {
    limit('login', 8, 900);
    $password = payload()['password'] ?? null;
    $hash = config()['password_hash'];
    if (!is_string($password) || strlen($password) > 255 || !password_verify($password, $hash)) {
        fail(401, 'Mot de passe incorrect.');
    }
    db()->prepare('DELETE FROM attempts WHERE bucket=?')->execute([attemptBucket('login')]);
    if (!session_regenerate_id(true)) {
        fail(503, 'Impossible de sécuriser votre session.');
    }
    $_SESSION['admin'] = ['login'=>time(), 'last'=>time(), 'key'=>hash('sha256', $hash)];
    respond(['ok'=>true]);
}
if ($action === 'logout') {
    unset($_SESSION['admin']);
    session_regenerate_id(true);
    respond(['ok'=>true]);
}
if ($action === 'admin' && !isAdmin()) {
    respond(['authenticated'=>false]);
}
if (in_array($action, ['publish','archive','watch'], true)) {
    requireAdmin();
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
require_once __DIR__.'/notifications.php';

$db = db();
initializePush($db);
if ($action === 'admin' || $action === 'watch') {
    require_once __DIR__.'/watch.php';
    initializeWatch($db);
}

switch ($action) {
    case 'feed':
        $posts = activePosts($db);
        try {
            $key = pushKeys($db)['publicKey'];
        } catch (Throwable $error) {
            error_log('Hawkesbury VAPID '.get_class($error).' '.basename($error->getFile()).' L'.$error->getLine());
            $key = '';
        }
        respond(['posts'=>$posts, 'publicKey'=>$key, 'ready'=>$key !== '']);
    case 'admin':
        respond(['authenticated'=>true, 'posts'=>adminPosts($db), 'counts'=>counts($db), 'watch'=>watchState($db)]);
    case 'watch':
        $input = payload();
        $category = $input['category'] ?? null;
        $paused = $input['paused'] ?? null;
        if (!is_string($category) || !isset(WATCH_SOURCES[$category]) || !is_bool($paused)) {
            fail(422, 'Paramètres de veille invalides.');
        }
        $db->prepare('UPDATE watch_sources SET paused=? WHERE category=?')->execute([(int)$paused, $category]);
        respond(['ok'=>true]);
    case 'subscribe':
    case 'unsubscribe':
        limit('subscriptions', 80, 600);
        saveSubscription($db, payload(), $action === 'unsubscribe');
        respond(['ok'=>true]);
    case 'publish':
        limit('publish', 30, 600);
        respond(publishPost($db, payload()));
    case 'archive':
        $id = payload()['id'] ?? 0;
        if (!is_int($id) || $id < 1) {
            fail(422, 'Publication invalide.');
        }
        $q = $db->prepare('UPDATE posts SET archived=1 WHERE id=?');
        $q->execute([$id]);
        if ($q->rowCount() === 0) {
            fail(404, 'Publication introuvable.');
        }
        respond(['ok'=>true]);
    default:
        fail(404, 'Action inconnue.');
}
