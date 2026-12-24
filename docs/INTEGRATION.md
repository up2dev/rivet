# Installing Rivet in a Laravel project

English | [Français](INTEGRATION.fr.md)

## 1. Installation

```bash
composer create-project laravel/laravel my-api
cd my-api
composer require up2dev/rivet
```

The providers are registered automatically.

For a new project, [Stronghold](https://github.com/up2dev/stronghold) provides an application that is
already configured: the following steps are done there.

## 2. Database

Rivet creates its own `users` table. Delete the one of the Laravel skeleton, then
recreate the database:

```bash
rm database/migrations/0001_01_01_000000_create_users_table.php
php artisan migrate:fresh
```

This file also creates the `sessions` table. An API does not need it: set
`SESSION_DRIVER=file` in `.env`.

In an existing project, use `php artisan migrate`.

## 3. Application settings

**Routes.** Declare `routes/api.php` in `bootstrap/app.php` if it is not there yet:

```php
->withRouting(
    web: __DIR__.'/../routes/web.php',
    api: __DIR__.'/../routes/api.php',
    // ...
)
```

**CORS.** Handled by Laravel: `php artisan config:publish cors`, then fill in
`allowed_origins`.

**Front.** `FRONTEND_URL` and the paths of `config/frontend.php` are used by the links
of the emails (see [Links to the front](USAGE.md#links-to-the-front)).

**Pruning.** Expired password links and access tokens are refused, but stay in the
database. To delete them, in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [\Rivet\Data\Models\Token::class]])->daily();
Schedule::command('sanctum:prune-expired')->daily();
```

**Configuration.** The default values of Rivet complete the configuration of the
application. To change one, use the matching environment variable, or redefine it in the
`config/*.php` file of the same name.

## 4. Generating a CRUD

The table must exist:

```bash
php artisan rivet:make:crud articles
```

Review the files created, then copy the routes displayed by the command into
`routes/api.php`.

## 5. Creating an administrator

```bash
php artisan rivet:permission:sync
php artisan rivet:role:create ADMIN Administrator --all-permissions
php artisan rivet:user:create admin@example.com ADMIN
```

As long as a route has no registered permission, it is open to any logged-in user. Run
`rivet:permission:sync` again after adding routes.

## 6. Calling the API

```bash
curl -X POST http://localhost:8000/api/auth/login \
    -H "Accept: application/json" -H "Content-Type: application/json" \
    -d '{"login":"admin@example.com","password":"secret"}'

curl -g "http://localhost:8000/api/articles?filters=title:lk(guide)&sort=created_at.desc" \
    -H "Accept: application/json" -H "Authorization: Bearer 1|abc..."
```
