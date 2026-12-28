# Reference

English | [Français](USAGE.fr.md)

- [Principle](#principle)
- [Creating a CRUD](#creating-a-crud)
- [Controller without a model](#controller-without-a-model)
- [Filtering, sorting, loading](#filtering-sorting-loading)
- [Authentication](#authentication)
- [Two-factor authentication](#two-factor-authentication)
- [Roles and permissions](#roles-and-permissions)
- [Routing a module](#routing-a-module)
- [Files](#files)
- [Emails](#emails)
- [Other modules](#other-modules)
- [Model traits](#model-traits)
- [Configuration](#configuration)

## Principle

```
App\Http\Controllers\ArticleController
    -> App\Data\Repositories\ArticleRepository
        -> App\Data\Models\Article
App\Data\Validators\ArticleValidator
```

Each class finds the next one by its name. If none matches, a
`ClassResolutionException` says so.

All the responses have the same shape:

```json
{
    "meta": { "success": true, "status": 200, "message": "OK", "pagination": {} },
    "data": []
}
```

On error, `data` is `{ "error": "...", "fields": {} }`, and `fields` contains the
validation messages of each field.

## Creating a CRUD

`php artisan rivet:make:crud articles` creates the four classes. Written by hand:

```php
class Article extends BaseModel               // Rivet\Data\Models\BaseModel
{
    protected $fillable = ['title', 'body', 'author_id'];

    public function author(): BelongsTo       // the return type is mandatory
    {
        return $this->belongsTo(User::class);
    }
}

class ArticleRepository extends CRUD          // Rivet\Data\Repositories\CRUD
{
    protected $filters = ['title' => 'title', 'author' => 'relation.author'];
}

class ArticleController extends BaseController {}   // Rivet\Http\Controllers\BaseController

class ArticleValidator extends Validator      // Rivet\Data\Validators\Validator
{
    protected $rules = [
        'title' => 'required|string|max:255|unique:articles,title,:ID:',
        'author_id' => 'required|exists:users,id',
    ];
}
```

```php
Route::prefix('articles')
    ->controller(ArticleController::class)
    ->middleware(['rivet.auth:sanctum', 'dataValidation:Article'])
    ->group(function () {
        Route::get('/', 'list');
        Route::get('{uid}', 'show')->whereNumber('uid');
        Route::post('/', 'add');
        Route::put('{uid}', 'edit')->whereNumber('uid');
        Route::delete('{uid}', 'remove')->whereNumber('uid');
    });
```

`massAdd`, `massEdit` and `massRemove` do the same on a list. `massRemove` deletes the
items sent (`[{ "id": 1 }]`) or, without items, those matching `?filters=`. Without
either, nothing is deleted.

**Saving.** Only the columns of `$fillable` are written. A `BelongsTo` relation is set
with `category_id` or `category_uid`. A `BelongsToMany` relation is replaced as a whole,
each row being found by its `id` or `uid`: `"roles": [{ "uid": "ADMIN" }]`. To add some
processing, override `register()` in the repository and call `defaultRegister()` there.

**Validation.** In the rules, `:ID:` is replaced by the id of the edited item and
`:AUTH_ID:` by that of the logged-in user. `$edit_rules` replaces `$rules` for `PUT` and
`PATCH`.

**Owner.** If the table has a `user_id` column, a user can only list, read, edit and
delete their own rows and those without an owner. A row they create belongs to them. To
lift this limit on some actions:

```php
public static $AUTH_UNLIMITED = ['list', 'show'];
```

## Controller without a model

A controller that is not a CRUD, invokable or not, also extends `BaseController`. No
model or repository is needed: `respond()` gives the common response, and
`dataValidation` finds the validator by its name.

```php
class StatsController extends BaseController
{
    public function __invoke(Request $request): JsonResponse
    {
        return $this->respond(['year' => $request->integer('year')]);
    }
}

Route::post('stats', StatsController::class)
    ->middleware(['rivet.auth:sanctum', 'dataValidation:Stats']);
```

## Filtering, sorting, loading

| Parameter | Purpose | Example |
|---|---|---|
| `filters` | Conditions | `title:lk(guide)` |
| `sort` | Sorting, `asc` by default | `title.asc,author.login.desc` |
| `with` | Relations to load | `author:comments.author` |
| `page`, `limit` | Pagination, `limit=0` returns everything | `page=2&limit=50` |
| `distinct` | `SELECT DISTINCT` | `1` |

They can also be sent in the body, with the HTTP method `QUERY`.

| Operator | Meaning | Negation |
|---|---|---|
| `eq` | equal | `neq` |
| `gt`, `gte`, `lt`, `lte` | comparison | |
| `lk` | contains | `nlk` |
| `ilk` | contains, case-insensitive | `nilk` |
| `in(a,b)` | in the list | `nin` |
| `btw(a,b)` | between two bounds | `nbtw` |
| `n()` | null | `nn()` |
| `ist()`, `isf()` | true, false | |

Conditions are combined with `|n|` (and) and `|u|` (or), and grouped with brackets:
`is_published:ist()|n|[title:lk(a)|u|author.login:eq(jdoe)]`.

Only the keys of `$filters` can be used in `filters`. An entry can refuse operators:
`'title' => ['row' => 'title', 'forbiden' => ['lk']]`. Sorting accepts all the columns,
except those of `$hidden`. `with` and `sort` only accept the methods declaring a relation
as their return type. An invalid parameter gives a `400` error.

**Exposed relations.** By default `with` loads **no** relation: each repository declares
the ones it allows in `exposedRelations()`. A requested but unexposed relation is dropped
silently; declaring a nested path also exposes its parents.

```php
protected function exposedRelations(): array
{
    return ['author', 'comments.author'];
}
```

A forgotten relation stays closed instead of leaking: a sensitive relation (accounts,
tokens…) left undeclared cannot be reached through `with`. The auth repositories already
expose the strict minimum (`User`: `roles`, `roles.permissions`; `Role`: `permissions`).

## Authentication

| Route | Purpose |
|---|---|
| `POST /auth/login` | Login (`login`, `password`) |
| `GET /auth/refresh` | Replaces the current token |
| `GET /auth/logout` | Deletes the current token |
| `GET /auth` | Profile |
| `PUT /auth` | Edits the profile |
| `POST /auth/pwd/forgot` | Sends a reset link (`login`) |
| `POST /auth/pwd/{token}` | Sets the password from a link (`password`, `password_confirmation`) |
| `POST /auth/pwd/renew` | Changes the password (`password`, `new_password`, `new_password_confirmation`) |
| `POST /auth/user/login` | Sends the logins linked to an address (`email`) |
| `GET /auth/user/email/{token}` | Verifies an address |

`PUT /auth` ignores `roles`, `is_active`, `password`, `email_token` and
`email_verified_at`.

`pwd/forgot` and `user/login` answer the same thing whether the account exists or not. A
new link cancels the previous one. Setting a password cancels all the links and, by
default, closes the sessions.

**Email verification.** A new user receives a verification link, and another one if they
change their address. `AUTH_MAIL_LOCK` forbids the login before the verification,
`AUTH_MAIL_RELOCK` cancels the verification when the address changes,
`MAIL_EMAIL_CHECKED=false` disables it all.

**User model.** To use your own, extend `Rivet\Data\Models\Auth\User` and set
`USER_MODEL`.

## Two-factor authentication

At login, after the password:

| Situation | Response |
|---|---|
| Exempted role | Access token |
| Confirmed method | `pending_token`, `intent: "verify"`, `methods` |
| No method, mandatory enrollment | `pending_token`, `intent: "enroll"`, `methods` |
| No method | Access token |

| Route | Purpose | Access |
|---|---|---|
| `POST /auth/2fa/verify` | Completes the login (`method`, `code`) | `verify` token |
| `POST /auth/2fa/{method}/setup` | Starts the enrollment: `secret` and `qr_uri` (totp), code sent (email) | logged in or `enroll` |
| `POST /auth/2fa/{method}/confirm` | Confirms with a `code` | logged in or `enroll` |
| `POST /auth/2fa/{method}/challenge` | Sends a new code (email) | logged in, `verify` or `enroll` |
| `GET /auth/2fa/methods` | `available`, `enabled`, `recovery_codes_remaining` | logged in |
| `POST /auth/2fa/recovery-codes` | Replaces the recovery codes (`password`) | logged in |
| `DELETE /auth/2fa/{method}` | Removes a method | logged in |

The `pending_token` is sent in the body. Confirming a method with an `enroll` token
completes the login.

**Recovery codes.** Confirming the first method returns `recovery_codes`: this is the
only time they are readable. Each one is used once, with `verify` and
`method: "recovery"`, and the user is warned by email.

**Another method.** Implement `Rivet\Contracts\Auth\Factor`, then declare the class in
`two_factor.factors` and its name in `TWO_FACTOR_AVAILABLE_METHODS`. The routes do not change.

**Last resort.** `php artisan rivet:2fa:reset {login}`, after checking the identity of
the user.

**Exemption.** List the roles in `TWO_FACTOR_BYPASS_ROLES`, or give them the
`RIVET_BYPASS_2FA` permission.

**Limits.** A TOTP, email or recovery code works only once. The `pending_token` is
destroyed after 5 errors, and the routes answer `429` beyond 10 requests per minute and
per user. The last method cannot be removed (`422`) if the enrollment is mandatory. The
TOTP secrets are encrypted with `APP_KEY`: changing it requires a new enrollment.

**Another behavior.** Bind your own implementation of
`Rivet\Contracts\Auth\LoginChallenger` in the container.

## Roles and permissions

A permission protects the routes whose uid it carries, computed from the URL, the
controller and the action. Without a registered permission, a `rivet.auth` route is open
to any logged-in user.

`rivet:permission:sync` creates one permission per controller for reading, and one per
write action. `config/permissions.php` can exclude routes or add permissions that do not
match a route.

| Route | Permission |
|---|---|
| `GET articles` | `APPAA_ARTICLE` |
| `POST articles`, action `add` | `APPAA_ARTICLE_ADD` |
| `GET stats`, invokable controller | `APPAS_STATS` |
| `POST stats`, invokable controller | `APPAS_STATS_POST` |

A write permission also gives the read access.

`rivet:user:import` expects a CSV separated by semicolons, with the columns
`email;name;surname;roleuid;password`.

`Rivet\Http\Controllers\RouteController::routes` returns the routes of the API and their
permissions, for an administration screen.

## Routing a module

The controllers already exist. The application chooses the routes and their access:

```php
use Rivet\Http\Controllers\Auth\RoleController;

Route::prefix('role')
    ->controller(RoleController::class)
    ->middleware(['rivet.auth:sanctum', 'dataValidation:auth.role,rivet'])
    ->group(function () {
        Route::get('/', 'list');
        Route::put('{uid}', 'edit')->whereNumber('uid');
    });
```

| Controller | Validation |
|---|---|
| `Auth\UserController` | `auth.user` |
| `Auth\RoleController` | `auth.role` |
| `Auth\PermissionController` | `auth.permission` |
| `Dictionaries\TaxonomyController` | `dictionaries.taxonomy` |
| `Dictionaries\TaxonomyValueController` | `dictionaries.taxonomyValue` |
| `Storage\MediaController` | `storage.media` |
| `Storage\FileController` (`upload`) | `storage.file` |
| `Mailing\SendmailController` | `mailing.sendmail` |
| `DBVersionController` | `DBVersion` |
| `CRONTaskController` | `CRONTask` |

Then run `rivet:permission:sync`, otherwise any logged-in user has access to them.

## Files

A `Media` describes what is accepted: MIME types (`image/*`), maximum number of chunks,
dimensions that can be requested. A `File` is a file sent for this media.

```php
Route::controller(FileController::class)->prefix('file')->group(function () {
    Route::post('upload', 'upload')
        ->middleware(['rivet.auth:sanctum', 'dataValidation:storage.file,rivet']);
    Route::get('{token}.{action}', 'stream')
        ->where(['token' => '[0-9A-Za-z]+', 'action' => 'show|down']);
});
```

**Upload.** Split the file into chunks of `STORAGE_CHUNK_SIZE` KB and send each one with
`chunk`, `order` (starting at 1) and `meta`: `name`, `size`, `extension`, `length` (number
of chunks), `media_uid`. The last one received returns the `File` with a `201`.

**Reading.** `show` displays, `down` downloads. Images accept `width`, `height`, `croped`
(`0` to keep the whole image) and `quality`. A single dimension keeps the proportions. The
GD or Imagick extension is required, otherwise the original is returned.

Deleting a `File` deletes the file and its copies. The disk must be local.

## Emails

`Rivet\Mail\BaseMail` sends a Blade view with its data:

```php
Mail::send(new BaseMail('emails.welcome', [
    'user' => $user,              // default recipient
    'subject' => 'Welcome',
    'to_addresses' => [['email' => 'a@b.c', 'name' => 'A']],   // optional
]));
```

Each sending is recorded in `sendmails`: `is_success` stays false if it fails.

**Deferred sending.** Create a `Sendmail` without `sent_at`, with a content
`['template' => 'emails.welcome', 'attributes' => [...]]`, then schedule the sending. It
goes through the queue, which must have a worker:

```php
Schedule::call(fn () => (new \Rivet\Services\SendmailService)->send())->everyMinute();
```

**Appearance.** `MAIL_BRAND_COLOR` changes the color and `BRAND_LOGO` adds a logo: the
public address of a square PNG, since SVG is not displayed everywhere. To edit an email,
copy its view into `resources/views/vendor/rivet/emails`. The texts exist in French and
English, according to `APP_LOCALE`: edit them in `lang/vendor/rivet`.

### Links to the front

They look like `{FRONTEND_URL}[/{language}]/{path}/{token}`. The paths are in
`config/frontend.php`:

| Key | Expected page | Route to call |
|---|---|---|
| `password` | Choice of the password, at creation or when forgotten | `POST /auth/pwd/{token}` |
| `verify-email` | Verification of the address | `GET /auth/user/email/{token}` |

The language comes from the `Accept-Language` header, among `FRONTEND_LOCALES`.

## Other modules

**Journal.** With `IS_LOGGED=true`, records in MongoDB the creation, update and deletion
of the models that have a `$log_uid`, as well as the outgoing HTTP calls. It requires
`mongodb/laravel-mongodb` and a `mongodb` connection in `config/database.php`, configured
before `php artisan migrate`.

**Dictionaries.** A `Taxonomy` contains `TaxonomyValue` items. With `is_ordered`, their
`order` stays continuous when they are added, moved or deleted.

**DBVersion.** Creating a version runs its `sqlscript`. If the script fails, the version
is not saved. Only give access to this module to administrators: it runs any SQL.

**CRONTask.** Rivet stores these tasks but does not run them. The application can schedule
them:

```php
foreach (CRONTask::all() as $task) {
    Schedule::command($task->command)
        ->cron("{$task->minute} {$task->hour} {$task->day} {$task->month} *");
}
```

## Model traits

`BaseModel` and `BaseAuthModel` include them, except `InheritanceTrait`.

| Trait | Purpose |
|---|---|
| `BaseModelTrait` | On soft delete, frees the unique values and anonymizes the users |
| `LogTrait` | Feeds the journal |
| `OrderTrait` | Maintains the `order` column |
| `InheritanceTrait` | Passes attributes and relations from a parent to its children (settings described in the class) |

## Configuration

| Variable | Default | Purpose |
|---|---|---|
| `USER_MODEL` | `Rivet\Data\Models\Auth\User` | User model |
| `USER_RELATION`, `USER_FK` | `user`, `user_id` | Relation and column of the owner of a row |
| `IS_LOGIN_KS` | `false` | Case-sensitive login |
| `AUTH_LOGIN_THROTTLE` | `5` | Login attempts per minute, per login and IP |
| `AUTH_MAIL_LOCK` | `false` | Login forbidden before the email is verified |
| `AUTH_MAIL_RELOCK` | `false` | New verification required when the email changes |
| `TOKENS_PREFIX` | empty | Prefix of the tokens sent by email |
| `PWD_TOKEN_VALIDITY` | `60` | Validity of a password link, in minutes |
| `PWD_RESET_REVOKES_SESSIONS` | `true` | Closes the sessions after a reset |
| `SANCTUM_TOKEN_EXPIRATION_OVERRIDE` | unlimited | Lifetime of the access tokens, in minutes |
| `TWO_FACTOR_ENABLED` | `true` | Enables two-factor authentication |
| `TWO_FACTOR_ISSUER` | `APP_NAME` | Name displayed in the authenticator app |
| `TWO_FACTOR_AVAILABLE_METHODS` | `totp,email` | Methods offered |
| `TWO_FACTOR_FORCE_ENROLLMENT` | `false` | Mandatory enrollment |
| `TWO_FACTOR_BYPASS_PERMISSION` | `RIVET_BYPASS_2FA` | Exemption permission |
| `TWO_FACTOR_BYPASS_ROLES` | empty | Exempted roles, separated by commas |
| `TWO_FACTOR_PENDING_TOKEN_TTL` | `10` | Validity of the `pending_token`, in minutes |
| `TWO_FACTOR_MAX_ATTEMPTS` | `5` | Errors allowed per `pending_token` |
| `TWO_FACTOR_THROTTLE` | `10` | Requests per minute and per user |
| `TWO_FACTOR_EMAIL_CODE_TTL` | `10` | Validity of an email code, in minutes |
| `TWO_FACTOR_RECOVERY_CODES` | `10` | Number of recovery codes |
| `FRONTEND_URL` | `APP_URL` | Address of the front |
| `FRONTEND_LOCALES` | `fr` | Languages of the front, separated by commas |
| `FRONTEND_DEFAULT_LOCALE` | `fr` | Default language |
| `FRONTEND_MULTI_LOCALE` | `false` | Prefixes the links with the language |
| `MAIL_EMAIL_CHECKED` | `true` | Verification of the addresses |
| `MAIL_FORCE_PASSWORD_CREATION` | `true` | Creation link for the users without a password |
| `MAIL_CONFIRM_PASSWORD` | `true` | Warns of a password change |
| `MAIL_BRAND_COLOR` | `#4f46e5` | Color of the emails, in quotes in `.env` because of the `#` |
| `MAIL_TIMEZONE` | `UTC` | Time zone of the dates written in the emails |
| `BRAND_LOGO` | empty | Address of a square PNG, for the emails and the TOTP apps that accept it |
| `SENDMAIL_MAX_SENT` | `100` | Deferred emails processed per run |
| `STORAGE_DISK`, `STORAGE_DIR` | `public`, `rivet_storage` | Disk and folder of the files |
| `STORAGE_CHUNK_SIZE` | `1024` | Size of the chunks, in KB |
| `STORAGE_MAX_VARIATIONS` | `10` | Resized copies kept per image |
| `STORAGE_MIMETYPES_SRC` | provided file | List of the MIME types, in Apache format |
| `PAGINATOR_LIMIT`, `PAGINATOR_PAGE` | `12`, `1` | Default pagination |
| `IS_LOGGED` | `false` | Enables the journal |
| `LOGS_SQL_DURATION` | `false` | Adds the SQL duration to the responses, for debugging |
