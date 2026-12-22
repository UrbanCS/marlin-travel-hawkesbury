# Marlin Travel Hawkesbury

Application Web progressive en français pour le bureau de Hawkesbury.

[Application](https://appmarlintravel.ca/) · [Administration](https://appmarlintravel.ca/admin.html) · [Guide de l’agence](docs/Guide-agence.txt) · [Code QR](docs/QR-Hawkesbury.png)

Les voyageurs peuvent consulter les promotions, s’abonner aux alertes de leur choix et contacter l’agence. Les favoris et le calendrier restent sur leur appareil. Les liens de recherche ouvrent Marlin Travel. Le programme de fidélité est désactivé à la première installation et permet de valider manuellement les numéros de facture.

## Démarrage local

Utilisez PHP 8.2 ou supérieur avec Composer 2, OpenSSL, cURL, mbstring et PDO SQLite. GMP ou BCMath accélère le traitement des notifications.

Depuis la racine du dépôt, dans PowerShell sur une nouvelle installation :

```powershell
composer install --working-dir=public/api --no-dev --prefer-dist --optimize-autoloader
Copy-Item public/api/config.example.php public/api/config.php
php -S 127.0.0.1:8080 -t public
```

Ouvrez [l’accueil local](http://127.0.0.1:8080/) et [l’administration locale](http://127.0.0.1:8080/admin.html). Pour activer la gestion, renseignez `password_hash` dans le fichier local avec le résultat de `password_hash($motDePasse, PASSWORD_DEFAULT)` de PHP ou définissez `MARLIN_ADMIN_HASH` dans l’environnement du serveur. Gardez le mot de passe en lieu sûr.

## Déploiement

1. Installez les dépendances à partir de `public/api/composer.lock` avec la commande Composer ci-dessus.
2. Configurez un hôte HTTPS sous Apache ou LiteSpeed. Déployez uniquement le contenu de `public/`, y compris les deux fichiers `.htaccess` et le dossier `api/vendor/`. Conservez le fichier `api/config.php` de l’installation existante.
3. Accordez à PHP l’accès en écriture au dossier privé `.hawkesbury/`, situé à côté de la racine Web. Pour choisir un autre dossier privé hors du site, définissez `MARLIN_DATA_DIR`. Sauvegardez séparément la base SQLite qui contient les abonnements, les clés Web Push, les publications et les données de fidélité.
4. Après modification de ressources en cache, changez la version dans `public/sw.js`. Vérifiez que `/api/index.php?action=feed` renvoie `ready: true`, puis suivez le guide pour tester les alertes sur téléphone.

Les déploiements sont manuels. Les identifiants de production et les données de l’agence sont exclus du dépôt.

## Ressources

Les images, icônes et polices sont déjà incluses. Consultez les [crédits et licences](public/credits.txt).
