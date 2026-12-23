<?php
declare(strict_types=1);

use Http\Adapter\Guzzle7\Client;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

const TOPICS = ['offers', 'ideas', 'contests', 'agency'];
const POST_FIELDS = 'id,title,body,url,category,created,expires';

function initializePush(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS push_keys (
        id INTEGER PRIMARY KEY CHECK (id=1), publicKey TEXT NOT NULL, privateKey TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS subscriptions (
        endpoint TEXT PRIMARY KEY, p256dh TEXT NOT NULL, auth TEXT NOT NULL, changed TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS interests (
        endpoint TEXT NOT NULL REFERENCES subscriptions(endpoint) ON DELETE CASCADE,
        category TEXT NOT NULL, PRIMARY KEY(endpoint,category)
    );
    CREATE TABLE IF NOT EXISTS posts (
        id INTEGER PRIMARY KEY, title TEXT NOT NULL, body TEXT NOT NULL, url TEXT NOT NULL,
        category TEXT NOT NULL, created TEXT NOT NULL, expires TEXT NOT NULL,
        archived INTEGER NOT NULL DEFAULT 0, sent INTEGER NOT NULL DEFAULT 0,
        failed INTEGER NOT NULL DEFAULT 0, requested INTEGER NOT NULL DEFAULT 0
    )');
}

function pushKeys(PDO $db): array
{
    require_once __DIR__.'/vendor/autoload.php';
    $query = 'SELECT publicKey,privateKey FROM push_keys WHERE id=1';
    $keys = $db->query($query)->fetch();
    if (!$keys) {
        $new = VAPID::createVapidKeys();
        $db->prepare('INSERT OR IGNORE INTO push_keys VALUES (1,?,?)')
           ->execute([$new['publicKey'], $new['privateKey']]);
        $keys = $db->query($query)->fetch();
    }
    return ['subject' => config()['subject']] + $keys;
}

function activePosts(PDO $db): array
{
    $q = $db->prepare("SELECT ".POST_FIELDS." FROM posts WHERE archived=0 AND (expires='' OR expires>=?)
        ORDER BY id DESC LIMIT 100");
    $q->execute([date('Y-m-d')]);
    return $q->fetchAll();
}

function adminPosts(PDO $db): array
{
    $q = $db->query('SELECT '.POST_FIELDS.',archived,sent,failed,requested,
        EXISTS (SELECT 1 FROM watch_seen w WHERE w.post_id=posts.id) AS automatic
        FROM posts ORDER BY id DESC LIMIT 250');
    $posts = $q->fetchAll();
    foreach ($posts as &$post) {
        $post['archived'] = (bool)$post['archived'];
        $post['requested'] = (bool)$post['requested'];
        $post['automatic'] = (bool)$post['automatic'];
    }
    return $posts;
}

function counts(PDO $db): array
{
    $counts = array_fill_keys(TOPICS, 0);
    $counts['total'] = $db->query('SELECT COUNT(*) FROM subscriptions')->fetchColumn();
    foreach ($db->query('SELECT category,COUNT(*) AS n FROM interests GROUP BY category') as $row) {
        $counts[$row['category']] = $row['n'];
    }
    return $counts;
}

function validEndpoint(mixed $endpoint): bool
{
    if (!is_string($endpoint) || strlen($endpoint) > 2048) {
        return false;
    }
    // N'autoriser que les services Push des navigateurs. Aucune redirection.
    return (bool)preg_match(
        '~^https://(?:fcm\.googleapis\.com/(?:fcm/send|wp)/'
        .'|updates\.push\.services\.mozilla\.com/(?:wpush/v[12]|push)/'
        .'|(?:[a-z0-9-]+\.)*push\.apple\.com/'
        .'|(?:[a-z0-9-]+\.)+notify\.windows\.com/)[A-Za-z0-9_=/+:%?&.,-]{8,}$~D',
        $endpoint
    ) && !str_contains($endpoint,'..');
}

function pushToken(mixed $value, int $size): string
{
    if (is_string($value) && preg_match('/^[a-zA-Z0-9_-]+={0,2}$/D', $value)) {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded !== false && strlen($decoded) === $size) {
            return $decoded;
        }
    }
    fail(422, 'La clé d’abonnement est invalide.');
}

function saveSubscription(PDO $db, array $input, bool $remove): void
{
    $subscription = $input['subscription'] ?? null;
    $endpoint = $subscription['endpoint'] ?? null;
    if (!validEndpoint($endpoint)) {
        fail(422, 'Ce service de notifications n’est pas pris en charge.');
    }
    $auth = $subscription['keys']['auth'] ?? null;
    pushToken($auth, 16);
    $auth = rtrim($auth, '=');
    if ($remove) {
        // Ne pas révéler si cet abonnement existait.
        $db->prepare('DELETE FROM subscriptions WHERE endpoint=? AND auth=?')->execute([$endpoint, $auth]);
        return;
    }
    $key = $subscription['keys']['p256dh'] ?? null;
    $public = pushToken($key, 65);
    // SPKI de type EC P-256. Valider le point à l’inscription afin qu’une clé
    // malformée ne bloque pas les autres destinataires lors de l’envoi.
    $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$public;
    $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    if ($public[0] !== "\x04" || !openssl_pkey_get_public($pem)) {
        fail(422, 'La clé publique de l’appareil est invalide.');
    }
    $categories = $input['categories'] ?? null;
    if (!is_array($categories) || !$categories || !array_is_list($categories) || count($categories) > count(TOPICS)) {
        fail(422, 'Choisissez au moins une catégorie.');
    }
    foreach ($categories as $category) {
        if (!in_array($category, TOPICS, true)) {
            fail(422, 'Catégorie inconnue.');
        }
    }
    pushKeys($db);
    $db->beginTransaction();
    $q = $db->prepare('INSERT INTO subscriptions (endpoint,p256dh,auth,changed) VALUES (?,?,?,?)
        ON CONFLICT(endpoint) DO UPDATE SET changed=excluded.changed
        WHERE auth=excluded.auth AND p256dh=excluded.p256dh');
    $q->execute([$endpoint, rtrim($key, '='), $auth, gmdate('c')]);
    if (!$q->rowCount()) {
        $db->rollBack();
        fail(409, 'Veuillez désactiver puis réactiver les notifications sur cet appareil.');
    }
    $db->prepare('DELETE FROM interests WHERE endpoint=?')->execute([$endpoint]);
    $q = $db->prepare('INSERT INTO interests (endpoint,category) VALUES (?,?)');
    foreach (array_unique($categories) as $category) {
        $q->execute([$endpoint, $category]);
    }
    $db->commit();
}

function postField(array $input, string $name, int $max, bool $required = true): string
{
    $value = $input[$name] ?? '';
    if (!is_string($value) || mb_strlen(trim($value)) > $max || ($required && trim($value) === '')
        || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value)) {
        fail(422, 'Veuillez vérifier les champs et leur longueur.');
    }
    return trim($value);
}

function publishPost(PDO $db, array $input): array
{
    $category = postField($input, 'category', 12);
    if (!in_array($category, TOPICS, true)) {
        fail(422, 'Catégorie inconnue.');
    }
    $title = postField($input, 'title', 80);
    $body = postField($input, 'body', 280);
    $url = postField($input, 'url', 1000, false);
    if ($url !== '' && (!preg_match('~^https://(?:www\.)?marlintravel\.ca(?:/|$)~iD', $url)
        || !filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, '\\'))) {
        fail(422, 'Utilisez un lien HTTPS du site marlintravel.ca.');
    }
    $expires = postField($input, 'expires', 10, false);
    if ($expires !== '') {
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $expires);
        if (!$end || $end->format('Y-m-d') !== $expires || $expires < date('Y-m-d')) {
            fail(422, 'Choisissez une date de fin valide à partir d’aujourd’hui.');
        }
    }
    $send = ($input['send'] ?? false) === true;
    if ($send && ($input['confirm'] ?? false) !== true) {
        fail(422, 'Confirmez l’envoi des notifications avant de publier.');
    }
    if ($send) {
        $ttl = $expires === '' ? 86400 : min(86400, max(1, $end->modify('+1 day')->getTimestamp() - time()));
        $push = createSender($db, $ttl);
    }
    $created = gmdate('c');
    // Rejeter une répétition immédiate en cas de double clic ou de reprise réseau.
    $q = $db->prepare('INSERT INTO posts (title,body,url,category,created,expires,requested)
        SELECT ?,?,?,?,?,?,? WHERE NOT EXISTS (
            SELECT 1 FROM posts WHERE title=? AND body=? AND url=? AND category=?
            AND expires=? AND archived=0 AND created>?
        )');
    $q->execute([$title,$body,$url,$category,$created,$expires,(int)$send,
        $title,$body,$url,$category,$expires,gmdate('c', time() - 120)]);
    if (!$q->rowCount()) {
        fail(409, 'Cette publication a déjà été enregistrée.');
    }
    $id = (int)$db->lastInsertId();
    $result = ['ok'=>true, 'id'=>$id, 'sent'=>0, 'failed'=>0];
    if ($send) {
        $post = compact('id', 'title', 'body', 'category', 'url', 'created', 'expires');
        $result = sendPost($db, $push, $post) + $result;
    }
    return $result;
}

function createSender(PDO $db, int $ttl, ?Client $client = null): WebPush
{
    $keys = pushKeys($db);
    $client ??= Client::createWithConfig([
        'allow_redirects'=>false, 'http_errors'=>false, 'connect_timeout'=>3, 'timeout'=>8,
    ]);
    $push = new WebPush(['VAPID'=>$keys], ['TTL'=>$ttl, 'urgency'=>'normal'],
        client:$client, asyncClient:$client);
    $push->setReuseVAPIDHeaders(true);
    return $push;
}

function sendPost(PDO $db, WebPush $push, array $post): array
{
    $q = $db->prepare('SELECT s.endpoint,s.p256dh,s.auth FROM subscriptions s
        JOIN interests i ON i.endpoint=s.endpoint WHERE i.category=? ORDER BY s.endpoint');
    $q->execute([$post['category']]);
    $subscribers = $q->fetchAll();
    $message = json_encode($post, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $sent = 0;
    $failed = count($subscribers);
    $save = $db->prepare('UPDATE posts SET sent=?,failed=? WHERE id=?');
    $save->execute([$sent, $failed, $post['id']]);
    $remove = $db->prepare('DELETE FROM subscriptions WHERE endpoint=?');
    $report = static function (MessageSentReport $receipt) use (&$sent, &$failed, $remove): void {
        if ($receipt->isSuccess() && $receipt->getResponse()?->getStatusCode() < 300) {
            ++$sent;
            --$failed;
        } elseif ($receipt->isSubscriptionExpired()) {
            $remove->execute([$receipt->getEndpoint()]);
        }
    };
    foreach (array_chunk($subscribers, 20) as $batch) {
        try {
            foreach ($batch as $row) {
                if (validEndpoint($row['endpoint'])) {
                    $sub = new Subscription($row['endpoint'], $row['p256dh'], $row['auth'], 'aes128gcm');
                    $push->queueNotification($sub, $message);
                }
            }
            $push->flushPooled($report, 20);
        } catch (Throwable $error) {
            error_log('Hawkesbury Web Push '.get_class($error).' '.basename($error->getFile()).' L'.$error->getLine());
        }
        $save->execute([$sent, $failed, $post['id']]);
    }
    return compact('sent','failed');
}
