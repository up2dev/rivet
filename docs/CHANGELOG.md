# Changelog

## v5.0.0

### Changed

- **Breaking:** the two-factor routes are the same for every method:
  `/auth/2fa/{method}/setup`, `/confirm` and `/challenge`. See the upgrade notes.

### Added

- `two_factor.factors`: a project can add its own two-factor method.

## v4.3.3

### Security

- The login, two-factor and refresh responses ignored `exposedRelations()`: any user could
  read the login and email of the users sharing their role with
  `POST /auth/login?with=roles.users`.

## v4.3.2

### Fixed

- `?with=` drops any relation the repository does not expose silently, whether it exists
  on the model or not. A request mixing an exposed relation with an unexposed one no
  longer fails with a `400`.

## v4.3.1

### Added

- `rivet:make:crud` scaffolds `exposedRelations()`, empty, with the table's detected
  relations listed in a comment as a hint.

## v4.3.0

### Changed

- `?with=` no longer loads a relation unless its repository exposes it. A repository
  lists the loadable paths in `exposedRelations()`, empty by default, so a relation left
  undeclared stays closed instead of leaking. See the upgrade notes: after updating,
  declare the relations each project's front includes, or they stop loading.

### Added

- `exposedRelations()` on the repositories. The auth repositories expose the minimum
  (`User`: `roles`, `roles.permissions`; `Role`: `permissions`).

### Security

- A reader could load any declared relation through `with`, including a company's or a
  role's users and a user's tokens, through nested paths. Relations are now opt-in.

## v4.2.0

Run `php artisan migrate` when updating: the permissions of the invokable controllers are
renamed. Before the migration, their routes are open to any logged-in user.

### Changed

- The permission of an invokable controller ends with the HTTP method, one for each:
  `APPAS_STATS_POST` instead of `APPAS_STATS___INVOKE`, and `APPAS_STATS` for a `GET`. The
  existing permissions keep their roles. Adapt the code that uses the old names.

### Added

- Documentation of the controllers without a model.

## v4.1.0

### Added

- `BRAND_LOGO`: logo of the emails, also sent to the authenticator apps that support it.
- `MAIL_TIMEZONE`: the emails gave the expiration of the links in UTC only.

### Fixed

- The button of the emails was invisible with an unquoted `MAIL_BRAND_COLOR=#...`, which
  `.env` reads as a comment.

## v4.0.2

### Security

- A two-factor enrollment token issued before the first method was confirmed could still
  add another method afterwards, with the password alone.
- A new password, or a deactivated account, now ends the logins waiting for a second factor.
- A permission on a controller also opened the controllers whose name starts the same way
  (`Taxonomy` and `TaxonomyValue`).
- The response time of the login told which accounts exist.

### Fixed

- `php artisan migrate` failed with a `mongodb` connection configured but without its package.
- `DELETE` on a file removed it but answered an error 500.
- Showing a file of a few bytes, such as a short text, answered an error 500.

### Added

- French translations of the messages and emails.
- Continuous integration: tests, code style and known vulnerabilities.

## v4.0.0

Security release and general clean-up. See [`UPGRADE.md`](UPGRADE.md).

### Breaking

- Requires PHP 8.4+ and Laravel 13.

### Security

- **Critical**: `?with=`, `?sort=` and some field names could call any method of a
  model, including during a login, without being authenticated. Only relations are
  accepted now.
- A user could edit the rows of another user when knowing their id.
- `PUT /auth` let a user change their password without the current one, and mark
  their own email as verified.
- A file token accepted SQL wildcards, and new tokens were predictable.
- `massRemove` deleted every row when the request had no item.
- A user can no longer sort by a hidden column.

### Changed

- Commands: `rightsmanagement` is split into `rivet:permission:sync`,
  `rivet:role:create`, `rivet:user:create` and `rivet:user:import`. They all live in
  `src/Console/Commands`.
- `--withdefaultpermissions`, which granted nothing, becomes `--all-permissions`.
- `rivet:make:crud` uses the files of `stubs/`. It also generates the `exists`
  rules, optional fields, defaults and unique indexes.
- The parameters of a request are read from `QueryContext` only, no longer copied to
  the global configuration.
- The list of mime types is part of the package, instead of downloaded on each upload.
- An invalid filter, sort or relation answers `400` instead of `500`.
- `Accept: application/json, text/plain, */*` is accepted.
- The code uses the current idioms of Laravel and PHP: `casts()`, `Attribute`,
  `#[Scope]`, class-based routes, typed and readonly properties.

### Fixed

- Editing a taxonomy, a media, a permission or another user was refused: its own uid
  or login was considered already taken.
