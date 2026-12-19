---
feature: token-endpoint
status: approved
spec: doc/specs/token-endpoint/spec.md
base: 217a221c97b9946957003ebe76ac0aa86395c5ac
---

# Plan — token-endpoint

## Commands

Vérifiées dans le `Makefile` le 18 décembre 2026. PHP et Composer ne tournent qu'en conteneur (`AGENTS.md`).

- Run one test file: `make test R=tests/<chemin>/<Fichier>Test.php`
- Run the test suite: `make test`
- Checks:
  - `make check-format` — PHP CS Fixer (`make format` corrige)
  - `make static-code-analysis` — PHPStan `max`
  - `make deptrac` — règles d'architecture (INV-43)
  - `make lint-container` — container de production
  - `make openapi-check` et `make openapi-lint` — `openapi.yaml` à jour et valide (INV-44). `make openapi` le régénère
  - `make composer-audit` — failles connues
  - `make crap` — couverture 100 % et CRAP < 9
  - `make mutation` — MSI 100 %
  - `make ci` — tout le gate, celui de la CI (`.github/workflows/run-code-compliance-checks.yaml`)
- Run locally: `make install && make up` (http://localhost:8080), puis `make migrate`. Une commande se lance par
  `make console CMD="…"`.

**Règle commune à toutes les tâches.** Une tâche est finie quand `make ci` est vert avec le seul code de cette tâche
et des précédentes. `make ci` se lance sans `MUTATION_DIFF_BASE` : avec une base de diff, Infection ne mute pas un
fichier que git ne suit pas encore. Un mutant qui survit se traite dans l'ordre de `CONTRIBUTING.md:98-106` : retirer
le code que rien ne demande, sinon écrire le test qui manquait ; ne jamais ajouter soi-même une entrée d'exclusion
(`infection.json5`), s'arrêter et la proposer. `config/reference.php` modifié après un `make` local est du bruit : ne
pas le commiter.

**Constats d'essai du plan.** Le 18 décembre 2026, PHP 8.5.13, Symfony 7.4, PHPUnit 13.5.2, image
`postgres:18-alpine`, Doctrine DBAL 4, `dama/doctrine-test-bundle`, Redocly CLI 2.51.2. Un `WebTestCase` jetable lancé
par `make test`, avec des classes jetables dans `src/UserInterface/Http/`, supprimés ensuite. Un cas par ligne, sauf
mention.

| # | Constat | Code exécuté |
|---|---|---|
| E1 | La table se crée ; `executeStatement` de l'écriture rend `1`. Neuf échecs d'un couple : la sélection du blocage rend `false`. Dix échecs ouverts à `t` : elle rend `1` à `t + 100` et à `t + 299`, `false` à `t + 300`, et `false` pour une autre adresse. Un échec à `t + 300` du même couple laisse sa ligne à `failures = 1`, ouverte à `t + 300`. Un échec d'un autre couple à `t + 299` garde les deux lignes ; un échec d'un autre couple à `t + 600` supprime toutes les lignes ouvertes à `t + 300` ou avant. L'adresse vide est acceptée | Le `CREATE TABLE` et le `CREATE INDEX` de T01, puis les trois instructions SQL de T02, à la lettre, avec les paramètres dans l'ordre que T02 donne |
| E2 | Un `client_id` `short` et un `failures` de `0` sont refusés par le SQLSTATE `23514`, et le message nomme `client_authentication_failure_client_id_check` et `client_authentication_failure_failures_check`. Une seconde ligne du même couple lève `Doctrine\DBAL\Exception\UniqueConstraintViolationException` | `INSERT INTO client_authentication_failure VALUES (?, ?, ?, to_timestamp(?))` dans `$connection->transactional(...)` |
| E3 | Un `final readonly class` de `src/` qui implémente `ValueResolverInterface` résout l'argument de son type d'un contrôleur, sans configuration. PHPStan exige `@return iterable<…>` sur `resolve` | Un résolveur qui rend `[]` si `$argument->getType()` n'est pas sa classe, sinon `[new …]` ; un contrôleur invocable `#[Route('/token', methods: ['POST'])]` typé `: never`, qui lève |
| E4 | Un écouteur `#[AsEventListener]` sans priorité, `__invoke(ExceptionEvent $event)`, qui pose `new JsonResponse([...], $status, $headers)` : la réponse garde son statut `400` ou `401` ; ses en-têtes sont `cache-control: no-store, private`, `content-type: application/json`, `date`, `x-robots-tag: noindex`, et `www-authenticate: Basic realm="clients"` quand il est posé. Le canal `request` n'écrit alors que `Matched route` en `Info` : aucun log `Uncaught PHP Exception`. Une `\LogicException` que l'écouteur laisse passer donne un `500` et un log `Critical` du canal `request` | L'écouteur ci-contre ; `TestHandler` posés par `self::getContainer()->get('monolog.logger')->pushHandler(...)` et `self::getContainer()->get('monolog.logger.request')->pushHandler(...)` après `self::createClient()` et `disableReboot()` |
| E5 | `GET /token?grant_type=a` rend `405` avec `allow: POST` | `$client->request('GET', '/token?grant_type=a')` |
| E6 | Sans paramètre `server`, l'adresse est `127.0.0.1`. Avec `server: ['REMOTE_ADDR' => '192.0.2.7']`, c'est `192.0.2.7`. Avec `server: ['REMOTE_ADDR' => null]`, `Request::getClientIp()` rend `null` | `$client->request('POST', '/token', server: [...], content: 'ok')` |
| E7 | Un `POST` sans `CONTENT_TYPE` dans `server` arrive avec `Content-Type: application/x-www-form-urlencoded` : `Request::create` le pose par défaut. Le client HTTP des tests ne peut donc pas envoyer une requête sans cet en-tête | `$client->request('POST', '/token', content: 'ok')`, puis `$client->getRequest()->headers->get('Content-Type')` |
| E8 | `base64_decode($x, true)` ignore les espaces et les tabulations, où qu'ils soient : `'   YWJjOmRlZg=='`, `'YWJjOmRlZg==   '` et `'YWJj OmRlZg=='` rendent `abc:def`. `'%%%'` et `'YWJjOmRlZg==, Basic eHl6OnV2dw=='` rendent `false`. La chaîne vide rend la chaîne vide | Huit appels à `base64_decode($x, true)` |
| E9 | `explode(' ', 'Basic', 2) + [1 => '']` rend `['Basic', '']` ; `explode(' ', '', 2)` rend `['']` ; `explode(' ', 'BASIC   x', 2)` rend `['BASIC', '  x']`. `urldecode('a%3Ab')` rend `a:b`, `urldecode('p+q')` rend `p q`, `urldecode('%')` rend `%`, `urldecode('+%25%26%2B%C2%A3%E2%82%AC')` rend les neuf octets `20 25 26 2B C2 A3 E2 82 AC` | Ces appels |
| E10 | `make openapi` puis `make openapi-lint` passent avec les attributs `OA\` de T06, à la lettre. Redocly rend un seul avertissement, sans échec : `operation-2xx-response` sur `#/paths/~1token/post/responses` | Les attributs de T06 sur le contrôleur jetable, et le tag `Token` dans `config/packages/nelmio_api_doc.php` |
| E11 | `make static-code-analysis` accepte un contrôleur `: never`, et `make deptrac` ne rend aucune violation | Les classes jetables de E3 et E4 |

Conséquence de E8 : l'étape 2 de la lecture de l'en-tête (CON-02, « sans ses espaces de début ni de fin ») ne demande
aucun `trim`. `base64_decode($reste, true)` ignore déjà ces espaces, et un `trim` laisserait un mutant que rien ne tue.

## Test strategy

| Level | Location | Covers |
|---|---|---|
| Intégration contre PostgreSQL, sous transaction annulée : la table | `tests/Infrastructure/Persistence/ClientAuthenticationFailureTableTest.php`, `tests/Infrastructure/Persistence/SigningKeyTableTest.php` (existant, non modifié) | CON-05, INV-45 ; SC-34 |
| Contrat du port, la même suite pour le double et pour l'adaptateur | `tests/Core/Domain/Clients/AbstractAuthenticationFailureCounterTestCase.php`, héritée par `tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounterTest.php` et `tests/Infrastructure/Persistence/DbalAuthenticationFailureCounterTest.php` | INV-40, INV-42 ; SC-31 |
| Cas d'usage, par le handler, avec les doubles en mémoire | `tests/Core/Application/Clients/AuthenticateClientHandlerTest.php` | INV-13 à INV-16, INV-24 à INV-31, INV-33 ; SC-01 et SC-03 (le résultat), SC-04 (les causes), SC-24 à SC-28 |
| Unitaire, sur l'écouteur et sur le résolveur | `tests/UserInterface/Http/OAuthErrorListenerTest.php`, `tests/UserInterface/Http/TokenRequestResolverTest.php` | INV-10, INV-22, INV-46 ; SC-15, SC-16, SC-35, SC-12 (« aucun en-tête ») |
| Fonctionnel : requêtes HTTP, noyau démarré, base réelle sous transaction annulée | `tests/UserInterface/Http/IssueTokenControllerTest.php`, `tests/UserInterface/PresentedSecretsTest.php` | INV-01 à INV-12, INV-17 à INV-23, INV-31 à INV-33 ; SC-01 à SC-14, SC-17 à SC-24, SC-27, SC-29, SC-30, SC-33, SC-36 |
| Outils | `make deptrac`, `make openapi-check`, `make openapi-lint` | INV-43, INV-44 |

The code carries no spec id and no task id: not in a test name, an annotation or a comment. Each task names the test of each scenario that it implements.

Conventions des tests du dépôt, à suivre dans chaque tâche (`CONTRIBUTING.md:23-27`) : attribut `#[Test]`, nom
`it_should_…`, blocs `// GIVEN`, `// WHEN` (une seule action), `// THEN` ; sans mise en place, pas de `// GIVEN`.
Chaque test crée ses propres données. Aucun mock d'une classe de `src/`, aucun `expects()`.

Règles propres à cette feature, pour tous les tests :

- **Instant de départ** : `private const int T0 = 1797586200;`. L'horloge est un
  `Symfony\Component\Clock\MockClock`, construit par `new MockClock(new \DateTimeImmutable('@' . self::T0))` et avancé
  par `$clock->sleep(299)`.
- **Un `client_id` que personne ne porte** : un tirage neuf, `Base64Url::encode(random_bytes(16))`. Aucun `client_id`
  n'est une chaîne littérale de 22 caractères.
- **Un refus du cas d'usage** se capture par `RefusalCaptureTrait::captureRefusalOf($action, ClientRefusedException::class)`
  (`tests/Support/Jwt/RefusalCaptureTrait.php:34-47`). On compare son `reason`.
- **Un log** se lit sur un `Monolog\Handler\TestHandler`. On vérifie le nombre de logs, le niveau et le contexte
  entier (`assertSame([...], $record->context)`), jamais le message.
- **Tests du handler** : `InMemoryClientStore`, `InMemoryAuthenticationFailureCounter` (à partir de T04), `MockClock`
  et `new Logger('app', [$logs])`. Les clients s'enregistrent par `RegisterClientHandler`, se désactivent par
  `DisableClientHandler` et changent de secret par `ChangeClientSecretHandler`, avec un `Psr\Log\NullLogger`.
  L'adresse est `192.0.2.1`, sauf mention.
- **Tests HTTP** (`IssueTokenControllerTest`, `PresentedSecretsTest`) : un `WebTestCase`. Une aide `start()` fait,
  dans cet ordre : `self::createClient()`, `disableReboot()`, `self::getContainer()->set('clock', $clock)`, un
  `TestHandler` posé sur `monolog.logger` (canal `app`) et un autre sur `monolog.logger.request`, puis
  `new Application($client->getKernel())` (modèle : `tests/UserInterface/Http/GetJwkSetControllerTest.php:166-177`).
  - Les clients se créent par les commandes `app:clients:register`, `app:clients:disable` et
    `app:clients:change-secret`, lancées par `CommandTester` (modèle : `tests/UserInterface/ClientSecretsTest.php:106-119`).
    Les logs sont vidés par `$logs->clear()` après la mise en place.
  - Une requête : `$client->request('POST', '/token', server: $server, content: $body)`. Sans `CONTENT_TYPE` dans
    `$server`, la requête porte `Content-Type: application/x-www-form-urlencoded` (E7). Un en-tête `Authorization`
    se passe par `server: ['HTTP_AUTHORIZATION' => $valeur]`, et un en-tête Basic vaut
    `'Basic ' . base64_encode($identifiant . ':' . $motDePasse)`.
  - Une aide `assertOAuthError(int $status, string $error, string $description)` vérifie, pour toute erreur OAuth :
    le statut ; `Content-Type` égal à `application/json` ; `no-store` parmi les directives de `Cache-Control`,
    séparées par des virgules et rognées ; le corps égal, octet pour octet, à
    `{"error":"<error>","error_description":"<description>"}` ; l'en-tête `WWW-Authenticate` égal à
    `Basic realm="clients"` si le statut est `401`, absent sinon.
  - « La réponse commune » : `assertOAuthError(400, 'invalid_client', 'Client authentication failed.')`, ou `401`
    avec un en-tête `Authorization`. « Le cas n » désigne la ligne n du tableau du CON-01.
  - Les logs d'échec d'authentification sont les logs du canal `app` (`$record->channel === 'app'`).

## Files

### Files to touch

| Action | File | Role | Justified by | Task |
|---|---|---|---|---|
| create | `migrations/Version20261218100000.php` | Table `client_authentication_failure`, son index et ses commentaires | CON-05, INV-45, DEC-26 | T01 |
| create | `tests/Infrastructure/Persistence/ClientAuthenticationFailureTableTest.php` | Clé primaire et contraintes `CHECK` | CON-05 | T01 |
| create | `src/Core/Domain/Clients/AuthenticationFailureCounterInterface.php` | Le port des compteurs d'échecs | CON-04, DEC-07, DEC-09 | T02 |
| create | `src/Infrastructure/Persistence/DbalAuthenticationFailureCounter.php` | Adaptateur PostgreSQL | CON-04, CON-05, INV-42 | T02 |
| create | `tests/Core/Domain/Clients/AbstractAuthenticationFailureCounterTestCase.php`, `tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounter.php`, `tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounterTest.php`, `tests/Infrastructure/Persistence/DbalAuthenticationFailureCounterTest.php` | Suite de contrat, double, tests du double et de l'adaptateur | INV-40, SC-31 | T02 |
| modify | `tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounter.php` | Le double se compte et montre le nombre d'échecs d'un couple | INV-25, INV-26, INV-27 | T04 |
| modify | `src/Core/Domain/Jwt/RefusalReason.php` | Le motif `client_authentication_failed` | CON-03, DEC-22 | T03 |
| create | `src/Core/Application/Clients/AuthenticateClientCommand.php`, `AuthenticateClientHandler.php`, `IdentifiedClient.php`, `AuthenticationFailureCause.php` | Authentifier un client | CON-03, DEC-22 | T03 |
| modify | `src/Core/Application/Clients/AuthenticateClientHandler.php`, `src/Core/Application/Clients/AuthenticationFailureCause.php` | Blocage et comptage des échecs | CON-03, INV-24 à INV-29, DEC-04, DEC-08 | T04 |
| create | `tests/Core/Application/Clients/AuthenticateClientHandlerTest.php` | Tests du cas d'usage | SC-01, SC-03, SC-04 | T03 |
| modify | `tests/Core/Application/Clients/AuthenticateClientHandlerTest.php` | Tests du blocage | SC-24 à SC-28 | T04 |
| create | `src/UserInterface/Http/OAuthErrorException.php`, `src/UserInterface/Http/OAuthErrorListener.php` | L'exception d'erreur OAuth et son rendu | CON-01, INV-22, INV-46, DEC-14, DEC-27 | T05 |
| create | `tests/UserInterface/Http/OAuthErrorListenerTest.php` | Tests de l'écouteur | SC-35 | T05 |
| create | `src/UserInterface/Http/TokenRequest.php`, `src/UserInterface/Http/TokenRequestResolver.php`, `src/UserInterface/Http/IssueTokenController.php` | La requête lue, sa lecture, la route | CON-01, CON-02, DEC-14, DEC-23 | T06 |
| modify | `src/UserInterface/Http/TokenRequestResolver.php` | L'en-tête Basic | CON-01 (cas 4 à 7), CON-02 | T08 |
| modify | `src/UserInterface/Http/TokenRequest.php`, `src/UserInterface/Http/IssueTokenController.php` | La présence de l'en-tête `Authorization` | CON-02, INV-19 | T08 |
| create | `tests/UserInterface/Http/IssueTokenControllerTest.php`, `tests/UserInterface/Http/TokenRequestResolverTest.php` | Tests de la route et du résolveur | SC-01 à SC-14, SC-17, SC-21 à SC-23 | T06 |
| modify | `tests/UserInterface/Http/IssueTokenControllerTest.php`, `tests/UserInterface/Http/TokenRequestResolverTest.php` | Tests des tâches suivantes | SC-02, SC-05, SC-14 à SC-20, SC-24, SC-27, SC-30, SC-33, SC-36 | T08, T09 |
| modify | `config/packages/nelmio_api_doc.php` | Le tag `Token` | CON-01 | T06 |
| modify | `openapi.yaml` | Régénéré par `make openapi`, jamais édité à la main | CON-01, INV-44 | T06 |
| create | `tests/UserInterface/PresentedSecretsTest.php` | Aucun secret présenté ne sort | SC-29 | T09 |
| modify | `tests/UserInterface/PresentedSecretsTest.php` | Les requêtes manquantes | SC-29 | T10 |

### Files not to touch

- `doc/specs/token-endpoint/spec.md`, `doc/specs/token-endpoint/brief.md` — la spec fait foi. Un désaccord arrête la
  tâche et se signale.
- `src/Core/Domain/Clients/`, sauf le fichier nouveau `AuthenticationFailureCounterInterface.php` — aucune classe
  existante du domaine des clients ne change (spec, section 1.3). `ClientSecret::verify`, `ClientId::isWellFormed`
  et `ClientStoreInterface::find` se réutilisent tels quels.
- `src/Core/Domain/Jwt/`, sauf `RefusalReason.php` — la liste des motifs ne reçoit qu'un cas.
- `src/Core/Application/Clients/ClientRefusedException.php` et les handlers existants de `clients` — l'exception se
  réutilise telle quelle, sans fabrique nouvelle.
- `src/Infrastructure/Persistence/DbalClientStore.php`, `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStore.php`,
  `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php` — CON-04 : aucun fichier existant de ces dossiers ne
  change.
- `src/UserInterface/Cli/` — les commandes `app:clients:*` ne changent pas.
- `src/UserInterface/Http/GetJwkSetController.php`, `src/Shared/` — des modèles à lire.
- `migrations/Version20261214000000.php`, `migrations/Version20261218000000.php` — une migration publiée ne se
  modifie pas. La table `client` ne change pas.
- `tests/Infrastructure/Persistence/SigningKeyTableTest.php` — son test des commentaires couvre la table nouvelle tel
  qu'il est (SC-34).
- `tests/UserInterface/ClientSecretsTest.php`, `tests/Support/Jwt/RefusalCaptureTrait.php` — un modèle, et une aide
  qui se réutilise telle quelle.
- `infection.json5`, `phpstan.dist.neon`, `deptrac.yaml`, `phpunit.dist.xml`, `redocly.yaml`,
  `.redocly.lint-ignore.yaml` — les gates ne se baissent pas, et aucune entrée d'exclusion ne s'ajoute. Redocly rend
  un avertissement `operation-2xx-response` pour `POST /token` (E10) : il est accepté, parce que la route ne répond
  aucun `2xx` dans cette feature. `make openapi-lint` reste vert.
- `config/services.php`, `config/packages/framework.php`, `config/packages/monolog.php`, `config/routes.php`, `.env`,
  `.env.dev`, `.env.test` — aucun réglage : l'autowiring et l'autoconfiguration suffisent (E3, E4). Aucun proxy de
  confiance n'est déclaré (DEC-11).
- `config/reference.php` — généré ; ne pas le commiter.
- `composer.json`, `composer.lock`, `symfony.lock` — aucune dépendance (spec, section 4.2).
- `doc/modules/http-api.md` — DEC-24 et DEC-25 sont ses deux exceptions, il ne change pas.
- `README.md`, `.github/workflows/`, `Makefile`, `Dockerfile`, `compose*.yaml` — rien n'y est demandé.

## Definition of Done

- [x] The test suite passes.
- [x] Each check of "Commands" passes: `make ci` est vert.
- [x] Each SC-nn of the spec has the test that its task names: `for n in $(grep -oE 'it_should_[a-z0-9_]+' doc/specs/token-endpoint/plan.md | sort -u | grep -v until_it_is_read); do grep -rq "function $n(" tests || echo "absent: $n"; done` ne rend rien. Le test de garde `…until_it_is_read`, que T08 supprime, en est exclu.
- [x] No spec id and no task id in the code: `git diff eedd7bd -- src tests migrations config | grep -nE '^\+.*\b(INV|SC|CON|DEC|Q|T)-?[0-9]{2}\b'` ne rend rien.
- [x] Each INV-nn of the spec is checked by at least one test: la matrice `doc/specs/token-endpoint/plan-traceability.md` associe chaque INV-nn à ses tests, sans ligne `missing` ni `partial` (`test -f doc/specs/token-endpoint/plan-traceability.md && ! grep -E '\| *(missing|partial) *\|' doc/specs/token-endpoint/plan-traceability.md` réussit). Cette matrice est écrite par `spec-flow` avant l'approbation du plan : aucune tâche ne la crée ni ne la modifie.
- [x] No file outside "Files to touch" changed: `git diff --name-only eedd7bd -- . ':!config/reference.php' ':!doc/specs/token-endpoint'`. `spec-flow` écrit `doc/specs/token-endpoint/`, et `config/reference.php` est réécrit par un `make` local : ce bruit ne se commite pas (`git diff --name-only eedd7bd HEAD -- config/reference.php` ne rend rien).
- [x] No dependency outside section 4.2 of the spec was added: `git diff eedd7bd -- composer.json composer.lock symfony.lock` ne rend rien.
- [x] The app starts with the command "Run locally", and the nominal scenario SC-01 works by hand :
      `make console CMD='app:clients:register client_secret "Billing API"'` écrit `client_id <id>` puis `client_secret <s>` ;
      `curl -i -X POST http://localhost:8080/token -d "grant_type=client_credentials&client_id=<id>&client_secret=<s>"` répond `400`, `Content-Type: application/json`, un `Cache-Control` qui contient `no-store`, et le corps `{"error":"unsupported_grant_type","error_description":"The grant type is not supported."}` ;
      `curl -i -X POST http://localhost:8080/token -u "<id>:<s>" -d "grant_type=client_credentials"` répond de même ;
      `curl -i -X POST http://localhost:8080/token -u "<id>:faux" -d "grant_type=client_credentials"` répond `401`, `WWW-Authenticate: Basic realm="clients"` et le corps `{"error":"invalid_client","error_description":"Client authentication failed."}`.
- [x] La branche est `feat/token-endpoint` : `git branch --show-current`.
- [x] Les documents de `doc/specs/token-endpoint/` sont en français (`AGENTS.md`) : lecture du diff de ce dossier.
- [x] Commits au format Conventional Commits, en anglais (`CONTRIBUTING.md:112-115`) : `git log eedd7bd..HEAD --format=%s`.
- [x] Tests à la forme du dépôt (`CONTRIBUTING.md:23-27`) : `git diff eedd7bd -- tests | grep -nE '^\+.*function test[A-Z_]'` ne rend rien ; dans `git diff eedd7bd -- tests`, le nombre de lignes ajoutées `// WHEN` et `// THEN` égale celui des lignes ajoutées `#[Test]`.
- [x] Les doubles sont sous `tests/TestDoubles/`, et chaque fichier de test nouveau est au miroir de sa classe de `src/` (`CONTRIBUTING.md:21`, `:48`) : `git diff --name-only --diff-filter=A eedd7bd -- tests src`. Deux fichiers couvrent autre chose qu'une classe, sur le modèle de `ClientTableTest.php` et de `ClientSecretsTest.php` : `tests/Infrastructure/Persistence/ClientAuthenticationFailureTableTest.php` (la migration) et `tests/UserInterface/PresentedSecretsTest.php` (les fuites).
- [x] Un cas d'usage se teste par son handler, et le double et l'adaptateur passent la même suite (`CONTRIBUTING.md:46-61`) : `grep -c 'extends AbstractAuthenticationFailureCounterTestCase' tests/Infrastructure/Persistence/DbalAuthenticationFailureCounterTest.php tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounterTest.php` rend 1 pour chacun.
- [x] Données uniques par test (`CONTRIBUTING.md:83`) : aucun `client_id` n'est une chaîne littérale de 22 caractères, `git diff eedd7bd -- tests | grep -E "^\+.*'[A-Za-z0-9_-]{22}'" | grep -v "'unsupported_grant_type'"` ne rend que l'exemple du brouillon, `7Fjfp0ZBr1KtDRbnfVdmIw`, qui est un secret.
- [x] Un log se teste par son niveau et son contexte, jamais par son texte (`CONTRIBUTING.md:65-66`) : `git diff eedd7bd -- tests | grep -nE '^\+.*assert(Same|Equals|StringContainsString|MatchesRegularExpression)\(.*->message'` ne rend rien. Seul `assertStringNotContainsString` lit le message d'un log, pour prouver qu'un secret n'y est pas.
- [x] Nommage (`AGENTS.md`, « Conventions ») : `git diff --name-only --diff-filter=A eedd7bd -- src | grep -E '(Enum|Class)\.php$'` ne rend rien ; `AuthenticateClientHandler.php` a son `AuthenticateClientCommand.php` ; le port finit par `Interface`, l'exception par `Exception`, le contrôleur par `Controller`.
- [x] Dépendances Composer en carets explicites, paquets Symfony en `7.4.*` : `composer.json` n'a pas changé (ligne « No dependency » plus haut).
- [x] Aucun commentaire hors des cas permis (`AGENTS.md`, « Comments ») : `git diff eedd7bd -- src migrations | grep -nE '^\+\s*(//|/\*|\*|#[^\[])'` ne rend que des types PHPDoc lus par PHPStan et les commentaires des cas qu'`AGENTS.md` permet.
- [x] Les gates ne sont pas abaissés : `git diff eedd7bd -- infection.json5 phpstan.dist.neon deptrac.yaml phpunit.dist.xml redocly.yaml .redocly.lint-ignore.yaml` ne rend rien.
- [x] `openapi.yaml` décrit `POST /token` sous le tag `Token` (CON-01) : `grep -c '/token:' openapi.yaml` rend 1, et `make openapi-check` passe.
- [x] La migration porte un commentaire pour la table et pour chacune de ses quatre colonnes : `grep -c 'COMMENT ON' migrations/Version20261218100000.php` rend 5. Leur langue, l'anglais, et leur forme (`doc/modules/postgresql.md:14-28`) se relisent dans ce fichier.
- [x] La migration se joue dans les deux sens : `make console CMD="doctrine:migrations:migrate prev --no-interaction"` supprime `client_authentication_failure`, `make migrate` la recrée.
- [x] Les migrations existantes n'ont pas changé : `git diff eedd7bd -- migrations/Version20261214000000.php migrations/Version20261218000000.php` ne rend rien.
- [x] `Core/Domain/Clients` n'a reçu que le port : `git diff --name-status eedd7bd -- src/Core/Domain/Clients` ne rend que `A src/Core/Domain/Clients/AuthenticationFailureCounterInterface.php`.

## Tasks

Status is one of: `todo`, `in-progress`, `blocked`, `done`. Only `build` changes it.

**Gardes.** Jusqu'à T06, aucune route n'appelle le cas d'usage : T01 à T05 ne rendent rien atteignable. T06 ouvre la
route avec tous les refus de lecture du corps (cas 1 à 3, 8 à 10), mais sans lire l'en-tête Basic : elle porte une
garde, qui refuse toute requête qui a un en-tête `Authorization`, avec son test. T08 retire la garde et son test.

T07 est retiré : son contenu, le type de contenu et l'UTF-8, est dans T06 depuis la revue du plan, pour qu'aucune
requête que le cas 1 ou le cas 3 refuse n'atteigne le cas d'usage entre deux tâches (INV-33). Son numéro reste libre.

Chaque tâche n'ajoute à une classe que ce qu'un de ses tests lit.

### T01 — La table `client_authentication_failure`

- Status: done
- Implements: CON-05 (la table, ses contraintes, son index, ses commentaires), INV-45, SC-34, DEC-26
- Files: create `migrations/Version20261218100000.php`,
  `tests/Infrastructure/Persistence/ClientAuthenticationFailureTableTest.php`
- Read first:
  - `doc/specs/token-endpoint/spec.md`, CON-05, INV-45, DEC-26 et SC-34.
  - `migrations/Version20261218000000.php` — la forme d'une migration : `getDescription`, un `addSql` par
    instruction, `COMMENT ON` par table et par colonne, `down`.
  - `doc/modules/postgresql.md:14-28` — la forme d'un commentaire de table et de colonne.
  - `tests/Infrastructure/Persistence/ClientTableTest.php` — le modèle du test : `connection()`, `captureRefusal`,
    le refus d'un doublon dans `$connection->transactional(...)`.
  - `tests/Infrastructure/Persistence/SigningKeyTableTest.php:20-50` — le test des commentaires, qui couvre toute
    table du schéma.
  - « Constats d'essai du plan », E1 et E2.
- Test first: `tests/Infrastructure/Persistence/ClientAuthenticationFailureTableTest.php`, un `KernelTestCase` qui
  prend `Doctrine\DBAL\Connection` dans le container et insère par
  `INSERT INTO client_authentication_failure (client_id, ip_address, failures, window_started_at) VALUES (?, ?, ?, '2026-12-18 09:30:00+00')`.
  Chaque `client_id` valide est un tirage neuf.
  - CON-05 : trois lignes sont acceptées : un couple d'adresse `192.0.2.1` avec `failures` à `1` ; le même
    `client_id` avec l'adresse `192.0.2.2` ; un autre `client_id` avec l'adresse vide.
    `it_should_accept_one_counter_per_client_id_and_ip_address`.
  - CON-05, la clé primaire : une ligne insérée avec `failures` à `3`, puis une autre du même couple insérée dans
    `$connection->transactional(...)`. Le refus est une `Doctrine\DBAL\Exception\UniqueConstraintViolationException`,
    et la première ligne, relue, a gardé `failures` à `3`. `it_should_refuse_a_second_counter_of_the_same_couple`.
  - CON-05, les contraintes, par un fournisseur : le refus a le SQLSTATE `23514` et son message contient le nom de
    la contrainte. `it_should_refuse_an_incoherent_row`.

    | `client_id` | `failures` | Contrainte violée |
    |---|---|---|
    | 21 fois `a` | `1` | `client_authentication_failure_client_id_check` |
    | 23 fois `a` | `1` | `client_authentication_failure_client_id_check` |
    | 21 fois `a` suivies de `=` | `1` | `client_authentication_failure_client_id_check` |
    | un tirage neuf | `0` | `client_authentication_failure_failures_check` |

  - SC-34 : le test existe, et ne se modifie pas : `tests/Infrastructure/Persistence/SigningKeyTableTest.php`,
    `it_should_leave_no_table_and_no_column_without_a_comment`. Il lit tout le schéma courant, donc la table
    nouvelle dès que sa migration est jouée.
- Steps:
  1. Write the tests. Run `make test R=tests/Infrastructure/Persistence/ClientAuthenticationFailureTableTest.php`.
     Expected: fail, la table n'existe pas. `it_should_leave_no_table_and_no_column_without_a_comment` passe déjà :
     aucune table n'est encore ajoutée.
  2. Écrire à la main `final class Version20261218100000 extends AbstractMigration`, namespace `DoctrineMigrations`.
     `getDescription()` rend
     `'Create the client_authentication_failure table, which counts the failed client authentications'`. `up()`
     commence par ces deux instructions, à la lettre, et ne pose encore aucun commentaire :

     ```sql
     CREATE TABLE client_authentication_failure (
         client_id TEXT NOT NULL,
         ip_address TEXT NOT NULL,
         failures INTEGER NOT NULL,
         window_started_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
         PRIMARY KEY (client_id, ip_address),
         CONSTRAINT client_authentication_failure_client_id_check CHECK (client_id ~ '^[A-Za-z0-9_-]{22}$'),
         CONSTRAINT client_authentication_failure_failures_check CHECK (failures >= 1)
     )
     ```

     ```sql
     CREATE INDEX client_authentication_failure_window_started_at_index
         ON client_authentication_failure (window_started_at)
     ```

     `down()` : `DROP TABLE client_authentication_failure`. Aucune clé étrangère.
  3. Run `make test R=tests/Infrastructure/Persistence/ClientAuthenticationFailureTableTest.php`. Expected: pass. Run
     `make test R=tests/Infrastructure/Persistence/SigningKeyTableTest.php`. Expected: fail,
     `it_should_leave_no_table_and_no_column_without_a_comment` rend cinq lignes : la table et ses quatre colonnes.
  4. Ajouter à `up()` un `COMMENT ON TABLE` et quatre `COMMENT ON COLUMN`, un `addSql` chacun, avec ces textes :
     - table : `Contains one counter of failed client authentications per pair of client identifier and IP address. A new row is added when a client authentication fails for a pair that has no counter; a row is removed once its window of 300 seconds is over, when a later failure is recorded. New data expected at each failed client authentication. Used to block a pair after 10 failures in its window, against brute force on client secrets.`
     - `client_id` : `Client identifier presented with the failed authentications, never NULL: 22 base64url characters. Part of the primary key. No foreign key: it may be the identifier of no client.`
     - `ip_address` : `IP address the failed authentications came from, as the HTTP layer reports it, never NULL; the empty string when none is reported. Part of the primary key. Personal data.`
     - `failures` : `Number of failed authentications of the pair since window_started_at, never NULL, at least 1. The pair is blocked from 10.`
     - `window_started_at` : `Instant of the first failure counted in the current window, never NULL, to the second. The window lasts 300 seconds.`
  5. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  6. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les trois tests de `ClientAuthenticationFailureTableTest` et le test des commentaires passent,
  `make ci` est vert, et `grep -c 'COMMENT ON' migrations/Version20261218100000.php` rend 5.

### T02 — Le port des compteurs d'échecs, son double et son adaptateur

- Status: done
- Implements: CON-04, CON-05 (les deux instructions de `recordFailure`), INV-40, INV-42, SC-31, DEC-07 (le port, l'adaptateur DBAL, l'instant en argument), DEC-09, DEC-28
- Files: create `src/Core/Domain/Clients/AuthenticationFailureCounterInterface.php`,
  `src/Infrastructure/Persistence/DbalAuthenticationFailureCounter.php`,
  `tests/Core/Domain/Clients/AbstractAuthenticationFailureCounterTestCase.php`,
  `tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounter.php`,
  `tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounterTest.php`,
  `tests/Infrastructure/Persistence/DbalAuthenticationFailureCounterTest.php`
- Read first:
  - `doc/specs/token-endpoint/spec.md`, CON-04, CON-05, INV-40, INV-42, DEC-07, DEC-09, DEC-28, SC-31 et le
    diagramme d'états de la section 6.1.
  - `CONTRIBUTING.md:48-64` — double en mémoire, suite de contrat abstraite, test de l'adaptateur.
  - `src/Core/Domain/Clients/ClientStoreInterface.php` et `src/Infrastructure/Persistence/DbalClientStore.php` — la
    forme d'un port et de son adaptateur : `final readonly class`, `Connection` au constructeur, `#[\Override]`, SQL
    en heredoc, instants par `to_timestamp(?)`.
  - `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php:16-18` et `:285`,
    `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStoreTest.php`,
    `tests/Infrastructure/Persistence/DbalClientStoreTest.php` — la suite de contrat et ses deux classes concrètes.
  - `migrations/Version20261218100000.php` — la table.
  - « Constats d'essai du plan », E1.
- Test first:
  - `tests/Core/Domain/Clients/AbstractAuthenticationFailureCounterTestCase.php`, un `KernelTestCase` abstrait qui
    déclare `abstract protected function createCounter(): AuthenticationFailureCounterInterface`, hérité par
    `InMemoryAuthenticationFailureCounterTest` (`new InMemoryAuthenticationFailureCounter()`) et par
    `DbalAuthenticationFailureCounterTest`
    (`new DbalAuthenticationFailureCounter(self::getContainer()->get(Connection::class))`). Chaque test tire son
    `client_id` ; l'adresse est `192.0.2.1` ; `t` vaut `T0`. Les six tests sont ceux du SC-31 :
    - un couple sans échec n'est pas bloqué à `t`. `it_should_not_block_a_couple_without_a_failure`.
    - neuf échecs à `t` : pas bloqué à `t` ; un dixième à `t` : bloqué à `t`.
      `it_should_block_a_couple_at_the_tenth_failure`.
    - dix échecs à `t` : bloqué à `t + 299`, pas bloqué à `t + 300`.
      `it_should_block_a_couple_until_the_end_of_its_window`.
    - un échec à `t`, puis neuf à `t + 100` : bloqué à `t + 299`, pas bloqué à `t + 300`.
      `it_should_not_move_the_end_of_the_window_with_a_later_failure`.
    - dix échecs à `t`, puis un à `t + 300` : pas bloqué à `t + 300` ; huit autres à `t + 300` : toujours pas
      bloqué ; un de plus, le dixième de la fenêtre nouvelle : bloqué à `t + 599`, pas bloqué à `t + 600`.
      `it_should_open_a_new_window_with_the_first_failure_after_the_end`.
    - dix échecs à `t` pour le couple : ni le même `client_id` à l'adresse `192.0.2.2`, ni un autre `client_id` à
      l'adresse `192.0.2.1` ne sont bloqués à `t`. `it_should_not_block_another_couple`.
  - `tests/Infrastructure/Persistence/DbalAuthenticationFailureCounterTest.php`, en plus de `createCounter`, les
    deux cas propres à l'adaptateur du SC-31. Les lignes se lisent par
    `SELECT client_id, ip_address, failures, EXTRACT(EPOCH FROM window_started_at)::bigint AS window_started_at FROM client_authentication_failure ORDER BY client_id`.
    - un échec à `t` pour le couple A, un échec à `t + 299` pour le couple B : la table a deux lignes. Puis un
      échec à `t + 300` pour le couple C : la table n'a plus la ligne de A, et garde celles de B et de C.
      `it_should_remove_the_expired_counters_of_every_couple_when_it_records_a_failure`.
    - un échec à `t`, puis un autre à `t + 300` pour le même couple : la table a une ligne, `failures` à `1`,
      `window_started_at` à `t + 300`. `it_should_restart_the_expired_counter_of_a_couple_at_one_failure`.
- Steps:
  1. Write the abstract suite, the double and the two concrete test classes. Run
     `make test R=tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounterTest.php` puis
     `make test R=tests/Infrastructure/Persistence/DbalAuthenticationFailureCounterTest.php`. Expected: fail, le
     port et l'adaptateur n'existent pas.
  2. `interface AuthenticationFailureCounterInterface`, namespace `App\Core\Domain\Clients` :
     `public const int THRESHOLD = 10;`, `public const int WINDOW = 300;`,
     `public function isBlocked(string $clientId, string $ipAddress, int $now): bool;` et
     `public function recordFailure(string $clientId, string $ipAddress, int $now): void;`. Rien d'autre.
  3. `final class InMemoryAuthenticationFailureCounter implements AuthenticationFailureCounterInterface` : un
     compteur (nombre d'échecs, instant d'ouverture) par couple. `isBlocked` : vrai si le couple a un compteur dont
     le nombre est au moins `THRESHOLD` et si `$now` < instant d'ouverture + `WINDOW`. `recordFailure` : sans
     compteur, ou si `$now` >= instant d'ouverture + `WINDOW`, le compteur devient un échec ouvert à `$now` ; sinon
     son nombre augmente de un. Aucune autre méthode dans cette tâche.
  4. `final readonly class DbalAuthenticationFailureCounter implements AuthenticationFailureCounterInterface`,
     construit avec `Doctrine\DBAL\Connection`. Les trois instructions, à la lettre (E1) :

     `isBlocked` rend `false !== $this->connection->fetchOne(...)` de cette sélection, avec les paramètres
     `[$clientId, $ipAddress, self::THRESHOLD, $now, self::WINDOW]` :

     ```sql
     SELECT 1 FROM client_authentication_failure
     WHERE client_id = ? AND ip_address = ? AND failures >= ?
         AND window_started_at > to_timestamp(?) - make_interval(secs => ?)
     ```

     `recordFailure` exécute, par `executeStatement`, d'abord cette écriture, avec les paramètres
     `[$clientId, $ipAddress, $now, self::WINDOW, self::WINDOW]` :

     ```sql
     INSERT INTO client_authentication_failure AS counter (client_id, ip_address, failures, window_started_at)
     VALUES (?, ?, 1, to_timestamp(?))
     ON CONFLICT (client_id, ip_address) DO UPDATE SET
         failures = CASE WHEN counter.window_started_at <= EXCLUDED.window_started_at - make_interval(secs => ?) THEN 1 ELSE counter.failures + 1 END,
         window_started_at = CASE WHEN counter.window_started_at <= EXCLUDED.window_started_at - make_interval(secs => ?) THEN EXCLUDED.window_started_at ELSE counter.window_started_at END
     ```

     puis cette suppression, avec les paramètres `[$now, self::WINDOW]` :

     ```sql
     DELETE FROM client_authentication_failure WHERE window_started_at <= to_timestamp(?) - make_interval(secs => ?)
     ```

     Aucune transaction, aucun verrou, aucune exception rattrapée (CON-04, DEC-28). Aucun test à deux connexions
     (DEC-28).
  5. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  6. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: la suite de contrat passe pour le double et pour l'adaptateur, les deux tests propres à l'adaptateur
  passent, et `make ci` est vert.

### T03 — Authentifier un client : la décision, le résultat et le log

- Status: done
- Implements: CON-03 (entrée, sortie, erreur, lignes 2 à 9 de la décision, le log `notice`), INV-13, INV-14, INV-15, INV-16 (hors blocage), INV-30 (niveau `notice`), INV-31 (log et message d'exception), INV-33 (un succès n'écrit aucun log), SC-01 et SC-03 (le résultat du cas d'usage), SC-04 (les neuf causes, sur le cas d'usage), DEC-06, DEC-12, DEC-22
- Files: create `src/Core/Application/Clients/AuthenticateClientCommand.php`,
  `src/Core/Application/Clients/AuthenticateClientHandler.php`, `src/Core/Application/Clients/IdentifiedClient.php`,
  `src/Core/Application/Clients/AuthenticationFailureCause.php`,
  `tests/Core/Application/Clients/AuthenticateClientHandlerTest.php` ; modify
  `src/Core/Domain/Jwt/RefusalReason.php`
- Read first:
  - `doc/specs/token-endpoint/spec.md`, CON-03, INV-13 à INV-16, INV-30, INV-31, INV-33, DEC-06, DEC-12, DEC-22,
    SC-01, SC-03 et SC-04.
  - `src/Core/Application/Clients/RegisterClientHandler.php`, `RegisterClientCommand.php`, `RegisteredClient.php` —
    le modèle d'un handler, de sa commande et de son résultat ; `#[\SensitiveParameter]` sur une propriété promue.
  - `src/Core/Application/Clients/ClientRefusedException.php` — l'exception à lever, par son constructeur.
  - `src/Core/Domain/Clients/ClientSecret.php:21-36`, `SecretVerification.php`, `Client.php:48-51`,
    `AuthenticationMethod.php:15-18`, `ClientId.php:16-19`, `ClientStoreInterface.php:11` — ce que le handler
    appelle.
  - `tests/Core/Application/Clients/RegisterClientHandlerTest.php:1-80` — la forme des tests d'un handler.
  - « Test strategy » de ce plan.
- Test first: `tests/Core/Application/Clients/AuthenticateClientHandlerTest.php`, un `TestCase`. C est un client
  confidentiel de secret `<s>`, P un client public, `<autre>` un secret tiré par `ClientSecret::generate()` qui
  n'est celui de personne.
  - SC-01, sur le cas d'usage : `new AuthenticateClientCommand(<C>, <s>, '192.0.2.1')` rend un `IdentifiedClient`
    de `clientId` `<C>` et d'`authenticated` `true`, et aucun log n'est écrit.
    `it_should_identify_a_confidential_client_that_presents_its_secret`.
  - SC-03, sur le cas d'usage : `new AuthenticateClientCommand(<P>, null, '192.0.2.1')` rend un `IdentifiedClient`
    de `clientId` `<P>` et d'`authenticated` `false`, et aucun log n'est écrit.
    `it_should_identify_a_public_client_that_presents_no_secret`.
  - SC-04, sur le cas d'usage, les neuf lignes, par un fournisseur qui donne la situation, le secret présenté et la
    cause. Le refus a le `reason` `client_authentication_failed`. Exactement un log, `Level::Notice`, de contexte
    `['cause' => <cause>, 'client_id' => <le client_id présenté>, 'ip_address' => '192.0.2.1']`. Quand un secret est
    présenté, ni le message du refus, ni le message du log, ni `print_r($record->context, true)` ne le contiennent ;
    le message du refus ne contient pas non plus la cause. `it_should_refuse_an_authentication_and_log_its_cause`.

    | Situation | `client_id` présenté | Secret présenté | Cause |
    |---|---|---|---|
    | aucun client de ce `client_id` | un tirage neuf | `<s>` de C | `unknown_client` |
    | C | `<C>` | `<autre>` | `wrong_secret` |
    | C, dont le secret a été changé | `<C>` | l'ancien secret | `wrong_secret` |
    | C désactivé | `<C>` | `<s>` | `disabled_client` |
    | C | `<C>` | `null` | `missing_secret` |
    | C désactivé | `<C>` | `null` | `disabled_client` |
    | P | `<P>` | `<s>` de C | `unexpected_secret` |
    | P désactivé | `<P>` | `<s>` de C | `unexpected_secret` |
    | P désactivé | `<P>` | `null` | `disabled_client` |

  - CON-03, le contexte d'un `client_id` qui n'est pas bien formé, par un fournisseur de trois lignes : `abc`,
    100 000 fois `a`, et `<C>` suivi de `"\0"`, avec le secret `x`. Le refus a le `reason`
    `client_authentication_failed`, et le seul log, `Level::Notice`, a le contexte
    `['cause' => 'unknown_client', 'client_id' => null, 'ip_address' => '192.0.2.1']`.
    `it_should_log_no_client_id_that_is_not_well_formed`.
  - CON-03, un client sans secret présenté et inconnu : `new AuthenticateClientCommand(<un tirage neuf>, null, '192.0.2.1')`
    est refusé, cause `unknown_client`. `it_should_refuse_an_unknown_client_that_presents_no_secret`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Clients/AuthenticateClientHandlerTest.php`. Expected:
     fail, `AuthenticateClientHandler` n'existe pas.
  2. `RefusalReason` : ajouter `case ClientAuthenticationFailed = 'client_authentication_failed';`, à la suite des
     cas existants.
  3. `final readonly class AuthenticateClientCommand` : `public string $clientId`,
     `#[\SensitiveParameter] public ?string $presentedSecret`, `public string $ipAddress`, dans cet ordre.
     `final readonly class IdentifiedClient` : `public string $clientId`, `public bool $authenticated`.
  4. `enum AuthenticationFailureCause: string`, namespace `App\Core\Application\Clients` :
     `UnknownClient = 'unknown_client'`, `DisabledClient = 'disabled_client'`, `WrongSecret = 'wrong_secret'`,
     `MissingSecret = 'missing_secret'`, `UnexpectedSecret = 'unexpected_secret'`. Le cas `throttled` arrive avec
     T04.
  5. `final readonly class AuthenticateClientHandler`,
     `__construct(private ClientStoreInterface $clients, private LoggerInterface $logger)`,
     `public function __invoke(AuthenticateClientCommand $command): IdentifiedClient`. Le client se cherche par
     `$this->clients->find($command->clientId)`. La décision :
     - un secret est présenté : `ClientSecret::verify($client, $command->presentedSecret)` donne l'issue. `Valid` :
       succès, `authenticated` vrai. `UnknownClient` : cause `unknown_client`. `PublicClient` : `unexpected_secret`.
       `DisabledClient` : `disabled_client`. `WrongSecret` : `wrong_secret`. Le handler ne compare aucun secret
       lui-même ;
     - aucun secret n'est présenté, dans cet ordre : pas de client, `unknown_client` ; `$client->state()` vaut
       `ClientState::Disabled`, `disabled_client` ; `$client->authenticationMethod->usesSecret()`,
       `missing_secret` ; sinon succès, `authenticated` faux.

     Un succès rend `new IdentifiedClient($client->clientId, …)`, sans log. Un échec écrit
     `$this->logger->notice('Client authentication failed', ['cause' => <valeur de la cause>, 'client_id' => <$command->clientId si ClientId::isWellFormed, null sinon>, 'ip_address' => $command->ipAddress])`,
     puis lève
     `new ClientRefusedException(RefusalReason::ClientAuthenticationFailed->value, 'Client authentication failed.')`.
     La cause n'est ni dans l'exception ni dans son message (DEC-22). Le handler ne lit pas l'horloge et ne compte
     rien : T04 l'ajoute.
  6. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  7. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les cinq tests passent et `make ci` est vert.

### T04 — Bloquer un couple au dixième échec

- Status: done
- Implements: CON-03 (ligne 1 de la décision, les effets d'un échec sur le compteur, le log `warning`, l'instant lu une fois), INV-16 (« si leur couple n'est pas bloqué »), INV-24, INV-25, INV-26, INV-27, INV-28, INV-29, INV-30 (niveau `warning`), SC-24 (sur le cas d'usage), SC-25, SC-26, SC-27 (sur le cas d'usage), SC-28, DEC-04 (le blocage avant la lecture du client), DEC-08, DEC-09, DEC-10 (le même refus)
- Files: modify `src/Core/Application/Clients/AuthenticateClientHandler.php`,
  `src/Core/Application/Clients/AuthenticationFailureCause.php`,
  `tests/Core/Application/Clients/AuthenticateClientHandlerTest.php`,
  `tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounter.php`
- Read first:
  - `doc/specs/token-endpoint/spec.md`, CON-03, CON-04, INV-24 à INV-30, DEC-04, DEC-08, DEC-09, DEC-10, et SC-24
    à SC-28.
  - `src/Core/Application/Clients/AuthenticateClientHandler.php` et son test — ce que cette tâche étend.
  - `src/Core/Domain/Clients/AuthenticationFailureCounterInterface.php` et
    `tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounter.php` — le port et son double.
  - `src/Core/Application/Clients/DisableClientHandler.php:15-23` — un handler qui lit l'horloge.
  - `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStore.php:13` et `:72-76` — un double qui se compte.
  - « Test strategy » de ce plan.
- Test first: `tests/Core/Application/Clients/AuthenticateClientHandlerTest.php`, en plus. La fabrique du handler des
  tests existants reçoit le double des compteurs et l'horloge : leurs attentes ne changent pas. « Un échec du
  couple » est une authentification de C avec le secret `<autre>`, depuis `192.0.2.1`. `t` vaut `T0`.
  - SC-24, sur le cas d'usage, les cinq lignes, par un fournisseur : dix authentifications à `t` (C avec
    `<autre>` ; un `client_id` neuf avec `<s>` ; C désactivé avec `<s>` ; C sans secret ; P avec `<s>`), chacune
    refusée avec un log `Level::Notice`. Les logs vidés, une onzième, la même, à `t + 299` : refus de `reason`
    `client_authentication_failed`, exactement un log, `Level::Warning`, de contexte
    `['cause' => 'throttled', 'client_id' => <le client_id présenté>, 'ip_address' => '192.0.2.1']`, et le double
    garde dix échecs pour le couple. `it_should_block_a_couple_at_the_tenth_failure_whatever_the_cause`.
  - SC-24, dernier paragraphe : dix échecs du couple à `t`, puis C présente `<s>` à `t + 299` : refus, un log
    `Level::Warning` de cause `throttled`. `it_should_refuse_the_right_secret_while_the_couple_is_blocked`.
  - INV-25 : neuf échecs du couple à `t`, puis C présente `<s>` à `t` : il est identifié.
    `it_should_not_block_a_couple_before_the_tenth_failure`.
  - SC-25 : dix échecs du couple à `t` ; C présente `<s>` à `t + 300` : identifié. Puis un échec du couple à
    `t + 300` et C présente `<s>` à `t + 301` : identifié, et le double garde un échec pour le couple.
    `it_should_identify_the_client_again_once_the_window_is_over`.
  - SC-26, les deux lignes, par un fournisseur : dix échecs pour `<C>` depuis `192.0.2.1` ; C depuis `192.0.2.2`,
    puis un autre client confidentiel C2 depuis `192.0.2.1`, présentent leur secret : identifiés.
    `it_should_not_block_another_couple`.
  - SC-27, sur le cas d'usage, par le fournisseur de trois lignes de `it_should_log_no_client_id_that_is_not_well_formed` :
    onze authentifications avec le secret `x`. Chacune est refusée avec un log `Level::Notice` de cause
    `unknown_client` et de `client_id` `null`, et `assertCount(0, $failures)`.
    `it_should_never_count_a_client_id_that_is_not_well_formed`.
  - SC-28 : neuf échecs du couple à `t` ; C présente `<s>` à `t + 1` : identifié, et le double garde neuf échecs.
    Un dixième échec à `t + 2`, puis C présente `<s>` à `t + 3` : refus, log `Level::Warning` de cause `throttled`.
    `it_should_not_change_the_counter_on_a_success`.
  - INV-27 : sans aucun échec, C présente `<s>` et P ne présente rien : `assertCount(0, $failures)`.
    `it_should_create_no_counter_on_a_success`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Clients/AuthenticateClientHandlerTest.php`. Expected:
     fail, le handler n'a pas ces arguments et ne bloque rien.
  2. `InMemoryAuthenticationFailureCounter` : implémenter `\Countable` (`count()` rend le nombre de couples qui ont
     un compteur) et ajouter `public function failures(string $clientId, string $ipAddress): int`, qui rend le
     nombre d'échecs du compteur du couple, `0` sans compteur. Les tests de cette tâche les lisent.
  3. `AuthenticationFailureCause` : ajouter `case Throttled = 'throttled';`.
  4. `AuthenticateClientHandler` : le constructeur devient
     `__construct(private ClientStoreInterface $clients, private AuthenticationFailureCounterInterface $failures, private ClockInterface $clock, private LoggerInterface $logger)`.
     L'instant courant, `$this->clock->now()->getTimestamp()`, est lu une seule fois par appel. Dans cet ordre :
     - si `ClientId::isWellFormed($command->clientId)` et
       `$this->failures->isBlocked($command->clientId, $command->ipAddress, $now)` : échec de cause `throttled`,
       sans chercher le client, sans appeler `ClientSecret::verify`, sans noter d'échec. Son log est
       `$this->logger->warning('Client authentication throttled', [...])`, avec le même contexte à trois clés ;
     - sinon, la décision de T03. Sur un échec, avant le log `notice` : si le `client_id` est bien formé,
       `$this->failures->recordFailure($command->clientId, $command->ipAddress, $now)`. Un `client_id` qui n'est pas
       bien formé n'atteint jamais le port ;
     - un succès n'appelle pas `recordFailure`.

     Le refus est la même `ClientRefusedException` dans tous les cas.
  5. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  6. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les tests de `AuthenticateClientHandlerTest`, anciens et nouveaux, passent, la suite de contrat du
  double passe toujours, et `make ci` est vert.

### T05 — L'exception d'erreur OAuth et son écouteur

- Status: done
- Implements: CON-01 (la forme de la réponse : statut, `Content-Type`, `Cache-Control`, défi, corps), INV-19 (le statut et le défi d'un `invalid_client`), INV-22, INV-46, SC-35, DEC-05, DEC-13 (`no-store`), DEC-14 (l'écouteur), DEC-21, DEC-25, DEC-27
- Files: create `src/UserInterface/Http/OAuthErrorException.php`, `src/UserInterface/Http/OAuthErrorListener.php`,
  `tests/UserInterface/Http/OAuthErrorListenerTest.php`
- Read first:
  - `doc/specs/token-endpoint/spec.md`, CON-01 (« Réponse »), INV-19, INV-22, INV-46, DEC-05, DEC-13, DEC-14,
    DEC-21, DEC-27, la section 6 (« L'exception d'erreur OAuth », « L'écouteur ») et SC-35.
  - `src/Core/Application/Clients/ClientRefusedException.php` — la forme d'une exception du dépôt.
  - `vendor/symfony/http-kernel/Event/ExceptionEvent.php` — `getThrowable`, `setResponse`, `getResponse`.
  - « Constats d'essai du plan », E4.
- Test first: `tests/UserInterface/Http/OAuthErrorListenerTest.php`, un `KernelTestCase`. L'événement se construit
  par `new ExceptionEvent(self::bootKernel(), new Request(), HttpKernelInterface::MAIN_REQUEST, $exception)`, et
  l'écouteur s'appelle par `(new OAuthErrorListener())($event)`. La réponse est `$event->getResponse()`.
  - CON-01, par un fournisseur de cinq lignes : la réponse a le statut de la ligne, `Content-Type` égal à
    `application/json`, `no-store` parmi les directives de `Cache-Control`, le corps égal octet pour octet à
    `{"error":"<error>","error_description":"<description>"}`, et l'en-tête `WWW-Authenticate` de la ligne.
    `it_should_render_an_oauth_error_as_a_json_object_that_is_never_stored`.

    | Exception | Statut | `error` | `error_description` | `WWW-Authenticate` |
    |---|---|---|---|---|
    | `OAuthErrorException::invalidRequest('The grant_type parameter is missing.')` | 400 | `invalid_request` | `The grant_type parameter is missing.` | absent |
    | `OAuthErrorException::invalidRequest('The content type is not application/x-www-form-urlencoded.')` | 400 | `invalid_request` | `The content type is not application/x-www-form-urlencoded.`, avec ses `/` tels quels, sans `\` devant | absent |
    | `OAuthErrorException::invalidClient('Client authentication failed.', false)` | 400 | `invalid_client` | `Client authentication failed.` | absent |
    | `OAuthErrorException::invalidClient('Client authentication failed.', true)` | 401 | `invalid_client` | `Client authentication failed.` | `Basic realm="clients"` |
    | `OAuthErrorException::unsupportedGrantType()` | 400 | `unsupported_grant_type` | `The grant type is not supported.` | absent |

  - SC-35 : avec `new \RuntimeException('boom')`, `$event->getResponse()` est `null`.
    `it_should_leave_any_other_exception_without_a_response`.
- Steps:
  1. Write the tests. Run `make test R=tests/UserInterface/Http/OAuthErrorListenerTest.php`. Expected: fail, les
     deux classes n'existent pas.
  2. `final class OAuthErrorException extends \RuntimeException`, namespace `App\UserInterface\Http`. Constructeur
     privé : `public readonly string $error`, `string $description` passé au parent, `public readonly int $status`,
     `public readonly bool $challenge`. Trois fabriques statiques, et rien d'autre :
     - `invalidRequest(string $description): self` : `invalid_request`, `400`, sans défi ;
     - `invalidClient(string $description, bool $authorizationHeaderPresent): self` : `invalid_client` ; `401` avec
       le défi si `$authorizationHeaderPresent`, `400` sans défi sinon ;
     - `unsupportedGrantType(): self` : `unsupported_grant_type`, `The grant type is not supported.`, `400`, sans
       défi.
  3. `final readonly class OAuthErrorListener`, attribut `#[AsEventListener]` sur la classe, sans argument,
     `public function __invoke(ExceptionEvent $event): void`. Si `$event->getThrowable()` n'est pas une
     `OAuthErrorException`, il ne fait rien. Sinon il pose
     `new JsonResponse(['error' => $error->error, 'error_description' => $error->getMessage()], $error->status, $headers)`,
     où `$headers` porte `'Cache-Control' => 'no-store'`, et `'WWW-Authenticate' => 'Basic realm="clients"'` quand
     `$error->challenge` est vrai. Avant de poser la réponse, `$response->setEncodingOptions(\JSON_UNESCAPED_SLASHES)` :
     par défaut, `JsonResponse` écrit `\/` pour `/` (`vendor/symfony/http-foundation/JsonResponse.php:32`), et le
     corps ne serait plus celui du CON-01. Aucun membre `error_uri`, aucun log.
  4. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  5. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les deux tests passent et `make ci` est vert.

### T06 — La route `POST /token` et la lecture du corps

- Status: done
- Implements: CON-01 (la route, les cas 1, 2, 3, 8, 9, 10, 11 et 12, la description OpenAPI), CON-02 (la lecture du corps ; les trois premiers champs de la requête lue), INV-01, INV-02, INV-03, INV-04, INV-05, INV-06, INV-07, INV-08, INV-09, INV-11 (« un `client_secret` sans `client_id` »), INV-12 (« ni `client_id` ni `client_secret` », et un en-tête qui n'est pas Basic), INV-17, INV-18 (par le corps), INV-19 (`400` sans en-tête), INV-20, INV-21, INV-22, INV-30 (par HTTP), INV-33 (un succès), INV-43, INV-44, SC-01, SC-03, SC-04, SC-06, SC-07, SC-08, SC-09, SC-10, SC-11, SC-12, SC-13, SC-14 (la ligne du corps), SC-17, SC-19 (quatrième ligne), SC-21, SC-22, SC-23, DEC-03, DEC-04, DEC-06, DEC-13, DEC-14, DEC-15, DEC-16, DEC-17, DEC-18 (un autre schéma), DEC-19 (sans en-tête Basic), DEC-23, DEC-24
- Files: create `src/UserInterface/Http/TokenRequest.php`, `src/UserInterface/Http/TokenRequestResolver.php`,
  `src/UserInterface/Http/IssueTokenController.php`, `tests/UserInterface/Http/IssueTokenControllerTest.php`,
  `tests/UserInterface/Http/TokenRequestResolverTest.php` ; modify `config/packages/nelmio_api_doc.php`,
  `openapi.yaml` (par `make openapi`)
- Read first:
  - `doc/specs/token-endpoint/spec.md`, CON-01, CON-02 (« Lecture du corps »), INV-01 à INV-08, INV-17 à INV-22,
    DEC-14 à DEC-19, la section 6, et les scénarios cités plus haut.
  - `src/UserInterface/Http/GetJwkSetController.php` — le modèle du contrôleur et de ses attributs `OA\`.
  - `src/UserInterface/Http/OAuthErrorException.php`, `OAuthErrorListener.php` — les erreurs à lever.
  - `src/Core/Application/Clients/AuthenticateClientCommand.php`, `AuthenticateClientHandler.php`,
    `ClientRefusedException.php` — le cas d'usage que le contrôleur appelle.
  - `vendor/symfony/http-kernel/Controller/ValueResolverInterface.php`,
    `vendor/symfony/http-kernel/ControllerMetadata/ArgumentMetadata.php:31-48` — le résolveur et son argument.
  - `tests/UserInterface/Http/GetJwkSetControllerTest.php:166-189`, `tests/UserInterface/ClientSecretsTest.php:106-119`
    — le client HTTP, les commandes, la lecture d'une sortie.
  - `config/packages/nelmio_api_doc.php:19-22`.
  - « Constats d'essai du plan », E3 à E7, E9 à E11, et « Test strategy », « Tests HTTP ».
  - `doc/specs/token-endpoint/spec.md`, INV-09, DEC-17, SC-12 et SC-13, pour le type de contenu et l'UTF-8.
- Test first:
  - `tests/UserInterface/Http/TokenRequestResolverTest.php`, un `TestCase`. La requête se construit par
    `Request::create('/token', 'POST', content: $body)`, et la lecture s'appelle par
    `[...(new TokenRequestResolver())->resolve($request, new ArgumentMetadata('tokenRequest', TokenRequest::class, false, false, null))]`.
    - CON-02 : le corps `grant_type=a%3Db=c&&client_id=x+y&foo&client_secret=p%2Bq` donne une seule requête lue,
      de `grantType` `a=b=c`, de `clientId` `x y` et de `clientSecret` `p+q`.
      `it_should_read_the_parameters_of_the_body`.
    - CON-02 : sans `client_secret`, puis avec `client_secret=`, le `clientSecret` est `null`.
      `it_should_read_a_client_secret_without_a_value_as_absent`.
    - Section 6 : avec `new ArgumentMetadata('request', Request::class, false, false, null)`, la lecture rend
      `[]`, même pour un corps qui serait refusé. `it_should_resolve_nothing_for_an_argument_of_another_type`.
    - SC-12, « aucun en-tête Content-Type » : `Request::create('/token', 'POST', content: 'grant_type=a&client_id=x')`,
      puis `$request->headers->remove('Content-Type')`. La lecture lève une `OAuthErrorException`, capturée par un
      `try`/`catch` du test, de `error` `invalid_request`, de message
      `The content type is not application/x-www-form-urlencoded.`, de `status` `400` et de `challenge` `false`.
      Le client HTTP des tests pose toujours cet en-tête (E7) : cette ligne du SC-12 ne se teste que sur le
      résolveur. `it_should_refuse_a_request_without_a_content_type`.
  - `tests/UserInterface/Http/IssueTokenControllerTest.php`, selon « Tests HTTP ». C, P et `<autre>` : un client
    confidentiel de secret `<s>`, un client public, un secret neuf (`Base64Url::encode(random_bytes(32))`).
    - SC-01 : le corps `grant_type=client_credentials&client_id=<C>&client_secret=<s>` reçoit le cas 12,
      `assertOAuthError(400, 'unsupported_grant_type', 'The grant type is not supported.')`, et aucun log du canal
      `app`. `it_should_refuse_the_grant_of_a_confidential_client_that_presents_its_secret_in_the_body`.
    - SC-03 : `grant_type=refresh_token&client_id=<P>` reçoit le cas 12.
      `it_should_refuse_the_grant_of_a_public_client_that_presents_its_client_id`.
    - SC-04, les neuf lignes, dans un seul test qui envoie les neuf requêtes : les situations, les corps, les
      causes et les `client_id` du log sont ceux du tableau du SC-04, à la lettre ; chaque situation crée ses
      clients. Chaque réponse est la réponse commune en `400` ; les en-têtes de chaque réponse, sans `date`
      (`$response->headers->all()`), sont égaux à ceux de la première ; chaque requête écrit exactement un log du
      canal `app`, `Level::Notice`, de contexte
      `['cause' => <cause>, 'client_id' => <client_id du log>, 'ip_address' => '127.0.0.1']`.
      `it_should_answer_every_failed_authentication_by_the_body_alike_and_log_its_cause`.
    - CON-03, l'adresse absente : avec `server: ['REMOTE_ADDR' => null]`, C et `<autre>` : la réponse commune, et
      le log a `'ip_address' => ''`. `it_should_authenticate_with_an_empty_ip_address_when_none_is_reported`.
    - CON-03, l'adresse : avec `server: ['REMOTE_ADDR' => '192.0.2.7']`, C et `<autre>` : le log a
      `'ip_address' => '192.0.2.7'`. `it_should_authenticate_with_the_ip_address_of_the_request`.
    - SC-06, les trois lignes, par un fournisseur : le cas 9,
      `assertOAuthError(400, 'invalid_request', 'The grant_type parameter is missing.')`.
      `it_should_refuse_a_request_without_a_grant_type`.
    - SC-07, les quatre lignes, par un fournisseur : le cas 2,
      `assertOAuthError(400, 'invalid_request', 'A parameter is repeated.')`.
      `it_should_refuse_a_request_that_repeats_a_known_parameter`. Le fournisseur a quatre lignes de plus, une par
      paramètre connu que le SC-07 ne répète pas : `client_id=<C>&client_id=<C>`, `code=x&code=y`,
      `code_verifier=x&code_verifier=y` et `refresh_token=x&refresh_token=y`, chacune après
      `grant_type=a&client_id=<C>&client_secret=<s>` (la première sans le `client_id` de tête).
    - SC-08, les trois lignes, par un fournisseur : les deux premières reçoivent le cas 12, la troisième le cas 10.
      `it_should_ignore_an_unknown_parameter`.
    - SC-09 : `grant_type=a&client_id=<C>&client_secret=` reçoit la réponse commune, et le log a la cause
      `missing_secret`. `it_should_treat_a_client_secret_without_a_value_as_absent`.
    - SC-10 : `Grant_Type=a&client_id=<C>&client_secret=<s>` reçoit le cas 9.
      `it_should_compare_parameter_names_case_sensitively`.
    - SC-11 : `POST /token?client_id=<C>&client_secret=<s>` avec le corps `grant_type=a` reçoit le cas 10,
      `assertOAuthError(400, 'invalid_client', 'No client authentication is included.')`.
      `it_should_never_read_credentials_in_the_url`.
    - SC-14, la ligne du corps : un client D écrit dans le stockage par
      `(new DbalClientStore($connection))->add(new Client(<tirage neuf>, 'Annex B', AuthenticationMethod::ClientSecret, hash('sha256', "\x20\x25\x26\x2B\xC2\xA3\xE2\x82\xAC"), self::T0, null))`,
      où `$connection` est `self::getContainer()->get(\Doctrine\DBAL\Connection::class)`.
      Le corps `grant_type=a&client_id=<D>&client_secret=+%25%26%2B%C2%A3%E2%82%AC` reçoit le cas 12.
      `it_should_decode_the_form_encoding_example_of_the_draft_in_the_body`.
    - SC-17, les quatre lignes, par un fournisseur (`Bearer xyz`, `Basicxyz`, `Basic` suivi d'une tabulation puis
      de `base64_encode('<C>:<s>')`, la valeur vide), avec le corps `grant_type=a&client_id=<C>&client_secret=<s>` :
      le cas 4, `assertOAuthError(401, 'invalid_client', 'The authentication scheme is not supported.')`.
      `it_should_refuse_an_authentication_scheme_other_than_basic`.
    - La garde de cette tâche : un en-tête Basic de C et de `<s>`, avec le corps `grant_type=a`, reçoit aussi le
      cas 4. `it_should_refuse_the_basic_scheme_until_it_is_read`. T08 supprime ce test.
    - SC-19, quatrième ligne, et l'ordre des cas 8 et 9, par un fournisseur de deux lignes :
      `grant_type=a&client_secret=<s>` et `client_secret=<s>` reçoivent le cas 8,
      `assertOAuthError(400, 'invalid_request', 'The client_secret parameter requires the client_id parameter.')`.
      `it_should_refuse_a_client_secret_without_a_client_id`.
    - SC-21 : `grant_type=a` reçoit le cas 10. `it_should_refuse_a_request_that_presents_no_client_id`.
    - SC-22 : `GET /token?grant_type=a` reçoit `405`, et l'en-tête `Allow` vaut `POST`.
      `it_should_refuse_another_method_than_post`.
    - SC-23, les deux lignes, par un fournisseur : `grant_type=a&client_id=<C>&client_secret=<autre>` reçoit
      `invalid_client`, et `client_id=<C>&client_secret=<autre>` reçoit `invalid_request`.
      `it_should_never_tell_an_unidentified_client_that_the_grant_is_unsupported`.
    - SC-12, par un fournisseur de six lignes, avec le corps `grant_type=a&client_id=<C>&client_secret=<s>` et
      `server: ['CONTENT_TYPE' => <type>]`. Le cas 1 :
      `assertOAuthError(400, 'invalid_request', 'The content type is not application/x-www-form-urlencoded.')`.
      `it_should_require_the_form_content_type`.

      | `CONTENT_TYPE` | Réponse |
      |---|---|
      | `application/json` | le cas 1 |
      | `multipart/form-data; boundary=x` | le cas 1 |
      | la chaîne vide | le cas 1 |
      | `application/x-www-form-urlencoded; charset=UTF-8` | le cas 12 |
      | `APPLICATION/X-WWW-FORM-URLENCODED` | le cas 12 |
      | `application/x-www-form-urlencoded ; charset=UTF-8` | le cas 12 |

    - DEC-17, le type de média entouré d'une tabulation : `"\tapplication/x-www-form-urlencoded\t; charset=UTF-8"`
      reçoit le cas 12. `it_should_ignore_the_blanks_around_the_media_type`.
    - SC-13, les trois lignes, par un fournisseur : les deux premières reçoivent le cas 3,
      `assertOAuthError(400, 'invalid_request', 'A parameter value is not valid UTF-8.')`, la troisième le cas 12.
      `it_should_refuse_a_known_parameter_value_that_is_not_utf_8`. Le fournisseur a deux lignes de plus :
      `grant_type=a&client_id=<C>&client_secret=%FF` reçoit le cas 3, et
      `grant_type=a&grant_type=%FF&client_id=<C>&client_secret=<s>` reçoit le cas 2 (l'ordre des cas 2 et 3).
    - L'ordre des cas 1 et 2, et INV-33 : `CONTENT_TYPE` `application/json` et le corps
      `grant_type=a&grant_type=a&client_id=<C>&client_secret=<autre>` reçoivent le cas 1, sans log du canal `app`.
      `it_should_check_the_content_type_before_the_parameters`.
    - Constraints, « un refus n'est jamais un `error` » (spec, section 4.1) : après une requête qui reçoit la
      réponse commune et une qui reçoit le cas 9, le canal `request` n'a aucun log de niveau `Level::Error` ou plus.
      `it_should_log_no_error_of_the_framework_for_an_oauth_error`.
- Steps:
  1. Write the tests. Run `make test R=tests/UserInterface/Http/TokenRequestResolverTest.php` puis
     `make test R=tests/UserInterface/Http/IssueTokenControllerTest.php`. Expected: fail, les classes n'existent pas
     et la route répond `404`.
  2. `final readonly class TokenRequest`, namespace `App\UserInterface\Http` : `public string $grantType`,
     `public string $clientId`, `#[\SensitiveParameter] public ?string $clientSecret`, dans cet ordre. Le quatrième
     champ du CON-02 arrive avec T08.
  3. `final readonly class TokenRequestResolver implements ValueResolverInterface`, avec `@return iterable<TokenRequest>`
     sur `resolve` (E3). Si `$argument->getType()` n'est pas `TokenRequest::class`, il rend `[]`. Sinon, dans cet
     ordre :
     1. le type de média est ce qui précède le premier `;` de l'en-tête `Content-Type`
        (`$request->headers->get('Content-Type')`, la chaîne vide s'il est absent), sans ses espaces ni tabulations
        de début et de fin. S'il n'est pas `application/x-www-form-urlencoded`, comparé sans tenir compte de la
        casse : `OAuthErrorException::invalidRequest('The content type is not application/x-www-form-urlencoded.')`.
        `Request::getContentTypeFormat()` ne s'utilise pas : il confond ce type avec `multipart/form-data` ;
     2. le corps, `$request->getContent()`, se coupe sur chaque `&` ; un morceau vide est ignoré ;
     3. dans un morceau, le nom est ce qui précède le premier `=`, la valeur ce qui le suit ; sans `=`, la valeur
        est vide. Le nom et la valeur passent chacun par `urldecode` ;
     4. un nom décodé qui n'est pas, par une comparaison stricte, l'un de `grant_type`, `client_id`,
        `client_secret`, `code`, `code_verifier`, `refresh_token`, `scope` est ignoré, avec sa valeur ;
     5. si un nom connu a plus d'une occurrence, avec ou sans valeur :
        `OAuthErrorException::invalidRequest('A parameter is repeated.')` ;
     6. si la valeur décodée d'un paramètre connu n'est pas de l'UTF-8 valide
        (`mb_check_encoding($valeur, 'UTF-8')`) :
        `OAuthErrorException::invalidRequest('A parameter value is not valid UTF-8.')`. La valeur d'un paramètre
        inconnu n'est pas contrôlée ;
     7. un paramètre connu dont la valeur est vide est absent : toutes les étapes suivantes, et celles que T08
        ajoute, lisent « présent » et « absent » après cette règle ;
     8. la garde : si `$request->headers->has('Authorization')` :
        `OAuthErrorException::invalidClient('The authentication scheme is not supported.', true)` ;
     9. `client_secret` présent et `client_id` absent :
        `OAuthErrorException::invalidRequest('The client_secret parameter requires the client_id parameter.')` ;
     10. `grant_type` absent : `OAuthErrorException::invalidRequest('The grant_type parameter is missing.')` ;
     11. `client_id` absent : `OAuthErrorException::invalidClient('No client authentication is included.', false)` ;
     12. sinon `[new TokenRequest(<grant_type>, <client_id>, <client_secret ou null>)]`.

     Il ne lit ni `$request->request`, ni `$request->query`, ni `$_POST`.
  4. `final readonly class IssueTokenController`, construit avec `AuthenticateClientHandler`.
     `#[Route('/token', methods: ['POST'])]`,
     `public function __invoke(TokenRequest $tokenRequest, Request $request): never` (E11). Il appelle le handler
     avec `new AuthenticateClientCommand($tokenRequest->clientId, $tokenRequest->clientSecret, $request->getClientIp() ?? '')`.
     Sur `ClientRefusedException`, il lève
     `OAuthErrorException::invalidClient('Client authentication failed.', false)` ; sinon
     `OAuthErrorException::unsupportedGrantType()`. Il ne lit pas le résultat du handler, ni `grantType`, et ne rend
     aucune réponse.
  5. Les attributs `OA\` du contrôleur, à la lettre (E10). `OA` est `OpenApi\Attributes`, et `Response` est
     `Symfony\Component\HttpFoundation\Response`, comme dans `GetJwkSetController.php:9-10` :

     ```php
     #[OA\Post(
         description: 'Token endpoint of OAuth 2.1. The client authenticates with its secret, in the body or with HTTP Basic; a public client only gives its client_id. No grant is supported yet: an identified client receives unsupported_grant_type. The route is public.',
         summary: 'Request a token',
         security: [],
         tags: ['Token']
     )]
     #[OA\RequestBody(
         required: true,
         content: new OA\MediaType(
             mediaType: 'application/x-www-form-urlencoded',
             schema: new OA\Schema(
                 required: ['grant_type'],
                 properties: [
                     new OA\Property(property: 'grant_type', description: 'Identifier of the grant that the client uses', type: 'string'),
                     new OA\Property(property: 'client_id', description: 'Client identifier, required without the Authorization header', type: 'string'),
                     new OA\Property(property: 'client_secret', description: 'Client secret, forbidden with the Authorization header', type: 'string'),
                 ],
                 type: 'object'
             )
         )
     )]
     #[OA\Response(
         response: Response::HTTP_BAD_REQUEST,
         description: 'The request is refused: malformed request, failed client authentication without the Authorization header, or unsupported grant',
         headers: [
             new OA\Header(header: 'Cache-Control', description: 'Contains no-store', schema: new OA\Schema(type: 'string')),
         ],
         content: new OA\MediaType(
             mediaType: 'application/json',
             schema: new OA\Schema(
                 required: ['error', 'error_description'],
                 properties: [
                     new OA\Property(property: 'error', description: 'Error code', type: 'string', enum: ['invalid_request', 'invalid_client', 'unsupported_grant_type']),
                     new OA\Property(property: 'error_description', description: 'Human-readable cause, in ASCII', type: 'string'),
                 ],
                 type: 'object'
             )
         )
     )]
     #[OA\Response(
         response: Response::HTTP_UNAUTHORIZED,
         description: 'Client authentication failed, and the request carried an Authorization header',
         headers: [
             new OA\Header(header: 'Cache-Control', description: 'Contains no-store', schema: new OA\Schema(type: 'string')),
             new OA\Header(header: 'WWW-Authenticate', description: 'The challenge: Basic realm="clients"', schema: new OA\Schema(type: 'string')),
         ],
         content: new OA\MediaType(
             mediaType: 'application/json',
             schema: new OA\Schema(
                 required: ['error', 'error_description'],
                 properties: [
                     new OA\Property(property: 'error', description: 'Error code', type: 'string', enum: ['invalid_client']),
                     new OA\Property(property: 'error_description', description: 'Human-readable cause, in ASCII', type: 'string'),
                 ],
                 type: 'object'
             )
         )
     )]
     ```

  6. `config/packages/nelmio_api_doc.php` : ajouter `['name' => 'Token', 'description' => 'Token endpoint.']` après
     le tag `Keys`. Run `make openapi`. Ne jamais éditer `openapi.yaml` à la main.
  7. Run `make test`. Expected: pass. Run `make ci`. Expected: pass. `make openapi-lint` rend un seul
     avertissement, `operation-2xx-response` sur `#/paths/~1token/post/responses`, et ne l'ignore par aucune
     entrée : la route ne répond aucun `2xx` dans cette feature (E10). Tout autre avertissement se corrige dans les
     attributs.
  8. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les tests des deux fichiers passent, `openapi.yaml` décrit `POST /token`, et `make ci` est vert.

