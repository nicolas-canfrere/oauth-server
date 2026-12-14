---
feature: keys
status: approved
spec: doc/specs/keys/spec.md
base: 2341b899496a83b6db751fb6924cd971f3080a80
---

# Plan — keys

## Commands

Vérifiées dans le `Makefile` le 14 décembre 2026. PHP et Composer ne tournent qu'en conteneur (`AGENTS.md:37`).

- Run one test file: `make test R=tests/<chemin>/<Fichier>Test.php`
- Run the test suite: `make test`
- Checks:
  - `make check-format` — PHP CS Fixer (`make format` corrige)
  - `make static-code-analysis` — PHPStan `max`
  - `make deptrac` — règles d'architecture
  - `make lint-container` — container de production
  - `make openapi-check` et `make openapi-lint` — `openapi.yaml` à jour et valide (`make openapi` le régénère)
  - `make composer-audit` — failles connues
  - `make crap` — couverture 100 % et CRAP < 9
  - `make mutation MUTATION_DIFF_BASE=origin/main` — MSI 100 % sur les lignes modifiées
  - `make ci` — tout le gate, celui de la CI (`.github/workflows/run-code-compliance-checks.yaml`)
- Run locally: `make install && make up`, puis `make migrate` (cible créée par T01). L'application répond sur
  http://localhost:8080. Une commande se lance par `make console CMD="…"`.
- Ajouter un paquet : le `Makefile` n'a pas de cible `require`. Reprendre la commande de `COMPOSER_CLI`
  (`Makefile:15-22`) : `docker run -i --rm --env COMPOSER_HOME=$HOME/.composer --volume $HOME/.composer:$HOME/.composer
  --volume "$PWD":/app --user $(id -u):$(id -g) --workdir /app composer:2.11.0 require --ignore-platform-reqs
  --no-scripts <paquets>`.

**Règle commune à toutes les tâches.** Une tâche est finie quand `make ci` est vert avec le seul code de cette tâche
et des précédentes. `make ci` se lance sans `MUTATION_DIFF_BASE` : avec une base de diff, Infection ne mute pas un fichier
que git ne suit pas encore, et un fichier créé par la tâche ne l'est qu'une fois la tâche commitée. Un mutant qui survit se traite dans l'ordre de `CONTRIBUTING.md:98-106` : retirer le code que
rien ne demande, sinon écrire le test qui manquait ; ne jamais ajouter soi-même une entrée d'exclusion. Si Infection
saute des mutants ou dépasse son délai sur des tests qui touchent la base, appliquer le repli de
`doc/modules/postgresql.md:90-94` : `MUTATION_THREADS=1` dans l'étape de mutation du workflow, et le dire dans le
rapport.

**Repli appliqué à partir de T10.** Constaté le 14 décembre 2026 pendant T10 : sur 19 threads, Infection dépasse son
délai sur 3 à 13 mutants de `DbalKeyStore` dans 4 lancements sur 5, parce que deux processus PHPUnit qui insèrent
chacun une clé active du même algorithme s'attendent sur l'index unique partiel de `signing_key`. T10 ajoute
`MUTATION_THREADS=1` à l'étape de mutation du workflow. À partir de T10, le gate d'une tâche se lance par
`make ci MUTATION_THREADS=1`.

## Test strategy

