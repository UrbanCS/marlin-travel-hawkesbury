<?php
declare(strict_types=1);

const WATCH_SOURCES = [
    'offers' => 'https://www.marlintravel.ca/fr/nos-offres',
    'ideas' => 'https://www.marlintravel.ca/fr/agences-de-voyages/hawkesbury/hawkesbury-42576',
];

// Seuls les messages de cette classe peuvent être affichés dans l’espace agence.
final class SourceUnavailable extends RuntimeException {}

function downloadSource(string $category): string
{
    $handle = curl_init(WATCH_SOURCES[$category]);
    $html = '';
    curl_setopt_array($handle, [
        CURLOPT_USERAGENT => 'MarlinHawkesbury/1.0 (+https://appmarlintravel.ca/)',
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml', 'Accept-Language: fr-CA,fr;q=0.9'],
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_ENCODING => '',
        CURLOPT_WRITEFUNCTION => static function ($handle, string $part) use (&$html): int {
            if (strlen($html) + strlen($part) > 3000000) {
                return 0;
            }
            $html .= $part;
            return strlen($part);
        },
    ]);
    $result = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    if ($status !== 200 || !$result || !str_starts_with((string)curl_getinfo($handle,CURLINFO_CONTENT_TYPE), 'text/html')) {
        throw new SourceUnavailable($status && $status !== 200
            ? "Page indisponible (HTTP $status)." : 'Lecture de la page impossible.');
    }
    return $html;
}

function watchName(string $title): string
{
    return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($title, 'UTF-8'));
}

// Les paramètres de suivi, les fragments, l’ordre et la présentation ne sont pas des nouveautés.
function marlinPath(string $url): ?string
{
    $path = preg_split('/[?#]/', trim($url), 2)[0];
    if (!preg_match('~^(?:https://(?:www\.)?marlintravel\.ca)?(/fr/[\p{L}\p{N}./_%\~-]+)$~iuD', $path, $m)
        || preg_match('~(?:^|/)\.{1,2}(?:/|$)|%2[eEfF]|%5[cC]|%25~', $m[1])) {
        return null;
    }
    return rtrim($m[1], '/');
}

function watchItems(string $category, string $html): array
{
    if (!str_contains(strtolower($html), '</html>') || !mb_check_encoding($html, 'UTF-8')) {
        throw new SourceUnavailable('Page incomplète.');
    }
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $x = new DOMXPath($doc);
    $offers = $category === 'offers';
    $page = watchName($x->evaluate('string(//title)'));
    $expected = $offers ? 'offresetpromotions' : 'marlintravelhawkesbury';
    if (!isset(WATCH_SOURCES[$category]) || !str_contains($page, $expected)) {
        throw new SourceUnavailable('Page source non reconnue.');
    }
    $class = static fn(string $name): string => "[contains(concat(' ', normalize-space(@class), ' '), ' $name ')]";
    $cards = $offers
        ? '//div'.$class('cards-container').'//div'.$class('card')
        : '//aside'.$class('tiles').'//li'.$class('tile');
    $items = [];
    foreach ($x->query($cards) as $card) {
        $heading = $offers ? './/h3'.$class('title') : './/h2'.$class('tile__heading');
        $name = watchName($x->evaluate("string($heading)", $card));
        if (!$name || mb_strlen($name) > 240) {
            continue;
        }
        $links = $offers ? './/a'.$class('card__btn').'[@href]' : './/a[@href]';
        foreach ($x->query($links, $card) as $link) {
            $href = trim($link->getAttribute('href'));
            $path = marlinPath($href);
            if ($offers) {
                if (!$path || $path === '/fr/nos-offres') {
                    continue;
                }
                $identity = $path;
                $url = 'https://www.marlintravel.ca'.$path;
            } else {
                // Limiter la veille aux itinéraires de l’agence. Écarter les services et les liens sociaux.
                $pdf = preg_match('~^(?:https:)?//media\.tdc\.travel/tdc_media/tmp/uploads/42576/[^/?#]+\.pdf(?:[?#].*)?$~iD', $href);
                $local = $path && preg_match('~^/fr/agences-de-voyages/hawkesbury/[^/]+-42576/[^/]+~', $path)
                    && !preg_match('~honoraires|contact-us|/agents/|assurance|infolettre|confidentialite~i', $path);
                if ((!$pdf && !$local) || preg_match('/^(honoraires|assurance|politique|conditions|formulaire|infolettre)/u', $name)) {
                    continue;
                }
                $identity = $pdf ? rawurldecode(parse_url($href, PHP_URL_PATH)) : $path;
                $anchor = $card->getAttribute('id');
                $url = WATCH_SOURCES['ideas'].(preg_match('/^tile-\d+$/D', $anchor) ? '#'.$anchor : '');
            }
            // Une campagne hebdomadaire peut reprendre l’adresse de la semaine précédente.
            $items[hash('sha256', $identity."\n".$name)] = $url;
            break;
        }
    }
    if (!$items || count($items) > 100) {
        throw new SourceUnavailable('Aucune liste fiable détectée. Vérifiez la page source.');
    }
    return $items;
}