### T08 — L'en-tête HTTP Basic

- Status: done
- Implements: CON-01 (cas 4 à 7, et le `401` du cas 11), CON-02 (la lecture de l'en-tête `Authorization`, le champ « en-tête `Authorization` présent »), INV-06 et INV-08 (avec un en-tête Basic), INV-10, INV-11, INV-12 (un en-tête Basic illisible), INV-16 (par Basic), INV-18 (par Basic), INV-19 (`401` avec un en-tête), SC-02, SC-05, SC-14 (la ligne de l'en-tête), SC-15, SC-16, SC-18, SC-19, SC-20, SC-33, DEC-01, DEC-02, DEC-05, DEC-18, DEC-19, DEC-21
- Files: modify `src/UserInterface/Http/TokenRequest.php`, `src/UserInterface/Http/TokenRequestResolver.php`,
  `src/UserInterface/Http/IssueTokenController.php`, `tests/UserInterface/Http/IssueTokenControllerTest.php`,
  `tests/UserInterface/Http/TokenRequestResolverTest.php`
- Read first:
  - `doc/specs/token-endpoint/spec.md`, CON-01 (cas 4 à 7 et 11), CON-02 (« Lecture de l'en-tête `Authorization` »,
    « illisible »), INV-10 à INV-12, INV-18, INV-19, DEC-01, DEC-05, DEC-18, DEC-19, les « Comportements mesurés »
    de la section 4.1, et SC-02, SC-05, SC-14 à SC-20, SC-33.
  - `src/UserInterface/Http/TokenRequestResolver.php`, `TokenRequest.php`, `IssueTokenController.php` et leurs tests.
  - « Constats d'essai du plan », E8 et E9, et « Test strategy », « Tests HTTP ».
