<?php
declare(strict_types=1);
require_once __DIR__.'/api/bootstrap.php';

// Les numéros de membre sont publics. Seule l'empreinte du code secret est conservée.
$input = payload();
$action = $input['action'] ?? '';
$admin = in_array($action, ['manage', 'toggle', 'issue', 'rotate', 'approve', 'decline', 'reverse'], true);
if ($admin) {
    requireAdmin();
} elseif (!in_array($action, ['account', 'enter', 'leave', 'claim'], true)) {
    fail(404, 'Action inconnue.');
}
if ($action === 'enter') limit('memberLogin', 12, 900);
if ($action === 'claim') limit('memberClaim', 40, 600);
$db = db();
$db->exec("CREATE TABLE IF NOT EXISTS loyalty_settings (
    id INTEGER PRIMARY KEY CHECK(id=1), enabled INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS loyalty_members (
    id INTEGER PRIMARY KEY, secret_hash TEXT UNIQUE NOT NULL
);
CREATE TABLE IF NOT EXISTS loyalty_claims (
    id INTEGER PRIMARY KEY, member INTEGER NOT NULL REFERENCES loyalty_members(id),
    invoice TEXT NOT NULL, normalized TEXT NOT NULL,
    state TEXT NOT NULL DEFAULT 'pending' CHECK (state IN ('pending','approved','declined','reversed')),
    points INTEGER NOT NULL DEFAULT 0, created INTEGER NOT NULL, decided INTEGER
);
CREATE UNIQUE INDEX IF NOT EXISTS loyalty_active_invoice ON loyalty_claims(normalized)
    WHERE state IN ('pending','approved');
CREATE INDEX IF NOT EXISTS loyalty_by_member ON loyalty_claims(member,id)");

function positiveInt(mixed $value, int $max = 2147483647): int {
    if (!is_int($value) || $value < 1 || $value > $max) fail(422, 'Nombre entier invalide.');
    return $value;
}

function memberQuery(string $sql, array $args = []): PDOStatement {
    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt;
}

function memberHash(int $member): string {
    return (string)memberQuery('SELECT secret_hash FROM loyalty_members WHERE id=?', [$member])->fetchColumn();
}

// Une désactivation ou une seconde décision ne peut pas intervenir au milieu d'une opération.
if (!in_array($action, ['account','manage','enter','leave'], true)) {
    $db->exec('BEGIN IMMEDIATE');
}
$enabled = (bool)memberQuery('SELECT enabled FROM loyalty_settings WHERE id=1')->fetchColumn();
if ($action === 'toggle') {
    $enabled = $input['enabled'] ?? null;
    if (!is_bool($enabled)) fail(422, 'Paramètre invalide.');
    memberQuery('INSERT OR REPLACE INTO loyalty_settings(id,enabled) VALUES(1,?)', [(int)$enabled]);
} elseif (!$enabled && !in_array($action, ['account','manage','leave'], true)) {
    fail(403, 'Le programme de points est suspendu.');
}

$result = ['enabled' => $enabled];
if (!$admin) {
    if (!$enabled || $action === 'leave') {
        unset($_SESSION['loyalty']);
        respond($result);
    }
    if ($action === 'enter') {
        unset($_SESSION['loyalty']);
        $code = is_string($input['code'] ?? null) ? strtoupper(preg_replace('/[\s-]+/', '', $input['code'])) : '';
        $hash = hash('sha256', $code);
        $id = memberQuery('SELECT id FROM loyalty_members WHERE secret_hash=?', [$hash])->fetchColumn();
        if (!$id) fail(401, 'Code de membre invalide.');
        if (!session_regenerate_id(true)) fail(503, 'Connexion impossible. Réessayez.');
        $_SESSION['loyalty'] = ['id'=>$id, 'hash'=>$hash, 'last'=>time()];
    }
    $account = $_SESSION['loyalty'] ?? null;
    if (!$account || $account['last'] < time() - 900 || !hash_equals($account['hash'], memberHash($account['id']))) {
        unset($_SESSION['loyalty']);
        if ($action === 'claim') fail(401, 'Votre session a expiré. Reconnectez-vous.');
        respond($result);
    }
    $member = $account['id'];
    $_SESSION['loyalty']['last'] = time();
    if ($action === 'claim') {
        $invoice = is_string($input['invoice'] ?? null) ? strtoupper(trim($input['invoice'])) : '';
        $normalized = preg_replace('/[^A-Z0-9]/', '', $invoice);
        if (!preg_match('~^[A-Z0-9][A-Z0-9 ./-]{1,39}$~D', $invoice) || strlen($normalized) < 2) {
            fail(422, 'Vérifiez le numéro de facture. Utilisez de 2 à 40 caractères.');
        }
        $stmt = memberQuery('INSERT OR IGNORE INTO loyalty_claims(member,invoice,normalized,created) VALUES(?,?,?,?)',
            [$member, $invoice, $normalized, time()]);
        if (!$stmt->rowCount()) fail(409, 'Cette facture a déjà été soumise. Contactez l’agence en cas d’erreur.');
    }
    $result['member'] = $member;
    $result['balance'] = (int)memberQuery("SELECT SUM(points) FROM loyalty_claims WHERE member=? AND state='approved'", [$member])->fetchColumn();
    $where = 'WHERE member=?';
    $params = [$member];
} elseif ($enabled) {
    if (in_array($action, ['issue','rotate'], true)) {
        $code = strtoupper(bin2hex(random_bytes(16)));
        $hash = hash('sha256', $code);
        if ($action === 'issue') {
            memberQuery('INSERT INTO loyalty_members(secret_hash) VALUES(?)', [$hash]);
            $member = (int)$db->lastInsertId();
        } else {
            $member = positiveInt($input['member'] ?? null);
            $stmt = memberQuery('UPDATE loyalty_members SET secret_hash=? WHERE id=?', [$hash,$member]);
            if (!$stmt->rowCount()) fail(404, 'Numéro de membre introuvable.');
        }
        $result['issued'] = ['member'=>$member, 'code'=>implode('-',str_split($code,4))];
    }
    if (in_array($action, ['approve','decline','reverse'], true)) {
        $id = positiveInt($input['id'] ?? null);
        $prior = $action === 'reverse' ? 'approved' : 'pending';
        $next = ['approve'=>'approved','decline'=>'declined','reverse'=>'reversed'][$action];
        $points = $action === 'approve' ? positiveInt($input['points'] ?? null, 999999) : null;
        $stmt = memberQuery('UPDATE loyalty_claims SET state=?, points=COALESCE(?,points), decided=? WHERE id=? AND state=?',
            [$next,$points,time(),$id,$prior]);
        if (!$stmt->rowCount()) fail(409, 'Demande déjà traitée ou introuvable. Actualisez la liste.');
    }
    $result['count'] = (int)memberQuery('SELECT COUNT(*) FROM loyalty_members')->fetchColumn();
    $result['pending'] = (int)memberQuery("SELECT COUNT(*) FROM loyalty_claims WHERE state='pending'")->fetchColumn();
    $history = ($input['history'] ?? false) === true;
    $result['history'] = $history;
    $where = $history ? "WHERE state<>'pending'" : "WHERE state='pending'";
    $params = [];
}
if (isset($where)) {
    $page = positiveInt($input['page'] ?? 1, 1000000);
    $total = (int)memberQuery("SELECT COUNT(*) FROM loyalty_claims $where", $params)->fetchColumn();
    $pages = max(1, (int)ceil($total/15));
    $page = min($page, $pages);
    $offset = ($page-1)*15;
    $orderBy = ($history ?? false) ? 'decided DESC,id DESC' : 'id DESC';
    $claims = memberQuery("SELECT id,member,invoice,state,points,created,decided FROM loyalty_claims
        $where ORDER BY $orderBy LIMIT 15 OFFSET $offset", $params)->fetchAll();
    $result += compact('claims','page','pages');
}
if (!in_array($action, ['account','manage','enter','leave'], true)) {
    $db->exec('COMMIT');
}
respond($result);
