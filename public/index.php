<!doctype html>
<html lang="fr-CA">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Marlin Travel Hawkesbury | Voyages et promotions</title>
<meta name="description" content="Planifiez vos vacances avec Marlin Travel Hawkesbury. Découvrez les offres de voyage et recevez les promotions qui vous intéressent.">
<meta name="theme-color" content="#003976">
<meta name="apple-mobile-web-app-capable" content="yes">
<link rel="manifest" href="./manifest.webmanifest">
<link rel="icon" href="img/icon-64.png">
<link rel="apple-touch-icon" href="img/icon-180.png">
<link rel="preload" as="font" href="font.woff2" crossorigin>
<link rel="preload" as="image" href="img/hero.webp">
<link rel="stylesheet" href="style.css?v=1.3">
<link rel="stylesheet" href="points.css">
<script src="app.js?v=1.4" type="module"></script>
</head>
<body>
<header id="top">
<button class="installApp" type="button" data-go="install"><svg class="i" aria-hidden="true"><use href="icons.svg#download"/></svg> Installer l’application <svg class="i" aria-hidden="true"><use href="icons.svg#chevron-right"/></svg></button>
<div class="bound bar">
<button class="round burger" data-go="menu" aria-label="Menu"><svg class="i"><use href="icons.svg#menu"/></svg></button>
<a class="brand" href="#accueil"><img width="277" height="56" src="img/logo.svg" alt="Marlin Travel"><span>Hawkesbury</span></a>
<nav aria-label="Navigation principale" id="nav"></nav>
<button class="round bell" data-go="alerts" aria-label="Mes notifications"><svg class="i"><use href="icons.svg#bell"/></svg></button>
</div></header>
<main>
<section id="accueil">
<div class="hero"><div class="bound">
<h1>Vos vacances<br>commencent <span>ici&nbsp;!</span></h1>
<svg class="swoosh" viewBox="0 0 248 19" aria-hidden="true"><path d="M4 12 Q104 -9 245 12 Q121 3 6 19 Q-1 19 4 12" fill="#12d8f5"/></svg>
<button class="primary search desktopSearch" data-go="search"><svg class="i"><use href="icons.svg#search"/></svg> Rechercher un voyage</button>
</div></div>
<div class="bound overlap">
<div class="services" id="services"></div>
<button class="primary mobileSearch" data-go="search"><svg class="i"><use href="icons.svg#search"/></svg> Rechercher un voyage</button>
<div class="homegrid">
<div class="promo-preview">
<div class="titleline"><h2>Promotions</h2><a href="#promotions">Tout voir <svg class="i"><use href="icons.svg#arrow-right"/></svg></a></div>
<div id="preview" class="promos"></div></div>
<aside>
<div id="alerts" class="panel alertcard">
<div class="heading"><span class="badge"><svg class="i"><use href="icons.svg#bell-ring"/></svg></span>
<div><h2>Recevez nos notifications</h2>
<p>Choisissez les nouvelles qui vous intéressent.</p></div></div>
<form id="subscribe"><div id="options"></div>
<button id="activate" class="primary" type="submit">Activer les notifications</button>
<p role="status" id="pushStatus"></p>
<button class="link" type="button" id="unsubscribe" hidden>Me désabonner</button>
<button class="link" type="button" data-go="privacy">Confidentialité et consentement</button>
</form></div>
<div class="agencyStrip"><a href="#contact"><svg class="i"><use href="icons.svg#map-pin"/></svg>Marlin Travel Hawkesbury <svg class="i"><use href="icons.svg#chevron-right"/></svg></a>
<a href="tel:+16136320127"><svg class="i"><use href="icons.svg#phone"/></svg>613-632-0127</a></div>
</aside></div></div>
</section>
<section id="voyages" class="bound sub" hidden>
<div class="titleline"><h1>Mes voyages</h1><button class="primary small" data-go="new"><svg class="i"><use href="icons.svg#plus"/></svg> Ajouter</button></div>
<div class="columns"><div><div id="trips"></div><div id="points"></div></div>
<div><h2>Mes favoris</h2><div id="saved" class="promos"></div></div></div>
</section>
<section id="promotions" class="bound sub" hidden>
<div class="titleline"><h1>Promotions</h1><button class="round dark" data-go="alerts" aria-label="Préférences de notifications"><svg class="i"><use href="icons.svg#sliders-horizontal"/></svg></button></div>
<div id="posts"></div>
<div id="allpromos" class="promos"></div>
</section>
<section id="contact" class="bound sub" hidden>
<h1>Votre agence</h1>
<div class="columns">
<div class="panel contact"><h2>Marlin Travel Hawkesbury</h2>
<a href="https://www.google.com/maps/search/?api=1&amp;query=295+Main+Street+West+Suite+A+Hawkesbury+Ontario+K6A+0B3" target="_blank" rel="noopener"><svg class="i"><use href="icons.svg#map-pin"/></svg>295 Main Street West, bureau A<br>Hawkesbury (Ontario) K6A 0B3</a>
<a href="tel:+16136320127"><svg class="i"><use href="icons.svg#phone"/></svg>613-632-0127</a>
<a href="tel:+18006681690"><svg class="i"><use href="icons.svg#phone"/></svg>1 800 668-1690 (sans frais)</a>
<a href="mailto:manon.lacellelacroix@marlintravel.ca"><svg class="i"><use href="icons.svg#mail"/></svg><span>manon.lacellelacroix@<wbr>marlintravel.ca</span></a>
<a class="primary" href="https://www.marlintravel.ca/fr/agences-de-voyages/hawkesbury/hawkesbury-42576" target="_blank" rel="noopener">Fiche officielle de l’agence <svg class="i"><use href="icons.svg#arrow-up-right"/></svg></a></div>
<div><h2>Notre équipe</h2><div id="team"></div></div></div>
</section>
</main>
<footer class="bound"><span>Marlin Travel Hawkesbury</span><button class="link" data-go="install">Installer l’application</button><button class="link" data-go="privacy">Confidentialité</button><button class="link" data-go="share">Partager</button></footer>
<dialog id="sheet" aria-labelledby="sheetTitle"><button class="round close" aria-label="Fermer" data-go="close"><svg class="i"><use href="icons.svg#x"/></svg></button><div id="sheetbody"></div></dialog>
<div role="status" id="toast" hidden></div>
<noscript>Activez JavaScript pour utiliser l’application ou appelez Marlin Travel Hawkesbury au 613-632-0127.</noscript>
</body></html>
