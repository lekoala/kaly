# Revue de l'API publique avant 1.0

Document de travail. **Aucune classification n'est appliquée ici** : les
propositions doivent être arbitrées avant de modifier les annotations, les
visibilités ou les signatures.

Périmètre : 150 symboles stables. Le snapshot en comptait 151 avant
l'internalisation de `Kernel` ; les symboles déjà `@internal` et `Preload`
(expérimental) sont hors périmètre.

## Méthode

- Le snapshot `tests/Contract/fixtures/public-api.json` fournit la liste
  exhaustive des classes, interfaces, enums et de leurs membres stables.
- Les colonnes `src`, `tests`, `demos` et `docs` comptent les fichiers qui
  mentionnent le FQCN (ou, pour `docs`, le nom court). Un chiffre est un indice,
  pas une preuve : les noms courts peuvent se recouper entre classes.
- « API » signifie « conserver le contrat actuel ». « Internal » est une
  proposition de marquer `@internal`. « Examine » demande un arbitrage ; pour
  une classe, cela peut ne concerner que certains membres.
- Aucune proposition ne change le comportement runtime : seule la promesse
  change. Une classe `@internal` reste utilisable par les tests et le code
  interne.

## Synthèse

### Déjà internalisé

- `Kaly\Core\Kernel` et `App::kernel()`, pour fermer la fuite de `Hooks` dans le
  constructeur du kernel.
- `App::modules()`, lecture du modèle chargé qui ne doit pas exposer `Module`
  dans une signature stable.
- `Kaly\Core\Module`, déclaration mutable puis modèle figé du framework ; la
  configuration applicative passe par `ModuleConfig`.
- `Router\RouteScope`, abstraction interne du modèle figé consommé par `Router`.
- `Router\ActionSignature` et `Router\RedirectUris`, mécanismes internes de
  validation et de canonicalisation.
- `Router::__construct()`, construit par `App` depuis les modules figés ; les
  applications consomment `RouterInterface`.
- `Registry::band()`, `lock()` et `toArray()`, plumbing des runners ; `add()`
  est carrément privée et les façades typées restent le contrat.

### Internalisations proposées (classes)

| Symbole | Rôle | Preuve |
|---|---|---|
| `Core\RequestDispatcher` | dispatch d'une route déjà résolue | construit par `App`, tests directs, aucun usage applicatif |
| `Core\RenderEnvironment` | compose les capabilities d'un render | construit par `ViewResponder`, le contrat renderer reçoit `$shared` depuis 0.9 |
| `Core\Middleware\Runner` | exécute une bande de middlewares | construit par `App` et `RouteRunner`, tests de bande |
| `Core\Middleware\OutgoingRunner` | exécute la bande outgoing | construit par `App`/`Kernel`, tests directs |
| `Http\Psr17Discovery` | découvre les factories PSR-17 installées | utilisé par `App`, un test |
| `View\Adapter\LatteNamespacedLoader` | détail du loader Latte | instancié par `LatteRenderer` uniquement |
| `View\Adapter\Twig\KalyExtension` | extension Twig installée par `TwigRenderer` | aucun intérêt autonome documenté |
| `Http\Cookie\SetCookieHeader` | sérialisation RFC 6265 d'un cookie | utilisé par `Cookies`/`SessionCookie`, tests |

Impact applicatif attendu : nul pour les applications qui utilisent les points
d'entrée documentés (`RouterInterface`, `Cookies`, `LatteRenderer`,
`TwigRenderer`, `ModuleConfig`). Les tests internes continuent de les utiliser.

### Membres à internaliser

| Classe | Membres | Raison |
|---|---|---|
| `Router\RouteDefinition` | `paths()`, `pathFor()` | introspection du resolver, pas le DSL de déclaration |

`Registry::clear()` et `Registry::has()` restent applicatifs : ce sont des
opérations de configuration/introspection explicites. À examiner séparément :
`App::isBooted()`, `App::getLocales()`.
Ils sont utiles à l'introspection ou aux tests, mais aucun guide ne les présente
comme un point d'entrée.

### À examiner (classes sans usage applicatif documenté)