- Setting the permissions of a role, or the roles of a user, by `uid` failed.
- Creating a CRON task required the fields of a database version.
- Creating a `Sendmail` from its validated format failed. A deferred email lost its
  subject, and a failed one was not marked as such.
- Deleting a row for good inserted it again when its model had a soft delete.
- Image resizing failed with GD, and with a single dimension. The old copies were
  never deleted.
- New users were considered verified without receiving any email, and
  `AUTH_MAIL_RELOCK` had no effect.
- Changing the password from the profile sent no confirmation.
- `InheritanceTrait` stopped at the first level of children.
- `php artisan migrate` required a MongoDB connection.
- `php artisan route:list` failed without the MongoDB package. The `/api/log` routes are
  only registered when it is installed.
- Registering the permissions failed on a new database, and included the two-factor
  routes, which locked the users out of them.
- `LOGS_SQL_DURATION` had no effect.
- Serializing a model ran one useless query per row.
- Several groups in a same filter, separated by conditions.
- Two uploads of files with the same name no longer mix.

### Removed

- Dead code: JWT provider, duplicated listeners and commands, commented-out routes
  and methods, empty migrations.
- Options with no effect since Laravel always defines them: `APP_TIMEZONE`, `APP_LOCALE_FALLBACK`,
  `APP_LOCALE_FAKER`, `SANCTUM_TOKEN_EXPIRATION`, and `config/app.php`.
- File headers and comments repeating the code. The code style is checked by Pint.

## v3.0.1

### Security

- **Critical**: backport of the relation loading fix of v4.0.0.

## v3.0.0

### Breaking

- Requires PHP 8.3+ and Laravel 12 or 13 (`laravel/sanctum` ^4.0).
  Laravel 10 and 11 no longer receive security fixes. Update the host
  application first, then require `up2dev/rivet:^3.0`.

### Upgrade notes

- Run `php artisan migrate` (new table `user_two_factor_recovery_codes`).
- Frontend: handle `429` on login and `/auth/2fa/*`.
- Frontend: `POST /auth/2fa/totp/confirm` and `POST /auth/2fa/email/confirm`
  in self-service now return `{ message, recovery_codes }` instead of a
  message string.

### Security

- **Second factor bypass**: a pending `verify` token (password only) was
  accepted by the enrollment routes. With it, a new TOTP method could be
  set up and confirmed, then used to complete login. Enrollment routes
  now only accept a pending `enroll` token.
- **Code guessing**: the attempt limit was per pending token, and a new
  one could be obtained by logging in again. The 2FA routes are now
  limited per user.

### Added

- Recovery codes: generated on the first confirmed method, accepted by
  `POST /auth/2fa/verify` with `method: "recovery"`, regenerated with
  `POST /auth/2fa/recovery-codes` (password required). Stored hashed,
  single use, email alert on use.
- `two_factor.recovery_codes` (`TWO_FACTOR_RECOVERY_CODES`, default `10`).
- `php artisan rivet:2fa:reset {login}`: removes a user's methods and
  recovery codes, and closes their sessions.
- `GET /auth/2fa/methods` returns `recovery_codes_remaining`.
- Rate limiting: `POST /auth/login` per login and IP
  (`auth.login_throttle`, `AUTH_LOGIN_THROTTLE`, default `5`/min) and
  `/auth/2fa/*` per user (`two_factor.throttle`, `TWO_FACTOR_THROTTLE`,
  default `10`/min). Uses the default cache store.

### Fixed

- `CRONTaskValidator` and `DBVersionValidator` started with a blank line
  before `<?php`: fatal error as soon as they were loaded.
- `UserFactory` set `$model` from `config()`, which PHP forbids in a
  property: fatal error on load. Now `modelName()`.

### Removed

- Laravel 10/11 specific code (Sanctum `ignoreMigrations()` guard) and
  documentation variants.

## v2.0.1

### Documentation

- `docs/INTEGRATION.md`: new "Mettre à jour depuis Rivet 1.x" section
  (version constraint, alias rename command explained step by step,
  macOS variant, check + `optimize:clear`, migrations).
- The rename command now also covers `bootstrap/`, `config/` and
  `tests/`, matches whole words only and does nothing when no file
  matches.
- `docs/USAGE.md`: `--withdefaultpermissions` documents
  `Role::DEFAULT_PERMISSIONS` and its current limit (role/permission
  routes disabled, so nothing is attached yet).

## v2.0.0

### Breaking

