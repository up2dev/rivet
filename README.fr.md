<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/up2dev/rivet/main/docs/assets/logo-wordmark-dark.svg">
    <img src="https://raw.githubusercontent.com/up2dev/rivet/main/docs/assets/logo-wordmark.svg" alt="Rivet" width="240">
  </picture>
</p>

# Rivet

[English](README.md) | Français

Un socle Laravel pour construire une API REST par convention : un modèle, une
repository, un contrôleur et un validator qui portent le même nom suffisent pour
obtenir un CRUD complet, filtrable et triable, avec authentification et droits.

Prérequis : PHP 8.4 ou plus, Laravel 13.

```bash
composer require up2dev/rivet
```

L'installation complète est décrite dans [`docs/INTEGRATION.fr.md`](docs/INTEGRATION.fr.md).

## Démarrer un nouveau projet

[Stronghold](https://github.com/up2dev/stronghold) est une base de développement Laravel qui utilise
Rivet : utilisateurs, rôles, fichiers, double authentification, documentation de l'API, Docker et tests
y sont déjà en place. Installer Rivet seul convient plutôt à une application existante.

## Modules

| Module | Rôle | Routes fournies |
|---|---|---|
| CRUD | Huit actions génériques, filtres, tri, pagination, relations | non |
| Auth | Connexion Sanctum, profil, mot de passe, vérification d'email | `/api/auth/*` |
| Deux facteurs | TOTP, email, codes de secours | `/api/auth/2fa/*` |
| Droits | Rôles et permissions par route | non |
| Storage | Envoi de fichiers par morceaux, redimensionnement d'images | non |
| Mailing | Emails de Rivet, historique et envoi différé | non |
| Dictionaries | Listes de valeurs, ordonnées ou non | non |
| Log | Journal des modèles et des appels HTTP sortants, sur MongoDB | `/api/log` |
| DBVersion | Scripts SQL exécutés une fois et historisés | non |
| CRONTask | Déclaration de tâches planifiées | non |

« Non » : l'application déclare elle-même les routes, avec ses propres règles
d'accès (voir [« Router un module »](docs/USAGE.fr.md#router-un-module)).

## Commandes

| Commande | Rôle |
|---|---|
| `rivet:make:crud` | Génère les quatre classes d'un CRUD depuis une table existante |
| `rivet:permission:sync` | Enregistre les permissions manquantes des routes |
| `rivet:role:create` | Crée un rôle |
| `rivet:user:create` | Crée un utilisateur et lui donne un rôle |
| `rivet:user:import` | Crée des utilisateurs depuis un CSV |
| `rivet:2fa:reset` | Réinitialise la double authentification d'un utilisateur |

`php artisan help <commande>` détaille les options.

## Organisation du code

| Dossier | Contenu |
|---|---|
| `src/Console/Commands` | Les commandes artisan |
| `src/Contracts` | Les points d'extension |
| `src/Data/Models`, `Repositories`, `Validators` | Les couches d'un CRUD, un sous-dossier par module |
| `src/Http` | Contrôleurs et middlewares |
| `src/Listeners`, `src/Jobs`, `src/Mail` | Historique, file d'attente et base des emails |
| `src/Services` | Réponses, validation, jetons, deux facteurs, envoi différé |
| `src/Support` | Utilitaires sans état : liens du front, images, types MIME, routes |
| `stubs` | Les modèles de fichiers de `rivet:make:crud` |

## Documentation

- [`docs/INTEGRATION.fr.md`](docs/INTEGRATION.fr.md) : installer Rivet dans un projet
- [`docs/USAGE.fr.md`](docs/USAGE.fr.md) : référence de chaque module et de la configuration
- [`docs/UPGRADE.fr.md`](docs/UPGRADE.fr.md) : changer de version majeure
- [`docs/CHANGELOG.md`](docs/CHANGELOG.md) : historique des versions, en anglais

## Développement

```bash
composer install
composer test
composer format
```

Sans PHP local :

```bash
docker compose build
docker compose run --rm tests
docker compose run --rm tests vendor/bin/phpunit --filter TwoFactor
```

L'image contient une copie du code : la reconstruire après chaque modification.

## Licence

MIT
