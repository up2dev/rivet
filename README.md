<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/up2dev/rivet/main/docs/assets/logo-wordmark-dark.svg">
    <img src="https://raw.githubusercontent.com/up2dev/rivet/main/docs/assets/logo-wordmark.svg" alt="Rivet" width="240">
  </picture>
</p>

# Rivet

English | [Français](README.fr.md)

A Laravel foundation for building a REST API by convention: a model, a repository, a
controller and a validator sharing the same name are enough to get a complete CRUD, with
filters and sorting, authentication and permissions.

Requirements: PHP 8.4 or later, Laravel 13.

```bash
composer require up2dev/rivet
```

The full installation is described in [`docs/INTEGRATION.md`](docs/INTEGRATION.md).

## Starting a new project

[Stronghold](https://github.com/up2dev/stronghold) is a Laravel starter built on Rivet: users, roles,
files, two-factor authentication, API documentation, Docker and tests are already in place. Installing
Rivet alone is better suited to an existing application.

## Modules

| Module | Purpose | Routes provided |
|---|---|---|
| CRUD | Eight generic actions, filters, sorting, pagination, relations | no |
| Auth | Sanctum login, profile, password, email verification | `/api/auth/*` |
| Two-factor | TOTP, email, recovery codes | `/api/auth/2fa/*` |
| Permissions | Roles and permissions per route | no |
| Storage | Chunked file upload, image resizing | no |
| Mailing | Emails of Rivet, history and deferred sending | no |
| Dictionaries | Lists of values, ordered or not | no |
| Log | Journal of the models and of the outgoing HTTP calls, on MongoDB | `/api/log` |
| DBVersion | SQL scripts run once and recorded | no |
| CRONTask | Declaration of scheduled tasks | no |

"No": the application declares the routes itself, with its own access rules (see
["Routing a module"](docs/USAGE.md#routing-a-module)).

## Commands

| Command | Purpose |
|---|---|
| `rivet:make:crud` | Generates the four classes of a CRUD from an existing table |
| `rivet:permission:sync` | Registers the missing permissions of the routes |
| `rivet:role:create` | Creates a role |
| `rivet:user:create` | Creates a user and gives them a role |
| `rivet:user:import` | Creates users from a CSV file |
| `rivet:2fa:reset` | Resets the two-factor authentication of a user |

`php artisan help <command>` details the options.

## Code layout

| Folder | Content |
|---|---|
| `src/Console/Commands` | The artisan commands |
| `src/Contracts` | The extension points |
| `src/Data/Models`, `Repositories`, `Validators` | The layers of a CRUD, one subfolder per module |
| `src/Http` | Controllers and middlewares |
| `src/Listeners`, `src/Jobs`, `src/Mail` | History, queue and base of the emails |
| `src/Services` | Responses, validation, tokens, two-factor, deferred sending |
| `src/Support` | Stateless helpers: front links, images, MIME types, routes |
| `stubs` | The file templates of `rivet:make:crud` |

## Documentation

- [`docs/INTEGRATION.md`](docs/INTEGRATION.md): installing Rivet in a project
- [`docs/USAGE.md`](docs/USAGE.md): reference of each module and of the configuration
- [`docs/UPGRADE.md`](docs/UPGRADE.md): changing major version
- [`docs/CHANGELOG.md`](docs/CHANGELOG.md): version history

## Development

```bash
composer install
composer test
composer format
```

Without a local PHP:

```bash
docker compose build
docker compose run --rm tests
docker compose run --rm tests vendor/bin/phpunit --filter TwoFactor
```

The image contains a copy of the code: rebuild it after each change.

## License

MIT
