# Changer de version

[English](UPGRADE.md) | Français

## De la 4.x à la 5.0

Deux routes de `/auth/2fa` sont renommées ; les autres ne changent pas.

| 4.x | 5.0 |
|---|---|
| `email/enable` | `email/setup` |
| `email/request-code` | `email/challenge` |

Les deux renvoient maintenant `{ message }` dans `data`. Il n'y a pas de nouvelle migration.

## De la 4.2 à la 4.3

`?with=` ne charge plus une relation tant que son repository ne l'expose pas. Après la
montée de version, déclarer dans chaque repository les relations que le front inclut,
sinon elles cessent de se charger.

```php
protected function exposedRelations(): array
{
    return ['author', 'comments.author'];
}
```

Les repositories d'auth exposent déjà `roles`, `roles.permissions` et `permissions` :
rien à faire pour eux. Il n'y a pas de nouvelle migration.

## De la 3.x à la 4.0

PHP 8.4 et Laravel 13 sont requis : mettre à jour l'application d'abord.

Cette version corrige aussi plusieurs failles (voir le [changelog](CHANGELOG.md)). Une
application encore sur Laravel 12 doit installer au moins la 3.0.1, qui corrige la plus
grave.

```bash
composer require up2dev/rivet:^4.0
php artisan optimize:clear
```

Il n'y a pas de nouvelle migration.

### Commandes

`rightsmanagement` est remplacée. Adapter les scripts de déploiement :

| Avant | Maintenant |
|---|---|
| `rightsmanagement --action=create-permissions` | `rivet:permission:sync` |
| `rightsmanagement --action=create-role --roleuid=X --rolename=Y` | `rivet:role:create X Y` |
| `--withdefaultpermissions=true` | `--all-permissions` : donne toutes les permissions enregistrées |
| `rightsmanagement --action=create-user --email=E --roleuid=X --password=P --name=N --surname=S` | `rivet:user:create E X --password=P --name=N --surname=S` |
| `rightsmanagement --action=create-users --file=F` | `rivet:user:import F` |

### API

- `PUT /auth` ignore `roles`, `password`, `is_active`, `email_token` et
  `email_verified_at`. Le mot de passe se change par `POST /auth/pwd/renew`.
- Modifier la ligne d'un autre utilisateur répond `404`, comme la lire ou la
  supprimer. Pour l'autoriser, ajouter `edit` à `$AUTH_UNLIMITED`.
- `massRemove` sans éléments ni `?filters=` ne supprime plus rien.
- `?with=` et `?sort=` n'acceptent que les relations dont la méthode déclare son type
  de retour (`: BelongsTo`). Un filtre, un tri ou une relation invalide répond `400`.
- Un nouvel utilisateur reçoit un email de vérification, et un autre quand il change
  d'adresse. Pour l'éviter : `MAIL_EMAIL_CHECKED=false`.
- Le lien de vérification suit `config/frontend.php` : il est préfixé par la langue si
  `FRONTEND_MULTI_LOCALE` est actif.

### Code de l'application

| Avant | Maintenant |
|---|---|
| `config('query.relations')`, `query.conditions`, `query.order_by` | `Rivet\Data\QueryContext::current()` |
| `config('app.frontend_url')` | `config('frontend.url')` |
| `config('auth.filters')` | supprimé |
| `$mail->token`, `$this->attributes` dans un `BaseMail` | `$mail->viewData['token']`, `$this->viewData` |
| `File::apacheMimeTypes()` | `Rivet\Support\MimeTypes::get()` |
| `Rivet\Data\Models\Route::getRoutes()` | `Rivet\Support\ApiRoutes::all()` |
| `Role::DEFAULT_PERMISSIONS` | supprimé |
| `TwoFactorService::issueToken()`, `AuthController::setTokenBody()` | `Rivet\Services\AccessTokenService::issue()` |
| `SendmailRepository::updateWhereToken()` | `Sendmail::firstWhere('token', $token)->update()` |
| `$user->pwdTokens()->purpose()`, `Token::purpose()` | `forPurpose()` |
| `CRUD::setQueryRelations()`, `getONRelation()`, `getNORelation()` | supprimés |

Pour les chercher :

```bash
grep -rnE "rightsmanagement|query\.(relations|conditions|order_by|sort|with)|frontend_url|auth\.filters|apacheMimeTypes|DEFAULT_PERMISSIONS|issueToken|setTokenBody|updateWhereToken|setQueryRelations|get(ON|NO)Relation|Models.Route\b" app config routes tests
```

Les propriétés internes de `BaseController` (`$repo`, `$response`) et de `CRUD` (`$model`,
`$query`...) sont maintenant typées : une classe qui les redéclare doit reprendre le même
type. `$filters`, `$rules`, `$edit_rules`, `$model_class` et `$AUTH_UNLIMITED` ne changent
pas.

`register()` n'est plus à écrire dans une repository qui ne fait qu'appeler
`defaultRegister()`.

## De la 2.x à la 3.0

- PHP 8.3 et Laravel 12 ou 13 sont requis : mettre à jour l'application d'abord.
- Lancer `php artisan migrate` (codes de secours).
- Front : gérer la réponse `429` sur la connexion et `/auth/2fa/*`, et la réponse
  `{ message, recovery_codes }` de `totp/confirm` et `email/confirm`.

## De la 1.x à la 2.0

Le middleware `lpfauth` devient `rivet.auth` :

```bash
grep -rlw "lpfauth" routes app bootstrap config tests | xargs -r sed -i 's/\blpfauth\b/rivet.auth/g'
php artisan migrate
php artisan optimize:clear
```
