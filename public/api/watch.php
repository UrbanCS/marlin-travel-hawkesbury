<?php
declare(strict_types=1);

use Http\Adapter\Guzzle7\Client;

require_once __DIR__.'/sources.php';

function initializeWatch(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS watch_sources (
        category TEXT PRIMARY KEY, paused INTEGER NOT NULL DEFAULT 0,
        checked INTEGER NOT NULL DEFAULT 0, success INTEGER NOT NULL DEFAULT 0,
        count INTEGER NOT NULL DEFAULT 0, error TEXT NOT NULL DEFAULT ''
    );
    CREATE TABLE IF NOT EXISTS watch_seen (
        category TEXT NOT NULL REFERENCES watch_sources(category),
        fingerprint TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1,
        post_id INTEGER REFERENCES posts(id), PRIMARY KEY(category, fingerprint)
    );
    CREATE INDEX IF NOT EXISTS watch_post ON watch_seen(post_id)");
    $q = $db->prepare('INSERT OR IGNORE INTO watch_sources(category) VALUES (?)');
    foreach (WATCH_SOURCES as $category => $_) {
        $q->execute([$category]);
    }
}

function watchState(PDO $db): array
{
    $state = [];
    foreach ($db->query('SELECT * FROM watch_sources') as $row) {
        $row['paused'] = (bool)$row['paused'];
        $state[$row['category']] = $row;
    }
    return $state;
}

// Aucun texte, prix ou visuel externe n'est recopié. Un lot donne une seule alerte.
function watchPost(string $category, array $new): array
{
    $n = count($new);
    if ($category === 'offers') {
        $title = $n === 1 ? 'Nouvelle offre Marlin Travel' : 'Les offres à découvrir chez Marlin Travel';
        $body = $n === 1 ? 'Découvrez la promotion et ses conditions sur le site de Marlin Travel.'
                         : 'Consultez les dernières promotions et leurs conditions sur le site de Marlin Travel.';
    } else {
        $title = $n === 1 ? 'Une nouvelle idée de voyage à Hawkesbury' : 'Les idées de voyage de votre agence de Hawkesbury';
        $body = $n === 1 ? 'Découvrez le nouvel itinéraire proposé par votre agence.'
                         : 'Découvrez les nouveaux itinéraires proposés par votre agence.';
    }
    $url = $n === 1 ? reset($new) : WATCH_SOURCES[$category];
    return compact('title','body','category','url') + ['created'=>gmdate('c'), 'expires'=>''];
}

// La transaction réserve les identifiants avant tout appel réseau. Une interruption
// après validation ne doit jamais entraîner un second envoi au même groupe.
function applySnapshot(PDO $db, string $category, array $items, ?Client $client = null): array
{
    if (!isset(WATCH_SOURCES[$category]) || !$items) {
        throw new SourceUnavailable('Liste non reconnue.');
    }
    $post = null;
    $db->beginTransaction();
    try {
        $db->prepare('UPDATE watch_seen SET active=0 WHERE category=? AND active=1')->execute([$category]);
        $state = watchState($db)[$category];
        $new = [];
        $insert = $db->prepare('INSERT OR IGNORE INTO watch_seen(category,fingerprint) VALUES(?,?)');
        $active = $db->prepare('UPDATE watch_seen SET active=1 WHERE category=? AND fingerprint=?');
        foreach ($items as $key => $url) {
            $insert->execute([$category,$key]);
            if ($insert->rowCount()) {
                $new[$key] = $url;
            } else {
                $active->execute([$category,$key]);
            }
        }
        // Une fiche retirée ne doit pas faire disparaître une annonce manuelle.
        $db->prepare('UPDATE posts SET archived=1 WHERE archived=0 AND id IN
            (SELECT post_id FROM watch_seen WHERE category=? AND post_id IS NOT NULL
             GROUP BY post_id HAVING MAX(active)=0)')->execute([$category]);
        $baseline = !$state['success'];
        if ($new && !$baseline && !$state['paused']) {
            $post = watchPost($category, $new);
            $push = createSender($db, 86400, $client);
            $db->prepare('INSERT INTO posts(title,body,category,url,created,expires,requested)
                          VALUES(:title,:body,:category,:url,:created,:expires,1)')->execute($post);
            $post['id'] = (int)$db->lastInsertId();
            $assign = $db->prepare('UPDATE watch_seen SET post_id=? WHERE category=? AND fingerprint=?');
            foreach ($new as $key => $url) {
                $assign->execute([$post['id'],$category,$key]);
            }
        }
        $now = time();
        $db->prepare("UPDATE watch_sources SET checked=?, success=?, count=?, error='' WHERE category=?")
            ->execute([$now,$now,count($items),$category]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
    $result = $post ? sendPost($db, $push, $post) : ['sent'=>0,'failed'=>0];
    if ($result['failed']) {
        $db->prepare('UPDATE watch_sources SET error=? WHERE category=?')
           ->execute(['Un ou plusieurs envois ont échoué. Consultez l’historique.', $category]);
    }
    return $result + ['baseline'=>$baseline, 'count'=>count($items), 'published'=>$post !== null];
}

function runSource(PDO $db, string $category, callable $download, ?Client $client = null): array
{
    try {
        return applySnapshot($db, $category, watchItems($category, $download($category)), $client);
    } catch (Throwable $error) {
        $message = $error instanceof SourceUnavailable ? $error->getMessage() : 'Échec du traitement. Consultez le journal du serveur.';
        $db->prepare('UPDATE watch_sources SET checked=?, error=? WHERE category=?')
            ->execute([time(),$message,$category]);
        error_log('Veille '.$category.' '.get_class($error).' '.basename($error->getFile()).' L'.$error->getLine());
        return ['error'=>$message];
    }
}
