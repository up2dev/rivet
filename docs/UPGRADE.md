# Upgrading

English | [Français](UPGRADE.fr.md)

## From 4.x to 5.0

Two routes of `/auth/2fa` are renamed; the others do not change.

| 4.x | 5.0 |
|---|---|
| `email/enable` | `email/setup` |
| `email/request-code` | `email/challenge` |

Both now answer `{ message }` in `data`. There is no new migration.

## From 4.2 to 4.3

`?with=` no longer loads a relation unless its repository exposes it. After upgrading,
declare in each repository the relations the front includes, or they stop loading.

```php
protected function exposedRelations(): array
{
    return ['author', 'comments.author'];
}
```

The auth repositories already expose `roles`, `roles.permissions` and `permissions`:
nothing to do for them. There is no new migration.

## From 3.x to 4.0

PHP 8.4 and Laravel 13 are required: upgrade the application first.

This version also fixes several vulnerabilities (see the [changelog](CHANGELOG.md)). An
application still on Laravel 12 must install at least 3.0.1, which fixes the most serious
one.

```bash
composer require up2dev/rivet:^4.0
php artisan optimize:clear
```

There is no new migration.

### Commands

`rightsmanagement` is replaced. Adapt the deployment scripts:

| Before | Now |
|---|---|
| `rightsmanagement --action=create-permissions` | `rivet:permission:sync` |
| `rightsmanagement --action=create-role --roleuid=X --rolename=Y` | `rivet:role:create X Y` |
| `--withdefaultpermissions=true` | `--all-permissions`: gives all the registered permissions |
| `rightsmanagement --action=create-user --email=E --roleuid=X --password=P --name=N --surname=S` | `rivet:user:create E X --password=P --name=N --surname=S` |
| `rightsmanagement --action=create-users --file=F` | `rivet:user:import F` |

### API

- `PUT /auth` ignores `roles`, `password`, `is_active`, `email_token` and
  `email_verified_at`. The password is changed with `POST /auth/pwd/renew`.
- Editing the row of another user answers `404`, like reading or deleting it. To allow
  it, add `edit` to `$AUTH_UNLIMITED`.
- `massRemove` without items or `?filters=` no longer deletes anything.
- `?with=` and `?sort=` only accept the relations whose method declares its return type
  (`: BelongsTo`). An invalid filter, sort or relation answers `400`.
- A new user receives a verification email, and another one when they change their
  address. To avoid it: `MAIL_EMAIL_CHECKED=false`.
- The verification link follows `config/frontend.php`: it is prefixed with the language
  if `FRONTEND_MULTI_LOCALE` is enabled.

### Application code

| Before | Now |
|---|---|
| `config('query.relations')`, `query.conditions`, `query.order_by` | `Rivet\Data\QueryContext::current()` |
| `config('app.frontend_url')` | `config('frontend.url')` |
| `config('auth.filters')` | removed |
| `$mail->token`, `$this->attributes` in a `BaseMail` | `$mail->viewData['token']`, `$this->viewData` |
| `File::apacheMimeTypes()` | `Rivet\Support\MimeTypes::get()` |
| `Rivet\Data\Models\Route::getRoutes()` | `Rivet\Support\ApiRoutes::all()` |
| `Role::DEFAULT_PERMISSIONS` | removed |
| `TwoFactorService::issueToken()`, `AuthController::setTokenBody()` | `Rivet\Services\AccessTokenService::issue()` |
| `SendmailRepository::updateWhereToken()` | `Sendmail::firstWhere('token', $token)->update()` |
| `$user->pwdTokens()->purpose()`, `Token::purpose()` | `forPurpose()` |
| `CRUD::setQueryRelations()`, `getONRelation()`, `getNORelation()` | removed |

To look for them:

```bash
grep -rnE "rightsmanagement|query\.(relations|conditions|order_by|sort|with)|frontend_url|auth\.filters|apacheMimeTypes|DEFAULT_PERMISSIONS|issueToken|setTokenBody|updateWhereToken|setQueryRelations|get(ON|NO)Relation|Models.Route\b" app config routes tests
```

The internal properties of `BaseController` (`$repo`, `$response`) and of `CRUD`
(`$model`, `$query`...) are now typed: a class that redeclares them must use the same
type. `$filters`, `$rules`, `$edit_rules`, `$model_class` and `$AUTH_UNLIMITED` do not
change.

`register()` no longer has to be written in a repository that only calls
`defaultRegister()`.

## From 2.x to 3.0

- PHP 8.3 and Laravel 12 or 13 are required: upgrade the application first.
- Run `php artisan migrate` (recovery codes).
- Front: handle the `429` response on the login and `/auth/2fa/*`, and the
  `{ message, recovery_codes }` response of `totp/confirm` and `email/confirm`.

## From 1.x to 2.0

The `lpfauth` middleware becomes `rivet.auth`:

```bash
grep -rlw "lpfauth" routes app bootstrap config tests | xargs -r sed -i 's/\blpfauth\b/rivet.auth/g'
php artisan migrate
php artisan optimize:clear
```