- Test first:
  - `tests/UserInterface/Http/TokenRequestResolverTest.php`, en plus. La requête se construit par
    `Request::create('/token', 'POST', server: ['HTTP_AUTHORIZATION' => $enTête], content: $corps)`.
    - SC-15 : l'en-tête `Basic czZCaGRSa3F0Mzo3RmpmcDBaQnIxS3REUmJuZlZkbUl3` et le corps
      `grant_type=refresh_token&refresh_token=tGzv3JOkF0XG5Qx2TlKWIA` donnent une requête lue de `clientId`
      `s6BhdRkqt3`, de `clientSecret` `7Fjfp0ZBr1KtDRbnfVdmIw`, de `grantType` `refresh_token` et de
      `hasAuthorizationHeader` `true`. `it_should_read_the_basic_example_of_the_draft`.
    - SC-16, les quatre lignes, par un fournisseur, avec le corps `grant_type=a` :
      `it_should_read_the_variants_of_the_basic_header`.

      | En-tête | `clientId` | `clientSecret` |
      |---|---|---|
      | `'basic ' . base64_encode('abc:def')` | `abc` | `def` |
      | `'BASIC   ' . base64_encode('abc:def')`, trois espaces | `abc` | `def` |
      | `'Basic ' . base64_encode('a:b:c')` | `a` | `b:c` |
      | `'Basic ' . base64_encode('a%3Ab:p+q')` | `a:b` | `p q` |

    - CON-02 : sans en-tête `Authorization`, le corps `grant_type=a&client_id=x` donne `hasAuthorizationHeader`
      `false`. `it_should_tell_that_the_request_carries_no_authorization_header`.
    - `it_should_read_the_parameters_of_the_body` (T06) vérifie aussi `hasAuthorizationHeader` `false`.
  - `tests/UserInterface/Http/IssueTokenControllerTest.php`, en plus, et en supprimant
    `it_should_refuse_the_basic_scheme_until_it_is_read`. C de secret `<s>`, P public.
    - SC-02 : l'en-tête Basic de `<C>` et `<s>` et le corps `grant_type=authorization_code` reçoivent le cas 12.
      `it_should_refuse_the_grant_of_a_confidential_client_that_presents_its_secret_by_basic`.
    - SC-05, les quatre lignes, dans un seul test qui envoie les quatre requêtes, avec le corps `grant_type=a` :
      chaque réponse est la réponse commune en `401`, `assertOAuthError(401, 'invalid_client', 'Client authentication failed.')`,
      et ses en-têtes, sans `date`, sont égaux à ceux de la première.
      `it_should_answer_every_failed_authentication_by_basic_alike_with_a_challenge`.
    - SC-14, la ligne de l'en-tête : un client D écrit dans le stockage par
      `(new DbalClientStore($connection))->add(new Client(<tirage neuf>, 'Annex B', AuthenticationMethod::ClientSecret, hash('sha256', "\x20\x25\x26\x2B\xC2\xA3\xE2\x82\xAC"), self::T0, null))`,
      où `$connection` est `self::getContainer()->get(\Doctrine\DBAL\Connection::class)` ; l'en-tête `'Basic ' . base64_encode('<D>:+%25%26%2B%C2%A3%E2%82%AC')` et le corps
      `grant_type=a` reçoivent le cas 12.
      `it_should_decode_the_form_encoding_example_of_the_draft_in_the_basic_header`.
    - SC-18, les huit lignes, par un fournisseur, avec le corps `grant_type=a` : le cas 5,
      `assertOAuthError(401, 'invalid_client', 'The Authorization header is malformed.')`.
      `it_should_refuse_a_basic_header_that_it_cannot_read`. Les valeurs de l'en-tête : `Basic %%%` ;
      `'Basic ' . base64_encode('abcdef')` ; `'Basic ' . base64_encode(':def')` ;
      `'Basic ' . base64_encode('abc:')` ; `'Basic ' . base64_encode('<P>:')` ; `Basic` ;
      `Basic YWJjOmRlZg==, Basic eHl6OnV2dw==` ; `'Basic ' . base64_encode('abc:%FF')`. Une neuvième ligne, pour
      l'identifiant : `'Basic ' . base64_encode('%FF:def')`.
    - SC-19, les quatre lignes, par un fournisseur : `it_should_refuse_a_double_or_incomplete_presentation`.

      | En-tête | Corps | Réponse |
      |---|---|---|
      | Basic de `<C>` et `<s>` | `grant_type=a&client_secret=<s>` | le cas 6, `assertOAuthError(400, 'invalid_request', 'More than one client authentication is included.')` |
      | Basic de `<C>` et `<s>` | `grant_type=a&client_id=<P>` | le cas 7, `assertOAuthError(400, 'invalid_request', 'The client_id parameter does not match the Authorization header.')` |
      | `'Basic ' . base64_encode('a+b:<s>')` | `grant_type=a&client_id=a%20b` | la réponse commune en `401` |
      | aucun | `grant_type=a&client_secret=<s>` | le cas 8 |

    - SC-20 : l'en-tête Basic de `<C>` et `<s>` et le corps `grant_type=a&client_id=<C>` reçoivent le cas 12.
      `it_should_accept_the_same_client_id_in_the_basic_header_and_in_the_body`.
    - INV-06 avec un en-tête Basic, par un fournisseur de deux lignes : l'en-tête Basic de `<C>` et `<s>`, avec le
      corps `grant_type=a&client_secret=`, puis avec `grant_type=a&client_id=`, reçoit le cas 12.
      `it_should_treat_a_body_parameter_without_a_value_as_absent_with_a_basic_header`.
    - INV-08 avec un en-tête Basic, par un fournisseur de deux lignes : l'en-tête Basic de `<C>` et `<s>`, avec un
      corps vide, puis avec `client_id=<C>`, reçoit le cas 9.
      `it_should_require_a_grant_type_with_a_basic_header`.
    - SC-33, les cinq lignes, par un fournisseur, à la lettre du tableau du SC-33 :
      `it_should_answer_by_the_first_case_that_applies`.
