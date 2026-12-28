# Référence

[English](USAGE.md) | Français

- [Principe](#principe)
- [Créer un CRUD](#créer-un-crud)
- [Contrôleur sans modèle](#contrôleur-sans-modèle)
- [Filtrer, trier, charger](#filtrer-trier-charger)
- [Authentification](#authentification)
- [Double authentification](#double-authentification)
- [Rôles et permissions](#rôles-et-permissions)
- [Router un module](#router-un-module)
- [Fichiers](#fichiers)
- [Emails](#emails)
- [Autres modules](#autres-modules)
- [Traits des modèles](#traits-des-modèles)
- [Configuration](#configuration)

## Principe

```
App\Http\Controllers\ArticleController
    -> App\Data\Repositories\ArticleRepository
        -> App\Data\Models\Article
App\Data\Validators\ArticleValidator
```

Chaque classe trouve la suivante par son nom. Si aucune ne correspond, une
`ClassResolutionException` l'indique.

Toutes les réponses ont la même forme :

```json
{
    "meta": { "success": true, "status": 200, "message": "OK", "pagination": {} },
    "data": []
}
```

En cas d'erreur, `data` vaut `{ "error": "...", "fields": {} }`, et `fields` contient
les messages de validation par champ.

## Créer un CRUD

`php artisan rivet:make:crud articles` crée les quatre classes. Écrites à la main :

```php
class Article extends BaseModel               // Rivet\Data\Models\BaseModel
{
    protected $fillable = ['title', 'body', 'author_id'];

    public function author(): BelongsTo       // le type de retour est obligatoire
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

`massAdd`, `massEdit` et `massRemove` font la même chose sur une liste.
`massRemove` supprime les éléments envoyés (`[{ "id": 1 }]`) ou, sans éléments, ceux
qui correspondent à `?filters=`. Sans l'un ni l'autre, rien n'est supprimé.

**Enregistrement.** Seules les colonnes de `$fillable` sont écrites. Une relation
`BelongsTo` se renseigne par `category_id` ou `category_uid`. Une relation
`BelongsToMany` se remplace en entier, chaque ligne étant trouvée par son `id` ou
son `uid` : `"roles": [{ "uid": "ADMIN" }]`. Pour ajouter un traitement, surcharger
`register()` dans la repository et y appeler `defaultRegister()`.

**Validation.** Dans les règles, `:ID:` est remplacé par l'id de l'élément modifié et
`:AUTH_ID:` par celui de l'utilisateur connecté. `$edit_rules` remplace `$rules` pour
`PUT` et `PATCH`.

**Propriétaire.** Si la table a une colonne `user_id`, un utilisateur ne peut lister,
lire, modifier et supprimer que ses propres lignes et celles sans propriétaire. Une
ligne créée lui appartient. Pour lever cette limite sur certaines actions :

```php
public static $AUTH_UNLIMITED = ['list', 'show'];
```

## Contrôleur sans modèle

Un contrôleur qui n'est pas un CRUD, invokable ou non, étend aussi `BaseController`. Il n'a
besoin ni de modèle ni de repository : `respond()` donne la réponse commune, et
`dataValidation` trouve le validator par son nom.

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

## Filtrer, trier, charger

| Paramètre | Rôle | Exemple |
|---|---|---|
| `filters` | Conditions | `title:lk(guide)` |
| `sort` | Tri, `asc` par défaut | `title.asc,author.login.desc` |
| `with` | Relations à charger | `author:comments.author` |
| `page`, `limit` | Pagination, `limit=0` renvoie tout | `page=2&limit=50` |
| `distinct` | `SELECT DISTINCT` | `1` |

Ils peuvent aussi être envoyés dans le corps, avec la méthode HTTP `QUERY`.

| Opérateur | Sens | Négation |
|---|---|---|
| `eq` | égal | `neq` |
| `gt`, `gte`, `lt`, `lte` | comparaison | |
| `lk` | contient | `nlk` |
| `ilk` | contient, sans tenir compte de la casse | `nilk` |
| `in(a,b)` | dans la liste | `nin` |
| `btw(a,b)` | entre deux bornes | `nbtw` |
| `n()` | nul | `nn()` |
| `ist()`, `isf()` | vrai, faux | |

Les conditions se combinent avec `|n|` (et) et `|u|` (ou), et se groupent avec des
crochets : `is_published:ist()|n|[title:lk(a)|u|author.login:eq(jdoe)]`.

Seules les clés de `$filters` sont utilisables dans `filters`. Une entrée peut refuser
des opérateurs : `'title' => ['row' => 'title', 'forbiden' => ['lk']]`. Le tri accepte
toutes les colonnes, sauf celles de `$hidden`. `with` et `sort` n'acceptent que les
méthodes déclarant une relation comme type de retour. Un paramètre invalide donne une
erreur `400`.

**Relations exposées.** Par défaut, `with` ne charge **aucune** relation : chaque
repository déclare celles qu'il autorise dans `exposedRelations()`. Une relation
demandée mais non exposée est ignorée silencieusement ; déclarer un chemin imbriqué
expose aussi ses parents.

```php
protected function exposedRelations(): array
{
    return ['author', 'comments.author'];
}
```

Un oubli ferme l'accès au lieu de l'ouvrir : une relation sensible (comptes, jetons…)
non déclarée reste inatteignable via `with`. Les repositories d'auth exposent déjà le
strict nécessaire (`User` : `roles`, `roles.permissions` ; `Role` : `permissions`).

## Authentification

| Route | Rôle |
|---|---|
| `POST /auth/login` | Connexion (`login`, `password`) |
| `GET /auth/refresh` | Remplace le jeton courant |
| `GET /auth/logout` | Supprime le jeton courant |
| `GET /auth` | Profil |
| `PUT /auth` | Modifie le profil |
| `POST /auth/pwd/forgot` | Envoie un lien de réinitialisation (`login`) |
| `POST /auth/pwd/{token}` | Définit le mot de passe depuis un lien (`password`, `password_confirmation`) |
| `POST /auth/pwd/renew` | Change le mot de passe (`password`, `new_password`, `new_password_confirmation`) |
| `POST /auth/user/login` | Envoie les logins liés à une adresse (`email`) |
| `GET /auth/user/email/{token}` | Vérifie une adresse |

`PUT /auth` ignore `roles`, `is_active`, `password`, `email_token` et
`email_verified_at`.

`pwd/forgot` et `user/login` répondent la même chose que le compte existe ou non. Un
nouveau lien annule le précédent. Définir un mot de passe annule tous les liens et,
par défaut, ferme les sessions.

**Vérification d'email.** Un nouvel utilisateur reçoit un lien de vérification, et de
nouveau s'il change d'adresse. `AUTH_MAIL_LOCK` interdit la connexion avant
vérification, `AUTH_MAIL_RELOCK` annule la vérification au changement d'adresse,
`MAIL_EMAIL_CHECKED=false` désactive le tout.

**Modèle utilisateur.** Pour utiliser le sien, étendre `Rivet\Data\Models\Auth\User`
et renseigner `USER_MODEL`.

## Double authentification

À la connexion, après le mot de passe :

| Situation | Réponse |
|---|---|
| Rôle exempté | Jeton d'accès |
| Méthode confirmée | `pending_token`, `intent: "verify"`, `methods` |
| Aucune méthode, enrôlement obligatoire | `pending_token`, `intent: "enroll"`, `methods` |
| Aucune méthode | Jeton d'accès |

| Route | Rôle | Accès |
|---|---|---|
| `POST /auth/2fa/verify` | Termine la connexion (`method`, `code`) | jeton `verify` |
| `POST /auth/2fa/{method}/setup` | Démarre l'enrôlement : `secret` et `qr_uri` (totp), code envoyé (email) | connecté ou `enroll` |
| `POST /auth/2fa/{method}/confirm` | Confirme avec un `code` | connecté ou `enroll` |
| `POST /auth/2fa/{method}/challenge` | Envoie un nouveau code (email) | connecté, `verify` ou `enroll` |
| `GET /auth/2fa/methods` | `available`, `enabled`, `recovery_codes_remaining` | connecté |
| `POST /auth/2fa/recovery-codes` | Remplace les codes de secours (`password`) | connecté |
| `DELETE /auth/2fa/{method}` | Retire une méthode | connecté |

Le `pending_token` s'envoie dans le corps. Confirmer une méthode avec un jeton
`enroll` termine la connexion.

**Codes de secours.** La confirmation de la première méthode renvoie
`recovery_codes` : c'est la seule fois où ils sont lisibles. Ils s'utilisent une fois
chacun avec `verify` et `method: "recovery"`, et l'utilisateur en est averti par email.

**Autre méthode.** Implémenter `Rivet\Contracts\Auth\Factor`, puis déclarer la classe dans
`two_factor.factors` et son nom dans `TWO_FACTOR_AVAILABLE_METHODS`. Les routes ne changent pas.

**Dernier recours.** `php artisan rivet:2fa:reset {login}`, après avoir vérifié
l'identité de l'utilisateur.

**Exemption.** Lister les rôles dans `TWO_FACTOR_BYPASS_ROLES`, ou leur donner la
permission `RIVET_BYPASS_2FA`.

**Limites.** Un code TOTP, email ou de secours ne sert qu'une fois. Le
`pending_token` est détruit après 5 erreurs, et les routes répondent `429` au-delà de
10 requêtes par minute et par utilisateur. La dernière méthode ne peut pas être retirée
(`422`) si l'enrôlement est obligatoire. Les secrets TOTP sont chiffrés avec `APP_KEY` :
la changer oblige à refaire l'enrôlement.

**Autre comportement.** Lier sa propre implémentation de
`Rivet\Contracts\Auth\LoginChallenger` dans le conteneur.

## Rôles et permissions

Une permission protège les routes dont elle porte l'uid, calculé depuis l'URL, le
contrôleur et l'action. Sans permission enregistrée, une route `rivet.auth` est ouverte
à tout utilisateur connecté.

`rivet:permission:sync` crée une permission par contrôleur pour la lecture, et une par
action d'écriture. `config/permissions.php` permet d'exclure des routes ou d'ajouter
des permissions qui ne correspondent pas à une route.

| Route | Permission |
|---|---|
| `GET articles` | `APPAA_ARTICLE` |
| `POST articles`, action `add` | `APPAA_ARTICLE_ADD` |
| `GET stats`, contrôleur invokable | `APPAS_STATS` |
| `POST stats`, contrôleur invokable | `APPAS_STATS_POST` |

Une permission d'écriture donne aussi la lecture.

`rivet:user:import` attend un CSV séparé par des points-virgules, avec les colonnes
`email;name;surname;roleuid;password`.

`Rivet\Http\Controllers\RouteController::routes` renvoie les routes de l'API et leurs
permissions, pour un écran d'administration.

## Router un module

Les contrôleurs existent déjà. L'application choisit les routes et leur accès :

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

| Contrôleur | Validation |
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

Lancer ensuite `rivet:permission:sync`, sans quoi tout utilisateur connecté y a accès.

## Fichiers

Un `Media` décrit ce qui est accepté : types MIME (`image/*`), nombre maximal de
morceaux, dimensions demandables. Un `File` est un fichier envoyé pour ce média.

```php
Route::controller(FileController::class)->prefix('file')->group(function () {
    Route::post('upload', 'upload')
        ->middleware(['rivet.auth:sanctum', 'dataValidation:storage.file,rivet']);
    Route::get('{token}.{action}', 'stream')
        ->where(['token' => '[0-9A-Za-z]+', 'action' => 'show|down']);
});
```

**Envoi.** Découper le fichier en morceaux de `STORAGE_CHUNK_SIZE` Ko et envoyer chacun
avec `chunk`, `order` (à partir de 1) et `meta` : `name`, `size`, `extension`, `length`
(nombre de morceaux), `media_uid`. Le dernier reçu renvoie le `File` en `201`.

**Lecture.** `show` affiche, `down` télécharge. Les images acceptent `width`, `height`,
`croped` (`0` pour garder toute l'image) et `quality`. Une seule dimension conserve les
proportions. Il faut l'extension GD ou Imagick, sans quoi l'original est renvoyé.

Supprimer un `File` supprime le fichier et ses copies. Le disque doit être local.

## Emails

`Rivet\Mail\BaseMail` envoie une vue Blade avec ses données :

```php
Mail::send(new BaseMail('emails.welcome', [
    'user' => $user,              // destinataire par défaut
    'subject' => 'Bienvenue',
    'to_addresses' => [['email' => 'a@b.c', 'name' => 'A']],   // facultatif
]));
```

Chaque envoi est historisé dans `sendmails` : `is_success` reste faux si l'envoi échoue.

**Envoi différé.** Créer un `Sendmail` sans `sent_at`, avec un contenu
`['template' => 'emails.welcome', 'attributes' => [...]]`, puis planifier l'envoi. Il
passe par la file d'attente, qui doit avoir un worker :

```php
Schedule::call(fn () => (new \Rivet\Services\SendmailService)->send())->everyMinute();
```

**Apparence.** `MAIL_BRAND_COLOR` change la couleur et `BRAND_LOGO` ajoute un logo : l'adresse
publique d'un PNG carré, le SVG n'étant pas affiché partout. Pour modifier un email, copier sa vue
dans `resources/views/vendor/rivet/emails`. Les textes existent en français et en
anglais, selon `APP_LOCALE` : les modifier dans `lang/vendor/rivet`.

### Liens vers le front

Ils ont la forme `{FRONTEND_URL}[/{langue}]/{chemin}/{jeton}`. Les chemins sont dans
`config/frontend.php` :

| Clé | Page attendue | Route à appeler |
|---|---|---|
| `password` | Choix du mot de passe, à la création comme en cas d'oubli | `POST /auth/pwd/{token}` |
| `verify-email` | Vérification de l'adresse | `GET /auth/user/email/{token}` |

La langue vient de l'en-tête `Accept-Language`, parmi `FRONTEND_LOCALES`.

## Autres modules

**Journal.** Avec `IS_LOGGED=true`, enregistre dans MongoDB la création, la modification
et la suppression des modèles ayant un `$log_uid`, ainsi que les appels HTTP sortants.
Il faut `mongodb/laravel-mongodb` et une connexion `mongodb` dans
`config/database.php`, configurée avant `php artisan migrate`.

**Dictionnaires.** Une `Taxonomy` contient des `TaxonomyValue`. Avec `is_ordered`, leur
`order` reste continu lors des ajouts, déplacements et suppressions.

**DBVersion.** Créer une version exécute son `sqlscript`. Si le script échoue, la version
n'est pas enregistrée. Ne donner accès à ce module qu'à des administrateurs : il exécute
n'importe quel SQL.

**CRONTask.** Rivet stocke ces tâches mais ne les lance pas. L'application peut les
planifier :

```php
foreach (CRONTask::all() as $task) {
    Schedule::command($task->command)
        ->cron("{$task->minute} {$task->hour} {$task->day} {$task->month} *");
}
```

## Traits des modèles

`BaseModel` et `BaseAuthModel` les incluent, sauf `InheritanceTrait`.

| Trait | Rôle |
|---|---|
| `BaseModelTrait` | À la suppression douce, libère les valeurs uniques et anonymise les utilisateurs |
| `LogTrait` | Alimente le journal |
| `OrderTrait` | Maintient la colonne `order` |
| `InheritanceTrait` | Transmet des attributs et relations d'un parent à ses enfants (réglages décrits dans la classe) |

## Configuration

| Variable | Défaut | Rôle |
|---|---|---|
| `USER_MODEL` | `Rivet\Data\Models\Auth\User` | Modèle utilisateur |
| `USER_RELATION`, `USER_FK` | `user`, `user_id` | Relation et colonne du propriétaire d'une ligne |
| `IS_LOGIN_KS` | `false` | Login sensible à la casse |
| `AUTH_LOGIN_THROTTLE` | `5` | Tentatives de connexion par minute, par login et IP |
| `AUTH_MAIL_LOCK` | `false` | Connexion interdite avant vérification de l'email |
| `AUTH_MAIL_RELOCK` | `false` | Nouvelle vérification obligatoire au changement d'email |
| `TOKENS_PREFIX` | vide | Préfixe des jetons envoyés par email |
| `PWD_TOKEN_VALIDITY` | `60` | Validité d'un lien de mot de passe, en minutes |
| `PWD_RESET_REVOKES_SESSIONS` | `true` | Ferme les sessions après une réinitialisation |
| `SANCTUM_TOKEN_EXPIRATION_OVERRIDE` | illimité | Durée des jetons d'accès, en minutes |
| `TWO_FACTOR_ENABLED` | `true` | Active la double authentification |
| `TWO_FACTOR_ISSUER` | `APP_NAME` | Nom affiché dans l'application d'authentification |
| `TWO_FACTOR_AVAILABLE_METHODS` | `totp,email` | Méthodes proposées |
| `TWO_FACTOR_FORCE_ENROLLMENT` | `false` | Enrôlement obligatoire |
| `TWO_FACTOR_BYPASS_PERMISSION` | `RIVET_BYPASS_2FA` | Permission d'exemption |
| `TWO_FACTOR_BYPASS_ROLES` | vide | Rôles exemptés, séparés par des virgules |
| `TWO_FACTOR_PENDING_TOKEN_TTL` | `10` | Validité du `pending_token`, en minutes |
| `TWO_FACTOR_MAX_ATTEMPTS` | `5` | Erreurs tolérées par `pending_token` |
| `TWO_FACTOR_THROTTLE` | `10` | Requêtes par minute et par utilisateur |
| `TWO_FACTOR_EMAIL_CODE_TTL` | `10` | Validité d'un code email, en minutes |
| `TWO_FACTOR_RECOVERY_CODES` | `10` | Nombre de codes de secours |
| `FRONTEND_URL` | `APP_URL` | Adresse du front |
| `FRONTEND_LOCALES` | `fr` | Langues du front, séparées par des virgules |
| `FRONTEND_DEFAULT_LOCALE` | `fr` | Langue par défaut |
| `FRONTEND_MULTI_LOCALE` | `false` | Préfixe les liens par la langue |
| `MAIL_EMAIL_CHECKED` | `true` | Vérification des adresses |
| `MAIL_FORCE_PASSWORD_CREATION` | `true` | Lien de création aux utilisateurs sans mot de passe |
| `MAIL_CONFIRM_PASSWORD` | `true` | Avertit d'un changement de mot de passe |
| `MAIL_BRAND_COLOR` | `#4f46e5` | Couleur des emails, entre guillemets dans `.env` à cause du `#` |
| `MAIL_TIMEZONE` | `UTC` | Fuseau horaire des dates écrites dans les emails |
| `BRAND_LOGO` | vide | Adresse d'un PNG carré, pour les emails et les applications TOTP qui l'acceptent |
| `SENDMAIL_MAX_SENT` | `100` | Emails différés traités par passage |
| `STORAGE_DISK`, `STORAGE_DIR` | `public`, `rivet_storage` | Disque et dossier des fichiers |
| `STORAGE_CHUNK_SIZE` | `1024` | Taille des morceaux, en Ko |
| `STORAGE_MAX_VARIATIONS` | `10` | Copies redimensionnées conservées par image |
| `STORAGE_MIMETYPES_SRC` | fichier fourni | Liste des types MIME, au format Apache |
| `PAGINATOR_LIMIT`, `PAGINATOR_PAGE` | `12`, `1` | Pagination par défaut |
| `IS_LOGGED` | `false` | Active le journal |
| `LOGS_SQL_DURATION` | `false` | Ajoute la durée SQL aux réponses, pour le débogage |