| Symbole | Question |
|---|---|
| `Asset\AssetView`, `Auth\AuthView`, `Http\Csrf\CsrfView`, `Router\UrlView` | sont-ils le contrat d'un renderer custom, ou des objets internes derrière `$shared` ? |
| `Asset\NullAssets` | stratégie nulle à conserver comme implémentation bindable, ou détail interne ? |
| `Http\AcceptLanguage` | parser de négociation : helper public ou détail de `RequestUtils` ? |
| `Http\HttpPath`, `Http\PublicFilePolicy`, `Http\SensitivePathPolicy` | politiques de sécurité réutilisables par un middleware custom, ou détails des gardes fournies ? |
| `Http\Session\CookieSessionInterface`, `Http\Session\SessionCookie` | `CookieSessionInterface` est implémenté par les stockages ; `SessionCookie` est un helper de transport |
| `Http\ResponseEmitter`, `Http\ResponseEmitterInterface` | contrat d'intégration SAPI : à conserver comme API même sans guide dédié |
| `Router\RouteGenerationException` | exception levée vers l'application : à conserver comme API |
| `Core\DebugPage`, `Core\ViewErrorPage` | pages d'erreur : `DebugPage` alimente `ErrorHandler`, `ViewErrorPage` est un fallback bindé |

## Détail des candidats nommés

### `Core\RequestDispatcher`

Rôle : reçoit une requête dont la route est déjà dans `HttpContext` et produit la
réponse. Il ne route plus. `App::createRequestHandler()` le récupère du conteneur
et l'enveloppe dans `RouteRunner`.

Usages : `src/Core/App.php` (construction), `tests/CspTest.php`,
`tests/RequestInputTest.php`, `tests/RequestDispatcherTest.php` (tests directs),
`docs/http-context.md` (description du pipeline et exemple de test sans router).

Ce n'est pas un point d'extension : aucune application n'implémente ni ne
type-hinte ce handler. **Proposition : internal.** Les tests continuent de
l'instancier ; le guide peut le décrire comme plumbing.

### `Core\RenderEnvironment`

Rôle : value object qui compose `i18n`, `url`, `asset`, `auth`, `csrf` et `csp`
pour un render. Depuis 0.9, `render()` reçoit un tableau `$shared` et non cet
objet ; `variables()` produit ce tableau.

Usages : `src/Core/ViewResponder.php` (construction),
`tests/RenderEnvironmentTest.php`, `tests/RenderEnvironmentFactory.php`,
`docs/views.md` (mentionne la classe comme objet typé construit par le
responder).

**Proposition : internal.** Le contrat renderer est le tableau `$shared` ; la
classe n'a pas à être promise. Le guide peut la nommer comme détail
d'implémentation.

### `Core\Middleware\Runner` et `Core\Middleware\OutgoingRunner`

Rôle : exécution d'une bande de middlewares (incoming/routed pour `Runner`,
outgoing pour `OutgoingRunner`). Construits par `App` et `RouteRunner`/`Kernel`.

Usages : uniquement `src/` (construction) et les tests de bande
(`tests/RegistryTest.php`, `tests/OutgoingRunnerTest.php`). Aucun guide ne les
présente comme configurables.

**Proposition : internal.** La configuration passe par `App::middleware()`, pas
par ces runners.

### `Http\Psr17Discovery`

Rôle : détecte une implémentation PSR-7 installée et ses factories PSR-17.
Utilisé par `App::buildDefinitions()` et `App::requestFromGlobals()`.

Usages : `src/Core/App.php`, `tests/ServerRequestFromGlobalsTest.php`. Aucun
usage applicatif documenté ; une application qui veut une factory l'enregistre
explicitement.

**Proposition : internal.**

### `Router\ActionSignature`

Rôle : vérifie qu'une signature d'action est admissible, qu'un chemin peut la
satisfaire, et coerce les segments. Utilisé par `RouteCollection`,
`ConventionResolver`, `TableResolver` et `Routes`.

Usages : uniquement `src/Router/` et `tests/ActionSignatureTest.php`. L'API
applicative est la déclaration de route ; ces règles sont validées au moment de
la compilation.

**Décision appliquée : internal.**

### `Router\RedirectUris`

Rôle : fabrique les URI de redirection canonique (slash final, segment, chemin)
utilisées par `Router` et `ConventionResolver`.