| Level | Location | Covers |
|---|---|---|
| Domaine, sans base | `tests/Core/Domain/Jwt/`, `tests/Core/Domain/Keys/` | INV-01 à INV-10, INV-31 ; SC-01 à SC-08 |
| Cas d'usage, par le handler, avec le double en mémoire du stockage | `tests/Core/Application/Jwt/`, `tests/Core/Application/Keys/` | INV-11 à INV-34 sauf INV-25 pour l'index, INV-51, INV-55 ; SC-06, SC-09 à SC-25, SC-26 (durée de cache), SC-27 |
| Contrat du port, la même suite pour le double et pour l'adaptateur | `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php`, héritée par `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStoreTest.php` et `tests/Infrastructure/Persistence/DbalKeyStoreTest.php` | INV-24, INV-25, INV-56 ; SC-28 |
| Intégration contre PostgreSQL, sous transaction annulée (`dama/doctrine-test-bundle`) | `tests/Infrastructure/Persistence/` | INV-25 (index), INV-57 ; SC-28 (scénarios de l'adaptateur), SC-34 |
| Fonctionnel : commandes et route, noyau démarré, base réelle sous transaction annulée | `tests/UserInterface/Cli/`, `tests/UserInterface/Http/`, `tests/UserInterface/` | INV-33, INV-34, INV-50, INV-52 à INV-54 ; SC-26, SC-29 à SC-33 |

The code carries no spec id and no task id: not in a test name, an annotation or a comment. Each task names the test of each scenario that it implements.

Conventions des tests du dépôt, à suivre dans chaque tâche (`CONTRIBUTING.md:23-27`) : attribut `#[Test]`, nom
`it_should_…`, blocs `// GIVEN`, `// WHEN`, `// THEN` (sans mise en place, pas de `// GIVEN`). Modèles : `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`
(handler, `MockClock`, `TestHandler` de Monolog, `RefusalCaptureTrait`), `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`
(commande, `CommandTester`, `capture_stderr_separately`), `tests/Shared/UserInterface/Http/ReadinessControllerTest.php`
(route). Chaque test crée ses propres données : pas d'état partagé entre deux tests.

Dans les tests fonctionnels, un réglage se change avant le démarrage du noyau en écrivant la variable dans `$_ENV` et
`$_SERVER`, et se remet à sa valeur d'origine dans `tearDown`. L'horloge se remplace comme dans
`tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php:365-371`.

## Files

### Files to touch

| Action | File | Role | Justified by | Task |
|---|---|---|---|---|
| modify | `composer.json`, `composer.lock`, `symfony.lock` | Paquets Doctrine et `dama/doctrine-test-bundle` | DEC-03, section 4.2 | T01 |
| modify | `config/bundles.php` | Bundles Doctrine, migrations, DAMA (test) | DEC-03 | T01 |
| create | `config/packages/doctrine.php`, `config/packages/doctrine_migrations.php`, `config/packages/dama_doctrine_test_bundle.php` | Configuration PHP | DEC-03, CON-12 | T01 |
| modify | `config/reference.php` | Régénéré par Symfony, jamais édité à la main | DEC-03 | T01 |
| modify | `.env` | `DATABASE_URL`, puis les trois réglages des clés | CON-12 | T01, T08, T09, T12 |
| modify | `.env.dev`, `.env.test` | Secret de chiffrement de développement | CON-12 | T08 |
| modify | `compose.yaml`, `compose.test.yaml`, `compose.ci.yaml` | Service `postgres` | DEC-03, Q-01 | T01 |
| modify | `Makefile` | Cibles `migrate`, `generate-migration` ; migrations avant les tests | DEC-03 | T01 |
| modify | `Dockerfile` | `COPY migrations` dans les stages `test` et `prod` | DEC-03 | T01 |
| modify | `phpunit.dist.xml` | Extension PHPUnit de DAMA | DEC-03 | T01 |
| modify | `.github/workflows/run-code-compliance-checks.yaml` | Seulement si le repli `MUTATION_THREADS=1` est nécessaire | règle commune | T01, T08, T10 |
| create | `migrations/Version20261214000000.php` | Table `signing_key` | CON-10, INV-25, INV-57 | T01 |
| create | `tests/Infrastructure/Persistence/SigningKeyTableTest.php` | Commentaires, index, contraintes | SC-34, SC-28 | T01 |
| modify | `src/Core/Domain/Jwt/Key.php` | Empreinte, forme publique, `kid` | INV-01 à INV-05, INV-10 | T02, T03, T04 |
| modify | `tests/Core/Domain/Jwt/KeyTest.php` | Tests de l'empreinte et de la forme publique | SC-01 à SC-05 | T02, T03 |
| modify | `src/Core/Domain/Jwt/Jwt.php` | En-tête avec `kid` ; vérification avec un JWK Set | INV-10, INV-20, INV-21 | T04, T06 |
| modify | `tests/Core/Application/Jwt/SignJwtHandlerTest.php` | En-tête avec `kid` | SC-08 | T04 |
| modify | `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`, `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` | En-têtes attendus ; `--server-key`, `--jwks` | SC-08, SC-33 | T04, T07, T15, T20 |
| create | `src/Core/Domain/Jwt/KeyGenerator.php` | Création d'une clé, JWK privée générée | INV-06 à INV-09, CON-08 | T05 |
| create | `tests/Core/Domain/Jwt/KeyGeneratorTest.php`, `tests/Support/Jwt/PaddedEcKeys.php` | Tests et clés K-PAD | SC-06, SC-07 | T05 |
| modify | `src/Core/Domain/Jwt/RefusalReason.php` | Motifs nouveaux, ajoutés par la tâche qui s'en sert | CON-05 | T06, T08, T09, T10 |
| create | `src/Core/Domain/Jwt/JwkSet.php` | Lire, choisir, puis écrire un JWK Set | INV-12 à INV-19, CON-09 | T06, T11 |
| modify | `src/Core/Domain/Jwt/Jws.php` | Vérifier avec un JWK Set | INV-17 à INV-21 | T06 |
| create | `src/Core/Application/Jwt/VerifyJwtWithKeySetQuery.php`, `src/Core/Application/Jwt/VerifyJwtWithKeySetHandler.php` | Cas d'usage | CON-04 | T06 |
| create | `tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php` | Tests | SC-10 à SC-15, SC-27 | T06 |
| modify | `tests/Support/Jwt/TokenForge.php` | Jetons `ES256`, jetons avec `kid` | SC-12 à SC-15 | T06 |
| modify | `src/UserInterface/Cli/VerifyJwtConsoleCommand.php` | `--jwks` | CON-03, INV-54 | T07 |
| create | `src/Core/Domain/Keys/ServerKey.php`, `src/Core/Domain/Keys/KeySeal.php`, `src/Core/Domain/Keys/KeyStoreInterface.php` | Clé du serveur, scellé, port | INV-22, INV-30 à INV-32, CON-11 | T08 |
| modify | `src/Core/Domain/Keys/ServerKey.php`, `src/Core/Domain/Keys/KeyStoreInterface.php` | État, instants permis, opérations du port | INV-23 à INV-28 | T09, T10, T11, T12, T13, T18 |
| create | `src/Core/Domain/Keys/KeyState.php`, `src/Core/Domain/Keys/Delay.php`, `src/Core/Domain/Keys/ActivationOutcome.php`, `src/Core/Domain/Keys/ActivationResult.php` | État, délai, résultat d'une activation | INV-23, INV-24, INV-33, DEC-22 | T09 |
| create | `src/Infrastructure/Persistence/DbalKeyStore.php` | Adaptateur PostgreSQL | DEC-03, INV-56 | T08 |
| modify | `src/Infrastructure/Persistence/DbalKeyStore.php` | Opérations du port | INV-24, INV-56 | T09, T10, T11, T13, T18 |
| create | `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php`, `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStoreTest.php`, `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php`, `tests/Infrastructure/Persistence/DbalKeyStoreTest.php` | Double, suite de contrat, tests de l'adaptateur | INV-56, SC-28 | T08 |
| modify | les quatre fichiers ci-dessus | Opérations du port | SC-28 | T09, T10, T11, T13, T18 (le double seul) |
| create | `tests/Core/Domain/Keys/KeySealTest.php` | Tests du scellé | INV-31, SC-24 | T08 |
| create | `src/Core/Application/Keys/KeyRefusedException.php` | Refus des handlers des clés | CON-04, DEC-24 | T08 |
| create | `src/Core/Application/Keys/GenerateKeyCommand.php`, `GenerateKeyHandler.php` | Créer une clé | CON-04 | T08 |
| create | `src/Core/Application/Keys/ActivateKeyCommand.php`, `ActivateKeyHandler.php` | Activer | CON-04 | T09 |
| create | `src/Core/Application/Jwt/SignJwtWithServerKeyCommand.php`, `SignJwtWithServerKeyHandler.php` | Signer avec la clé du serveur | CON-04 | T10 |
| create | `src/Core/Application/Keys/GetJwkSetQuery.php`, `GetJwkSetHandler.php`, `PublishedJwkSet.php` | JWK Set publié | CON-04 | T11 |
| create | `src/Core/Application/Keys/ListKeysQuery.php`, `ListKeysHandler.php`, `ListedKey.php` | Lister | CON-04 | T12 |
| create | `src/Core/Application/Keys/PruneKeysCommand.php`, `PruneKeysHandler.php`, `RemoveKeyCommand.php`, `RemoveKeyHandler.php` | Purger, supprimer | CON-04 | T13 |
| create | `tests/Core/Application/Keys/GenerateKeyHandlerTest.php`, `ActivateKeyHandlerTest.php`, `GetJwkSetHandlerTest.php`, `ListKeysHandlerTest.php`, `PruneKeysHandlerTest.php`, `RemoveKeyHandlerTest.php`, `KeyRotationTest.php` ; `tests/Core/Application/Jwt/SignJwtWithServerKeyHandlerTest.php` | Tests des cas d'usage | SC-06, SC-09, SC-16 à SC-27 | T08 à T13 |
| modify | `config/services.php` | Liaison des trois réglages aux handlers | CON-12 | T08, T09, T12 |
| create | `src/UserInterface/Cli/GenerateKeyConsoleCommand.php`, `ActivateKeyConsoleCommand.php`, `PruneKeysConsoleCommand.php`, `RemoveKeyConsoleCommand.php`, `ListKeysConsoleCommand.php` | Commandes des clés | CON-01 | T14 |
| create | `tests/UserInterface/Cli/KeyConsoleCommandsTest.php` | Tests | SC-29, SC-30, SC-31 | T14 |
| modify | `src/UserInterface/Cli/SignJwtConsoleCommand.php` | `--server-key` | CON-02, INV-54 | T15, T20 |
| create | `src/UserInterface/Http/GetJwkSetController.php` | Route | CON-06 | T16 |
| create | `tests/UserInterface/Http/GetJwkSetControllerTest.php`, `tests/UserInterface/KeySecretsTest.php` | Tests de la route, de bout en bout, et des fuites | SC-25, SC-26, SC-32, SC-33 | T16 |
| modify | `config/packages/nelmio_api_doc.php`, `openapi.yaml` | Tag de la route ; fichier régénéré par `make openapi` | CON-06 | T16 |
| modify | `src/Core/Application/Keys/GenerateKeyHandler.php`, `ActivateKeyHandler.php`, `ListKeysHandler.php`, `PruneKeysHandler.php` | Les règles du cycle de vie se demandent à la clé | section 6 de la spec | T18 |
| create | `src/UserInterface/Cli/ConsoleProtocol.php` | Refus et lecture des entrées, communs aux sept commandes | INV-53, INV-54 | T19 |
| modify | les sept commandes de `src/UserInterface/Cli/` | Elles passent par `ConsoleProtocol` | INV-53, INV-54 | T19 |
| modify | `src/Core/Domain/Jwt/KeyGenerator.php`, `infection.json5` | Échec d'`openssl_pkey_new` contrôlé ; mutateur `Throw_` ignoré sur cette seule ligne | décidé par Nicolas après le build | hors tâche |
| modify | `.redocly.lint-ignore.yaml` | Exclusion `operation-4xx-response` de la route du JWK Set | décidé par Nicolas après le build | hors tâche |
| modify | `doc/specs/jwt/spec.md` | Mentions « Remplacé par… » | DEC-17 | T17 |

### Files not to touch

- `doc/specs/keys/spec.md`, `doc/specs/keys/brief.md` — la spec fait foi. Un désaccord arrête la tâche et se signale.
- `infection.json5`, `.redocly.lint-ignore.yaml`, `phpstan.dist.neon`, `deptrac.yaml` — les gates ne se baissent pas, et
  un agent n'y ajoute aucune exclusion (`AGENTS.md:32-36`). Deux exclusions, une dans `infection.json5` et une dans
  `.redocly.lint-ignore.yaml`, ont été décidées par Nicolas après le build.
- `openapi.yaml` et `config/reference.php` à la main — ils se régénèrent (`AGENTS.md:39-44`).
- `src/Shared/` — le noyau technique n'est pas concerné.
- `src/Core/Domain/Jwt/Der.php`, `OpenSslPrivateKey.php`, `OpenSslPublicKey.php`, `EcdsaPrivateKey.php`,
  `EcdsaPublicKey.php`, `HmacSecret.php`, `Base64Url.php`, `JsonObject.php`, `Jwk.php`, `Expectations.php` — la signature,
  la vérification et la lecture JSON de `jwt` ne changent pas ; `Base64Url` et `JsonObject` se réutilisent tels quels.
- `src/Core/Application/Jwt/SignJwtHandler.php`, `VerifyJwtHandler.php`, `SignJwtCommand.php`, `VerifyJwtQuery.php`,
  `JwtRefusedException.php`, `VerifiedJwt.php` — le chemin avec une clé donnée (`--key`) garde ses contrats.
- `tests/Support/Jwt/rfc-vectors.json` — les vecteurs de `jwt` ne changent pas.
- `doc/modules/` — la fiche PostgreSQL s'applique, elle ne se réécrit pas.

## Definition of Done

- [ ] The test suite passes.
- [ ] Each check of "Commands" passes: `make ci` est vert.
- [x] Each SC-nn of the spec has the test that its task names: `for n in $(grep -oE 'it_should_[a-z0-9_]+' doc/specs/keys/plan.md | sort -u); do grep -rq "function $n(" tests || echo "absent: $n"; done` ne rend rien.
- [ ] No spec id and no task id in the code: `git diff origin/main -- src tests migrations config | grep -nE '^\+.*\b(INV|SC|CON|DEC|Q|T)-?[0-9]{2}\b'` ne rend rien.
- [x] Each INV-nn of the spec is checked by at least one test: la matrice `doc/specs/keys/plan-traceability.md` associe chaque INV-nn à ses tests, sans ligne `missing` ni `partial`, et la commande de la ligne précédente ne rend rien. Cette matrice est écrite par `spec-flow` avant l'approbation du plan : aucune tâche ne la crée ni ne la modifie.
- [x] No file outside "Files to touch" changed: `git diff --name-only origin/main`, hors `doc/specs/keys/`, que `spec-flow` écrit.
- [x] No dependency outside section 4.2 of the spec was added: `git diff origin/main -- composer.json`.
- [x] The app starts with the command "Run locally", and the nominal scenario SC-16 works by hand, les deux délais à 0
      dans `.env.local` :
      `make console CMD="app:keys:generate RS256"` écrit `<kid1> announced` ;
      `make console CMD="app:keys:activate <kid1>"` écrit `<kid1> active` ;
      `make console CMD="app:jwt:sign --server-key --alg=RS256 --typ=JWT '{\"iss\":\"https://as.example\",\"exp\":4102444800}'"` écrit un JWT, T1 ;
      `app:keys:generate RS256` puis `app:keys:activate <kid2>` écrit `<kid2> active` et `<kid1> retired` ;
      `curl -s http://localhost:8080/.well-known/jwks.json > var/jwks.json` rend deux clés ;
      `make console CMD="app:jwt:verify --jwks=var/jwks.json --typ=JWT --iss=https://as.example --no-aud <T1>"` écrit l'en-tête et les claims ;
      `app:keys:prune` écrit `<kid1> removed`, et la même vérification, sur un JWK Set relu, échoue avec `unknown_key_id:`.
- [x] La branche est `feat/keys` : `git branch --show-current`.
- [x] Les documents de `doc/specs/keys/` sont en français (`AGENTS.md:7`) : lecture du diff de ce dossier.
- [x] Chaque test ajouté a ses blocs : dans `git diff origin/main -- tests`, le nombre de lignes ajoutées `// WHEN` et `// THEN` égale celui des lignes ajoutées `#[Test]`.
- [x] Tests à la forme du dépôt (`CONTRIBUTING.md:23-27`) : `git diff origin/main -- tests | grep -nE '^\+.*function test[A-Z_]'` ne rend rien, et `git diff --name-only --diff-filter=A origin/main -- tests | xargs grep -L '#\[Test\]'` ne rend que des fichiers sans test (doubles, suite abstraite, données).
- [x] Le double du port est sous `tests/TestDoubles/`, et chaque fichier de test nouveau est au miroir de sa classe de `src/` : `git diff --name-only --diff-filter=A origin/main -- tests src`.
- [x] Nommage (`AGENTS.md:49`) : `git diff --name-only --diff-filter=A origin/main -- src | grep -E '(Enum|Class)\.php$'` ne rend rien ; chaque `*Handler.php` ajouté a son `*Command.php` ou son `*Query.php` du même préfixe ; l'interface du port finit par `Interface` et l'exception par `Exception`.
- [ ] Commits au format Conventional Commits, en anglais (`CONTRIBUTING.md:112`) : `git log origin/main..HEAD --format=%s`.
- [x] `openapi.yaml` est régénéré dans le commit qui ajoute la route : `make openapi-check` passe.
- [x] La migration porte un commentaire pour la table et pour chacune de ses sept colonnes : `git diff origin/main -- migrations | grep -c 'COMMENT ON'` rend 8. Leur langue, l'anglais, et leur forme (`doc/modules/postgresql.md:14-26`) se relisent dans ce diff.
- [x] Un cas d'usage se teste par son handler, et l'adaptateur contre PostgreSQL : `grep -L 'Handler' tests/Core/Application/Keys/*Test.php tests/Core/Application/Jwt/*WithServerKey*Test.php tests/Core/Application/Jwt/*WithKeySet*Test.php` ne rend rien, et `grep -c 'extends AbstractKeyStoreTestCase' tests/Infrastructure/Persistence/DbalKeyStoreTest.php tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStoreTest.php` rend 1 pour chacun.
- [x] La migration se joue dans les deux sens : `make console CMD="doctrine:migrations:migrate prev --no-interaction"` supprime `signing_key`, `make migrate` la recrée.
- [x] `doc/specs/jwt/spec.md` porte une mention « Remplacé par » pour INV-14, INV-16, DEC-16, DEC-18, CON-01, CON-02, CON-04, CON-07, SC-05 et SC-17 : `grep -c "Remplacé par \`doc/specs/keys/spec.md\`" doc/specs/jwt/spec.md` rend 10.

## Tasks

Status is one of: `todo`, `in-progress`, `blocked`, `done`. Only `build` changes it.

Aucune tâche n'a besoin d'une garde : aucune ne rend atteignable un chemin qu'une tâche suivante sécurise. La
vérification avec un JWK Set arrive entière en T06, et la signature avec une clé du serveur arrive en T10 avec sa
règle « la clé active seulement ».

### T01 — PostgreSQL entre dans le dépôt, avec la table `signing_key`

- Status: done
- Implements: DEC-03, CON-10, CON-12 (`DATABASE_URL`), INV-25 (index), INV-57, SC-34, SC-28 (scénario « la base refuse une seconde clé active »), Q-01, Q-02
- Files: modify `composer.json`, `composer.lock`, `symfony.lock`, `config/bundles.php`, `config/reference.php`, `.env`,
  `compose.yaml`, `compose.test.yaml`, `compose.ci.yaml`, `Makefile`, `Dockerfile`, `phpunit.dist.xml` ; create
  `config/packages/doctrine.php`, `config/packages/doctrine_migrations.php`,
  `config/packages/dama_doctrine_test_bundle.php`, `migrations/Version20261214000000.php`,
  `tests/Infrastructure/Persistence/SigningKeyTableTest.php` ; modify
  `.github/workflows/run-code-compliance-checks.yaml` seulement pour le repli `MUTATION_THREADS=1` de la règle commune
- Read first:
  - `doc/modules/postgresql.md` en entier — c'est la marche à suivre du dépôt ; cette tâche l'applique ligne à ligne.
  - `doc/modules/README.md` — le YAML d'une recette Flex se convertit en PHP dans le même commit.
  - `config/packages/monolog.php:1-10` — forme d'un fichier de configuration (`App::config([...])`).
  - `doc/specs/keys/spec.md`, CON-10 et CON-12.
  - `Makefile:104-145` — `CRAP_CHECK`, `test`, `crap`, `mutation`.
- Test first: `tests/Infrastructure/Persistence/SigningKeyTableTest.php`, un `KernelTestCase` qui prend
  `Doctrine\DBAL\Connection` dans le container.
  - SC-34 : la requête de `doc/modules/postgresql.md:31-47` ne rend aucune ligne.
    `it_should_leave_no_table_and_no_column_without_a_comment`.
  - SC-28, « la base refuse une seconde clé active » : deux lignes `RS256` insérées en SQL, la première avec
    `activated_at` non nul et `retired_at` nul ; donner un `activated_at` à la seconde lève
    `Doctrine\DBAL\Exception\UniqueConstraintViolationException`.
    `it_should_refuse_a_second_active_key_of_the_same_algorithm`.
  - CON-10 : la même écriture pour une ligne `ES256` à côté d'une ligne `RS256` active réussit.
    `it_should_accept_one_active_key_per_algorithm`.
  - CON-10 : une ligne dont `algorithm` vaut `HS256` est refusée par la contrainte `CHECK`.
    `it_should_refuse_an_algorithm_other_than_rs256_and_es256`.
  - CON-10 : une ligne dont `retired_at` est non nul et `activated_at` nul est refusée.
    `it_should_refuse_a_retired_key_that_was_never_activated`.
- Steps:
  1. Ajouter les paquets avec la commande de « Commands » : `doctrine/dbal`, `doctrine/doctrine-bundle`,
     `doctrine/doctrine-migrations-bundle`, puis `--dev dama/doctrine-test-bundle`. Majeures attendues : DBAL 4,
     DoctrineBundle 3, DoctrineMigrationsBundle 4, DAMA 8 (spec, section 4.2). Garder ce que Composer résout sous la
     période d'attente de `composer.json:36-40`, avec un caret explicite. Ne pas ajouter `doctrine/orm`. Supprimer tout
     ce que les recettes Flex créent hors de la liste « Files » (un `compose.override.yaml`, un dossier `src/Entity`,
     une section `orm`), et convertir leur YAML en PHP.
  2. `config/packages/doctrine.php` : `doctrine.dbal.url` vaut `%env(resolve:DATABASE_URL)%`, `server_version` vaut
     `18` ; sous `when@test`, `dbname_suffix` vaut `_test`. `config/packages/doctrine_migrations.php` :
     `migrations_paths` associe `DoctrineMigrations` à `%kernel.project_dir%/migrations`.
     `config/packages/dama_doctrine_test_bundle.php` et la ligne de `phpunit.dist.xml` : tels que
     `doc/modules/postgresql.md:64-80` les donne. `config/bundles.php` : DAMA pour `test` seulement.
  3. `.env` : `DATABASE_URL="postgresql://app:app@postgres:5432/app?serverVersion=18&charset=utf8"`. Ce ne sont pas des
     secrets : la base locale des fichiers compose.
  4. Fichiers compose : un service `postgres`, image `postgres:18-alpine`, avec `POSTGRES_DB`, `POSTGRES_USER` et
     `POSTGRES_PASSWORD` valant `app`, un `healthcheck` `pg_isready -U app`, et sur `php`
     `depends_on: {postgres: {condition: service_healthy}}`. Un volume nommé dans `compose.yaml` seulement. Jamais de
     `container_name`, de `name:` racine ni de port d'hôte fixe (`AGENTS.md:66`). Vérifier dans la documentation de
     l'image `postgres:18` le chemin à monter pour les données : il a changé avec la version 18.
  5. `Makefile` : cibles `migrate` (`doctrine:migrations:migrate --no-interaction`) et `generate-migration` ; `test`,
     `crap` et `mutation` créent la base de test si elle manque (`doctrine:database:create --if-not-exists --env=test`)
     puis jouent les migrations avec `--env=test` avant PHPUnit. Pour `crap` et `mutation`, en tête de `CRAP_CHECK`.
     Les cibles qui portent `--no-deps` le gardent : elles ne touchent pas la base.
  6. `Dockerfile` : `COPY migrations migrations` dans les stages `test` et `prod`.
  7. Écrire les tests. Run `make test R=tests/Infrastructure/Persistence/SigningKeyTableTest.php`. Expected: fail, la
     table `signing_key` n'existe pas.
  8. Écrire la migration à la main (classe `DoctrineMigrations\Version20261214000000`) : la table du CON-10, ses deux
     contraintes `CHECK`, l'index unique partiel, un `COMMENT ON TABLE` et un `COMMENT ON COLUMN` par colonne, en
     anglais, dans la forme de `doc/modules/postgresql.md:14-26`. `down()` supprime la table.
  9. Run `make test R=tests/Infrastructure/Persistence/SigningKeyTableTest.php`. Expected: pass. Run `make ci`.
     Expected: pass. `config/reference.php` régénéré se commite avec le reste.
  10. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
      `make ci`. Expected: pass.
- Done when: `make ci` est vert, `make up` démarre `php` et `postgres`, et `make migrate` crée `signing_key`.

### T02 — L'empreinte d'une clé

- Status: done
- Implements: INV-01, INV-02, INV-03, INV-04, SC-01, SC-02, SC-03, SC-04, DEC-01, DEC-15
- Files: modify `src/Core/Domain/Jwt/Key.php`, `tests/Core/Domain/Jwt/KeyTest.php`
- Read first:
  - `doc/specs/keys/spec.md`, INV-01 à INV-04, et les « Données des scénarios » de la section 7 (K-7638, K-ES).
  - `src/Core/Domain/Jwt/Key.php:36-77` — `publicMembers` garde déjà `n` et `e`, ou `crv`, `x` et `y`, tels que la JWK
    les écrit, et il est vide pour une clé `oct`.
  - `src/Core/Domain/Jwt/Base64Url.php:13` — l'encodage à réutiliser.
  - `tests/Core/Domain/Jwt/KeyTest.php:511-560` — forme des tests de la forme publique, à imiter.
- Test first: `tests/Core/Domain/Jwt/KeyTest.php`
  - SC-01 : K-7638 chargée avec `"alg":"RS256"` et `"kid":"2011-04-29"` a pour empreinte
    `NzbLsXh8uDCcd-6MNwXF4W_7noWXFZAfHkxZsRGC9Xs`. La JWK s'écrit dans le test, avec le `n` de la spec.
    `it_should_compute_the_thumbprint_published_by_rfc_7638`.
  - SC-02 : la clé du vecteur `rfc7515-a3` a pour empreinte `oKIywvGUpTVTyxMQ3bwIIeQUudfr_CkLMjCE19ECD-U`.
    `it_should_compute_the_thumbprint_of_an_ec_key`.
  - SC-03, les quatre lignes : `it_should_compute_the_same_thumbprint_whatever_the_other_members_of_the_jwk`.
  - SC-04, clé `oct` : refus `no_public_form`. `it_should_refuse_the_thumbprint_of_a_symmetric_key`.
  - SC-04, écriture non minimale, les deux lignes : refus `malformed_key` au chargement.
    `it_should_refuse_to_load_a_key_that_is_not_in_its_minimal_writing`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Domain/Jwt/KeyTest.php`. Expected: fail, `Key::thumbprint()`
     n'existe pas. `it_should_refuse_to_load_a_key_that_is_not_in_its_minimal_writing` passe déjà : `jwt` refuse ces
     écritures au chargement (`Key.php:177-185`, `Key.php:240-248`).
  2. Ajouter `public function thumbprint(): string` à `Key`. Le texte haché est exactement celui d'INV-01. L'écrire
     sans option de `json_encode` qu'aucun test ne distingue : les valeurs sont du base64url ou des mots fixes, donc
     un `sprintf` par type de clé suffit et ne laisse aucun mutant.
  3. Run `make test R=tests/Core/Domain/Jwt/KeyTest.php`. Expected: pass. Run `make ci`. Expected: pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les cinq tests passent et `make ci` est vert.

### T03 — La forme publique porte `use`

- Status: done
- Implements: INV-05, SC-05, CON-07, DEC-10
- Files: modify `src/Core/Domain/Jwt/Key.php`, `tests/Core/Domain/Jwt/KeyTest.php`
- Read first:
  - `doc/specs/keys/spec.md`, INV-05, CON-07 et SC-05.
  - `src/Core/Domain/Jwt/Key.php:62-77` — `publicJwk()`.
  - `tests/Core/Domain/Jwt/KeyTest.php:508-560` — les tests à modifier.
- Test first: `tests/Core/Domain/Jwt/KeyTest.php`
  - SC-05, « les membres et leur ordre », les trois lignes : modifier le fournisseur `publicForms` et garder le test
    `it_should_write_only_the_public_members_of_an_asymmetric_key`. La ligne avec `"kid":"a/b"` attend le texte
    `{"kty":"RSA","use":"sig","alg":"RS256","kid":"a\/b",…}` : la barre oblique est échappée.
  - SC-05, clé `oct` : `it_should_refuse_the_public_form_of_a_symmetric_key`, qui existe et ne change pas.
- Steps:
  1. Modify the tests. Run `make test R=tests/Core/Domain/Jwt/KeyTest.php`. Expected: fail, `use` manque dans le texte
     rendu. `it_should_refuse_the_public_form_of_a_symmetric_key` passe déjà : le comportement existe.
  2. Dans `publicJwk()`, écrire `'use' => 'sig'` entre `kty` et `alg`.
  3. Run `make test`. Expected: pass. Recherche faite le 14 décembre 2026 (`grep -rn "publicJwk()" tests/`) : seul
     `KeyTest` compare le texte de la forme publique ; `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php:52-57`
     s'en sert comme fichier de clé, et une JWK avec `"use":"sig"` se charge. Si un test hors de « Files » échoue,
     s'arrêter et le rapporter, sans le modifier. Run `make ci`. Expected: pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: la forme publique est celle d'INV-05 et `make ci` est vert.

### T04 — L'en-tête d'un JWT porte le `kid` de la clé

- Status: done
- Implements: INV-10, SC-08, DEC-10
- Files: modify `src/Core/Domain/Jwt/Key.php`, `src/Core/Domain/Jwt/Jwt.php`,
  `tests/Core/Application/Jwt/SignJwtHandlerTest.php`, `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`,
  `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`
- Read first:
  - `doc/specs/keys/spec.md`, INV-10 et SC-08.
  - `src/Core/Domain/Jwt/Jwt.php:19-35` — l'en-tête s'écrit par un `sprintf` à la ligne 32.
  - `src/Core/Domain/Jwt/Key.php:36-43` — la clé garde son `kid`.
  - `tests/Core/Application/Jwt/SignJwtHandlerTest.php:26-41` — le test de l'en-tête exact.
- Test first: `tests/Core/Application/Jwt/SignJwtHandlerTest.php`
  - SC-08, les trois lignes, avec la clé du vecteur `rfc7515-a2` : la première partie du jeton, décodée du base64url,
    est exactement la suite d'octets attendue. Pour le `kid` `a/b"é`, l'attendu est
    `{"alg":"RS256","typ":"JWT","kid":"a\/b\"\u00e9"}`, avec la barre oblique et le `é` échappés comme `json_encode`
    sans option les écrit. `it_should_write_the_kid_of_the_key_in_the_header`.
- Steps:
  1. Write the test. Run `make test R=tests/Core/Application/Jwt/SignJwtHandlerTest.php`. Expected: fail sur les deux
     lignes qui ont un `kid` ; la ligne sans `kid` passe déjà.
  2. Ajouter `public function kid(): ?string` à `Key`. Dans `Jwt::sign`, ajouter `,"kid":<json_encode($kid)>` après
     `typ` quand la clé a un `kid`. `json_encode` sans autre option que `JSON_THROW_ON_ERROR`.
  3. Run `make test`. Expected: pass. Recherche faite le 14 décembre 2026 (`grep -rn "rfc7520-4" tests/`) : les
     vecteurs `rfc7520-41` et `rfc7520-44`, seules clés de test à porter un `kid`, ne servent qu'à vérifier, ou à
     signer par `Jws::sign` et `Key::sign` avec un en-tête donné, que cette tâche ne touche pas. Aucun test existant
     ne devrait donc changer. Si un test de `SignJwtConsoleCommandTest` ou de `VerifyJwtConsoleCommandTest` échoue
     parce que son en-tête attendu n'a pas le `kid`, corriger cet attendu sans changer ce qu'il vérifie, et le nommer
     dans le rapport. Si un test hors de « Files » échoue, s'arrêter et le rapporter, sans le modifier. Run
     `make ci`. Expected: pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: un JWT signé par une clé à `kid` porte ce `kid`, un JWT signé par une clé sans `kid` garde l'en-tête de
  `jwt`, et `make ci` est vert.

### T05 — Créer une clé et écrire sa JWK privée

- Status: done
- Implements: INV-06, INV-07, INV-08, INV-09, SC-06 (scénario « une clé de chaque algorithme », et le refus au niveau du domaine), SC-07, CON-08, DEC-05, DEC-20
- Files: create `src/Core/Domain/Jwt/KeyGenerator.php`, `tests/Core/Domain/Jwt/KeyGeneratorTest.php`,
  `tests/Support/Jwt/PaddedEcKeys.php`
- Read first:
  - `doc/specs/keys/spec.md`, INV-06 à INV-09, CON-08, DEC-20, les « Constats d'essai » de la section 4.1, et les clés
    K-PAD-X, K-PAD-Y et K-PAD-D de la section 7.
  - `src/Core/Domain/Jwt/Key.php:24-25` — le nom qu'OpenSSL donne à chaque membre privé RSA.
  - `src/Core/Domain/Jwt/Key.php:221-230` — OpenSSL retire les octets nuls de tête de `x`, `y` et `d`.
  - `src/Core/Domain/Jwt/Algorithm.php` — l'énumération contient `HS256`.
- Test first: `tests/Core/Domain/Jwt/KeyGeneratorTest.php`. `tests/Support/Jwt/PaddedEcKeys.php` porte les trois PEM de
  la spec et, pour chacun, les valeurs `x`, `y` et `d` attendues, recopiées de la section 7.
  - SC-06, « une clé de chaque algorithme », les deux lignes : `KeyGenerator::generate('RS256')` et
    `generate('ES256')` rendent un texte sans espace dont les membres sont exactement ceux du CON-08, dans son ordre ;
    pour RSA, `e` vaut `AQAB` et `n` décode en 256 octets dont le premier vaut au moins 0x80 ; pour EC, `crv` vaut
    `P-256` ; `Key::fromJwk($jwk, null)` rend une clé qui peut signer et vérifier, dont l'empreinte est le `kid`, et
    une signature de `a.b` se vérifie. `it_should_generate_a_private_jwk_that_loads_signs_and_verifies`.
  - SC-06, refus : `generate` de `HS256`, `none`, `rs256` et `PS256` lève un refus `unsupported_algorithm`.
    `it_should_refuse_to_generate_a_key_for_an_algorithm_without_a_server_key`.
  - SC-07, les trois lignes : `KeyGenerator::privateJwk(openssl_pkey_get_private($pem), Algorithm::ES256)` rend une
    JWK dont `x`, `y` et `d` valent les valeurs données, et que `Key::fromJwk` charge en une clé qui peut signer et
    vérifier. `it_should_pad_a_short_ec_value_to_32_bytes`.
- Steps:
  1. Write the tests and `PaddedEcKeys`. Run `make test R=tests/Core/Domain/Jwt/KeyGeneratorTest.php`. Expected: fail,
     `KeyGenerator` n'existe pas.
  2. Créer `final class KeyGenerator` avec `public static function generate(string $algorithm): string` et
     `public static function privateJwk(\OpenSSLAsymmetricKey $key, Algorithm $algorithm): string`. `generate` tire la
     clé par `openssl_pkey_new` (RSA : `private_key_bits` 2048 ; EC : `curve_name` `prime256v1`) et appelle
     `privateJwk`. Constaté le 14 décembre 2026, PHP 8.5.13, OpenSSL 3.5.7 : sur 20 clés RSA,
     `openssl_pkey_get_details($key)['rsa']` porte `n`, `e`, `d`, `p`, `q`, `dmp1`, `dmq1`, `iqmp` sans octet nul en
     tête ; sur 4 000 clés EC, `['ec']` a rendu `x` sur 31 octets 22 fois, `y` 20 fois, `d` 19 fois.
  3. Run `make test R=tests/Core/Domain/Jwt/KeyGeneratorTest.php`. Expected: pass. Run `make ci`. Expected: pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les trois tests passent et `make ci` est vert.

### T06 — Lire un JWK Set et vérifier un JWT avec lui

- Status: done
- Implements: INV-14, INV-15, INV-16, INV-17, INV-18, INV-19, INV-20, INV-21, INV-55 (ligne de `VerifyJwtWithKeySetHandler`), SC-10, SC-11, SC-12, SC-13, SC-14, SC-15, SC-27 (lignes de la vérification), CON-04, CON-05, CON-09, CON-13, DEC-09, DEC-16
- Files: create `src/Core/Domain/Jwt/JwkSet.php`, `src/Core/Application/Jwt/VerifyJwtWithKeySetQuery.php`,
  `src/Core/Application/Jwt/VerifyJwtWithKeySetHandler.php`,
  `tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php` ; modify `src/Core/Domain/Jwt/Jws.php`,
  `src/Core/Domain/Jwt/Jwt.php`, `src/Core/Domain/Jwt/RefusalReason.php`, `tests/Support/Jwt/TokenForge.php`
- Read first:
  - `doc/specs/keys/spec.md`, INV-14 à INV-21, CON-05 (« Vérifier un JWT avec un JWK Set »), CON-09, DEC-16, SC-10 à
    SC-15, et les « Conventions » de la section 7.
  - `src/Core/Domain/Jwt/Jws.php:25-66` — les contrôles de l'en-tête et leur ordre.
  - `src/Core/Domain/Jwt/Jwt.php:42-64` — `Jwt::verify` contrôle `assertCanVerify` avant le jeton : avec un JWK Set,
    ce contrôle passe après le choix de la clé (étape 8 du CON-05).
  - `src/Core/Application/Jwt/VerifyJwtHandler.php` et `VerifyJwtQuery.php` — le handler et la requête à imiter.
  - `src/Core/Domain/Jwt/JsonObject.php` — lecture d'un objet JSON : un tableau JSON y est une liste, un objet JSON un
    `\stdClass`.
  - `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` — forme des tests, log compris.
- Test first: `tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php`. `TokenForge` gagne ce qu'il faut pour
  forger un jeton `ES256` et un jeton dont l'en-tête porte un `kid`.
  - SC-10, les dix lignes : `it_should_refuse_a_malformed_jwk_set`.
  - SC-11, « une clé gardée reste utilisable », les six lignes :
    `it_should_ignore_what_a_jwk_set_carries_besides_its_usable_keys`.
  - SC-11, « une clé ignorée ne vérifie rien », les quatre lignes :
    `it_should_not_verify_with_a_key_that_the_jwk_set_does_not_keep`.
  - SC-12, les deux lignes : `it_should_verify_with_the_key_that_the_kid_designates`.
  - SC-13, les dix lignes : `it_should_refuse_a_token_whose_key_cannot_be_determined`.
  - SC-14, les quatre lignes : `it_should_refuse_a_token_whose_alg_is_not_the_algorithm_of_the_designated_key`.
  - SC-15, les neuf lignes : `it_should_refuse_with_the_reason_of_the_first_failed_check`.
  - SC-27, refus : un log `info` dont le contexte porte `reason`. `it_should_log_the_reason_of_a_refusal`.
  - SC-27, acceptation : aucun log. `it_should_not_log_an_accepted_jwt`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php`. Expected: fail,
     les classes n'existent pas.
  2. `RefusalReason` : ajouter `MalformedKeySet = 'malformed_key_set'`, `MissingKeyId = 'missing_key_id'`,
     `UnknownKeyId = 'unknown_key_id'`, `AmbiguousKeyId = 'ambiguous_key_id'`.
  3. `final class JwkSet` : `public static function fromJson(string $json): self` (INV-14 à INV-16 : chaque élément de
     `keys` se charge par `Key::fromJwk(<texte de l'élément>, null)` ; un refus ou une clé `oct` l'écarte) et
     `public function key(string $kid): Key` (INV-18, INV-19).
  4. `Jws::verifyWithKeySet(string $token, JwkSet $keys): DecodedJws` et
     `Jwt::verifyWithKeySet(string $token, JwkSet $keys, Expectations $expectations, int $now): DecodedJwt`, dans
     l'ordre du CON-05. Les contrôles communs avec `Jws::verify` et `Jwt::verify` ne se recopient pas : ils se
     partagent.
  5. `VerifyJwtWithKeySetQuery` : `token`, `jwkSet`, `type`, `issuer`, `audience`, `expirationRequired` (défaut
     `true`), `leeway` (défaut `VerifyJwtQuery::DEFAULT_LEEWAY`), avec les types de `VerifyJwtQuery`.
     `VerifyJwtWithKeySetHandler` : mêmes dépendances que `VerifyJwtHandler`, lit le JWK Set avant de construire les
     attentes, rend un `VerifiedJwt`, lève `JwtRefusedException`, journalise chaque refus en `info` avec `reason`.
  6. Run `make test R=tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php`. Expected: pass. Run `make ci`.
     Expected: pass.
  7. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les neuf tests passent, les tests de `VerifyJwtHandler` passent sans changement, et `make ci` est vert.

### T07 — `app:jwt:verify --jwks`

- Status: done
- Implements: INV-54 (partie `verify`), SC-33 (lignes `app:jwt:verify` de « un usage incorrect », et « un refus du domaine passe par la commande »), CON-03, DEC-14
- Files: modify `src/UserInterface/Cli/VerifyJwtConsoleCommand.php`,
  `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`
- Read first:
  - `doc/specs/keys/spec.md`, CON-03, INV-54 et SC-33.
  - `src/UserInterface/Cli/VerifyJwtConsoleCommand.php` en entier — options déclarées `VALUE_OPTIONAL`, contrôle de
    l'usage dans `query()`, lecture du fichier dans `readKeyFile()`.
  - `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php:219-268` — le fournisseur `invalidUsages` et son test.
- Test first: `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`
  - CON-03 : un JWT `RS256` forgé par le test avec un `kid`, vérifié avec `--jwks=<fichier>` qui contient la forme
    publique de sa clé avec ce `kid`, donne le code 0 et la même sortie qu'avec `--key`.
    `it_should_write_the_header_and_the_claims_of_a_jwt_verified_with_a_jwk_set`.
  - SC-33, « un usage incorrect », les cinq lignes `app:jwt:verify` (ni `--key` ni `--jwks` ; les deux ; `--jwks` avec
    `--alg` ; `--jwks` vers un chemin qui n'existe pas ; `--jwks` sans valeur) : ajoutées au fournisseur
    `invalidUsages`, vérifiées par `it_should_refuse_an_invalid_usage` de
    `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`.
  - SC-33, « un refus du domaine passe par la commande » : un fichier qui contient `{"keys":7}` donne le code 1 et une
    sortie d'erreur qui commence par `malformed_key_set:`.
    `it_should_write_the_reason_of_a_refused_jwk_set_on_the_error_output`.
- Steps:
  1. Write the tests. Run `make test R=tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`. Expected: fail,
     l'option `--jwks` n'existe pas.
  2. Ajouter l'option `--jwks` (`VALUE_OPTIONAL`) et le constructeur reçoit aussi `VerifyJwtWithKeySetHandler`. Avec
     `--jwks`, la commande appelle ce handler avec un `VerifyJwtWithKeySetQuery` ; avec `--key`, rien ne change. Le
     message d'`invalid_usage` nomme `--jwks`.
  3. Run `make test R=tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`. Expected: pass. Run `make ci`.
     Expected: pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les tests passent et `make ci` est vert.

### T08 — Créer une clé du serveur et la garder scellée

- Status: done
- Implements: INV-22, INV-30, INV-31, INV-32 (création), INV-55 (ligne « une clé est créée »), INV-56, SC-06 (scénario « un algorithme qui n'a pas de clé du serveur »), SC-24 (« ce que le stockage contient », « deux clés n'ont pas le même nonce »), SC-25 (secret invalide, création), SC-27 (création), SC-28 (ajouter, relire, octets), CON-04, CON-05, CON-11, CON-12, CON-13, DEC-04, DEC-19, DEC-24
- Files: create `src/Core/Domain/Keys/ServerKey.php`, `src/Core/Domain/Keys/KeySeal.php`,
  `src/Core/Domain/Keys/KeyStoreInterface.php`, `src/Infrastructure/Persistence/DbalKeyStore.php`,
  `src/Core/Application/Keys/KeyRefusedException.php`, `src/Core/Application/Keys/GenerateKeyCommand.php`,
  `src/Core/Application/Keys/GenerateKeyHandler.php`, `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php`,
  `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStoreTest.php`, `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php`,
  `tests/Infrastructure/Persistence/DbalKeyStoreTest.php`, `tests/Core/Domain/Keys/KeySealTest.php`,
  `tests/Core/Application/Keys/GenerateKeyHandlerTest.php` ; modify `src/Core/Domain/Jwt/RefusalReason.php`,
  `config/services.php`, `.env`, `.env.dev`, `.env.test` ; modify `.github/workflows/run-code-compliance-checks.yaml`
  seulement pour le repli `MUTATION_THREADS=1` de la règle commune
- Read first:
  - `doc/specs/keys/spec.md`, INV-22, INV-30 à INV-32, CON-04, CON-10, CON-11, CON-12, CON-13, DEC-19, la section 6
    (« cycle de vie »), SC-24, SC-25 et SC-28.
  - `CONTRIBUTING.md:48-64` — double en mémoire, suite de contrat abstraite, test de l'adaptateur.
  - `src/Core/Application/Jwt/JwtRefusedException.php` — l'exception à imiter.
  - `src/Core/Application/Jwt/VerifyJwtHandler.php` — horloge, logger, traduction d'un refus.
  - `src/Core/Domain/Jwt/KeyGenerator.php` — `generate` rend la JWK privée générée.
  - `migrations/Version20261214000000.php` — la table que l'adaptateur lit et écrit.
- Test first:
  - `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php`, un `KernelTestCase` abstrait qui déclare
    `abstract protected function createStore(): KeyStoreInterface`, hérité par `InMemoryKeyStoreTest` et
    `DbalKeyStoreTest` :
    - SC-28 : une clé ajoutée se relit par son `kid` avec son algorithme, sa forme publique, sa clé scellée octet pour
      octet et ses trois instants. `it_should_return_a_key_that_was_added`.
    - SC-28 : un `kid` inconnu rend `null`. `it_should_return_nothing_for_an_unknown_kid`.
  - `tests/Infrastructure/Persistence/DbalKeyStoreTest.php`, en plus :
    - SC-28, « une clé scellée qui contient tous les octets » : `it_should_keep_every_byte_of_a_sealed_key`.
  - `tests/Core/Domain/Keys/KeySealTest.php` :
    - INV-31, CON-11 : `open(seal($jwk), $kid)` rend une clé dont l'empreinte est `$kid`.
      `it_should_open_what_it_sealed`.
    - INV-31 : refus `unreadable_key` pour un autre secret valide, un dernier octet changé, un scellé tronqué à 10
      octets, le scellé du texte `{}`, et le scellé d'une autre clé.
      `it_should_refuse_a_sealed_key_that_is_not_the_key_of_its_kid`.
    - INV-32 : construire le scellé avec un secret vide, le base64 de 31 ou de 33 octets, un base64url sans
      remplissage dont le texte contient `-`, ou 44 caractères `!`, lève un refus `invalid_configuration`.
      `it_should_refuse_an_encryption_secret_that_is_not_the_base64_of_32_bytes`.
  - `tests/Core/Application/Keys/GenerateKeyHandlerTest.php`, avec `InMemoryKeyStore`, un `MockClock` et un
    `TestHandler` :
    - INV-22 : la clé créée est dans le stockage avec l'instant courant pour instant de création, sans instant
      d'activation ni de retrait, et le handler rend son `kid`.
      `it_should_store_an_announced_key_created_at_the_current_instant`.
    - SC-06, les quatre lignes : refus `unsupported_algorithm`, stockage inchangé.
      `it_should_refuse_an_algorithm_that_has_no_server_key`.
    - SC-24, « ce que le stockage contient » : `it_should_store_the_private_jwk_sealed_and_nowhere_in_clear`.
    - SC-24, « deux clés n'ont pas le même nonce » : `it_should_seal_two_keys_with_different_nonces`.
    - SC-25, secret invalide, création, les cinq lignes : refus `invalid_configuration`, stockage inchangé.
      `it_should_refuse_to_create_a_key_with_an_invalid_encryption_secret`.
    - CON-05, ordre : `HS256` avec un secret invalide donne `unsupported_algorithm`.
      `it_should_check_the_algorithm_before_the_encryption_secret`.
    - SC-27, création : un log `info` avec `kid` et `algorithm`. `it_should_log_the_creation_of_a_key`.
- Steps:
  1. Write the tests and the abstract suite. Run `make test R=tests/Core/Application/Keys/GenerateKeyHandlerTest.php`.
     Expected: fail, les classes n'existent pas.
  2. `RefusalReason` : ajouter `InvalidConfiguration = 'invalid_configuration'` et `UnreadableKey = 'unreadable_key'`.
  3. `final readonly class ServerKey` : `kid`, `algorithm` (`string`), `publicJwk`, `sealedPrivateJwk` (`string`,
     octets), `createdAt` (`int`), `activatedAt` (`?int`), `retiredAt` (`?int`). Les instants sont des secondes Unix
     entières.
  4. `final readonly class KeySeal` : `__construct(string $base64Secret)` (INV-32 ; `sodium_base642bin` avec
     `SODIUM_BASE64_VARIANT_ORIGINAL` exige le remplissage et lève sur un caractère hors alphabet),
     `seal(string $privateJwk): string` (CON-11), `open(string $sealed, string $kid): Key` (INV-31).
  5. `interface KeyStoreInterface` : `add(ServerKey $key): void` et `find(string $kid): ?ServerKey`. Rien d'autre :
     chaque tâche suivante ajoute l'opération dont elle a besoin.
  6. `InMemoryKeyStore` et `DbalKeyStore`. Dans l'adaptateur, un instant s'écrit par `to_timestamp(<entier>)` et se
     relit par `EXTRACT(EPOCH FROM <colonne>)::bigint`, pour rester un entier de bout en bout. À vérifier par le test
     « tous les octets » : `pdo_pgsql` rend une colonne `bytea` comme un flux, et le paramètre se lie comme un grand
     objet binaire (`Doctrine\DBAL\ParameterType::LARGE_OBJECT`).
  7. `KeyRefusedException`, sur le modèle de `JwtRefusedException`. `GenerateKeyCommand` : `algorithm` (`string`).
     `GenerateKeyHandler::__construct(KeyStoreInterface $keys, ClockInterface $clock, LoggerInterface $logger,
     string $encryptionSecret)` : crée la clé, la scelle, stocke sa forme publique à côté, journalise, rend le `kid`.
     Un refus du domaine (`RefusalException`) devient une `KeyRefusedException` de même motif et de même message,
     comme `src/Core/Application/Jwt/SignJwtHandler.php:19-23` le fait : c'est la règle de tous les handlers des clés.
  8. `config/services.php` : sous `_defaults`, une clé `bind` qui lie par son nom `$encryptionSecret` à
     `%env(KEY_ENCRYPTION_SECRET)%`. La liaison vaut pour tout service qui a un argument de ce nom : les handlers des
     tâches suivantes la reçoivent sans autre changement. `.env` :
     `KEY_ENCRYPTION_SECRET=`, vide. `.env.dev` : `KEY_ENCRYPTION_SECRET=WuA73c8dp1RklKfG6lhyObIiGd1v9deKDvfJvbSmkoQ=`.
     `.env.test` : `KEY_ENCRYPTION_SECRET=KH4McUj15Nm0TnalnxUvXgXqBSCZ2Ji681nOLPDXE3k=`. Un commentaire dit que ces
     deux valeurs ne sont pas des secrets.
  9. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  10. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
      `make ci`. Expected: pass.
- Done when: la suite de contrat passe pour le double et pour l'adaptateur, les tests du scellé et du handler
  passent, et `make ci` est vert.

### T09 — Activer une clé

- Status: done
- Implements: INV-23, INV-24, INV-25, INV-26, INV-33 (activation), INV-55 (activations, retrait), SC-17, SC-18, SC-19, SC-20, SC-25 (délai d'annonce négatif, activation), SC-27 (activations), SC-28 (activation), CON-04, CON-05, CON-12, CON-13, DEC-02, DEC-06, DEC-08, DEC-13, DEC-18, DEC-22
- Files: create `src/Core/Domain/Keys/KeyState.php`, `src/Core/Domain/Keys/Delay.php`,
  `src/Core/Domain/Keys/ActivationOutcome.php`, `src/Core/Domain/Keys/ActivationResult.php`,
  `src/Core/Application/Keys/ActivateKeyCommand.php`, `src/Core/Application/Keys/ActivateKeyHandler.php`,
  `tests/Core/Application/Keys/ActivateKeyHandlerTest.php` ; modify `src/Core/Domain/Keys/ServerKey.php`,
  `src/Core/Domain/Keys/KeyStoreInterface.php`, `src/Infrastructure/Persistence/DbalKeyStore.php`,
  `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php`, `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php`,
  `src/Core/Domain/Jwt/RefusalReason.php`, `config/services.php`, `.env`
- Read first:
  - `doc/specs/keys/spec.md`, INV-23 à INV-26, INV-33, CON-01 (format d'un instant), CON-05 (« Activer une clé »),
    CON-13, DEC-18, DEC-22, SC-17 à SC-20.
  - `src/Core/Application/Keys/GenerateKeyHandler.php` et son test — le handler et le test à imiter.
  - `src/Core/Domain/Keys/KeyStoreInterface.php`, `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php`.
- Test first:
  - `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php` :
    - SC-28 : activer une clé annoncée la rend active à l'instant donné, retire la clé active du même algorithme au
      même instant et la rend dans le résultat, et laisse intactes les clés de l'autre algorithme.
      `it_should_activate_an_announced_key_and_retire_the_active_key_of_its_algorithm`.
    - SC-28 : sans clé active pour l'algorithme, le résultat ne porte aucune clé retirée.
      `it_should_retire_nothing_when_the_algorithm_has_no_active_key`.
    - SC-28 : activer un `kid` inconnu rend le résultat « la clé n'existe pas » ; activer une clé active ou retirée
      rend « la clé n'est pas annoncée » ; aucune clé ne change.
      `it_should_change_nothing_when_the_key_is_absent_or_not_announced`.
  - `tests/Core/Application/Keys/ActivateKeyHandlerTest.php`, les clés créées par `GenerateKeyHandler` :
    - SC-17, les deux lignes de refus (86400 et 86399 ; 5 et 4) :
      `it_should_refuse_to_activate_a_key_before_the_end_of_the_announcement_delay`. La ligne 86399 vérifie aussi que
      le message contient l'instant `T0 + 86400` au format `2026-12-15T09:30:00Z`, et que la clé reste annoncée.
    - SC-17, les trois lignes où la clé devient active (86400 et 86400 ; 86400 et 90000 ; 0 et 0) :
      `it_should_activate_a_key_from_the_end_of_the_announcement_delay`.
    - SC-18 : `it_should_activate_a_key_before_the_delay_when_forced`.
    - SC-19, « la clé n'est pas annoncée », les cinq lignes :
      `it_should_refuse_to_activate_a_key_that_is_absent_or_not_announced`.
    - SC-19, « l'état passe avant le délai », les deux lignes : `it_should_check_the_state_before_the_delay`.
    - SC-20, « les deux algorithmes sont indépendants » : `it_should_retire_only_the_active_key_of_the_same_algorithm`.
    - SC-20, « la première activation ne retire rien » : `it_should_return_no_retired_key_for_a_first_activation`.
    - SC-20, « plusieurs clés annoncées » : `it_should_leave_the_other_announced_keys_announced`.
    - SC-25, délai d'annonce négatif, activation : `it_should_refuse_a_negative_announcement_delay`.
    - CON-05, ordre : avec un délai d'annonce de -1, activer un `kid` inconnu, une clé active et une clé retirée
      donne `invalid_configuration` dans les trois cas. `it_should_check_the_announcement_delay_before_the_key`.
    - SC-27, les trois lignes d'activation et « une activation qui retire une clé » :
      `it_should_log_an_activation_as_info_or_as_warning_when_forced_early` et
      `it_should_log_the_activated_key_and_the_retired_key`.
    - SC-27, refus sans log : `it_should_not_log_a_refused_activation`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Keys/ActivateKeyHandlerTest.php`. Expected: fail, les
     classes n'existent pas.
  2. `RefusalReason` : ajouter `KeyNotFound = 'key_not_found'`, `KeyNotAnnounced = 'key_not_announced'`,
     `AnnouncementDelayNotElapsed = 'announcement_delay_not_elapsed'`.
  3. `enum KeyState: string` : `Announced = 'announced'`, `Active = 'active'`, `Retired = 'retired'`.
     `ServerKey::state(): KeyState` (DEC-18) et `ServerKey::activableAt(Delay $announcement): int`.
     `final readonly class Delay` : `public int $seconds`, refus `invalid_configuration` pour un entier négatif.
  4. `enum ActivationOutcome` : `Activated`, `NotFound`, `NotAnnounced`. `final readonly class ActivationResult` :
     `outcome`, et `retired` (`?ServerKey`). `KeyStoreInterface::activate(string $kid, int $now): ActivationResult`.
     Dans `DbalKeyStore`, une transaction qui commence par `SELECT … FOR UPDATE` sur les lignes de l'algorithme de la
     clé (DEC-22), puis contrôle l'état, puis écrit.
  5. `ActivateKeyCommand` : `kid`, `force`. `ActivateKeyHandler::__construct(KeyStoreInterface $keys,
     ClockInterface $clock, LoggerInterface $logger, int $announcementDelay)`, rend le `kid` de la clé retirée ou
     `null`. Il construit d'abord le `Delay` du délai d'annonce : un délai négatif refuse avec
     `invalid_configuration` avant toute lecture, quel que soit le `kid` (ordre du CON-05). Puis il lit la clé ; si elle est annoncée, non forcée, et que l'instant courant est avant `activableAt`, il
     refuse avec `announcement_delay_not_elapsed` ; sinon il appelle `activate` et traduit son résultat : `NotFound`
     en `key_not_found`, `NotAnnounced` en `key_not_announced`. Une clé absente ou non annoncée passe donc par
     `activate`, et les deux résultats du port se testent sans concurrence. Le log est `warning` seulement quand
     l'activation est forcée avant `activableAt`.
  6. `config/services.php` : ajouter à `_defaults.bind` la liaison par nom de `$announcementDelay` à
     `%env(int:KEY_ANNOUNCEMENT_DELAY)%`. `.env` :
     `KEY_ANNOUNCEMENT_DELAY=86400`.
  7. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  8. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: la suite de contrat passe pour le double et l'adaptateur, les tests du handler passent, et `make ci` est
  vert.

### T10 — Signer avec la clé active du serveur

- Status: done
- Implements: INV-11, INV-31 (à la signature), INV-32 (signature), INV-55 (ligne `unreadable_key`), SC-23, SC-24 (« une clé scellée qui ne s'ouvre pas »), SC-25 (secret invalide, signature), SC-27 (signature), SC-28 (clé active), CON-04, CON-05, CON-13
- Files: create `src/Core/Application/Jwt/SignJwtWithServerKeyCommand.php`,
  `src/Core/Application/Jwt/SignJwtWithServerKeyHandler.php`,
  `tests/Core/Application/Jwt/SignJwtWithServerKeyHandlerTest.php` ; modify
  `src/Core/Domain/Keys/KeyStoreInterface.php`, `src/Infrastructure/Persistence/DbalKeyStore.php`,
  `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php`, `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php`,
  `src/Core/Domain/Jwt/RefusalReason.php`, `.github/workflows/run-code-compliance-checks.yaml` (le repli
  `MUTATION_THREADS=1` de la règle commune, à appliquer dans cette tâche)
- Read first:
  - `doc/specs/keys/spec.md`, INV-11, INV-31, INV-32, CON-04, CON-05 (« Signer avec une clé du serveur »), CON-13,
    SC-23, SC-24, SC-25.
  - `src/Core/Application/Jwt/SignJwtHandler.php` — le handler à imiter.
  - `src/Core/Domain/Keys/KeySeal.php` — `open` rend la clé ou refuse.
  - `tests/Core/Application/Keys/ActivateKeyHandlerTest.php` — comment un test crée et active une clé.
- Test first:
  - `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php` :
    - SC-28 : la clé active d'un algorithme est rendue ; sans clé active, `null`, même avec une clé annoncée, une clé
      retirée ou une clé active d'un autre algorithme. `it_should_return_the_active_key_of_an_algorithm_or_nothing`.
  - `tests/Core/Application/Jwt/SignJwtWithServerKeyHandlerTest.php` :
    - INV-11 : avec une clé `ES256` active, le JWT rendu porte son `kid` et se vérifie par
      `VerifyJwtWithKeySetHandler` avec un JWK Set fait de sa forme publique.
      `it_should_sign_with_the_active_key_of_the_algorithm`.
    - SC-23, les six lignes : `it_should_refuse_to_sign_without_an_active_key_for_the_algorithm`.
    - SC-24, « une clé scellée qui ne s'ouvre pas », les cinq lignes ; le test ajoute au stockage une `ServerKey`
      active dont la clé scellée est altérée : `it_should_refuse_to_sign_with_a_sealed_key_that_does_not_open`.
    - SC-25, secret invalide, signature, les cinq lignes : `it_should_refuse_to_sign_with_an_invalid_encryption_secret`.
    - CON-05, ordre : sans clé active et avec un secret invalide, `no_active_key` ; avec une clé active, un secret
      valide et un type invalide, `invalid_type`. `it_should_refuse_with_the_reason_of_the_first_failed_check`.
    - SC-27, clé illisible : un log `error` avec `kid`. `it_should_log_an_unreadable_key_as_an_error`.
    - SC-27, sans log : une signature réussie et un refus `no_active_key` n'écrivent rien.
      `it_should_log_neither_a_signature_nor_a_missing_active_key`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Jwt/SignJwtWithServerKeyHandlerTest.php`. Expected:
     fail, les classes n'existent pas.
  2. `RefusalReason` : ajouter `NoActiveKey = 'no_active_key'`. `KeyStoreInterface::active(string $algorithm):
     ?ServerKey`, dans le double et dans l'adaptateur. L'algorithme est une chaîne quelconque : `HS256` et `rs256` ne
     trouvent rien.
  3. `SignJwtWithServerKeyCommand` : `algorithm`, `type`, `claims` (`string`).
     `SignJwtWithServerKeyHandler::__construct(KeyStoreInterface $keys, LoggerInterface $logger,
     string $encryptionSecret)` : clé active, puis `KeySeal`, puis `open`, puis `Jwt::sign`. `$encryptionSecret` est
     déjà lié par nom dans `config/services.php` : ce fichier ne change pas. Il lève
     `JwtRefusedException` pour tout motif, et journalise `unreadable_key` en `error` avec le `kid`.
  4. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  5. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les tests passent pour le double et l'adaptateur, et `make ci` est vert.

### T11 — Le JWK Set publié

- Status: done
- Implements: INV-12, INV-13, INV-33 (JWK Set publié), INV-51 (valeur de `max-age`), SC-09, SC-25 (délai d'annonce négatif, JWK Set publié), SC-26 (« la durée de cache »), SC-28 (toutes les clés), CON-04, CON-09, DEC-11, DEC-19, DEC-23
- Files: create `src/Core/Application/Keys/GetJwkSetQuery.php`, `src/Core/Application/Keys/GetJwkSetHandler.php`,
  `src/Core/Application/Keys/PublishedJwkSet.php`, `tests/Core/Application/Keys/GetJwkSetHandlerTest.php` ; modify
  `src/Core/Domain/Jwt/JwkSet.php`, `src/Core/Domain/Keys/KeyStoreInterface.php`,
  `src/Infrastructure/Persistence/DbalKeyStore.php`, `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php`,
  `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php`
- Read first:
  - `doc/specs/keys/spec.md`, INV-12, INV-13, INV-33, INV-51, CON-04, CON-09, DEC-19, SC-09, SC-26.
  - `src/Core/Domain/Jwt/JwkSet.php` — la lecture existe ; l'écriture s'y ajoute.
  - `tests/Core/Application/Keys/ActivateKeyHandlerTest.php` — comment un test crée et active des clés.
- Test first:
  - `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php` :
    - SC-28 : toutes les clés se relisent dans l'ordre de l'instant de création, puis du `kid` comparé octet par
      octet ; un stockage vide rend une liste vide. `it_should_return_all_keys_by_creation_instant_then_kid`.
  - `tests/Core/Application/Keys/GetJwkSetHandlerTest.php` :
    - SC-09, « aucune clé » : `it_should_publish_an_empty_jwk_set_without_keys`.
    - SC-09, « des clés dans les trois états » : le texte est exactement `{"keys":[<k1>,<k2>,<k3>]}`, chaque élément
      étant la forme publique stockée, et aucun élément n'a de membre privé.
      `it_should_publish_the_public_form_of_every_key_in_creation_order`.
    - SC-09, « deux clés créées au même instant » : `it_should_order_the_keys_of_one_instant_by_kid`.
    - SC-26, « la durée de cache », les cinq lignes :
      `it_should_cap_the_cache_duration_at_one_hour_and_at_the_announcement_delay`.
    - SC-25, délai d'annonce négatif : refus `invalid_configuration`. `it_should_refuse_a_negative_announcement_delay`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Keys/GetJwkSetHandlerTest.php`. Expected: fail, les
     classes n'existent pas.
  2. `JwkSet::write(array $publicJwks): string` (`list<string>` en entrée) : le texte d'INV-12, par concaténation des
     formes publiques, sans les redécoder. `KeyStoreInterface::all(): array` (`list<ServerKey>`). Dans l'adaptateur,
     l'ordre du `kid` est `ORDER BY created_at, kid COLLATE "C"`.
  3. `GetJwkSetQuery`, sans champ. `final readonly class PublishedJwkSet` : `json` (`string`), `maxAge` (`int`).
     `GetJwkSetHandler::__construct(KeyStoreInterface $keys, int $announcementDelay)` : `maxAge` est le plus petit de
     3 600 et du délai d'annonce, contrôlé par `Delay`. Il lève `KeyRefusedException`. `$announcementDelay` est déjà
     lié par nom dans `config/services.php` : ce fichier ne change pas.
  4. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  5. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les tests passent pour le double et l'adaptateur, et `make ci` est vert.

### T12 — Lister les clés

- Status: done
- Implements: INV-33 (liste), SC-25 (délais négatifs, liste), CON-04, CON-12, DEC-21
- Files: create `src/Core/Application/Keys/ListKeysQuery.php`, `src/Core/Application/Keys/ListKeysHandler.php`,
  `src/Core/Application/Keys/ListedKey.php`, `tests/Core/Application/Keys/ListKeysHandlerTest.php` ; modify
  `src/Core/Domain/Keys/ServerKey.php`, `config/services.php`, `.env`
- Read first:
  - `doc/specs/keys/spec.md`, CON-01 (« prochain instant »), CON-04 (ligne `ListKeysHandler`), INV-33, SC-25.
  - `src/Core/Domain/Keys/ServerKey.php` — `state()` et `activableAt()` existent.
  - `src/Core/Application/Keys/GetJwkSetHandler.php` — un handler de lecture à imiter.
- Test first: `tests/Core/Application/Keys/ListKeysHandlerTest.php`
  - CON-04 : avec un délai d'annonce de 3 600 et un délai de rétention de 7 200, une clé `RS256` créée à `T0` et
    activée à `T0 + 3600`, retirée à `T0 + 10800` par l'activation d'une seconde clé `RS256` créée à `T0 + 7200`, et
    une clé `ES256` créée à `T0 + 12600` : la liste rend, dans cet ordre, `retired` avec `T0 + 18000`, `active` avec
    `null`, `announced` avec `T0 + 16200`, chacune avec son `kid` et son algorithme.
    `it_should_list_each_key_with_its_state_and_its_next_permitted_instant`.
  - CON-04 : sans clé, une liste vide. `it_should_list_nothing_without_keys`.
  - SC-25, « un délai négatif », les deux lignes « je liste » : refus `invalid_configuration` pour un délai d'annonce
    de -1, et pour un délai de rétention de -1. `it_should_refuse_a_negative_delay`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Keys/ListKeysHandlerTest.php`. Expected: fail, les
     classes n'existent pas.
  2. `ServerKey::removableAt(Delay $retention): int` : l'instant de retrait plus le délai.
  3. `ListKeysQuery`, sans champ. `final readonly class ListedKey` : `kid`, `algorithm`, `state` (`string`),
     `nextTransitionAt` (`?int`). `ListKeysHandler::__construct(KeyStoreInterface $keys, int $announcementDelay,
     int $retentionDelay)`, rend `list<ListedKey>` dans l'ordre de `all()`. Il lève `KeyRefusedException`.
  4. `config/services.php` : ajouter à `_defaults.bind` la liaison par nom de `$retentionDelay` à
     `%env(int:KEY_RETENTION_DELAY)%`. `.env` :
     `KEY_RETENTION_DELAY=86400`.
  5. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  6. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les tests passent et `make ci` est vert.

### T13 — Purger et supprimer, et la rotation complète

- Status: done
- Implements: INV-27, INV-28, INV-29, INV-33 (purge), INV-55 (purge, suppression), SC-16, SC-21, SC-22, SC-25 (délai de rétention négatif, purge), SC-27 (purge, suppression), SC-28 (supprimer), CON-04, CON-13, DEC-07, DEC-12
- Files: create `src/Core/Application/Keys/PruneKeysCommand.php`, `src/Core/Application/Keys/PruneKeysHandler.php`,
  `src/Core/Application/Keys/RemoveKeyCommand.php`, `src/Core/Application/Keys/RemoveKeyHandler.php`,
  `tests/Core/Application/Keys/PruneKeysHandlerTest.php`, `tests/Core/Application/Keys/RemoveKeyHandlerTest.php`,
  `tests/Core/Application/Keys/KeyRotationTest.php` ; modify `src/Core/Domain/Keys/KeyStoreInterface.php`,
  `src/Infrastructure/Persistence/DbalKeyStore.php`, `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php`,
  `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php`
- Read first:
  - `doc/specs/keys/spec.md`, INV-27 à INV-29, CON-04, CON-13, SC-16, SC-21, SC-22, et les « Conventions » de la
    section 7.
  - `src/Core/Application/Keys/ActivateKeyHandler.php`, `ListKeysHandler.php`, `GetJwkSetHandler.php`,
    `src/Core/Application/Jwt/SignJwtWithServerKeyHandler.php`, `VerifyJwtWithKeySetHandler.php` — les handlers que
    `KeyRotationTest` enchaîne.
- Test first:
  - `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php` :
    - SC-28 : supprimer une clé l'efface et rend `true` ; supprimer un `kid` inconnu rend `false` et ne change rien.
      `it_should_remove_a_key_and_tell_whether_it_existed`.
  - `tests/Core/Application/Keys/KeyRotationTest.php` :
    - SC-16, en entier, avec tous les handlers et un seul `InMemoryKeyStore` :
      `it_should_verify_a_jwt_signed_before_a_rotation_until_its_key_is_pruned`.
  - `tests/Core/Application/Keys/PruneKeysHandlerTest.php` :
    - SC-21, « la borne du délai de rétention », les trois lignes :
      `it_should_prune_a_retired_key_only_from_the_end_of_the_retention_delay`.
    - SC-21, « plusieurs clés à purger » : `it_should_prune_every_due_key_in_creation_order_and_no_other`.
    - SC-25, délai de rétention négatif : `it_should_refuse_a_negative_retention_delay`.
    - SC-27 : un log `info` avec `kid` par clé purgée, aucun log quand rien n'est à purger.
      `it_should_log_each_pruned_key_and_nothing_else`.
  - `tests/Core/Application/Keys/RemoveKeyHandlerTest.php` :
    - SC-22, « la clé active » : `it_should_remove_the_active_key_without_promoting_another`.
    - SC-22, « les autres états », les deux lignes : `it_should_remove_a_key_whatever_its_state`.
    - SC-22, « un kid inconnu » : `it_should_refuse_to_remove_an_unknown_kid`.
    - SC-27 : un log `warning` avec `kid` et `state` valant l'état qu'avait la clé ; aucun log pour un `kid` inconnu.
      `it_should_log_a_removal_as_a_warning_with_the_state_of_the_key`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Keys/KeyRotationTest.php`. Expected: fail, les classes
     n'existent pas.
  2. `KeyStoreInterface::remove(string $kid): bool`, dans le double et dans l'adaptateur.
  3. `PruneKeysCommand`, sans champ. `PruneKeysHandler::__construct(KeyStoreInterface $keys, ClockInterface $clock,
     LoggerInterface $logger, int $retentionDelay)` : pour chaque clé retirée de `all()` dont `removableAt` est
     inférieur ou égal à l'instant courant, `remove` ; rend les `kid`. `RemoveKeyCommand` : `kid`.
     `RemoveKeyHandler::__construct(KeyStoreInterface $keys, LoggerInterface $logger)` : lit la clé pour son état,
     la supprime, journalise ; `key_not_found` si elle n'existe pas. Les deux lèvent `KeyRefusedException`.
     `$retentionDelay` est déjà lié par nom dans `config/services.php` : ce fichier ne change pas.
  4. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  5. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: `KeyRotationTest` passe, les tests passent pour le double et l'adaptateur, et `make ci` est vert.

### T14 — Les cinq commandes des clés

- Status: done
- Implements: INV-52, INV-53, INV-55 (liste), SC-27 (aucun log, liste), SC-29, SC-30, SC-31, CON-01, DEC-07, DEC-21, DEC-25
- Files: create `src/UserInterface/Cli/GenerateKeyConsoleCommand.php`,
  `src/UserInterface/Cli/ActivateKeyConsoleCommand.php`, `src/UserInterface/Cli/PruneKeysConsoleCommand.php`,
  `src/UserInterface/Cli/RemoveKeyConsoleCommand.php`, `src/UserInterface/Cli/ListKeysConsoleCommand.php`,
  `tests/UserInterface/Cli/KeyConsoleCommandsTest.php`
- Read first:
  - `doc/specs/keys/spec.md`, CON-01, INV-52, INV-53, SC-29, SC-30, SC-31.
  - `src/UserInterface/Cli/SignJwtConsoleCommand.php` en entier — attribut `#[AsCommand]`, argument déclaré
    facultatif, méthode `refuse`, constante `INVALID_USAGE` : le modèle des cinq commandes.
  - `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php:360-378` — noyau démarré, horloge remplacée,
    `CommandTester`.
  - « Test strategy » de ce plan — comment un test fonctionnel change un réglage.
- Test first: `tests/UserInterface/Cli/KeyConsoleCommandsTest.php`, un `KernelTestCase` contre la base réelle.
  - SC-29, « une rotation en ligne de commande » : `it_should_write_one_line_per_changed_key_during_a_rotation`.
  - SC-29, « forcer » : `it_should_activate_a_key_before_the_delay_with_the_force_option`.
  - SC-30, les neuf lignes : code 1, sortie standard vide, sortie d'erreur qui commence par le motif suivi de `:`.
    `it_should_write_the_reason_of_a_refusal_on_the_error_output`.
  - SC-31, « les trois états » : `it_should_list_each_key_with_its_state_and_its_next_instant_in_utc`.
  - SC-31, « aucune clé » : `it_should_list_nothing_without_keys`.
  - SC-27, « aucun log », ligne « je liste » : avec un `TestHandler` posé sur le logger `app` du container, comme
    `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php:332`, `app:keys:list` n'écrit aucun log.
    `it_should_log_nothing_when_listing_the_keys`.
- Steps:
  1. Write the tests. Run `make test R=tests/UserInterface/Cli/KeyConsoleCommandsTest.php`. Expected: fail, les
     commandes n'existent pas.
  2. Écrire les cinq commandes : `app:keys:generate`, `app:keys:activate`, `app:keys:prune`, `app:keys:remove`,
     `app:keys:list`. Chacune reçoit son handler, contrôle elle-même la présence de son argument (absent ou vide :
     `invalid_usage`), écrit les lignes du CON-01 en `OUTPUT_RAW`, et traduit une `KeyRefusedException` en refus. Un
     instant s'écrit par `gmdate('Y-m-d\TH:i:s\Z', $instant)`.
  3. Run `make test R=tests/UserInterface/Cli/KeyConsoleCommandsTest.php`. Expected: pass. Run `make ci`. Expected:
     pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les cinq tests passent et `make ci` est vert.

### T15 — `app:jwt:sign --server-key`

- Status: done
- Implements: INV-54 (partie `sign`), SC-33 (lignes `app:jwt:sign` de « un usage incorrect », et « sans clé active »), CON-02
- Files: modify `src/UserInterface/Cli/SignJwtConsoleCommand.php`,
  `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`
- Read first:
  - `doc/specs/keys/spec.md`, CON-02, INV-54, SC-33.
  - `src/UserInterface/Cli/SignJwtConsoleCommand.php` en entier.
  - `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php` — le fournisseur des usages incorrects et son test.
  - `tests/UserInterface/Cli/KeyConsoleCommandsTest.php` — comment un test fonctionnel crée et active une clé.
- Test first: `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`
  - CON-02 : avec une clé `ES256` active, `--server-key --alg=ES256 --typ=JWT '{"iss":"https://as.example","exp":4102444800}'`
    donne le code 0 et un JWT suivi d'un saut de ligne, dont l'en-tête porte le `kid` de la clé.
    `it_should_sign_with_the_active_key_of_the_server`.
  - SC-33, « un usage incorrect », les trois lignes `app:jwt:sign` (ni `--key` ni `--server-key` ; les deux ;
    `--server-key` sans `--alg`) : ajoutées au fournisseur des usages incorrects de la classe, vérifiées par
    `it_should_refuse_an_invalid_usage` de `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`.
  - SC-33, « sans clé active » : code 1, sortie d'erreur qui commence par `no_active_key:`.
    `it_should_write_the_reason_when_no_key_is_active`.
- Steps:
  1. Write the tests. Run `make test R=tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`. Expected: fail,
     l'option `--server-key` n'existe pas.
  2. Ajouter l'option `--server-key` (`VALUE_NONE`), et le constructeur reçoit aussi `SignJwtWithServerKeyHandler`.
     Avec `--server-key`, la commande appelle ce handler ; avec `--key`, rien ne change. Le message d'`invalid_usage`
     nomme `--server-key`.
  3. Run `make test R=tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`. Expected: pass. Run `make ci`. Expected:
     pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les tests passent et `make ci` est vert.

### T16 — La route du JWK Set, et les contrôles de bout en bout

- Status: done
- Implements: INV-32 (les opérations qui ne dépendent pas du secret), INV-33 (route), INV-34, INV-50, INV-51, INV-55 (JWK Set publié), SC-27 (aucun log, JWK Set publié), SC-25 (les opérations qui réussissent avec un secret invalide), SC-26 (« la réponse », « aucune clé », « un délai d'annonce négatif », « l'en-tête de cache »), SC-32, SC-33 (« signer avec la clé du serveur et vérifier avec le JWK Set publié »), CON-06, DEC-11, DEC-23
- Files: create `src/UserInterface/Http/GetJwkSetController.php`,
  `tests/UserInterface/Http/GetJwkSetControllerTest.php`, `tests/UserInterface/KeySecretsTest.php` ; modify
  `config/packages/nelmio_api_doc.php`, `openapi.yaml`
- Read first:
  - `doc/specs/keys/spec.md`, CON-06, INV-32, INV-34, INV-50, INV-51, SC-25, SC-26, SC-32, SC-33.
  - `src/Shared/UserInterface/Http/ReadinessController.php` et
    `tests/Shared/UserInterface/Http/ReadinessControllerTest.php` — le contrôleur, ses attributs `OA\` et son test.
  - `config/packages/nelmio_api_doc.php:19-21` — les tags.
  - `doc/modules/http-api.md:1-6` — `openapi.yaml` est généré.
  - `tests/UserInterface/Cli/KeyConsoleCommandsTest.php` — créer, activer et régler les délais dans un test
    fonctionnel.
- Test first:
  - `tests/UserInterface/Http/GetJwkSetControllerTest.php`, un `WebTestCase` :
    - SC-26, « la réponse » : `it_should_serve_the_published_jwk_set_as_a_jwk_set_document`.
    - SC-26, « aucune clé » : `it_should_serve_an_empty_jwk_set_without_keys`.
    - SC-26, « l'en-tête de cache » : `it_should_let_caches_keep_the_jwk_set_for_at_most_one_hour`.
    - SC-26, « un délai d'annonce négatif » : `it_should_answer_500_with_a_negative_announcement_delay`.
    - SC-27, « aucun log », ligne « je demande le JWK Set publié » : avec un `TestHandler` posé sur le logger `app`
      du container, la route n'écrit aucun log. `it_should_log_nothing_when_serving_the_jwk_set`.
    - SC-33, « signer avec la clé du serveur et vérifier avec le JWK Set publié » : le corps de la route, écrit dans
      un fichier, passe à `app:jwt:verify --jwks`.
      `it_should_verify_with_the_served_jwk_set_a_jwt_signed_with_the_server_key`.
  - `tests/UserInterface/KeySecretsTest.php`, un `WebTestCase` :
    - SC-32, « tout ce que le serveur écrit pendant une rotation » ; les valeurs secrètes se lisent en déchiffrant chaque
      clé scellée dans le test (`sodium_crypto_secretbox_open`, comme
      `tests/Core/Application/Keys/GenerateKeyHandlerTest.php` : `KeySeal::open` rend une `Key`, qui ne montre aucun
      membre privé), et les logs se capturent avec un `TestHandler` posé sur le logger `app` :
      `it_should_write_no_private_member_and_no_secret_during_a_rotation`.
    - SC-32, « le refus d'une clé illisible » : `it_should_show_nothing_of_a_sealed_key_that_does_not_open`.
    - SC-25, « un secret de chiffrement invalide », la dernière ligne : avec `KEY_ENCRYPTION_SECRET` valant `!`,
      `app:keys:list`, la route, `app:keys:prune` et `app:keys:remove` réussissent.
      `it_should_run_what_needs_no_encryption_secret_with_an_invalid_one`.
- Steps:
  1. Write the tests. Run `make test R=tests/UserInterface/Http/GetJwkSetControllerTest.php`. Expected: fail, la route
     répond 404. Dans `KeySecretsTest`, le test du secret invalide échoue sur la route seulement.
  2. `GetJwkSetController` : `#[Route('/.well-known/jwks.json', methods: ['GET'])]`, appelle `GetJwkSetHandler`,
     répond 200 avec `Content-Type: application/jwk-set+json`, le corps `json`, et un `Cache-Control` public avec
     `max-age` valant `maxAge`. Il ne rattrape pas `KeyRefusedException`. Attributs `OA\Get` et `OA\Response` : route
     publique (`security: []`), tag `Keys`, réponse 200 de type `application/jwk-set+json`. Ajouter le tag `Keys` à
     `config/packages/nelmio_api_doc.php`.
  3. Run `make openapi`. Run `make openapi-lint`. Expected: pass. Un constat Redocly se corrige dans les attributs ;
     s'il ne correspond à rien de réel, s'arrêter et proposer l'entrée d'exclusion, sans l'écrire.
  4. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  5. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les tests passent, `openapi.yaml` décrit la route, et `make ci` est vert.

### T17 — La spec de `jwt` renvoie à celle de `keys`

- Status: done
- Implements: DEC-17
- Files: modify `doc/specs/jwt/spec.md`
- Read first:
  - `doc/specs/keys/spec.md`, section 4.1, tableau « Ce que cette spec remplace dans `jwt` », et DEC-17.
  - `doc/specs/jwt/spec.md` — les dix identifiants : INV-14 (ligne 92), INV-16, DEC-16 (ligne 424), DEC-18 (ligne 442),
    CON-01, CON-02, CON-04, CON-07, SC-05, SC-17.
- Test first: la tâche ne touche que de la documentation, donc aucun test PHPUnit. Le contrôle à lancer d'abord est
  `grep -c "Remplacé par \`doc/specs/keys/spec.md\`" doc/specs/jwt/spec.md`, qui rend 0 avant la tâche.
- Steps:
  1. À côté de chacun des dix identifiants, ajouter la mention
     « Remplacé par `doc/specs/keys/spec.md`, <identifiant> », avec l'identifiant du tableau de la spec de `keys` :
     INV-14, CON-07 et SC-17 → INV-05, CON-07 et SC-05 ; INV-16 et SC-05 → INV-10 et SC-08 ; DEC-16 → DEC-09 et
     DEC-10 ; DEC-18 → DEC-05 ; CON-01 → CON-02 ; CON-02 → CON-03 ; CON-04 → CON-05. Pour une ligne de tableau, la
     mention va à la fin de la cellule « Rule » ; pour un titre, sur la ligne qui le suit. Rien d'autre ne change
     dans ce fichier.
  2. Run `grep -c "Remplacé par \`doc/specs/keys/spec.md\`" doc/specs/jwt/spec.md`. Expected: 10.
  3. Refactor: relire les dix mentions, une forme unique. Run la même commande. Expected: 10.
- Done when: la commande rend 10, `git diff origin/main -- doc/specs/jwt/spec.md` ne retire que les deux lignes de tableau d'INV-14 et d'INV-16, réécrites avec leur texte d'origine entier suivi de la mention, et
  `make ci` est vert.

### T18 — La clé du serveur porte les règles de son cycle de vie

- Status: done
- Implements: section 6 de la spec (« *Clé du serveur* : […] Elle dit son état, si elle peut être activée à un instant donné […], et si elle peut être purgée à un instant donné »), INV-22, INV-23, INV-24, INV-27. Tâche ajoutée le 14 décembre 2026 après une revue d'architecture, avec l'accord de Nicolas : T09 et T12 avaient demandé des instants (`activableAt`, `removableAt`) là où la spec demande des réponses, et `removableAt` rend un instant faux pour une clé qui n'est pas retirée.
- Files: modify `src/Core/Domain/Keys/ServerKey.php`, `src/Core/Application/Keys/GenerateKeyHandler.php`,
  `src/Core/Application/Keys/ActivateKeyHandler.php`, `src/Core/Application/Keys/ListKeysHandler.php`,
  `src/Core/Application/Keys/PruneKeysHandler.php`, `src/Infrastructure/Persistence/DbalKeyStore.php`,
  `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php`
- Read first:
  - `doc/specs/keys/spec.md`, section 6 (« cycle de vie »), INV-22 à INV-27, DEC-18, DEC-22.
  - Les sept fichiers de « Files », en entier.
  - `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php`, `tests/Core/Application/Keys/ActivateKeyHandlerTest.php`,
    `ListKeysHandlerTest.php`, `PruneKeysHandlerTest.php` — le comportement qui ne doit pas changer.
- Test first: le comportement observable ne change pas, donc aucun test n'est ajouté ni modifié, et le double
  `InMemoryKeyStore.php` est le seul fichier de `tests/` touché. Le filet est la suite existante, dont
  `it_should_prune_every_due_key_in_creation_order_and_no_other`,
  `it_should_list_each_key_with_its_state_and_its_next_permitted_instant` et la suite de contrat du port. Elle doit
  être verte avant la première modification et après chaque étape. Si un mutant survit, la règle commune s'applique :
  le code que rien ne demande se retire.
- Steps:
  1. Run `make test`. Expected: pass.
  2. `ServerKey` garde son constructeur public et ses sept propriétés : l'adaptateur relit une ligne par lui, et les
     tests s'en servent. Il gagne :
     - `public static function announce(string $kid, string $algorithm, string $publicJwk, string $sealedPrivateJwk,
       int $now): self` : une clé créée à `$now`, sans instant d'activation ni de retrait ;
     - `public function activate(int $now): self` et `public function retire(int $now): self` : une copie de la clé
       avec cet instant d'activation, ou cet instant de retrait, et les autres propriétés inchangées ;
     - `public function isTooEarlyToActivate(int $now, Delay $announcement): bool` : vrai seulement pour une clé
       annoncée, quand `$now` est strictement avant `activableAt` ;
     - `public function isPrunable(int $now, Delay $retention): bool` : vrai seulement pour une clé retirée, quand
       l'instant de retrait plus le délai est inférieur ou égal à `$now` ;
     - `public function nextTransitionAt(Delay $announcement, Delay $retention): ?int` : `activableAt` pour une clé
       annoncée, l'instant de retrait plus le délai pour une clé retirée, `null` pour une clé active.
     `activableAt` reste publique : le message du refus en a besoin (INV-23). `removableAt` disparaît de l'interface
     publique. `activate` et `retire` ne contrôlent pas l'état : INV-24 confie ce contrôle à l'opération du stockage,
     et le docblock de chacune le dit.
  3. `GenerateKeyHandler` crée la clé par `ServerKey::announce`. `ActivateKeyHandler` refuse avec
     `isTooEarlyToActivate` quand la commande ne force pas, et choisit le niveau `warning` avec la même méthode ; sa
     méthode privée `isTooEarly` disparaît. `PruneKeysHandler` appelle `isPrunable` ; `isDue` disparaît.
     `ListKeysHandler` appelle `nextTransitionAt` au lieu de son `match`.
  4. `DbalKeyStore::activate` garde son verrou, sa transaction, ses contrôles et l'ordre de ses écritures (le retrait
     avant l'activation, à cause de l'index unique). Il construit les deux clés par `retire` et `activate`, et les
     écrit par une seule méthode privée qui met à jour `activated_at` et `retired_at` de la ligne du `kid`.
     `InMemoryKeyStore::activate` utilise les mêmes méthodes ; sa méthode privée `withInstants` disparaît.
  5. Run `make test`. Expected: pass, with the same number of tests as in step 1. Run `make ci MUTATION_THREADS=1`.
     Expected: pass.
- Done when: `grep -rn 'removableAt' src tests` ne rend rien, `grep -rn 'KeyState' src/Core/Application` ne rend rien,
  `git status --short tests` ne montre que `InMemoryKeyStore.php`, et `make ci MUTATION_THREADS=1` est vert.

### T19 — Un seul protocole pour les commandes console

- Status: done
- Implements: INV-53, INV-54, CON-01, CON-02, CON-03. Tâche ajoutée le 14 décembre 2026 après une revue d'architecture, avec l'accord de Nicolas : la méthode `refuse` est recopiée dans sept commandes, la constante `INVALID_USAGE` dans cinq, la lecture d'un fichier dans deux.
- Files: create `src/UserInterface/Cli/ConsoleProtocol.php` ; modify
  `src/UserInterface/Cli/ActivateKeyConsoleCommand.php`, `src/UserInterface/Cli/GenerateKeyConsoleCommand.php`,
  `src/UserInterface/Cli/ListKeysConsoleCommand.php`, `src/UserInterface/Cli/PruneKeysConsoleCommand.php`,
  `src/UserInterface/Cli/RemoveKeyConsoleCommand.php`, `src/UserInterface/Cli/SignJwtConsoleCommand.php`,
  `src/UserInterface/Cli/VerifyJwtConsoleCommand.php`
- Read first:
  - `doc/specs/keys/spec.md`, INV-53, INV-54, CON-01 à CON-03.
  - Les sept commandes, en entier.
  - `src/Core/Domain/Jwt/Base64Url.php` — la forme d'une classe `final` à méthodes statiques dans ce dépôt.
- Test first: le comportement observable ne change pas, donc aucun fichier de `tests/` n'est touché. Le filet est
  `tests/UserInterface/Cli/KeyConsoleCommandsTest.php`, `SignJwtConsoleCommandTest.php` et
  `VerifyJwtConsoleCommandTest.php`. Ils doivent être verts avant la première modification et après chaque étape.
- Steps:
  1. Run `make test`. Expected: pass.
  2. Créer `final class ConsoleProtocol`, à méthodes statiques, sans état :
     - `refuse(OutputInterface $output, string $reason, string $message): int` : le corps actuel de `refuse` ;
     - `refuseUsage(OutputInterface $output, string $message): int` : un refus de motif `invalid_usage`. La
       constante `INVALID_USAGE` et son commentaire vivent ici, en privé ;
     - `option(InputInterface $input, string $name): ?string` : la méthode actuelle de `VerifyJwtConsoleCommand` ;
     - `filledArgument(InputInterface $input, string $name): ?string` : l'argument, ou `null` s'il est absent ou vide ;
     - `fileContent(?string $path): ?string` : la méthode actuelle `readFile` de `VerifyJwtConsoleCommand`, avec son
       commentaire sur `is_file`.
  3. Les sept commandes passent par elle ; leurs copies privées disparaissent. `filledArgument` sert aux trois
     commandes des clés qui ont un argument. `claims` de `app:jwt:sign` et `token` de `app:jwt:verify` gardent leur
     contrôle actuel, où un texte vide n'est pas un argument manquant. De même, `--server-key --alg=` (valeur vide)
     garde son résultat actuel : ce cas se décide à la dérive, pas ici. Aucun message ne change.
  4. Run `make test`. Expected: pass, with the same number of tests as in step 1. Run `make ci MUTATION_THREADS=1`.
     Expected: pass.
- Done when: `grep -rnE 'getErrorOutput|file_get_contents\(|invalid_usage.;' src/UserInterface/Cli` ne rend que des
  lignes de `ConsoleProtocol.php`, `git status --short tests` ne rend rien, et `make ci MUTATION_THREADS=1` est vert.

### T20 — Un `--alg` vide avec `--server-key` est un usage incorrect

- Status: done
- Implements: INV-54, SC-33 (ligne « `app:jwt:sign --server-key --alg=`, valeur vide »), CON-02, DEC-28. Tâche ajoutée au contrôle de dérive (X6).
- Files: modify `src/UserInterface/Cli/SignJwtConsoleCommand.php`, `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`
- Read first:
  - `doc/specs/keys/spec.md`, INV-54, CON-02, DEC-28, SC-33.
  - `src/UserInterface/Cli/SignJwtConsoleCommand.php`, `serverKeyCommand` — c'est là que l'absence de `--alg` se contrôle.
  - `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`, `invalidUsages` — le fournisseur à compléter.
- Test first: `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`
  - SC-33 : une ligne `server key with an empty algorithm` dans `invalidUsages`, avec `--server-key`, `--alg` valant
    la chaîne vide, `--typ` et des claims corrects. `it_should_refuse_an_invalid_usage`.
- Steps:
  1. Write the test row. Run `make test R=tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`. Expected: fail, la
     sortie d'erreur commence par `no_active_key:`.
  2. Dans `serverKeyCommand`, un algorithme vide rend `null`, comme un algorithme absent. Compléter le docblock. Le
     chemin de `--key` ne change pas.
  3. Run `make test`. Expected: pass. Run `make ci MUTATION_THREADS=1`. Expected: pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci MUTATION_THREADS=1`. Expected: pass.
- Done when: la nouvelle ligne du test passe et `make ci MUTATION_THREADS=1` est vert.