- The authentication middleware alias is now `rivet.auth` (was
  `lpfauth`). In the host application, replace every
  `lpfauth:sanctum` with `rivet.auth:sanctum` (routes, `withoutMiddleware()`
  calls):

  ```bash
  grep -rlw "lpfauth" routes app bootstrap config tests 2>/dev/null \
      | xargs -r sed -i 's/\blpfauth\b/rivet.auth/g'
  ```

  Full procedure: `docs/INTEGRATION.md`, "Mettre à jour depuis Rivet 1.x".

  Permission uids are unchanged: no data migration.

### Fixed

- `--withdefaultpermissions` (`rightsmanagement`, `defaultrole:create`)
  referenced uids that can never exist in Rivet. Now shared as
  `Role::DEFAULT_PERMISSIONS`, following Rivet's own uid scheme.

## v1.3.1

### Documentation

- Expired password tokens purge: added the Laravel 10 variant
  (`app/Console/Kernel.php`), the `schedule:run` crontab requirement and
  `schedule:list` check, and made explicit that it belongs in the host
  application. Also added as step 3 of `docs/INTEGRATION.md`.

## v1.3.0

Password tokens and two-factor hardening. No new table: two upgrade
migrations only.

### Upgrade notes

- Run `php artisan migrate`. Two migrations are added:
  `drop_legacy_pwd_token_columns_from_users` (drops `users.pwd_token*`
  when still present, e.g. an older database) and
  `encrypt_two_factor_secrets` (widens `user_two_factor_methods.secret`
  to `text` and encrypts existing TOTP secrets with `APP_KEY`).
  On Laravel 10, the column change requires `doctrine/dbal`.
- Keep `APP_KEY` stable: TOTP secrets are now unreadable without it.
- Schedule `php artisan model:prune --model="Rivet\Data\Models\Token"`
  to purge expired password tokens.
- `POST /auth/pwd/forgot` now always answers `200`, and
  `POST /auth/user/login` no longer returns a validation error for an
  unknown email (no account enumeration). Adjust any frontend relying
  on those errors.

### Added

- `auth.pwd_reset_revokes_sessions` (`PWD_RESET_REVOKES_SESSIONS`,
  default `true`): setting a password through an emailed link deletes
  the user's Sanctum tokens.
- `two_factor.max_attempts` (`TWO_FACTOR_MAX_ATTEMPTS`, default `5`):
  wrong codes allowed on a pending token before it is destroyed.
- `two_factor.bypass_roles` (`TWO_FACTOR_BYPASS_ROLES`): role uids
  exempted from 2FA, alongside `bypass_permission`.
- `Token` model: `PURPOSE_*` constants, `purpose()`/`valid()` scopes,
  `findValid()`, `isExpired()`, `MassPrunable`.
- `User::issuePasswordToken()` / `User::revokePasswordTokens()`.
- `Rivet\Services\AccessTokenService`: single place issuing Sanctum
  tokens (login, 2FA verify, refresh).

### Fixed

- **Expired password links were still accepted**: the expiry check only
  read the minutes component of the interval, so a token expired for
  N whole hours (+ < 1 min) passed. Replaced by a real date comparison.
- Any token of the `tokens` table (whatever its purpose) could set a
  password; only `pwd_create`/`pwd_forgot` are accepted now.
- A successful reset only deleted the token used: other pending links
  stayed valid. All of them are revoked now.
- The password creation email was re-sent (with a new token) on every
  save of a user without password; sent once while a link is valid.
- The tokens migration used `removeColumn()`, which never touches the
  database: `users.pwd_token*` were never dropped.
- `POST /auth/user/login` (login reminder) mailed the logins to
  `MAIL_FROM_ADDRESS` instead of the user, then crashed (no response set).
- `refresh` ignored `sanctum.expiration_override`, and the 2FA login
  path never pruned expired access tokens.
- `DELETE /auth/2fa/{method}` could remove the last method while
  enrollment is forced (now `422`).
- Force-deleting a user left its password tokens behind.

### Security

- TOTP secrets encrypted at rest (`encrypted` cast).
- Email OTP codes stored hashed in cache.
- TOTP anti-replay: a code already accepted for a user is refused.
- `POST /auth/pwd/forgot` no longer reveals whether a login exists, and
  a new request revokes the previous link.

### Deprecated

- `AuthController::setTokenBody()`: use `AccessTokenService::issue()`.

## v1.2.1

### Fixed

- Register `config/frontend.php` in the service provider.

## v1.2.0

### Added

- Localized frontend links in auth emails (`config/frontend.php`,
  `Rivet\Support\FrontendUrl`): the locale is resolved from
  `Accept-Language` before the mail is queued.

## v1.1.2

### Fixed