Usages : `src/Router/`, `tests/RedirectUrisTest.php`. Le contrat applicatif est
`Http\Exception\RedirectException` et la politique `TrailingSlash`, déjà
documentés.

**Décision appliquée : internal.**

### `Router\RouteScope`

Rôle : interface consommée par `Router` pour lire un scope de routing (mount,
claims, resolvers, middlewares, locale, convention). `Module` est la seule
implémentation de production ; `tests/CsrfTest.php` en a un stub.

Usages : `src/Core/Module.php` (`implements`), `src/Router/Router.php`
(`list<RouteScope>`), un stub de test. Aucun guide ne présente
l'implémentation d'un scope custom, et `Router` n'est normalement pas construit
par une application.

**Décision appliquée : internal, abstraction interne.** Si le besoin d'un scope custom
apparaît, il faudra le documenter et le promouvoir explicitement ; aujourd'hui
ce serait un point d'extension accidentel.

### `View\Adapter\LatteNamespacedLoader`

Rôle : enveloppe le loader Latte pour résoudre les namespaces `@module/`.
Instancié uniquement par `LatteRenderer` quand le loader fourni n'est pas déjà
celui-ci.

Usages : `src/View/Adapter/LatteRenderer.php` uniquement ; aucun test direct ni
guide. **Proposition : internal.**

### `View\Adapter\Twig\KalyExtension`

Rôle : expose `url`, `asset` et `trans` à Twig. `TwigRenderer` l'installe sur
l'environnement Twig.

Usages : `src/View/Adapter/TwigRenderer.php` ; aucun usage autonome documenté.
Le seul hit dans `docs/` est `Kaly\Mago\KalyExtension`, une classe différente.
**Proposition : internal.** Une intégration Twig custom passe par
`TwigRenderer` ; si un jour l'extension doit être réutilisée seule, elle sera
promue avec un guide dédié.

### `Http\Cookie\SetCookieHeader`

Rôle : construire l'en-tête `Set-Cookie` (RFC 6265), y compris `SameSite`,
`Partitioned` et l'expiration. Utilisé par `Cookies`, `SessionCookie` et
`Router`.

Usages : `src/Http/Cookie/Cookies.php`,
`src/Http/Session/SessionCookie.php`, `src/Router/Router.php`,
`tests/SetCookieHeaderTest.php`, `tests/AuditRegressionTest.php`. Le contrat
applicatif est `CookiePolicy`/`Cookies`.

**Proposition : internal.**

### Confirmations demandées

- `Router\RouteRequest` : **API**, car il est le paramètre de
  `ResolverInterface::resolve()` et porte les segments, le préfixe, le module,
  les actions possédées et la locale.
- `Http\ServerRequestFromGlobals` : **API**, utile pour un point d'entrée SAPI
  custom ; `App::requestFromGlobals()` l'utilise et les tests le construisent.
- `Http\Session\ArraySession` : **API**, implémentation de session utilisable
  directement et par les providers de test.

## Membres des classes de cycle

### `Core\App`

`kernel()` est déjà `@internal` depuis la résolution de la fuite
`Kernel`/`Hooks` et n'apparaît plus dans le snapshot.

| Membre | Proposition | Usages principaux |
|---|---|---|
| constantes `ENV_*`, `DEBUG_LOGGER`, `IGNORE_DOT_ENV` | API | `src/` et guides de configuration |
| `create()`, `default()`, `__construct()` | API | tous les points d'entrée, `demos/`, `docs/` |
| `boot()`, `handle()`, `run()`, `shutdown()` | API | `docs/app.md`, `docs/testing.md`, `demos/app/public/index.php` |
| `debug()`, `isDebug()`, `profiling()`, `locales()`, `getLocales()`, `routing()` | API | configuration documentée, tests d'intégration |
| `configure()`, `onBoot()`, `onError()`, `onTerminate()` | API | `docs/app.md`, tests de cycle |
| `middleware()` | API | `docs/app.md`, `docs/assets.md`, `docs/routing.md` |
| `errorHandling()` | API | `docs/app.md`, `tests/ErrorHandlerOptOutTest.php` |
| `paths()` | API | recettes (`docs/logging.md`, `docs/recipes/*`) |
| `container()` | API | `docs/application-composition.md`, recettes console/cron |
| `isBooted()` | API (à confirmer) | `src/Core/Preload.php`, `tests/AppTest.php` |
| `modules()` | Internal | `src/Core/App.php`, `tests/AppTest.php` uniquement |
| `composerInfo()` | Internal | `src/Core/App.php` uniquement |

