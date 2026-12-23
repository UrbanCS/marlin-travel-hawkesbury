<?php
declare(strict_types=1);

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Http\Adapter\Guzzle7\Client;
use Minishlink\WebPush\VAPID;

// Base en mémoire et transport simulé, y compris pour les tests de chiffrement Web Push.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$api = dirname(__DIR__).'/public/api';
require $api.'/bootstrap.php';
require $api.'/notifications.php';
require $api.'/watch.php';
require $api.'/vendor/autoload.php';
restore_exception_handler();
function check(bool $ok, string $why): void {
    if (!$ok) {
        throw new RuntimeException($why);
    }
}
function offers(array $pairs): string {
    $cards = '';
    foreach ($pairs as [$name, $link]) {
        $cards .= '<div class="card"><h3 class="title">'.$name.'</h3><footer><a class="card__btn" href="'.$link.'">Voir</a></footer></div>';
    }
    return '<html><title>Offres et Promotions</title><div class="cards-container">'.$cards.'</div></html>';
}
function ideas(array $names): string {
    $tiles = '<li class="tile"><h2 class="tile__heading">Infolettre</h2><a href="/fr/infolettre">Voir</a></li>';
    foreach ($names as $i=>$name) {
        $tiles .= '<li class="tile" id="tile-'.$i.'"><h2 class="tile__heading">'.$name.'</h2><a href="https://media.tdc.travel/tdc_media/tmp/uploads/42576/'.rawurlencode($name).'.pdf">Voir</a></li>';
    }
    return '<html><title>Marlin Travel Hawkesbury</title><aside class="tiles">'.$tiles.'</aside></html>';
}
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
initializePush($db);
initializeWatch($db);
$received = [];
$mock = new MockHandler(array_fill(0, 20, static function ($request) use (&$received) {
    $received[] = basename($request->getUri()->getPath());
    return new Response(201);
}));
$client = Client::createWithConfig(['handler'=>$mock]);
foreach (['onlyOffers'=>['offers'], 'onlyIdeas'=>['ideas'], 'bothGroups'=>['ideas','offers'], 'unrelated'=>['agency','contests']] as $key=>$topics) {
    $end = 'https://web.push.apple.com/'.$key;
    $db->prepare('INSERT INTO subscriptions VALUES(?,?,?,?)')->execute([
        $end, VAPID::createVapidKeys()['publicKey'], rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='), gmdate('c')
    ]);
    foreach ($topics as $topic) {
        $db->prepare('INSERT INTO interests VALUES(?,?)')->execute([$end,$topic]);
    }
}
$run = fn($k,$h)=>runSource($db,$k,fn()=>$h,$client);
$one = ['Voyage de la semaine', '/fr/test'];
$two = ['Autre voyage', '/fr/autre'];
$three = ['Troisième voyage', '/fr/trois'];
$first = offers([$one,$two,['Lien externe','https://example.org/fr/test']]);
$local = ideas(['Voyage A']);
check(isset($run('offers','<html>erreur</html>')['error']), 'Refuser les pages d’erreur');
check(!$run('offers',$first)['published'] && watchState($db)['offers']['count'] === 2,'Initialisation');
check(!$run('ideas',$local)['published'] && watchState($db)['ideas']['count'] === 1,'Filtrage agence');
check(!$received && !adminPosts($db), 'Aucun envoi initial');
check(!$run('offers',offers([$two,['VOYAGE  de la semaine !','/fr/test?v=5#test']]))['published'], 'Ordre, casse, ponctuation, suivi');
check(isset($run('offers',offers([]))['error']) && watchState($db)['offers']['count'] === 2, 'Protection si page vide');
$more = offers([$one,$two,$three,$three,['Nouveau','/fr/nouveau']]);
check($run('offers',$more)['sent']===2 && $received===['bothGroups','onlyOffers'],'Un seul envoi par destinataire du lot');
check(count(activePosts($db))===1 && adminPosts($db)[0]['automatic'],'Historique');
check(!$run('offers',$more)['published'], 'Aucun doublon');
$db->exec("UPDATE watch_sources SET paused=1 WHERE category='offers'");
check(!$run('offers',offers([['Pause','/fr/pause']]))['published'] && !activePosts($db),'Pause et retrait');
$db->exec("UPDATE watch_sources SET paused=0 WHERE category='offers'");
check(!$run('offers',offers([['Pause','/fr/pause']]))['published'], 'Aucun rattrapage');
check(!$run('offers',$more)['published'], 'Ancienne offre retirée puis réaffichée');
$received = [];
check($run('ideas',ideas(['Voyage A','Voyage B']))['sent']===2 && $received===['bothGroups','onlyIdeas'], 'Abonnements locaux');
check(str_ends_with(activePosts($db)[0]['url'],'#tile-1'), 'Lien vers la fiche locale');
check(!$run('ideas',ideas(['Voyage B','Voyage A']))['published'], 'Ordre des itinéraires');
$db->exec('UPDATE posts SET archived=1');
check(!$run('ideas',ideas(['Voyage A','Voyage B']))['published'], 'Ne pas republier après archivage');
check($run('offers',offers([['Autre destination','/fr/test']]))['published'],'Nouvelle campagne à la même adresse');
$manual = ['category'=>'agency','title'=>'Annonce locale','body'=>'Publication manuelle'];
try {
    publishPost($db,$manual+['send'=>true]);
    throw new RuntimeException('Confirmation manquante');
} catch (RuntimeException $e) {
    check($e->getCode()===422,'Confirmation manuelle');
}
publishPost($db,$manual);
check(adminPosts($db)[0]['automatic']===false, 'Publication manuelle');
$received = [];
check(sendPost($db,createSender($db,600,$client),activePosts($db)[0])['sent']===1 && $received===['unrelated'],'Envoi manuel ciblé');
check(counts($db)['total']===4,'Abonnements conservés');
echo "OK • Veille, pause, dédoublonnage, archivage, publications manuelles et ciblage Web Push simulé.\n";
