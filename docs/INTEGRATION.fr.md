# Installer Rivet dans un projet Laravel

[English](INTEGRATION.md) | Français

## 1. Installation

```bash
composer create-project laravel/laravel mon-api
cd mon-api
composer require up2dev/rivet
```

Les providers sont enregistrés automatiquement.

Pour un nouveau projet, [Stronghold](https://github.com/up2dev/stronghold) fournit une application déjà
configurée : les étapes suivantes y sont faites.

## 2. Base de données

Rivet crée sa propre table `users`. Supprimer celle du squelette Laravel, puis
recréer la base :

```bash
rm database/migrations/0001_01_01_000000_create_users_table.php
php artisan migrate:fresh
```

Ce fichier crée aussi la table `sessions`. Une API n'en a pas besoin : mettre
`SESSION_DRIVER=file` dans `.env`.

Dans un projet existant, utiliser `php artisan migrate`.

## 3. Réglages de l'application

**Routes.** Déclarer `routes/api.php` dans `bootstrap/app.php` s'il ne l'est pas :

```php
->withRouting(
    web: __DIR__.'/../routes/web.php',
    api: __DIR__.'/../routes/api.php',
    // ...
)
```

**CORS.** Géré par Laravel : `php artisan config:publish cors`, puis renseigner
`allowed_origins`.

**Front.** `FRONTEND_URL` et les chemins de `config/frontend.php` servent aux liens
des emails (voir [Liens vers le front](USAGE.fr.md#liens-vers-le-front)).

**Purge.** Les liens de mot de passe et les jetons d'accès expirés sont refusés,
mais restent en base. Pour les supprimer, dans `routes/console.php` :

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [\Rivet\Data\Models\Token::class]])->daily();
Schedule::command('sanctum:prune-expired')->daily();
```

**Configuration.** Les valeurs par défaut de Rivet complètent la configuration de
l'application. Pour en changer une, utiliser la variable d'environnement
correspondante, ou la redéfinir dans le fichier `config/*.php` du même nom.

## 4. Générer un CRUD

La table doit exister :

```bash
php artisan rivet:make:crud articles
```

Relire les fichiers créés, puis copier dans `routes/api.php` les routes affichées
par la commande.

## 5. Créer un administrateur

```bash
php artisan rivet:permission:sync
php artisan rivet:role:create ADMIN Administrateur --all-permissions
php artisan rivet:user:create admin@exemple.com ADMIN
```

Tant qu'une route n'a pas de permission enregistrée, elle est ouverte à tout
utilisateur connecté. Relancer `rivet:permission:sync` après l'ajout de routes.

## 6. Appeler l'API

```bash
curl -X POST http://localhost:8000/api/auth/login \
    -H "Accept: application/json" -H "Content-Type: application/json" \
    -d '{"login":"admin@exemple.com","password":"secret"}'

curl -g "http://localhost:8000/api/articles?filters=title:lk(guide)&sort=created_at.desc" \
    -H "Accept: application/json" -H "Authorization: Bearer 1|abc..."
```