### `Core\Module` / `Core\ModuleConfig`

Décision appliquée : `Module` est interne. Il reste la déclaration mutable du
loader puis le modèle figé consommé par `App` et `Router`, mais ce concret
n'est plus un point d'entrée applicatif. `ModuleConfig` est le contrat public
de `config.php` et `routes.php` : le DSL de déclaration et `paths()`. L'identité (`id()`, `name()`), le lifecycle et le modèle de lecture
restent internes ; `RouteScope` reste l'abstraction consommée par le router.

Cette séparation est volontairement typée plutôt que matérialisée par deux
objets : `freeze()` impose déjà la transition de phase à l'exécution, et une
copie complète du modèle figé dupliquerait l'état et les accesseurs sans
changer la responsabilité applicative.

### `Core\Middleware\Registry`

| Membre | Proposition | Usages principaux |
|---|---|---|
| `incoming()`, `routed()`, `outgoing()` | API : configuration documentée | `docs/app.md`, `docs/assets.md`, `docs/routing.md` |
| `add()` | Privé : implémentation partagée des façades | `src/Core/Middleware/Registry.php` uniquement |
| `band()`, `lock()`, `toArray()` | Internal : plumbing des runners | `src/Core/App.php`, `src/Core/Middleware/Runner.php`, `src/Core/Middleware/OutgoingRunner.php` |
| `clear()`, `has()` | API : configuration/introspection explicite | `src/Auth/SessionAuthentication.php`, `tests/RegistryTest.php`, `tests/SessionTest.php` |

### `Core\HttpContext`

Trois variantes ont été comparées :

| Variante | Bilan |
|---|---|
| Interface applicative | Rejetée : faible coût initial, mais elle impose un nouveau type à tous les consommateurs ou ne change rien pour l'injection directe de `HttpContext`. |
| Extraction du cycle interne | Retenue : `HttpContext` reste le type applicatif injecté et retrouvé par `from()`, tandis que `HttpCycle` internalise le pilotage sur le même objet. |
| Conservation du modèle actuel | Rejetée : architecture simple, mais les opérations internes continuent de polluer la complétion et la responsabilité du type. |

La retenue utilise un sous-type interne plutôt qu'un objet d'état copié ou une
façade : une seule source de vérité, aucune délégation systématique et aucun
objet supplémentaire par requête. Le coût est que `HttpContext` n'est plus
`final` ; seul l’état protégé nécessaire à `HttpCycle` est marqué
`@internal` et exclu du snapshot. `useLocale()` et `useSession()` restent
applicatifs. `bind()` quitte le contrat applicatif avec les autres opérations
de pilotage ; les tests de la
pipeline passent par la machinerie de routing ou, dans les tests du framework,
par `HttpCycle`.

Décision appliquée : `HttpContext` est l'API applicative de lecture et
d'extension légère ; `HttpCycle` est interne.

### `Router\RouteDefinition`

| Membre | Proposition | Usages principaux |
|---|---|---|
| constructeur, propriétés publiques | API : modèle de déclaration | `config.php`, `Routes::addDefinition()`, tests de diagnostic |
| `name()`, `where()`, `wheres()`, `middleware()`, `default()`, `defaults()`, `priority()` | API : DSL de déclaration | `docs/routing.md`, `docs/modules.md`, `tests/RoutesTest.php` |
| `paths()`, `pathFor()` | Internal : introspection du resolver | `src/Router/TableResolver.php`, `src/Router/RouteCollection.php` |

## Snapshot : points traités

- La garde anti-fuite compare désormais les signatures en texte, pas le JSON
  sérialisé : les backslashes JSON masquaient les fuites. Elle a révélé
  `Kernel::__construct(Hooks $hooks, ...)`, résolu par l'internalisation de
  `Kernel` et `App::kernel()`.