- Steps:
  1. Write the tests, and delete `it_should_refuse_the_basic_scheme_until_it_is_read`. Run
     `make test R=tests/UserInterface/Http/TokenRequestResolverTest.php` puis
     `make test R=tests/UserInterface/Http/IssueTokenControllerTest.php`. Expected: fail, `hasAuthorizationHeader`
     n'existe pas et tout en-tête Basic reçoit le cas 4. Passent déjà, par le code de T06 : la quatrième
     ligne du SC-19 et la première, la troisième et la cinquième du SC-33.
  2. `TokenRequest` : ajouter `public bool $hasAuthorizationHeader`, en quatrième.
  3. `TokenRequestResolver` : la garde de T06 (son étape 3.8) disparaît. À sa place, donc après la règle du
     paramètre sans valeur (étape 3.7 de T06 : un `client_secret` ou un `client_id` vide dans le corps est absent,
     avec ou sans en-tête), si `$request->headers->has('Authorization')` :
     1. le schéma est ce qui précède le premier espace de `$request->headers->get('Authorization')`, le reste ce
        qui le suit ; sans espace, le schéma est tout l'en-tête et le reste est vide (E9). Si le schéma n'est pas
        `basic`, comparé sans tenir compte de la casse :
        `OAuthErrorException::invalidClient('The authentication scheme is not supported.', true)` ;
     2. le reste passe par `base64_decode($reste, true)`, sans `trim` (E8). L'en-tête est illisible si le résultat
        est `false`, s'il n'a pas de `:`, si l'identifiant (avant le premier `:`) ou le mot de passe (tout ce qui
        suit) est vide, ou si l'un des deux, passé par `urldecode`, n'est pas de l'UTF-8 valide. Illisible :
        `OAuthErrorException::invalidClient('The Authorization header is malformed.', true)` ;
     3. `client_secret` présent dans le corps :
        `OAuthErrorException::invalidRequest('More than one client authentication is included.')` ;
     4. `client_id` présent dans le corps et différent, par `!==`, de l'identifiant décodé :
        `OAuthErrorException::invalidRequest('The client_id parameter does not match the Authorization header.')` ;
     5. le `client_id` présenté est l'identifiant décodé, le secret présenté le mot de passe décodé.

     Sans en-tête `Authorization`, le cas 8 de T06 reste. Ensuite, avec ou sans en-tête : le cas 9, puis le
     cas 10. La requête lue porte `$request->headers->has('Authorization')` en quatrième champ. Il ne lit ni
     `PHP_AUTH_USER` ni `PHP_AUTH_PW`.
  4. `IssueTokenController` : sur `ClientRefusedException`,
     `OAuthErrorException::invalidClient('Client authentication failed.', $tokenRequest->hasAuthorizationHeader)`.
  5. Run `make test`. Expected: pass. Run `make ci`. Expected: pass. `make openapi-check` passe sans régénérer : les
     attributs `OA\` n'ont pas changé.
  6. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les tests des deux fichiers passent, `grep -c 'until_it_is_read' tests/UserInterface/Http/IssueTokenControllerTest.php`
  rend 0, et `make ci` est vert.

### T09 — Par HTTP : le blocage, les longueurs, les textes et les secrets

- Status: done
- Implements: INV-18 (une tentative bloquée), INV-23, INV-24, INV-25, INV-26, INV-30, INV-31, INV-32, INV-33 (un refus de lecture), SC-24, SC-27, SC-29, SC-30, SC-36, DEC-10, DEC-20
- Files: create `tests/UserInterface/PresentedSecretsTest.php` ; modify
  `tests/UserInterface/Http/IssueTokenControllerTest.php`
- Read first:
  - `doc/specs/token-endpoint/spec.md`, INV-23 à INV-26, INV-30 à INV-33, DEC-10, DEC-20, le tableau du CON-01, et
    SC-24, SC-27, SC-29, SC-30 et SC-36.
  - `tests/UserInterface/Http/IssueTokenControllerTest.php` — ses aides.
  - `tests/UserInterface/ClientSecretsTest.php:29-101` — le modèle du test des fuites.
  - « Test strategy », « Tests HTTP ».
- Test first: cette tâche n'écrit aucun code de `src/` : elle prouve par HTTP des comportements que T01 à T08 ont
  construits. Ses tests passent dès qu'ils sont écrits. Un test qui échoue montre un défaut d'une tâche
  précédente : s'arrêter et le signaler, sans corriger `src/` dans cette tâche.
  - `tests/UserInterface/Http/IssueTokenControllerTest.php`, en plus. L'horloge du container est le `MockClock` de
    `start()`, à `T0`. Le nombre de compteurs se lit par
    `SELECT count(*) FROM client_authentication_failure`.
    - SC-24, les cinq lignes, par un fournisseur, à la lettre de son tableau : dix requêtes à `t`, chacune la
      réponse commune ; les logs vidés, `$clock->sleep(299)`, une onzième de même corps : la réponse commune, de
      mêmes en-têtes sans `date` que la première, et exactement un log du canal `app`, `Level::Warning`, de
      contexte `['cause' => 'throttled', 'client_id' => <client_id>, 'ip_address' => '127.0.0.1']`.
      `it_should_block_a_couple_at_the_tenth_failure_with_the_common_answer`.
    - SC-24, par Basic : dix requêtes d'en-tête Basic de `<C>` et `<autre>`, corps `grant_type=a`, écrivent chacune
      un log `Level::Notice` de cause `wrong_secret` ; à `t + 299`, la onzième reçoit la réponse commune en `401`
      et écrit un log `Level::Warning` de cause `throttled`.
      `it_should_block_a_couple_at_the_tenth_failure_by_basic`.
    - SC-24, dernier paragraphe : dix requêtes de C avec `<autre>` ; à `t + 299`, le corps
      `grant_type=a&client_id=<C>&client_secret=<s>` reçoit la réponse commune, avec un log `Level::Warning` de
      cause `throttled`. `it_should_refuse_the_right_secret_of_a_blocked_couple`.
    - SC-27, les trois lignes, par un fournisseur (`abc` ; 100 000 fois `a` ; un tirage neuf suivi de `%00`), avec
      le secret `x` : onze requêtes, chacune la réponse commune et un log `Level::Notice` de contexte
      `['cause' => 'unknown_client', 'client_id' => null, 'ip_address' => '127.0.0.1']` ; à la fin, la table n'a
      aucun compteur. `it_should_never_count_a_client_id_that_is_not_well_formed`.
    - SC-27, dernier paragraphe : `grant_type=a&client_id=<C>&client_secret=` suivi de 100 000 fois `a` reçoit la
      réponse commune, et le log a la cause `wrong_secret`.
      `it_should_answer_a_long_value_by_the_answer_of_its_value`.
    - SC-30 : onze requêtes de corps `client_id=<C>&client_secret=<autre>` reçoivent le cas 9 ; aucun log du canal
      `app` ; la table n'a aucun compteur ; puis `grant_type=a&client_id=<C>&client_secret=<s>` reçoit le cas 12.
      `it_should_neither_log_nor_count_a_refusal_of_reading`.
    - SC-36, par un fournisseur de douze lignes, une requête par cas du CON-01 : `error` et `error_description`,
      lus par `json_decode`, se comparent chacun à `/\A[\x20-\x21\x23-\x5B\x5D-\x7E]+\z/`, et le couple est celui
      de la ligne du cas dans le tableau du CON-01.
      `it_should_only_use_the_characters_allowed_in_an_error`.

      | Cas | Requête |
      |---|---|
      | 1 | `CONTENT_TYPE` `application/json`, corps `grant_type=a` |
      | 2 | `grant_type=a&grant_type=a` |
      | 3 | `grant_type=%FF` |
      | 4 | en-tête `Bearer xyz`, corps `grant_type=a` |
      | 5 | en-tête `Basic %%%`, corps `grant_type=a` |
      | 6 | Basic de `<C>` et `<s>`, corps `grant_type=a&client_secret=<s>` |
      | 7 | Basic de `<C>` et `<s>`, corps `grant_type=a&client_id=<P>` |
      | 8 | `grant_type=a&client_secret=<s>` |
      | 9 | `client_id=<C>` |
      | 10 | `grant_type=a` |
      | 11 | `grant_type=a&client_id=<C>&client_secret=<autre>` |
      | 12 | `grant_type=a&client_id=<C>&client_secret=<s>` |

  - `tests/UserInterface/PresentedSecretsTest.php`, un `WebTestCase` de la même mise en place, avec en plus un
    écouteur posé par `self::getContainer()->get('event_dispatcher')->addListener(KernelEvents::EXCEPTION, …, 1000)`,
    qui garde le message de chaque exception et de chacune de ses `getPrevious()`.
    - SC-29 : C de secret `<s>`, C2 désactivé, P public. Chaque requête de la liste présente un secret neuf et
      reconnaissable, `Base64Url::encode(random_bytes(32))`, sauf les trois qui présentent `<s>`. Les valeurs
      interdites sont, pour chaque secret présenté : le secret, `base64_encode` du secret, et, pour une requête
      Basic, la valeur encodée de l'en-tête. Aucune n'apparaît dans le corps ni dans un en-tête d'une réponse
      (`(string) $response`), dans le message ni dans `print_r($record->context, true)` d'un log du canal `app` ou
      du canal `request`, ni dans un message d'exception gardé. Et pour chaque réponse, ni `error` ni
      `error_description` ne contient la valeur d'un paramètre reçu de plus de trois caractères (le `client_id`,
      le secret). `it_should_never_let_a_presented_secret_out`. Les requêtes :

      | Scénario | Requête |
      |---|---|
      | SC-01 | corps, C et `<s>` |
      | SC-02 | Basic, C et `<s>` |
      | SC-04 | corps : un `client_id` neuf ; C ; C2 ; P — chacun avec un secret neuf |
      | SC-05 | Basic : un `client_id` neuf ; C ; C2 ; P — chacun avec un secret neuf |
      | SC-06 | corps sans `grant_type`, C et un secret neuf |
      | SC-07 | `grant_type=a&client_id=<C>&client_secret=<neuf>&client_secret=<neuf>` |
      | SC-08 | `grant_type=a&client_id=<C>&client_secret=<s>&foo=1&foo=2` |
      | SC-10 | `Grant_Type=a&client_id=<C>&client_secret=<neuf>` |
      | SC-12 | `CONTENT_TYPE` `application/json`, corps avec C et un secret neuf |
      | SC-13 | `grant_type=%FF&client_id=<C>&client_secret=<neuf>` |
      | SC-14 | un client D dont l'empreinte est `hash('sha256', <neuf>)`, écrit dans le stockage : son secret dans le corps, puis par Basic |
      | SC-17 | en-tête `Bearer xyz`, corps avec C et un secret neuf |
      | SC-18 | `'Basic ' . base64_encode(':<neuf>')` |
      | SC-19 | Basic de C et d'un secret neuf, et `client_secret=<autre neuf>` dans le corps ; puis `grant_type=a&client_secret=<neuf>` sans en-tête |
      | SC-20 | Basic de C et d'un secret neuf, et `client_id=<C>` dans le corps |
      | SC-23 | `client_id=<C>&client_secret=<neuf>`, sans `grant_type` |
      | SC-24 | dix fois C avec un même secret neuf, puis une onzième, bloquée |

      Les autres scénarios du SC-01 au SC-24 qui présentent un secret (SC-03 n'en présente pas ; SC-09, SC-21 et
      SC-22 non plus) reprennent une forme de requête de ce tableau. Trois n'y sont pas. Le SC-11 : un secret dans
      l'URL n'est pas un secret présenté (spec, glossaire). Le SC-15 et le SC-16 : ils se vérifient sur le
      résolveur, qui ne rend ni réponse ni log ; leurs formes d'en-tête passent ici par les lignes SC-02 et
      SC-18.
- Steps:
  1. Write the tests. Run `make test R=tests/UserInterface/Http/IssueTokenControllerTest.php` puis
     `make test R=tests/UserInterface/PresentedSecretsTest.php`. Expected: pass. Un échec : s'arrêter et le
     signaler, avec le test, la requête et la réponse reçue.
  2. Contrôler que les tests ne passent pas à vide : dans `it_should_never_let_a_presented_secret_out`, la liste
     des valeurs interdites n'est pas vide et chaque requête a reçu une réponse `400` ou `401`
     (`assertNotEmpty`, `assertContains`).
  3. Run `make ci`. Expected: pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les tests des deux fichiers passent, `git diff --stat -- src` ne montre rien pour cette tâche, et
  `make ci` est vert.

### T10 — Les requêtes qui manquent au test des secrets

- Status: done
- Implements: INV-31, SC-29
- Files: modify `tests/UserInterface/PresentedSecretsTest.php`
- Read first:
  - `doc/specs/token-endpoint/spec.md`, INV-31, SC-04 à SC-08, SC-12 à SC-14, SC-17 à SC-19, SC-24 et SC-29.
  - `tests/UserInterface/PresentedSecretsTest.php` — le test `it_should_never_let_a_presented_secret_out` et son aide
    `send`, qui calcule les valeurs interdites d'une requête.
- Test first: le contrôle de dérive a montré que SC-29, qui vaut pour chaque cas des SC-01 à SC-24 où un secret est
  présenté, n'est pas joué pour toutes les lignes. Cette tâche ne laisse aucun changement dans `src/`. Le test passe dès
  qu'il est complété : le comportement existe. S'il échoue, s'arrêter et le signaler, sans corriger `src/`.
  - Le test garde son nom, `it_should_never_let_a_presented_secret_out`, et les requêtes qu'il envoie déjà. Des
    requêtes de la liste peuvent déjà y être : ne pas les doubler, mais corriger celles qui s'écartent de cette tâche, et
    les remettre dans l'ordre du tableau.
  - Clients : C, confidentiel, de secret `<s>` ; C2, confidentiel puis désactivé, de secret `<s2>`, à garder ; P, public ;
    et trois nouveaux : C3, confidentiel, de premier secret `<s3>`, changé ensuite par `app:clients:change-secret` ; P2,
    public puis désactivé ; C4, confidentiel. `<neuf>` est `self::fresh()`, différent à chaque ligne.
  - SC-14 : le secret du client D devient `self::fresh() . ' %&+£€'`, et ses deux requêtes le présentent par `urlencode`.
  - Requêtes à ajouter avant les boucles, dans cet ordre. « Corps C » désigne `grant_type=a&client_id=<C>&client_secret=<s>`.

    | Scénario | Requête |
    |---|---|
    | SC-17, ligne 3 | en-tête `Basic`, une tabulation, puis `base64_encode` de C, `:` et `<neuf>` ; corps `grant_type=a&client_id=<C>` |
    | SC-19, ligne 2 | en-tête Basic de C et `<neuf>`, corps `grant_type=a&client_id=<P>` |
    | SC-19, ligne 3 | en-tête Basic de `a+b` et `<neuf>`, corps `grant_type=a&client_id=a%20b` |
    | SC-04, ligne 3 | corps `grant_type=a&client_id=<C3>&client_secret=<s3>` |
    | SC-04, ligne 4 | corps `grant_type=a&client_id=<C2>&client_secret=<s2>` |
    | SC-04, ligne 8 | corps `grant_type=a&client_id=<P2>&client_secret=<neuf>` |
    | SC-05, ligne 3 | en-tête Basic de C2 et `<s2>`, corps `grant_type=a` |
    | SC-06, lignes 2 et 3 | corps `grant_type=&client_id=<C>&client_secret=<s>`, puis `grant_type&client_id=<C>&client_secret=<s>` |
    | SC-07, lignes 1, 3 et 4 | corps `grant_type=a&` suivi du corps C, puis corps C suivi de `&scope=x&scope=y`, puis `grant_type=&` suivi du corps C |
    | SC-08, ligne 2 | corps C suivi de `&client_id[]=z` |
    | SC-12, lignes 2 à 6 | corps C, avec pour `CONTENT_TYPE` : `multipart/form-data; boundary=x` ; la chaîne vide, pour l'en-tête absent ; `application/x-www-form-urlencoded; charset=UTF-8` ; `APPLICATION/X-WWW-FORM-URLENCODED` ; `application/x-www-form-urlencoded ; charset=UTF-8` |
    | SC-13, lignes 2 et 3 | corps C suivi de `&scope=%C3`, puis corps C suivi de `&foo=%FF` |
    | SC-17, lignes 2 et 4 | corps C, avec l'en-tête `Basicxyz`, puis avec un en-tête `Authorization` vide |
    | SC-18, ligne 7 | corps `grant_type=a`, en-tête `Basic <a>, Basic <b>`, où `<a>` est `base64_encode` de `abc:` et `<neuf>`, et `<b>` celui de `xyz:` et d'un autre `<neuf>` |
    | SC-18, ligne 8 | corps `grant_type=a`, en-tête `Basic`, une espace, puis `base64_encode` de `abc:`, `<neuf>` et `%FF` mis bout à bout : `%FF` est dans le mot de passe encodé, jamais après le base64 |

  - Boucles du SC-24, après la boucle de onze requêtes qui bloque C, chacune de onze fois la même requête : un `client_id`
    neuf et `<neuf>` dans le corps ; C2 et `<s2>` dans le corps ; P et `<neuf>` dans le corps ; C4 et `<neuf>` par Basic.
    Puis une requête de corps C : le bon secret d'un couple bloqué. Une seule aide privée envoie onze fois une requête, pour
    ces quatre boucles et pour celle qui bloque C.
  - Les autres lignes ne demandent rien. SC-03, SC-09, SC-21 et SC-22 ne présentent pas de secret, ni SC-18 aux lignes 1,
    2, 4, 5 et 6, ni SC-04 aux lignes 5, 6 et 9. Dans le SC-11, un secret dans l'URL n'est pas un secret présenté (spec,
    glossaire). SC-15 et SC-16 se vérifient sur le résolveur, qui ne rend ni réponse ni log.
  - `send` doit couvrir ces formes. Pour l'en-tête, elle prend chaque valeur encodée qui suit `Basic` et une espace ou une
    tabulation, jusqu'à une virgule ou la fin : il y en a deux à la ligne 7 du SC-18. Chaque valeur encodée est interdite,
    et le mot de passe de chacune est un secret. Pour chaque secret, du corps ou d'un en-tête, sont interdits la forme reçue
    et la forme décodée par `urldecode`, et le `base64_encode` de chacune.
  - Une valeur interdite n'est jamais vide, et le contrôle des textes d'erreur reste celui des valeurs de plus de trois
    caractères.
- Steps:
  1. Compléter `send`, les clients et les requêtes. Run `make test R=tests/UserInterface/PresentedSecretsTest.php`.
     Expected: pass.
  2. Contrôler que le test ne passe pas à vide, par un essai temporaire dans
     `src/UserInterface/Http/TokenRequestResolver.php` : ajouter la valeur de l'en-tête à la fin du texte
     `The authentication scheme is not supported.`. Run la même commande. Expected: fail, sur une valeur interdite de la
     ligne 3 du SC-17. Annuler l'essai : `git diff --stat -- src` ne montre rien.
  3. Run `make ci`. Expected: pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: chaque ligne des deux listes est envoyée par le test, `git diff --stat -- src` ne montre rien, et `make ci`
  est vert.