- Self-service 2FA routes (`totp/setup`, `totp/confirm`, `email/enable`,
  `email/confirm`, `email/request-code`) rejected a valid Sanctum bearer
  token with a `401`. These routes deliberately skip the authentication
  middleware so the same routes also serve the pending-token/forced-
  enrollment case — but that middleware is also what makes
  `$request->user()` resolve against the `sanctum` guard rather than
  the app's default guard (`web`, never populated for a stateless API
  request). `_targetUser()` now resolves `$request->user('sanctum')`
  explicitly.

## v1.1.1

### Fixed

- `verify()` and `ResolvePendingTwoFactorToken` now resolve the user
  through `config('crud.user_model')` instead of hardcoding Rivet's own
  base `User` class. A host application's own `User` subclass (default
  eager-loaded relations, accessors, etc.) was silently dropped on this
  path only — including the forced-enrollment completion path, which
  shares the same code.
- `TwoFactorService::issueToken()` now eager-loads
  `config('query.relations')` before issuing the token, so `?with=` is
  honored the same way a direct login already honors it. Concretely: a
  client requesting `?with=roles.permissions` on `POST /auth/2fa/verify`
  got back a `user` object with no `roles` key at all.

## v1.1.0

### Added

- **`config('two_factor.available_methods')`** (`TWO_FACTOR_AVAILABLE_METHODS`,
  default `totp,email`) — which methods a project actually offers.
  `TwoFactorLoginChallenger` now lists it in `methods` on a pending
  `intent: "enroll"` response (previously always empty, since nothing
  is confirmed yet for a brand-new user); `setup()`/`enableEmail()`
  reject any method left out of it with a `404`, even called directly.
- **`GET /auth/2fa/methods`** — `{ available, enabled }` for a "manage
  my two-factor methods" settings screen. Requires full Sanctum
  authentication, never a pending token (same as `DELETE
  /auth/2fa/{method}`).

## v1.0.0

Initial release.

### Added

- **CRUD engine** — convention-based resolution (Controller → Repository
  → Model), generic `list`/`show`/`add`/`edit`/`remove` actions plus
  mass variants, all through `BaseController`/`CRUD`.
- **Filter and sort DSL** — `?filters=`/`?sort=`/`?with=` query string
  syntax, including comparison/set/null/boolean operators, bitwise
  AND/OR combination, and filtering or sorting on a related model's
  field. Supports both `GET` and the HTTP `QUERY` method (RFC 10008).
- **Mass assignment protection** — enforced via `$fillable` across
  every model, consistently.
- **Authentication** — Sanctum-based tokens, login/refresh/logout,
  per-route permission enforcement, password reset flow.
- **Native two-factor authentication** — TOTP and email one-time
  codes, optional forced enrollment, an exemption permission, and a
  `LoginChallenger` extension point for applications that need
  different login-time behaviour entirely. See `docs/USAGE.md`.
- **RBAC** — roles and permissions, with a `rightsmanagement` Artisan
  command for role/user/permission management from the CLI.
- **File storage** — chunked upload, `File`/`Media` models, automatic
  cleanup of the physical file on delete.
- **Mailing** — a base `Mailable` reading its configuration from
  `config()` (never `env()` directly, so it survives `config:cache`),
  with an async queue (`SendmailService` dispatcher, `ProcessSendmail`
  worker) alongside the existing synchronous transactional-email path.
  A white-label MJML-generated layout (`resources/views/emails/layout.blade.php`,
  one accent color via `config('mail.brand_color')`) backs all 7 of
  the package's transactional emails.
- **Additional modules** — an event log (`Log`, on a dedicated MongoDB
  connection), `Dictionaries` (`Taxonomy`/`TaxonomyValue`), `CRONTask`
  (declarative — no built-in scheduler execution), and `DBVersion`
  (runs and logs a SQL script on row creation).
- **`rivet:make:crud`** — scaffolds a full CRUD entity (Model,
  Repository, Controller, Validator, optional migration) from an
  existing database table: `$fillable`/`$casts`/`belongsTo` relations
  (from foreign keys)/`$filters`/validation rules (including `unique:`,
  `max:`, and an `email` heuristic) are all inferred from the schema.

### Known limitations

- CORS is handled by Laravel's own `HandleCors` middleware
  (`config/cors.php`), not by this package — configure it there.
- `CRONTask` is a declaration table only; nothing in the package reads
  and executes it. An application wanting it to actually do something
  needs to wire its own scheduler against it.
- Sanctum's `sanctum` guard can't always be injected automatically:
  `mergeConfigFrom()` does a shallow merge, so a host application that
  already declares its own `guards` key (which stock Laravel scaffolding
  does for `web`) doesn't inherit this package's default — the guard
  must be added by hand in that case, per Sanctum's own install docs.