- Le générateur capture maintenant les génériques PHPDoc contractuels
  (`@template`, `@param`/`@return`/`@var` génériques, `@extends`,
  `@implements`) sans leurs descriptions. C'est nécessaire pour l'inférence
  statique de Kaly DI.
- Les fonctions opt-in `d()`/`dd()` restent hors snapshot : charger
  `Debug/functions.php` entre en collision avec Symfony VarDumper. Un test
  dédié verrouille leurs signatures.
- Le seul symbole expérimental reste `Core\Preload`, exclu du snapshot et listé
  dans `docs/versioning.md` ; un test vérifie l'exclusion.
- Le format JSON est conservé ; la génération et la vérification utilisent
  maintenant `php tools/public-api.php --dump` et `php tools/public-api.php`.

## Kaly DI

Le snapshot ne couvre que `Kaly\`. Kaly DI doit faire l'objet de la même revue
dans son dépôt : `Container`, `Definitions`, `Injector`, `Reflection`,
`Parameters` et les messages d'erreur. Les génériques PHPDoc y sont
particulièrement importants, puisque l'inférence statique fait partie de son
intérêt.

## Inventaire complet

| Symbole | Type | src | tests | demos | docs | Proposition |
|---|---|---:|---:|---:|---:|---|
| `Kaly\Asset\AssetPublisher` | class | 1 | 1 | 0 | 1 | API |
| `Kaly\Asset\AssetSources` | class | 2 | 3 | 0 | 1 | API |
| `Kaly\Asset\AssetView` | class | 2 | 2 | 0 | 0 | Examine |
| `Kaly\Asset\Assets` | class | 3 | 5 | 0 | 5 | API |
| `Kaly\Asset\AssetsInterface` | interface | 2 | 2 | 0 | 2 | API |
| `Kaly\Asset\Middleware\AssetServer` | class | 0 | 1 | 0 | 3 | API |
| `Kaly\Asset\NullAssets` | class | 1 | 0 | 0 | 0 | Examine |
| `Kaly\Auth\AuthView` | class | 2 | 3 | 0 | 0 | Examine |
| `Kaly\Auth\Authentication` | class | 1 | 4 | 0 | 5 | API |
| `Kaly\Auth\Middleware\BasicAccessMiddleware` | class | 0 | 1 | 0 | 2 | API |
| `Kaly\Auth\PasswordHasher` | class | 0 | 2 | 0 | 3 | API |
| `Kaly\Auth\PermissionSet` | class | 0 | 1 | 0 | 2 | API |
| `Kaly\Auth\SessionAuthentication` | class | 0 | 2 | 0 | 5 | API |
| `Kaly\Clock\FrozenClock` | class | 0 | 6 | 0 | 5 | API |
| `Kaly\Clock\SystemClock` | class | 12 | 2 | 0 | 6 | API |
| `Kaly\Core\AbstractController` | class | 0 | 16 | 5 | 7 | API |
| `Kaly\Core\App` | class | 2 | 46 | 2 | 31 | Examine |
| `Kaly\Core\DebugPage` | class | 1 | 0 | 0 | 1 | API |
| `Kaly\Core\ErrorHandler` | class | 0 | 40 | 0 | 1 | API |
| `Kaly\Core\ErrorViewInterface` | interface | 1 | 1 | 0 | 4 | API |
| `Kaly\Core\HttpContext` | class | 10 | 32 | 0 | 16 | API |
| `Kaly\Core\LocalizedExceptionHandler` | class | 0 | 1 | 0 | 4 | API |
| `Kaly\Core\Middleware\Band` | enum | 1 | 2 | 0 | 1 | API |
| `Kaly\Core\Middleware\CsrfMiddleware` | class | 0 | 2 | 0 | 3 | API |
| `Kaly\Core\Middleware\OutgoingInterface` | interface | 0 | 5 | 0 | 2 | API |
| `Kaly\Core\Middleware\OutgoingRunner` | class | 2 | 1 | 0 | 0 | Internal |
| `Kaly\Core\Middleware\Registry` | class | 1 | 3 | 0 | 2 | Examine |
| `Kaly\Core\Middleware\RequestIdHeader` | class | 0 | 1 | 0 | 2 | API |
| `Kaly\Core\Middleware\RouteLocale` | class | 0 | 3 | 0 | 5 | API |
| `Kaly\Core\Middleware\Runner` | class | 1 | 2 | 1 | 6 | Internal |
| `Kaly\Core\Module` | class | 0 | 30 | 4 | 12 | Internal |
| `Kaly\Core\ModuleConfig` | interface | 2 | 27 | 3 | 4 | API |
| `Kaly\Core\Paths` | class | 0 | 2 | 0 | 3 | API |
| `Kaly\Core\RenderEnvironment` | class | 0 | 2 | 0 | 1 | Internal |
| `Kaly\Core\RequestDispatcher` | class | 0 | 3 | 0 | 1 | Internal |
| `Kaly\Core\ViewResponder` | class | 0 | 4 | 0 | 4 | API |
| `Kaly\Core\ViolationMessageResolver` | class | 0 | 1 | 0 | 3 | API |
| `Kaly\Crypto\Hmac` | class | 0 | 1 | 0 | 2 | API |
| `Kaly\Crypto\Secret` | class | 1 | 1 | 0 | 3 | API |
| `Kaly\Debug\OpcacheStatus` | class | 0 | 1 | 0 | 2 | API |
| `Kaly\Debug\Profile` | class | 2 | 1 | 0 | 5 | API |
| `Kaly\Debug\ServerTiming` | class | 1 | 0 | 0 | 1 | API |
| `Kaly\Ex` | class | 32 | 29 | 0 | 36 | API |
| `Kaly\Http\Accept` | class | 0 | 4 | 0 | 7 | API |
| `Kaly\Http\AcceptLanguage` | class | 0 | 3 | 0 | 0 | Examine |
| `Kaly\Http\Authorization` | class | 1 | 1 | 0 | 5 | API |
| `Kaly\Http\ConditionalRequest` | class | 0 | 2 | 0 | 3 | API |
| `Kaly\Http\ContentType` | class | 2 | 3 | 0 | 1 | API |
| `Kaly\Http\Cookie\CookiePolicy` | class | 9 | 3 | 0 | 5 | API |
| `Kaly\Http\Cookie\Cookies` | class | 1 | 2 | 0 | 3 | API |
| `Kaly\Http\Cookie\SetCookieHeader` | class | 1 | 3 | 0 | 1 | Internal |
| `Kaly\Http\Csp\Csp` | class | 2 | 4 | 0 | 2 | API |
| `Kaly\Http\Csrf\Csrf` | class | 4 | 7 | 0 | 4 | API |
| `Kaly\Http\Csrf\CsrfView` | class | 2 | 2 | 0 | 0 | Examine |
| `Kaly\Http\DebugPageInterface` | interface | 2 | 0 | 0 | 1 | API |
| `Kaly\Http\ErrorPageInterface` | interface | 2 | 1 | 0 | 2 | API |
| `Kaly\Http\ExceptionHandler` | class | 3 | 8 | 0 | 5 | API |
| `Kaly\Http\ExceptionHandlerInterface` | interface | 3 | 2 | 0 | 4 | API |
| `Kaly\Http\Exception\BadRequestException` | class | 1 | 1 | 0 | 0 | API |
| `Kaly\Http\Exception\ForbiddenException` | class | 1 | 2 | 0 | 2 | API |
| `Kaly\Http\Exception\HttpException` | class | 7 | 2 | 0 | 4 | API |
| `Kaly\Http\Exception\HttpExceptionInterface` | interface | 5 | 1 | 0 | 1 | API |
| `Kaly\Http\Exception\InvalidCsrfTokenException` | class | 1 | 2 | 0 | 1 | API |
| `Kaly\Http\Exception\InvalidMethodOverrideException` | class | 1 | 1 | 0 | 1 | API |
| `Kaly\Http\Exception\MethodNotAllowedException` | class | 4 | 4 | 0 | 1 | API |
| `Kaly\Http\Exception\NotFoundException` | class | 4 | 5 | 0 | 4 | API |
| `Kaly\Http\Exception\RedirectException` | class | 6 | 11 | 0 | 5 | API |
| `Kaly\Http\Exception\TooManyRequestsException` | class | 0 | 2 | 0 | 3 | API |
| `Kaly\Http\Exception\UnauthorizedException` | class | 1 | 4 | 0 | 1 | API |
| `Kaly\Http\FileResponseFactory` | class | 2 | 5 | 0 | 3 | API |
| `Kaly\Http\HttpPath` | class | 1 | 0 | 0 | 0 | Examine |
| `Kaly\Http\Input\InputException` | class | 1 | 2 | 0 | 2 | API |
| `Kaly\Http\Input\InputMapper` | class | 2 | 3 | 0 | 5 | API |
| `Kaly\Http\Input\InputMapperInterface` | interface | 2 | 1 | 0 | 5 | API |
| `Kaly\Http\Input\InputResult` | class | 0 | 1 | 0 | 1 | API |
| `Kaly\Http\Input\RequestInput` | interface | 7 | 5 | 0 | 6 | API |
| `Kaly\Http\Input\ValidatableInput` | interface | 0 | 1 | 0 | 4 | API |
| `Kaly\Http\Input\ValidationException` | class | 1 | 4 | 0 | 5 | API |
| `Kaly\Http\JsonResult` | class | 1 | 2 | 0 | 7 | API |
| `Kaly\Http\MediaType` | class | 1 | 0 | 0 | 1 | API |
| `Kaly\Http\Method` | class | 5 | 1 | 0 | 4 | API |
| `Kaly\Http\Middleware\FileServer` | class | 1 | 4 | 1 | 4 | API |
| `Kaly\Http\Middleware\MethodOverrideMiddleware` | class | 0 | 2 | 0 | 1 | API |
| `Kaly\Http\Middleware\PreventSensitivePathAccess` | class | 0 | 3 | 1 | 2 | API |
| `Kaly\Http\Middleware\TrustedProxy` | class | 0 | 1 | 0 | 4 | API |
| `Kaly\Http\Psr17Discovery` | class | 1 | 1 | 0 | 0 | Internal |
| `Kaly\Http\PublicFilePolicy` | class | 3 | 0 | 0 | 0 | Examine |
| `Kaly\Http\RequestUtils` | class | 4 | 2 | 0 | 4 | API |
| `Kaly\Http\ResponseEmitter` | class | 1 | 3 | 0 | 0 | Examine |
| `Kaly\Http\ResponseEmitterInterface` | interface | 1 | 1 | 0 | 0 | Examine |
| `Kaly\Http\SensitivePathPolicy` | class | 1 | 0 | 0 | 0 | Examine |
| `Kaly\Http\ServerRequestFromGlobals` | class | 1 | 2 | 0 | 0 | API (confirmed) |
| `Kaly\Http\Session\ArraySession` | class | 1 | 13 | 0 | 3 | API (confirmed) |
| `Kaly\Http\Session\ArraySessionProvider` | class | 0 | 4 | 0 | 1 | API |
| `Kaly\Http\Session\CookieSessionInterface` | interface | 2 | 0 | 0 | 0 | Examine |
| `Kaly\Http\Session\NativePhpSession` | class | 1 | 3 | 0 | 4 | API |
| `Kaly\Http\Session\NativePhpSessionProvider` | class | 1 | 3 | 0 | 2 | API |
| `Kaly\Http\Session\SessionCookie` | class | 1 | 1 | 0 | 0 | Examine |
| `Kaly\Http\Session\SessionInterface` | interface | 5 | 5 | 0 | 4 | API |
| `Kaly\Http\Session\SessionProviderInterface` | interface | 4 | 7 | 0 | 7 | API |
| `Kaly\I18n\Adapter\SymfonyTranslator` | class | 0 | 3 | 0 | 3 | API |
| `Kaly\I18n\Locale` | class | 6 | 8 | 0 | 7 | API |
| `Kaly\I18n\LocaleResolver` | class | 6 | 7 | 0 | 3 | API |
| `Kaly\I18n\LocalizedTranslator` | class | 4 | 7 | 0 | 3 | API |
| `Kaly\I18n\Translatable` | interface | 1 | 1 | 0 | 3 | API |
| `Kaly\I18n\TranslationKey` | interface | 0 | 1 | 0 | 1 | API |
| `Kaly\I18n\Translator` | class | 4 | 13 | 0 | 6 | API |
| `Kaly\I18n\TranslatorInterface` | interface | 4 | 6 | 0 | 5 | API |
| `Kaly\Log\FileLogger` | class | 1 | 4 | 1 | 3 | API |
| `Kaly\Router\ActionSignature` | class | 0 | 1 | 0 | 0 | Internal |
| `Kaly\Router\RedirectUris` | class | 0 | 3 | 0 | 0 | Internal |
| `Kaly\Router\ResolverInterface` | interface | 1 | 5 | 0 | 2 | API |
| `Kaly\Router\RestActionNaming` | class | 0 | 1 | 0 | 1 | API |
| `Kaly\Router\Route` | class | 7 | 38 | 1 | 15 | API |
| `Kaly\Router\RouteDefinition` | class | 0 | 4 | 0 | 0 | Examine |
| `Kaly\Router\RouteGenerationException` | class | 0 | 5 | 0 | 0 | Examine |
| `Kaly\Router\RouteNotFoundException` | class | 0 | 7 | 0 | 1 | API |
| `Kaly\Router\RoutePath` | class | 1 | 1 | 0 | 2 | API |
| `Kaly\Router\RouteRequest` | class | 0 | 7 | 0 | 1 | API (confirmed) |
| `Kaly\Router\RouteScope` | interface | 1 | 1 | 0 | 0 | Internal |
| `Kaly\Router\Router` | class | 4 | 21 | 0 | 4 | API |
| `Kaly\Router\RouterInterface` | interface | 4 | 11 | 0 | 1 | API |
| `Kaly\Router\Routes` | class | 1 | 23 | 1 | 3 | API |
| `Kaly\Router\TrailingSlash` | enum | 1 | 46 | 0 | 2 | API |
| `Kaly\Router\UrlView` | class | 2 | 3 | 0 | 0 | Examine |
| `Kaly\Task\DirectTaskDispatcher` | class | 0 | 1 | 0 | 3 | API |
| `Kaly\Test\MemorySessionProvider` | class | 0 | 4 | 0 | 2 | API |
| `Kaly\Test\RecordingTaskDispatcher` | class | 0 | 1 | 0 | 3 | API |
| `Kaly\Test\TestClient` | class | 0 | 7 | 0 | 4 | API |
| `Kaly\Test\TestResponse` | class | 0 | 1 | 0 | 2 | API |
| `Kaly\Util\Args` | class | 0 | 1 | 0 | 3 | API |
| `Kaly\Util\Arr` | class | 2 | 1 | 0 | 10 | API |
| `Kaly\Util\Assert` | class | 0 | 2 | 0 | 3 | API |
| `Kaly\Util\Base64Url` | class | 4 | 2 | 0 | 1 | API |
| `Kaly\Util\Cast` | class | 2 | 1 | 0 | 2 | API |
| `Kaly\Util\Dates` | class | 1 | 3 | 0 | 3 | API |
| `Kaly\Util\Env` | class | 5 | 3 | 0 | 10 | API |
| `Kaly\Util\Fs` | class | 11 | 23 | 0 | 2 | API |
| `Kaly\Util\Json` | class | 3 | 4 | 0 | 9 | API |
| `Kaly\Util\Str` | class | 4 | 2 | 0 | 16 | API |
| `Kaly\Util\Types` | class | 0 | 1 | 0 | 3 | API |
| `Kaly\Validation\HasValidationResult` | interface | 2 | 1 | 0 | 3 | API |
| `Kaly\Validation\ValidationResult` | class | 7 | 2 | 0 | 4 | API |
| `Kaly\Validation\Validator` | class | 2 | 8 | 0 | 6 | API |
| `Kaly\Validation\Violation` | class | 4 | 2 | 0 | 5 | API |
| `Kaly\View\Adapter\KalyTplRenderer` | class | 0 | 6 | 1 | 1 | API |
| `Kaly\View\Adapter\LatteNamespacedLoader` | class | 0 | 0 | 0 | 0 | Internal |
| `Kaly\View\Adapter\LatteRenderer` | class | 0 | 2 | 0 | 2 | API |
| `Kaly\View\Adapter\TwigRenderer` | class | 1 | 3 | 0 | 2 | API |
| `Kaly\View\Adapter\Twig\KalyExtension` | class | 1 | 0 | 0 | 1 | Internal |
| `Kaly\View\View` | class | 3 | 6 | 1 | 15 | API |

