---
feature: clients
status: approved
spec: doc/specs/clients/spec.md
base: 41a88aa2fba4861311f0e58e9e0c982d56ab8936
---

# Plan — clients

## Commands

Vérifiées dans le `Makefile` le 18 décembre 2026. PHP et Composer ne tournent qu'en conteneur (`AGENTS.md:37`).

- Run one test file: `make test R=tests/<chemin>/<Fichier>Test.php`
- Run the test suite: `make test`
- Checks:
  - `make check-format` — PHP CS Fixer (`make format` corrige)
  - `make static-code-analysis` — PHPStan `max`
  - `make deptrac` — règles d'architecture
  - `make lint-container` — container de production
  - `make openapi-check` et `make openapi-lint` — `openapi.yaml` à jour et valide. Cette feature n'ajoute aucune route :
    `openapi.yaml` ne change pas
  - `make composer-audit` — failles connues
  - `make crap` — couverture 100 % et CRAP < 9
  - `make mutation` — MSI 100 %
  - `make ci` — tout le gate, celui de la CI (`.github/workflows/run-code-compliance-checks.yaml`)
- Run locally: `make install && make up`, puis `make migrate`. Une commande se lance par `make console CMD="…"`.

**Règle commune à toutes les tâches.** Une tâche est finie quand `make ci` est vert avec le seul code de cette tâche
et des précédentes. `make ci` se lance sans `MUTATION_DIFF_BASE` : avec une base de diff, Infection ne mute pas un
fichier que git ne suit pas encore, et un fichier créé par la tâche ne l'est qu'une fois la tâche commitée. Un mutant
qui survit se traite dans l'ordre de `CONTRIBUTING.md:98-106` : retirer le code que rien ne demande, sinon écrire le
test qui manquait ; ne jamais ajouter soi-même une entrée d'exclusion (`infection.json5`), s'arrêter et la proposer.

**Constats d'essai du plan.** PHP 8.5.13, image `postgres:18-alpine` du dépôt, Doctrine DBAL 4 et
`dama/doctrine-test-bundle` (`composer.json`), le 18 décembre 2026, dans un `KernelTestCase` lancé par `make test`,
sur la connexion `Doctrine\DBAL\Connection` du container, puis supprimé. Un cas par ligne.

| Constat | Code exécuté |
|---|---|
| La table se crée, et accepte une ligne `client_secret` avec 64 chiffres hexadécimaux et une ligne `none` sans empreinte | Le `CREATE TABLE client` de T01, à la lettre, puis `INSERT INTO client (client_id, name, authentication_method, secret_hash, created_at, disabled_at) VALUES (?, ?, ?, ?, to_timestamp(?), to_timestamp(?))` |
| Chacune des cinq lignes incohérentes du SC-12 est refusée par le SQLSTATE `23514`, et par la contrainte que T01 lui associe. Une empreinte suivie d'un saut de ligne est refusée aussi | Le même `INSERT`, avec les valeurs de T01 |
| Un second `INSERT` de même `client_id` lève `Doctrine\DBAL\Exception\UniqueConstraintViolationException` (SQLSTATE `23505`). Lancé dans `$connection->transactional(...)`, il laisse la transaction du test utilisable : la première ligne se relit ensuite, inchangée. Sans `transactional`, PostgreSQL refuse toute requête suivante de la transaction | `$connection->transactional(static fn () => $connection->executeStatement($insert, […]))`, puis un `SELECT` |
| Le nom `Facturation é€ – API` se relit octet pour octet ; `created_at` et `disabled_at` se relisent en `int`, ou `null` | `SELECT client_id, name, authentication_method, secret_hash, EXTRACT(EPOCH FROM created_at)::bigint AS created_at, EXTRACT(EPOCH FROM disabled_at)::bigint AS disabled_at FROM client WHERE client_id = ?` par `fetchAssociative` |
| À instant de création égal, l'ordre est `…B`, `…_`, `…a` : celui des octets | `SELECT client_id FROM client ORDER BY created_at, client_id COLLATE "C"`, cinq lignes dont trois au même instant |
| `executeStatement` rend l'entier `1` quand l'écriture conditionnelle touche la ligne, `0` sinon | `UPDATE client SET disabled_at = to_timestamp(?) WHERE client_id = ? AND disabled_at IS NULL`, deux fois de suite ; `UPDATE client SET disabled_at = NULL WHERE client_id = ? AND disabled_at IS NOT NULL` ; `UPDATE client SET secret_hash = ? WHERE client_id = ? AND authentication_method = 'client_secret'`, sur un client public puis sur un client confidentiel |
| Un `UPDATE` dont le paramètre `client_id` est l'octet `0xFF` lève une erreur, SQLSTATE `22021` ; la chaîne vide, 10 000 fois `a` et un `client_id` suivi de `=` rendent `0`, sans erreur | Le deuxième `UPDATE` ci-dessus, avec chacune des quatre valeurs |

## Test strategy

| Level | Location | Covers |
|---|---|---|
| Domaine, sans base : la vérification d'un secret | `tests/Core/Domain/Clients/ClientSecretTest.php` | INV-15, INV-16 ; SC-05 |
| Cas d'usage, par le handler, avec le double en mémoire du stockage | `tests/Core/Application/Clients/` | INV-01 à INV-14, INV-17, INV-32 ; SC-01 à SC-04, SC-06 à SC-11 |
| Contrat du port, la même suite pour le double et pour l'adaptateur | `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php`, héritée par `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStoreTest.php` et `tests/Infrastructure/Persistence/DbalClientStoreTest.php` | INV-06, INV-33, INV-37 ; SC-12 (premier scénario) |
| Intégration contre PostgreSQL, sous transaction annulée (`dama/doctrine-test-bundle`) | `tests/Infrastructure/Persistence/ClientTableTest.php`, `tests/Infrastructure/Persistence/SigningKeyTableTest.php` (existant, non modifié) | INV-34, INV-35, INV-36 ; SC-12 (deux scénarios de la base), SC-16 |
| Fonctionnel : commandes, noyau démarré, base réelle sous transaction annulée | `tests/UserInterface/Cli/ClientConsoleCommandsTest.php`, `tests/UserInterface/ClientSecretsTest.php` | INV-09, INV-18, INV-30, INV-31, INV-32 (liste, canal), INV-37 ; SC-11 (ligne « je liste »), SC-13, SC-14, SC-15 |

The code carries no spec id and no task id: not in a test name, an annotation or a comment. Each task names the test of each scenario that it implements.

Conventions des tests du dépôt, à suivre dans chaque tâche (`CONTRIBUTING.md:23-27`) : attribut `#[Test]`, nom
`it_should_…`, blocs `// GIVEN`, `// WHEN` (une seule action), `// THEN` ; sans mise en place, pas de `// GIVEN`.
Chaque test crée ses propres données. Aucun mock d'une classe de `src/`, aucun `expects()`.

Règles propres à cette feature, pour tous les tests :

- **Instant de départ** : `private const int T0 = 1797586200;`, avec le commentaire `// 2026-12-18T09:30:00Z.`.
  L'horloge est un `Symfony\Component\Clock\MockClock`, avancé par `$clock->sleep(60)`.
- **Un refus** se capture par `RefusalCaptureTrait::captureRefusalOf($action, ClientRefusedException::class)`
  (`tests/Support/Jwt/RefusalCaptureTrait.php:34-47`). On compare son `reason`, jamais son message.
- **Un log** se lit sur un `Monolog\Handler\TestHandler` donné au handler par `new Logger('app', [$logs])`. On vérifie
  le nombre de logs, le niveau et le contexte entier (`assertSame([...], $record->context)`), jamais le message.
- **« Le `client_id` de C en majuscules »** : `strtoupper` rend la même chaîne pour un `client_id` sans minuscule,
  soit un tirage sur 100 000 environ, ce qui ferait un test instable sous Infection. Le test prend donc
  `strtoupper($clientId)`, ou `strtolower($clientId)` si le premier est égal à `$clientId`.
- **« Un `client_id` que personne ne porte »** : un tirage neuf, `Base64Url::encode(random_bytes(16))`.
- **L'alphabet** : un `client_id` se compare à `/\A[A-Za-z0-9_-]{22}\z/`, un secret à `/\A[A-Za-z0-9_-]{43}\z/`.
- **« Je vérifie `<secret>` pour `<client>` »** : `ClientSecret::verify($store->find($clientId), $secret)`.

## Files

### Files to touch

| Action | File | Role | Justified by | Task |
|---|---|---|---|---|
| create | `migrations/Version20261218000000.php` | Table `client`, ses contraintes et ses commentaires | CON-05, INV-34, INV-35, INV-36 | T01 |
| create | `tests/Infrastructure/Persistence/ClientTableTest.php` | Clé primaire et contraintes `CHECK` | SC-12 | T01 |
| create | `src/Core/Domain/Clients/AuthenticationMethod.php` | Les deux méthodes d'authentification | CON-08, INV-03 | T02 |
| modify | `src/Core/Domain/Clients/AuthenticationMethod.php` | Lire une méthode donnée en texte, ou refuser | INV-03 | T03 |
| create | `src/Core/Domain/Clients/Client.php` | Le client, objet immuable | CON-08 | T02 |
| modify | `src/Core/Domain/Clients/Client.php` | Enregistrer ; état, désactiver, réactiver ; remplacer l'empreinte | INV-01, INV-04, INV-10, INV-12, INV-13, DEC-15 | T03, T04, T06 |
| create | `src/Core/Domain/Clients/ClientId.php` | La forme d'un `client_id` | INV-37 | T02 |
| modify | `src/Core/Domain/Clients/ClientId.php` | Tirer un `client_id` | INV-02 | T03 |
| create | `src/Core/Domain/Clients/ClientStoreInterface.php` | Le port : `add`, `find` | CON-08 | T02 |
| modify | `src/Core/Domain/Clients/ClientStoreInterface.php` | `disable`, `enable` ; `replaceSecretHash` ; `all` | CON-08 | T04, T06, T07 |
| create | `src/Infrastructure/Persistence/DbalClientStore.php` | Adaptateur PostgreSQL | INV-33, INV-37 | T02 |
| modify | `src/Infrastructure/Persistence/DbalClientStore.php` | Les mêmes opérations que le port | DEC-22, INV-17 | T04, T06, T07 |
| create | `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php`, `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStore.php`, `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStoreTest.php`, `tests/Infrastructure/Persistence/DbalClientStoreTest.php` | Suite de contrat, double, tests du double et de l'adaptateur | INV-33, SC-12 | T02 |
| modify | `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php`, `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStore.php` | Opérations du port ; le double se compte | SC-12 | T03 (le double seul), T04, T06, T07 |
| modify | `src/Core/Domain/Jwt/RefusalReason.php` | Les six motifs, ajoutés par la tâche qui s'en sert | CON-04, DEC-19 | T03, T04, T06 |
| create | `src/Core/Domain/Clients/ClientSecret.php` | Tirer un secret, calculer son empreinte | INV-07, INV-09 | T03 |
| modify | `src/Core/Domain/Clients/ClientSecret.php` | Vérifier un secret | CON-03 | T05 |
| create | `src/Core/Application/Clients/ClientRefusedException.php` | Refus des handlers des clients | CON-02, DEC-19 | T03 |
| modify | `src/Core/Application/Clients/ClientRefusedException.php` | Le refus `client_not_found`, commun à trois handlers | CON-04 | T04 |
| create | `src/Core/Application/Clients/RegisterClientCommand.php`, `RegisterClientHandler.php`, `RegisteredClient.php` | Enregistrer | CON-02 | T03 |
| create | `tests/Core/Application/Clients/RegisterClientHandlerTest.php` | Tests | SC-01 à SC-04, SC-11 | T03 |
| create | `src/Core/Domain/Clients/ClientState.php`, `src/Core/Domain/Clients/ClientChange.php` | État ; résultat d'un changement | DEC-15, CON-08 | T04 |
| create | `src/Core/Application/Clients/DisableClientCommand.php`, `DisableClientHandler.php`, `EnableClientCommand.php`, `EnableClientHandler.php` | Désactiver, réactiver | CON-02 | T04 |
| create | `tests/Core/Application/Clients/DisableClientHandlerTest.php`, `EnableClientHandlerTest.php` | Tests | SC-08, SC-09, SC-11 | T04 |
| modify | `tests/Core/Application/Clients/DisableClientHandlerTest.php` | Le scénario qui vérifie le secret avant et après | SC-08 | T05 |
| create | `src/Core/Domain/Clients/SecretVerification.php` | Les cinq réponses | CON-03 | T05 |
| create | `tests/Core/Domain/Clients/ClientSecretTest.php` | Tests de la vérification | SC-05 | T05 |
| create | `src/Core/Application/Clients/ChangeClientSecretCommand.php`, `ChangeClientSecretHandler.php` | Changer le secret | CON-02 | T06 |
| create | `tests/Core/Application/Clients/ChangeClientSecretHandlerTest.php` | Tests | SC-06, SC-07, SC-11 | T06 |
| create | `src/Core/Application/Clients/ListClientsQuery.php`, `ListClientsHandler.php`, `ListedClient.php` | Lister | CON-02 | T07 |
| create | `tests/Core/Application/Clients/ListClientsHandlerTest.php` | Tests | SC-10 | T07 |
| create | `src/UserInterface/Cli/RegisterClientConsoleCommand.php`, `ListClientsConsoleCommand.php`, `ChangeClientSecretConsoleCommand.php`, `DisableClientConsoleCommand.php`, `EnableClientConsoleCommand.php` | Les cinq commandes | CON-01 | T08 |
| create | `tests/UserInterface/Cli/ClientConsoleCommandsTest.php`, `tests/UserInterface/ClientSecretsTest.php` | Tests des commandes, et des fuites | SC-11, SC-13, SC-14, SC-15 | T08 |
| modify | `README.md` | Section sur les longueurs | CON-07, DEC-10 | T09 |
| modify | `src/Core/Domain/Clients/AuthenticationMethod.php`, `src/Core/Domain/Clients/Client.php`, `src/Core/Application/Clients/RegisterClientHandler.php`, `src/Infrastructure/Persistence/DbalClientStore.php` | La méthode dit si le client a un secret ; le client garde la méthode reçue | spec, section 6 ; DEC-07, DEC-11 | T10 |

### Files not to touch

- `doc/specs/clients/spec.md`, `doc/specs/clients/brief.md` — la spec fait foi. Un désaccord arrête la tâche et se
  signale.
- `infection.json5`, `.redocly.lint-ignore.yaml`, `phpstan.dist.neon`, `deptrac.yaml` — les gates ne se baissent pas,
  et un agent n'y ajoute aucune exclusion (`AGENTS.md:32-36`).
- `openapi.yaml`, `config/reference.php` — générés. Cette feature n'ajoute aucune route : `openapi.yaml` ne change
  pas. `config/reference.php` modifié après un `make` local est du bruit : ne pas le commiter.
- `migrations/Version20261214000000.php` — une migration publiée ne se modifie pas.
- `tests/Infrastructure/Persistence/SigningKeyTableTest.php` — son test des commentaires couvre la table `client`
  tel qu'il est.
- `src/Core/Domain/Keys/`, `src/Core/Application/Keys/`, `src/Core/Application/Jwt/`,
  `src/Infrastructure/Persistence/DbalKeyStore.php` et leurs tests — ce sont des modèles à lire, pas à changer.
  `KeyRefusedException` ne se réutilise pas (DEC-19).
- `src/Core/Domain/Jwt/`, sauf `RefusalReason.php` — `Base64Url` et `RefusalException` se réutilisent tels quels.
  La liste des motifs ne quitte pas `Jwt` (DEC-19).
- `src/UserInterface/Cli/ConsoleProtocol.php` et les commandes `app:keys:*` et `app:jwt:*` — `ConsoleProtocol` se
  réutilise tel quel.
- `tests/Support/Jwt/RefusalCaptureTrait.php` — `captureRefusalOf` se réutilise tel quel.
- `config/services.php`, `.env`, `.env.dev`, `.env.test` — la feature n'ajoute aucun réglage ; l'autowiring suffit.
- `composer.json`, `composer.lock`, `symfony.lock` — aucune dépendance (spec, section 4.2).
- `.github/workflows/`, `Makefile`, `Dockerfile`, `compose*.yaml` — l'outillage ne change pas.
- `doc/modules/` — la fiche PostgreSQL s'applique, elle ne se réécrit pas.

## Definition of Done

- [x] The test suite passes.
- [x] Each check of "Commands" passes: `make ci` est vert.
- [x] Each SC-nn of the spec has the test that its task names: `for n in $(grep -oE 'it_should_[a-z0-9_]+' doc/specs/clients/plan.md | sort -u); do grep -rq "function $n(" tests || echo "absent: $n"; done` ne rend rien.
- [x] No spec id and no task id in the code: `git diff origin/main -- src tests migrations config README.md | grep -nE '^\+.*\b(INV|SC|CON|DEC|Q|T)-?[0-9]{2}\b'` ne rend rien.
- [x] Each INV-nn of the spec is checked by at least one test: la matrice `doc/specs/clients/plan-traceability.md` associe chaque INV-nn à ses tests, sans ligne `missing` ni `partial` (`grep -E '\| *(missing|partial) *\|' doc/specs/clients/plan-traceability.md` ne rend rien), et la boucle `for n in …` de la ligne « Each SC-nn » ne rend rien. Cette matrice est écrite par `spec-flow` avant l'approbation du plan : aucune tâche ne la crée ni ne la modifie.
- [x] No file outside "Files to touch" changed: `git diff --name-only origin/main`, hors `doc/specs/clients/`, que `spec-flow` écrit.
- [x] No dependency outside section 4.2 of the spec was added: `git diff origin/main -- composer.json composer.lock` ne rend rien.
- [x] The app starts with the command "Run locally", and the nominal scenario SC-13 works by hand :
      `make console CMD='app:clients:register client_secret "Billing API"'` écrit `client_id <id1>` puis `client_secret <s1>` ;
      `make console CMD='app:clients:register none "Mobile app"'` écrit `client_id <id2>`, sans ligne `client_secret` ;
      `make console CMD="app:clients:disable <id2>"` écrit `<id2> disabled` ;
      `make console CMD="app:clients:list"` écrit `<id1> client_secret active <instant> Billing API` puis `<id2> none disabled <instant> Mobile app` ;
      `make console CMD="app:clients:enable <id2>"` écrit `<id2> active` ;
      `make console CMD="app:clients:change-secret <id1>"` écrit `client_id <id1>` puis `client_secret <s2>`, différent de `<s1>` ;
      `make console CMD="app:clients:disable inconnu"` rend le code 1 et écrit une ligne `client_not_found: …`.
      Une ligne de log du même processus peut s'ajouter à ces lignes (DEC-23).
- [x] La branche est `feat/clients` : `git branch --show-current`.
- [x] Les documents de `doc/specs/clients/` sont en français (`AGENTS.md:7`) : lecture du diff de ce dossier.
- [x] Commits au format Conventional Commits, en anglais (`CONTRIBUTING.md:112-115`) : `git log origin/main..HEAD --format=%s`.
- [x] Tests à la forme du dépôt (`CONTRIBUTING.md:23-27`) : `git diff origin/main -- tests | grep -nE '^\+.*function test[A-Z_]'` ne rend rien ; dans `git diff origin/main -- tests`, le nombre de lignes ajoutées `// WHEN` et `// THEN` égale celui des lignes ajoutées `#[Test]`.
- [x] Le double du port est sous `tests/TestDoubles/`, et chaque fichier de test nouveau est au miroir de sa classe de `src/` (`CONTRIBUTING.md:21`, `:48`) : `git diff --name-only --diff-filter=A origin/main -- tests src`. Trois fichiers couvrent autre chose qu'une classe, sur le modèle de `SigningKeyTableTest.php`, `KeyConsoleCommandsTest.php` et `KeySecretsTest.php` : `tests/Infrastructure/Persistence/ClientTableTest.php` (la migration), `tests/UserInterface/Cli/ClientConsoleCommandsTest.php` (les cinq commandes), `tests/UserInterface/ClientSecretsTest.php` (les fuites).
- [x] Une classe du domaine n'a ses propres tests que pour une règle épinglée seule (`CONTRIBUTING.md:46-47`) : `git diff --name-only --diff-filter=A origin/main -- tests/Core/Domain` ne rend que `AbstractClientStoreTestCase.php` (le contrat du port) et `ClientSecretTest.php` (la vérification d'un secret, spec section 4.1).
- [x] Données uniques par test (`CONTRIBUTING.md:83`) : dans `git diff origin/main -- tests`, aucun `client_id` n'est une chaîne littérale de 22 caractères ; chacun vient d'un tirage ou d'un handler. Lecture du diff.
- [x] Un cas d'usage se teste par son handler, et l'adaptateur contre PostgreSQL (`CONTRIBUTING.md:46-61`) : `grep -L 'Handler' tests/Core/Application/Clients/*Test.php` ne rend rien, et `grep -c 'extends AbstractClientStoreTestCase' tests/Infrastructure/Persistence/DbalClientStoreTest.php tests/TestDoubles/Core/Domain/Clients/InMemoryClientStoreTest.php` rend 1 pour chacun.
- [x] Nommage (`AGENTS.md:49`) : `git diff --name-only --diff-filter=A origin/main -- src | grep -E '(Enum|Class)\.php$'` ne rend rien ; chaque `*Handler.php` ajouté a son `*Command.php` ou son `*Query.php` du même préfixe ; le port finit par `Interface`, l'exception par `Exception`, chaque commande console par `ConsoleCommand`.
- [x] Aucun commentaire hors des cas permis (`AGENTS.md:57`) : `git diff origin/main -- src migrations | grep -nE '^\+\s*(//|/\*|\*|#[^\[])'` ne rend que des types PHPDoc lus par PHPStan et les commentaires des cas qu'`AGENTS.md` permet (comportement imposé par une dépendance, une plateforme ou un protocole).
- [x] Les gates ne sont pas abaissés (`AGENTS.md:32`) : `git diff origin/main -- infection.json5 phpstan.dist.neon deptrac.yaml .redocly.lint-ignore.yaml phpunit.dist.xml` ne rend rien.
- [x] `openapi.yaml` n'a pas changé : `git diff origin/main -- openapi.yaml` ne rend rien, et `make openapi-check` passe.
- [x] La migration porte un commentaire pour la table et pour chacune de ses six colonnes : `grep -c 'COMMENT ON' migrations/Version20261218000000.php` rend 7. Leur langue, l'anglais, et leur forme (`doc/modules/postgresql.md:14-28`) se relisent dans ce fichier.
- [x] La migration se joue dans les deux sens : `make console CMD="doctrine:migrations:migrate prev --no-interaction"` supprime `client`, `make migrate` la recrée.
- [x] `migrations/Version20261214000000.php` n'a pas changé : `git diff origin/main -- migrations/Version20261214000000.php` ne rend rien.
- [x] Le `README.md` documente les deux longueurs et dit qu'elles peuvent grandir (CON-07) : `grep -c '22 caractères\|43 caractères' README.md` rend au moins 2, et la section se relit dans `git diff origin/main -- README.md`.

## Tasks

Status is one of: `todo`, `in-progress`, `blocked`, `done`. Only `build` changes it.

Aucune tâche n'a besoin d'une garde : aucune ne rend atteignable un chemin qu'une tâche suivante sécurise. Jusqu'à
T08, aucun code de `UserInterface` n'appelle un handler des clients, et la vérification d'un secret n'a aucun
appelant de production dans cette feature (DEC-08). Chaque opération du port arrive entière, avec ses trois
résultats, dans la tâche qui la crée.

Chaque tâche n'ajoute à une classe que ce qu'un de ses tests lit. Une méthode que la spec donne à `Client`
(section 6) et que seul le double en mémoire appelle est lue par la suite de contrat, qui tourne sur le double.

### T01 — La table `client`

- Status: done
- Implements: CON-05, INV-34, INV-35, INV-36, SC-12 (« la base refuse un second client de même client_id », « la base refuse une ligne incohérente »), SC-16, DEC-21, DEC-24
- Files: create `migrations/Version20261218000000.php`, `tests/Infrastructure/Persistence/ClientTableTest.php`
- Read first:
  - `doc/specs/clients/spec.md`, CON-05, INV-34 à INV-36, DEC-21, SC-12 et SC-16.
  - `migrations/Version20261214000000.php:10-72` — la forme d'une migration : `getDescription`, un `addSql` par
    instruction, `COMMENT ON` par table et par colonne, `down`.
  - `doc/modules/postgresql.md:14-28` — la forme d'un commentaire de table et de colonne.
  - `tests/Infrastructure/Persistence/SigningKeyTableTest.php:13-50`, `:84-96` et `:113-159` — le test des
    commentaires, qui couvre toute table du schéma, un test de contrainte `CHECK`, et `captureRefusal`.
  - « Constats d'essai du plan », plus haut.
- Test first: `tests/Infrastructure/Persistence/ClientTableTest.php`, un `KernelTestCase` qui prend
  `Doctrine\DBAL\Connection` dans le container et insère par
  `INSERT INTO client (client_id, name, authentication_method, secret_hash, created_at, disabled_at) VALUES (?, ?, ?, ?, '2026-12-18 09:30:00+00', NULL)`.
  Chaque `client_id` est un tirage neuf, `Base64Url::encode(random_bytes(16))`.
  - CON-05 : une ligne `client_secret` dont `secret_hash` vaut `hash('sha256', 'x')` et une ligne `none` dont
    `secret_hash` est nul sont acceptées.
    `it_should_accept_a_confidential_client_with_a_secret_hash_and_a_public_client_without_one`.
  - SC-12, « la base refuse un second client de même client_id » : une ligne insérée, puis une autre de même
    `client_id`, de nom différent, insérée dans `$connection->transactional(...)`. Le refus est une
    `Doctrine\DBAL\Exception\UniqueConstraintViolationException`, et la première ligne, relue ensuite, a gardé son
    nom. `it_should_refuse_a_second_client_with_the_same_client_id`.
  - SC-12, « la base refuse une ligne incohérente », les cinq lignes, par un fournisseur de données : le refus a le
    SQLSTATE `23514`. Chaque ligne ne viole qu'une contrainte. `it_should_refuse_an_incoherent_row`.

    | `authentication_method` | `secret_hash` | Contrainte violée |
    |---|---|---|
    | `client_secret_basic` | nul | `client_authentication_method_check` |
    | `none` | 64 fois `a` | `client_secret_hash_presence_check` |
    | `client_secret` | nul | `client_secret_hash_presence_check` |
    | `client_secret` | 43 fois `s` | `client_secret_hash_format_check` |
    | `client_secret` | 64 fois `A` | `client_secret_hash_format_check` |

  - SC-16 : le test existe, et ne se modifie pas :
    `tests/Infrastructure/Persistence/SigningKeyTableTest.php`,
    `it_should_leave_no_table_and_no_column_without_a_comment`. Il lit tout le schéma courant, donc la table
    `client` dès que sa migration est jouée. Les tests de `ClientTableTest` prouvent que la table existe.
- Steps:
  1. Write the tests. Run `make test R=tests/Infrastructure/Persistence/ClientTableTest.php`. Expected: fail, la
     table `client` n'existe pas. `it_should_leave_no_table_and_no_column_without_a_comment` passe déjà : aucune
     table n'est encore ajoutée.
  2. Écrire à la main `final class Version20261218000000 extends AbstractMigration`, namespace `DoctrineMigrations`.
     `getDescription()` rend `'Create the client table, which keeps the registered clients'`. `up()` commence par
     cette instruction, à la lettre, et ne pose encore aucun commentaire :

     ```sql
     CREATE TABLE client (
         client_id TEXT NOT NULL,
         name TEXT NOT NULL,
         authentication_method TEXT NOT NULL,
         secret_hash TEXT DEFAULT NULL,
         created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
         disabled_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
         PRIMARY KEY (client_id),
         CONSTRAINT client_authentication_method_check CHECK (authentication_method IN ('client_secret', 'none')),
         CONSTRAINT client_secret_hash_format_check CHECK (secret_hash IS NULL OR secret_hash ~ '^[0-9a-f]{64}$'),
         CONSTRAINT client_secret_hash_presence_check CHECK ((secret_hash IS NOT NULL) = (authentication_method = 'client_secret'))
     )
     ```

     `down()` : `DROP TABLE client`. Aucun index hors de la clé primaire.
  3. Run `make test R=tests/Infrastructure/Persistence/ClientTableTest.php`. Expected: pass. Run
     `make test R=tests/Infrastructure/Persistence/SigningKeyTableTest.php`. Expected: fail,
     `it_should_leave_no_table_and_no_column_without_a_comment` rend sept lignes : la table `client` et ses six
     colonnes.
  4. Ajouter à `up()` un `COMMENT ON TABLE` et six `COMMENT ON COLUMN`, un `addSql` chacun, avec ces textes :
     - table : `Contains one client application registered with the authorization server per row, confidential or public, active or disabled. A new row is added when an operator registers a client; a row is never removed. New data expected a few times a year. Used to check the secret that a client presents and to list the clients for the operator.`
     - `client_id` : `Client identifier: 16 random bytes drawn by the server, base64url without padding (22 characters). Primary key. Not a secret.`
     - `name` : `Human-readable name of the client, given by the operator, never NULL: 1 to 255 Unicode characters, without control character or line separator. Not unique.`
     - `authentication_method` : `How the client authenticates, never NULL, fixed at registration: client_secret (confidential client) or none (public client).`
     - `secret_hash` : `SHA-256 of the client secret, 64 lowercase hexadecimal digits. NULL if and only if authentication_method is none. The secret itself is never stored.`
     - `created_at` : `Instant the client was registered, never NULL, to the second.`
     - `disabled_at` : `Instant the client was disabled, to the second. NULL while the client is active.`
  5. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  6. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les trois tests de `ClientTableTest` et le test des commentaires passent, `make ci` est vert, et
  `grep -c 'COMMENT ON' migrations/Version20261218000000.php` rend 7.

### T02 — Le stockage des clients : ajouter et relire

- Status: done
- Implements: CON-08 (les champs d'un client, `add`, `find`), INV-33, INV-37 (à la lecture), SC-12 (premier scénario : « un client ajouté se relit », « un client_id inconnu », et les quatre chaînes mal formées à la lecture), DEC-20
- Files: create `src/Core/Domain/Clients/AuthenticationMethod.php`, `src/Core/Domain/Clients/Client.php`,
  `src/Core/Domain/Clients/ClientId.php`, `src/Core/Domain/Clients/ClientStoreInterface.php`,
  `src/Infrastructure/Persistence/DbalClientStore.php`,
  `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php`,
  `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStore.php`,
  `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStoreTest.php`,
  `tests/Infrastructure/Persistence/DbalClientStoreTest.php`
- Read first:
  - `doc/specs/clients/spec.md`, CON-08, CON-05, INV-33, INV-37, DEC-20, et le premier scénario du SC-12.
  - `CONTRIBUTING.md:48-64` — double en mémoire, suite de contrat abstraite, test de l'adaptateur.
  - `src/Core/Domain/Keys/ServerKey.php:7-19` — un objet `final readonly` à propriétés publiques promues.
  - `src/Core/Domain/Keys/KeyStoreInterface.php:7-23` — la forme du port.
  - `src/Infrastructure/Persistence/DbalKeyStore.php:19-55` et `:121-135` — le type PHPStan d'une ligne, la
    constante `SELECT`, `add`, `find`, et la lecture d'une ligne vers un objet.
  - `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php:17-63` et `:236` — la suite de contrat, `createStore`.
  - `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php:16-31`,
    `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStoreTest.php`,
    `tests/Infrastructure/Persistence/DbalKeyStoreTest.php:31-35` — le double et les deux classes concrètes.
  - `migrations/Version20261218000000.php` — la table que l'adaptateur lit et écrit.
- Test first: `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php`, un `KernelTestCase` abstrait qui déclare
  `abstract protected function createStore(): ClientStoreInterface`, hérité par `InMemoryClientStoreTest`
  (`new InMemoryClientStore()`) et par `DbalClientStoreTest`
  (`new DbalClientStore(self::getContainer()->get(Connection::class))`). Les clients se construisent par
  `new Client(...)`, avec un `client_id` neuf, `Base64Url::encode(random_bytes(16))`.
  - SC-12, « un client ajouté se relit », par un fournisseur de quatre lignes : confidentiel actif, confidentiel
    désactivé, public actif, public désactivé. Le nom est `Facturation é€ – API`, l'empreinte d'un client
    confidentiel `hash('sha256', random_bytes(32))`, l'instant de création `T0`, l'instant de désactivation
    `T0 + 60`. Le client relu est égal au client ajouté, champ pour champ : `assertSame((array) $client, (array) $found)`.
    `it_should_return_a_client_that_was_added`.
  - SC-12, « un client_id inconnu » : un client ajouté, puis `find` d'un autre tirage rend `null`.
    `it_should_return_nothing_for_an_unknown_client_id`.
  - SC-12 et INV-37, à la lecture, par un fournisseur de quatre lignes : la chaîne vide, 10 000 fois `a`, le
    `client_id` d'un client ajouté suivi de `=`, et l'octet `"\xFF"`. `find` rend `null`, sans exception.
    `it_should_return_nothing_for_a_string_that_is_not_a_client_id`.
- Steps:
  1. Write the abstract suite, the double and the two concrete test classes. Run
     `make test R=tests/TestDoubles/Core/Domain/Clients/InMemoryClientStoreTest.php` puis
     `make test R=tests/Infrastructure/Persistence/DbalClientStoreTest.php`. Expected: fail, les classes de `src/`
     n'existent pas.
  2. `enum AuthenticationMethod: string` : `case ClientSecret = 'client_secret';` et `case None = 'none';`. Rien
     d'autre.
  3. `final readonly class Client`, constructeur public à six propriétés publiques promues, dans cet ordre :
     `string $clientId`, `string $name`, `AuthenticationMethod $authenticationMethod`, `?string $secretHash`,
     `int $createdAt`, `?int $disabledAt`. Aucune méthode : les tâches suivantes ajoutent celles qu'elles lisent.
  4. `final class ClientId` avec `public static function isWellFormed(string $value): bool`, qui rend
     `preg_match('/\A[A-Za-z0-9_-]{22}\z/', $value) === 1`. Rien d'autre.
  5. `interface ClientStoreInterface` : `add(Client $client): void` et `find(string $clientId): ?Client`. Rien
     d'autre.
  6. `InMemoryClientStore implements ClientStoreInterface`, clients gardés par `clientId`. `add` remplace un
     client de même `clientId` (DEC-20). `find` rend `null` si `ClientId::isWellFormed($clientId)` est faux.
  7. `final readonly class DbalClientStore implements ClientStoreInterface`, construit avec
     `Doctrine\DBAL\Connection`. `add` : l'`INSERT` des « Constats d'essai du plan », les deux instants par
     `to_timestamp(?)`. `find` rend `null` sans envoyer de requête si `ClientId::isWellFormed($clientId)` est faux :
     la base refuserait l'octet `0xFF` par une erreur. Sinon, le `SELECT` des « Constats d'essai du plan »,
     `WHERE client_id = ?`. Une ligne se lit vers un `Client` par `AuthenticationMethod::from(...)`. Le type de la
     ligne se déclare par `@phpstan-type`, comme `DbalKeyStore.php:19`. `add` ne rattrape aucune exception
     (DEC-20).
  8. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  9. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: la suite de contrat passe pour le double et pour l'adaptateur, et `make ci` est vert.

### T03 — Enregistrer un client

- Status: done
- Implements: INV-01, INV-02, INV-03, INV-04, INV-05, INV-07 (à l'enregistrement), INV-08, INV-09 (l'empreinte enregistrée), INV-32 (enregistrement et ses refus), SC-01, SC-02, SC-03, SC-04, SC-11 (les deux lignes d'enregistrement, les deux refus d'enregistrement), CON-02 (`RegisterClientHandler`, `ClientRefusedException`), CON-04 (`unsupported_authentication_method`, `invalid_client_name`, leur ordre), CON-06 (« un client est enregistré »), DEC-02, DEC-03, DEC-04, DEC-07, DEC-09, DEC-11, DEC-12, DEC-19
- Files: create `src/Core/Domain/Clients/ClientSecret.php`,
  `src/Core/Application/Clients/ClientRefusedException.php`,
  `src/Core/Application/Clients/RegisterClientCommand.php`, `src/Core/Application/Clients/RegisterClientHandler.php`,
  `src/Core/Application/Clients/RegisteredClient.php`,
  `tests/Core/Application/Clients/RegisterClientHandlerTest.php` ; modify `src/Core/Domain/Jwt/RefusalReason.php`,
  `src/Core/Domain/Clients/AuthenticationMethod.php`, `src/Core/Domain/Clients/Client.php`,
  `src/Core/Domain/Clients/ClientId.php`, `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStore.php`
- Read first:
  - `doc/specs/clients/spec.md`, INV-01 à INV-09, CON-02, CON-04, CON-06, DEC-04, DEC-12, les « Constats d'essai »
    de la section 4.1, les « Conventions » de la section 7, SC-01 à SC-04 et SC-11.
  - `src/Core/Application/Keys/GenerateKeyHandler.php:16-46` — un handler de création : horloge, logger, refus du
    domaine traduit, valeurs du log dans le contexte.
  - `src/Core/Application/Keys/KeyRefusedException.php:7-15` — l'exception à imiter.
  - `src/Core/Domain/Jwt/RefusalException.php:7-18` et `RefusalReason.php:7-43` — le refus du domaine : son
    message est une chaîne littérale.
  - `src/Core/Domain/Jwt/Base64Url.php:9-12` — l'encodage à réutiliser.
  - `src/Core/Domain/Keys/KeySeal.php:15` et `:27` — `#[\SensitiveParameter]`, et `random_bytes` appelé depuis le
    domaine.
  - `tests/Core/Application/Keys/GenerateKeyHandlerTest.php:25-58`, `:169-217` — forme des tests d'un handler : le
    log, le message du refus du domaine, la fabrique `handler(...)`.
  - `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php:13-16` et `:86-90` — le double se compte.
  - « Test strategy » de ce plan.
- Test first: `tests/Core/Application/Clients/RegisterClientHandlerTest.php`, un `TestCase` avec
  `InMemoryClientStore`, un `MockClock` à `T0` et un `TestHandler`.
  - SC-01 : `client_secret`, nom `Facturation é€ – API`. Le `clientId` rendu a l'alphabet et se décode par
    `Base64Url::decode` en 16 octets ; le secret rendu a l'alphabet et se décode en 32 octets ; le client du
    stockage a ce `clientId`, ce nom octet pour octet, `AuthenticationMethod::ClientSecret`, `createdAt` `T0`,
    `disabledAt` `null` (actif, DEC-15), et `secretHash` égal à `hash('sha256', $secret)`, comparé à
    `/\A[0-9a-f]{64}\z/`. `it_should_register_a_confidential_client_and_keep_only_the_hash_of_its_secret`.
  - SC-02 : `none`, nom `Mobile app`. Le `clientId` a l'alphabet, le secret rendu est `null`, le client du stockage
    a `AuthenticationMethod::None`, `createdAt` `T0`, `disabledAt` `null`, `secretHash` `null`.
    `it_should_register_a_public_client_without_a_secret`.
  - SC-03 : deux enregistrements `client_secret` de nom `Billing API`. Deux `clientId` différents, deux secrets
    différents, chacun dans son alphabet, et `assertCount(2, $clients)`.
    `it_should_register_two_clients_with_the_same_name`.
  - SC-04, « une méthode qui n'existe pas », les six lignes (`client_secret_basic`, `client_secret_post`,
    `private_key_jwt`, `None`, `client_secret ` avec son espace, la chaîne vide), nom `Billing API` : refus
    `unsupported_authentication_method`, `assertCount(0, $clients)`.
    `it_should_refuse_an_authentication_method_that_does_not_exist`.
  - SC-04, « un nom invalide », les onze lignes, méthode `none` : refus `invalid_client_name`,
    `assertCount(0, $clients)`. Les noms : la chaîne vide ; 256 fois `é` ; `"a\nb"` ; `"a\n"` ; `"a\0b"` ;
    `"a\tb"` ; `"a\x7Fb"` ; `"a\u{85}b"` ; `"a\u{2028}b"` ; `"a\u{2029}b"` ; `"a\xFF"`.
    `it_should_refuse_an_invalid_name`.
  - SC-04, « un nom à la limite », les quatre lignes, méthode `none` : `a` ; 255 fois `é` ; trois espaces ;
    ` Billing API ` avec ses deux espaces. Le client du stockage a ce nom, octet pour octet.
    `it_should_keep_a_name_at_the_limit_byte_for_byte`.
  - SC-04, « la méthode est contrôlée avant le nom » : méthode `basic`, nom vide : refus
    `unsupported_authentication_method`. `it_should_check_the_authentication_method_before_the_name`.
  - SC-11, « un événement, un log », les deux lignes d'enregistrement (`client_secret`, `none`), par un
    fournisseur : un client confidentiel enregistré, `$logs->clear()`, puis l'enregistrement. Exactement un log,
    `Level::Info`, de contexte `['client_id' => <clientId rendu>, 'authentication_method' => <méthode donnée>]`.
    `it_should_log_the_registration_of_a_client`.
  - SC-11, « aucun log », les lignes « méthode `basic` » et « nom vide », par un fournisseur : après le refus,
    `assertSame([], $logs->getRecords())`. `it_should_log_nothing_when_it_refuses_a_registration`.
  - CON-02, le message : deux refus sont capturés. Celui du domaine, une `RefusalException` levée par
    `AuthenticationMethod::named('basic')`, par `captureRefusal`. Celui du handler pour la méthode `basic`, une
    `ClientRefusedException`, par `captureRefusalOf($action, ClientRefusedException::class)`. Leurs messages sont
    égaux. Ce test lit le message que `ClientRefusedException` passe à son parent.
    `it_should_keep_the_message_of_the_refusal_of_the_domain`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Clients/RegisterClientHandlerTest.php`. Expected:
     fail, `RegisterClientHandler` n'existe pas.
  2. `RefusalReason` : ajouter `UnsupportedAuthenticationMethod = 'unsupported_authentication_method'` et
     `InvalidClientName = 'invalid_client_name'`, à la suite des cas existants.
  3. `AuthenticationMethod` : ajouter `public static function named(string $name): self`, qui rend
     `self::tryFrom($name)` ou lève
     `new RefusalException(RefusalReason::UnsupportedAuthenticationMethod, 'The authentication method is not client_secret or none.')`.
  4. `ClientId` : ajouter `public static function generate(): string`, qui rend
     `Base64Url::encode(random_bytes(16))`.
  5. `final class ClientSecret` : `public static function generate(): string`, qui rend
     `Base64Url::encode(random_bytes(32))`, et
     `public static function hash(#[\SensitiveParameter] string $secret): string`, qui rend
     `hash('sha256', $secret)`. Rien d'autre.
  6. `Client` : ajouter
     `public static function register(string $clientId, string $name, ?string $secretHash, int $now): self`. Si
     `preg_match('/\A[^\p{Cc}\p{Zl}\p{Zp}]{1,255}\z/u', $name) !== 1`, elle lève
     `new RefusalException(RefusalReason::InvalidClientName, 'The client name is not 1 to 255 characters without control character or line separator.')`.
     Sinon elle rend un client actif, créé à `$now`, dont la méthode est `AuthenticationMethod::None` si
     `$secretHash` est `null`, `AuthenticationMethod::ClientSecret` sinon : c'est par là que `Client` porte la règle
     « seul un client confidentiel a une empreinte du secret ». L'expression du nom est celle du constat d'essai de
     la spec (section 4.1) : la reprendre à la lettre.
  7. `final class ClientRefusedException extends \RuntimeException`, sur le modèle de `KeyRefusedException` :
     `public readonly string $reason`, puis `string $message` passé au parent.
  8. `final readonly class RegisterClientCommand` : `public string $authenticationMethod`, `public string $name`.
     `final readonly class RegisteredClient` : `public string $clientId`, `#[\SensitiveParameter] public ?string $secret`.
  9. `final readonly class RegisterClientHandler`,
     `__construct(private ClientStoreInterface $clients, private ClockInterface $clock, private LoggerInterface $logger)`,
     `public function __invoke(RegisterClientCommand $command): RegisteredClient`. Dans cet ordre :
     `AuthenticationMethod::named` ; un secret par `ClientSecret::generate()` si la méthode est `ClientSecret`,
     `null` sinon ; `Client::register(ClientId::generate(), $command->name, <ClientSecret::hash du secret, ou null>, <instant courant>)`.
     Un `RefusalException` de ces trois appels devient une `ClientRefusedException` de même motif
     (`$refusal->reason->value`) et de même message. Puis `$this->clients->add($client)`, puis
     `$this->logger->info('Client registered', ['client_id' => …, 'authentication_method' => <valeur de la méthode>])`,
     puis le résultat. L'instant courant est `$this->clock->now()->getTimestamp()`. Le log ne porte ni le nom ni le
     secret.
  10. `InMemoryClientStore` : implémenter `\Countable`, `count()` rend le nombre de clients gardés.
  11. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  12. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
      `make ci`. Expected: pass.
- Done when: les dix tests passent et `make ci` est vert.

### T04 — Désactiver et réactiver un client

- Status: done
- Implements: INV-06 (aucun autre champ ne change), INV-12, INV-13, INV-14, INV-32 (désactivation, réactivation et leurs refus), INV-37 (`disable`, `enable`), SC-08 (« un client public se désactive et se réactive »), SC-09, SC-11 (« je désactive C », « une réactivation », « je réactive C, qui est actif », « je désactive un client_id inconnu »), SC-12 (premier scénario : les lignes de désactivation et de réactivation, les chaînes mal formées pour ces deux changements, « aucune de ces opérations ne change un autre client »), CON-02 (`DisableClientHandler`, `EnableClientHandler`), CON-04 (`client_not_found`, `client_already_disabled`, `client_already_active`, leur ordre), CON-06 (désactivé, réactivé), CON-08 (`ClientChange`, `disable`, `enable`), DEC-06, DEC-15, DEC-16, DEC-22, DEC-23
- Files: create `src/Core/Domain/Clients/ClientState.php`, `src/Core/Domain/Clients/ClientChange.php`,
  `src/Core/Application/Clients/DisableClientCommand.php`, `src/Core/Application/Clients/DisableClientHandler.php`,
  `src/Core/Application/Clients/EnableClientCommand.php`, `src/Core/Application/Clients/EnableClientHandler.php`,
  `tests/Core/Application/Clients/DisableClientHandlerTest.php`,
  `tests/Core/Application/Clients/EnableClientHandlerTest.php` ; modify `src/Core/Domain/Jwt/RefusalReason.php`,
  `src/Core/Domain/Clients/Client.php`, `src/Core/Domain/Clients/ClientStoreInterface.php`,
  `src/Infrastructure/Persistence/DbalClientStore.php`,
  `src/Core/Application/Clients/ClientRefusedException.php`,
  `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php`,
  `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStore.php`
- Read first:
  - `doc/specs/clients/spec.md`, INV-12 à INV-14, CON-02, CON-04, CON-06, CON-08, DEC-15, DEC-16, DEC-22, la
    section 6 (« Core/Application »), SC-08, SC-09, SC-11 et SC-12.
  - `src/Core/Domain/Keys/ServerKey.php:26-43` — un changement par `clone($this, [...])`, et un état déduit des
    instants. `src/Core/Domain/Keys/KeyState.php` et `ActivationOutcome.php` — la forme des deux énumérations.
  - `src/Core/Application/Keys/RemoveKeyHandler.php:11-27` — un handler sans horloge, son refus, son log `warning`.
  - `tests/Core/Application/Keys/RemoveKeyHandlerTest.php:134-153` — le test d'un log et de l'absence de log après
    un refus.
  - `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php:51-72` — le double applique un changement par l'objet
    du domaine.
  - « Constats d'essai du plan » — les deux `UPDATE` conditionnels et ce que rend `executeStatement`.
  - « Test strategy » de ce plan — le `client_id` « en majuscules ».
- Test first:
  - `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php`, en plus. Chaque test ajoute aussi un autre client,
    confidentiel et actif, et vérifie à la fin qu'il se relit inchangé.
    - SC-12 : désactiver un client actif à `T0 + 60` rend `ClientChange::Applied`, et le client relu est égal au
      client ajouté, sauf `disabledAt`, qui vaut `T0 + 60`. Deux lignes : confidentiel, public.
      `it_should_disable_an_active_client_and_change_nothing_else`.
    - SC-12 : désactiver un `client_id` inconnu rend `ClientNotFound` ; désactiver à `T0 + 120` un client désactivé
      à `T0 + 60` rend `NotApplicable`, et son `disabledAt` reste `T0 + 60`.
      `it_should_not_disable_a_client_that_is_unknown_or_already_disabled`.
    - SC-12 : réactiver un client désactivé rend `Applied`, et le client relu est égal au client ajouté, sauf
      `disabledAt`, qui vaut `null`. Deux lignes : confidentiel, public.
      `it_should_enable_a_disabled_client_and_change_nothing_else`.
    - SC-12 : réactiver un `client_id` inconnu rend `ClientNotFound`, un client actif `NotApplicable`.
      `it_should_not_enable_a_client_that_is_unknown_or_already_active`.
    - SC-12 et INV-37 : pour la chaîne vide, 10 000 fois `a`, le `client_id` d'un client ajouté suivi de `=`, et
      `"\xFF"`, `disable` et `enable` rendent `ClientNotFound`, sans exception, et le client ajouté ne change pas.
      `it_should_find_no_client_to_change_for_a_string_that_is_not_a_client_id`.
  - `tests/Core/Application/Clients/DisableClientHandlerTest.php`, un `TestCase` avec `InMemoryClientStore`, un
    `MockClock` et un `TestHandler`. Les clients s'enregistrent par `RegisterClientHandler`.
    - INV-12 : un client confidentiel enregistré à `T0`, désactivé à `T0 + 60` : le client du stockage a
      `disabledAt` `T0 + 60` et `state()` `ClientState::Disabled`, et ses cinq autres champs sont ceux d'avant.
      `it_should_disable_an_active_client_at_the_current_instant`.
    - SC-09, les trois lignes de désactivation, par un fournisseur : A et D enregistrés, D désactivé à `T0` ; à
      `T0 + 60`, désactiver D rend `client_already_disabled`, un `client_id` que personne ne porte
      `client_not_found`, le `client_id` de A dans l'autre casse `client_not_found`. Ensuite A est
      `ClientState::Active`, et D a toujours `disabledAt` `T0`.
      `it_should_refuse_to_disable_a_client_that_is_unknown_or_already_disabled`.
    - SC-11, « je désactive C » : exactement un log, `Level::Warning`, de contexte `['client_id' => <C>]`.
      `it_should_log_a_deactivation_as_a_warning`.
    - SC-11, « je désactive un client_id inconnu » : aucun log.
      `it_should_log_nothing_when_it_refuses_a_deactivation`.
  - `tests/Core/Application/Clients/EnableClientHandlerTest.php`, de la même forme.
    - INV-13 : un client confidentiel enregistré à `T0`, désactivé à `T0 + 60`, réactivé à `T0 + 120` : le client du
      stockage a `disabledAt` `null`, `state()` `ClientState::Active`, et ses cinq autres champs, dont `secretHash`,
      sont ceux d'avant la désactivation. `it_should_enable_a_disabled_client_and_keep_its_secret_hash`.
    - SC-08, « un client public se désactive et se réactive » : P enregistré, désactivé, réactivé : le client du
      stockage est `ClientState::Active`, de méthode `AuthenticationMethod::None`, `secretHash` `null`.
      `it_should_disable_then_enable_a_public_client`.
    - SC-09, les deux lignes de réactivation, par un fournisseur : A et D enregistrés, D désactivé à `T0` ; à
      `T0 + 60`, réactiver A rend `client_already_active`, un `client_id` que personne ne porte `client_not_found`.
      Ensuite A est `ClientState::Active`, et D a toujours `disabledAt` `T0`.
      `it_should_refuse_to_enable_a_client_that_is_unknown_or_already_active`.
    - SC-11, « une réactivation » : C enregistré, désactivé, `$logs->clear()`, réactivé : exactement un log,
      `Level::Info`, de contexte `['client_id' => <C>]`. `it_should_log_a_reactivation_as_an_info`.
    - SC-11, « je réactive C, qui est actif » : aucun log.
      `it_should_log_nothing_when_it_refuses_a_reactivation`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Clients/DisableClientHandlerTest.php`, puis le même
     pour `EnableClientHandlerTest.php` et pour les deux classes concrètes de la suite de contrat. Expected: fail,
     `DisableClientHandler`, `EnableClientHandler`, `ClientChange` et `ClientState` n'existent pas.
  2. `enum ClientState: string` : `case Active = 'active';`, `case Disabled = 'disabled';`.
     `enum ClientChange` (sans valeur) : `case Applied;`, `case ClientNotFound;`, `case NotApplicable;`.
  3. `Client` : ajouter `public function state(): ClientState` (`Disabled` si `disabledAt` n'est pas `null`),
     `public function disable(int $now): self` et `public function enable(): self`, par
     `clone($this, ['disabledAt' => …])`.
  4. `ClientStoreInterface` : ajouter `disable(string $clientId, int $now): ClientChange` et
     `enable(string $clientId): ClientChange`.
  5. `InMemoryClientStore` : pour chacune, `ClientNotFound` si `find` rend `null`, `NotApplicable` si l'état du
     client est déjà celui demandé, sinon le client changé par `Client::disable` ou `Client::enable` remplace
     l'ancien, et le résultat est `Applied`.
  6. `DbalClientStore` : pour chacune, `ClientNotFound` sans requête si `ClientId::isWellFormed($clientId)` est
     faux. Sinon une seule écriture conditionnelle :
     `UPDATE client SET disabled_at = to_timestamp(?) WHERE client_id = ? AND disabled_at IS NULL` pour `disable`,
     `UPDATE client SET disabled_at = NULL WHERE client_id = ? AND disabled_at IS NOT NULL` pour `enable`. Si
     `executeStatement` rend plus que 0, `Applied`. Sinon une lecture par `find` dit pourquoi : `ClientNotFound` si
     elle rend `null`, `NotApplicable` sinon. Aucune transaction, aucun verrou (DEC-22).
  7. `RefusalReason` : ajouter `ClientNotFound = 'client_not_found'`,
     `ClientAlreadyDisabled = 'client_already_disabled'` et `ClientAlreadyActive = 'client_already_active'`.
  8. `ClientRefusedException` : ajouter `public static function clientNotFound(): self`, qui rend
     `new self(RefusalReason::ClientNotFound->value, 'No client has this client_id.')`. Les deux handlers de cette
     tâche s'en servent.
  9. `final readonly class DisableClientCommand` et `EnableClientCommand` : `public string $clientId`.
     `DisableClientHandler::__construct(private ClientStoreInterface $clients, private ClockInterface $clock, private LoggerInterface $logger)`,
     `__invoke(DisableClientCommand $command): void` : appelle `disable` avec l'instant courant, sans lire le
     client avant. `ClientNotFound` lève `ClientRefusedException::clientNotFound()` ; `NotApplicable` lève une
     `ClientRefusedException` de motif `client_already_disabled` et de message `'The client is already disabled.'` ;
     `Applied` journalise `$this->logger->warning('Client disabled', ['client_id' => $command->clientId])`.
     `EnableClientHandler::__construct(private ClientStoreInterface $clients, private LoggerInterface $logger)`,
     `__invoke(EnableClientCommand $command): void` : de même avec `enable`, le motif `client_already_active`, le
     message `'The client is already active.'`, et `$this->logger->info('Client enabled', ['client_id' => …])`.
  10. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  11. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
      `make ci`. Expected: pass.
- Done when: les tests des deux handlers et la suite de contrat passent, pour le double et pour l'adaptateur, et
  `make ci` est vert.

### T05 — Vérifier un secret

- Status: done
- Implements: INV-15, INV-16, SC-05, SC-08 (« le secret d'avant vaut à nouveau »), CON-03, DEC-08, DEC-17
- Files: create `src/Core/Domain/Clients/SecretVerification.php`, `tests/Core/Domain/Clients/ClientSecretTest.php` ;
  modify `src/Core/Domain/Clients/ClientSecret.php`, `tests/Core/Application/Clients/DisableClientHandlerTest.php`
- Read first:
  - `doc/specs/clients/spec.md`, INV-15, INV-16, CON-03, DEC-08, DEC-17, les « Conventions » de la section 7, SC-05
    et SC-08.
  - `src/Core/Domain/Clients/ClientSecret.php` et `Client.php` — `hash`, et les champs d'un client.
  - `tests/Core/Application/Clients/DisableClientHandlerTest.php` — ses aides pour enregistrer et désactiver.
  - « Test strategy » de ce plan — « je vérifie », et le `client_id` « en majuscules ».
- Test first:
  - `tests/Core/Domain/Clients/ClientSecretTest.php`, un `TestCase` avec `InMemoryClientStore`. Les clients
    s'enregistrent par `RegisterClientHandler` et se désactivent par `DisableClientHandler`, avec un `MockClock` et
    un `Psr\Log\NullLogger`.
    - SC-05, les quatorze lignes, par un fournisseur qui donne la préparation, le secret présenté, le client visé
      et la valeur attendue. Deux clients confidentiels, C de secret S et C2 de secret S2, et un client public, P.
      Le test compare `ClientSecret::verify(...)->value` à la valeur attendue.
      `it_should_answer_by_the_first_failing_check`.

      | Préparation | Secret présenté | Client | Valeur |
      |---|---|---|---|
      | — | S | C | `valid` |
      | — | S suivi de `x` | C | `wrong_secret` |
      | — | S sans son dernier caractère | C | `wrong_secret` |
      | — | S suivi de `"\n"` | C | `wrong_secret` |
      | — | la chaîne vide | C | `wrong_secret` |
      | — | le `secretHash` de C | C | `wrong_secret` |
      | — | S2 | C | `wrong_secret` |
      | — | S | un `client_id` que personne ne porte | `unknown_client` |
      | — | S | le `client_id` de C dans l'autre casse | `unknown_client` |
      | — | la chaîne vide | P | `public_client` |
      | — | S | P | `public_client` |
      | P désactivé | la chaîne vide | P | `public_client` |
      | C désactivé | S | C | `disabled_client` |
      | C désactivé | S suivi de `x` | C | `disabled_client` |

  - `tests/Core/Application/Clients/DisableClientHandlerTest.php`, en plus :
    - SC-08, « le secret d'avant vaut à nouveau » : C de secret S et C2 de secret S2 enregistrés à `T0`. À
      `T0 + 60`, C est désactivé : son `disabledAt` vaut `T0 + 60`, ses cinq autres champs n'ont pas changé,
      vérifier S pour C rend `SecretVerification::DisabledClient`, C2 est `ClientState::Active` et vérifier S2 pour
      C2 rend `SecretVerification::Valid`. À `T0 + 120`, C est réactivé par `EnableClientHandler` : son `disabledAt`
      vaut `null`, ses cinq autres champs n'ont pas changé, et vérifier S pour C rend `SecretVerification::Valid`.
      Le scénario a deux actions : la désactivation et ses contrôles sont dans `// GIVEN`, la réactivation est le
      `// WHEN`. `it_should_refuse_the_secret_of_a_disabled_client_and_accept_it_again_once_enabled`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Domain/Clients/ClientSecretTest.php` puis
     `make test R=tests/Core/Application/Clients/DisableClientHandlerTest.php`. Expected: fail,
     `ClientSecret::verify` et `SecretVerification` n'existent pas.
  2. `enum SecretVerification: string` : `case Valid = 'valid';`, `case UnknownClient = 'unknown_client';`,
     `case PublicClient = 'public_client';`, `case DisabledClient = 'disabled_client';`,
     `case WrongSecret = 'wrong_secret';`.
  3. `ClientSecret` : ajouter
     `public static function verify(?Client $client, #[\SensitiveParameter] string $presentedSecret): SecretVerification`.
     Dans cet ordre : `UnknownClient` si `$client` est `null` ; `PublicClient` si `$client->secretHash` est `null` ;
     `DisabledClient` si `$client->state()` est `ClientState::Disabled` ; `WrongSecret` si
     `hash_equals($client->secretHash, self::hash($presentedSecret))` est faux ; sinon `Valid`. Le client public se
     reconnaît à son empreinte absente (CON-08 : `null` si, et seulement si, la méthode est `None`) : PHPStan sait
     alors que l'empreinte est une chaîne, sans transtypage, qui laisserait un mutant. Le secret présenté n'est ni
     rogné ni décodé. La méthode ne lève rien, ne journalise rien, ne lit ni le stockage ni l'horloge.
  4. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  5. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les quatorze lignes et le scénario de désactivation passent, et `make ci` est vert.

### T06 — Changer le secret d'un client

- Status: done
- Implements: INV-06, INV-07 (au changement), INV-10, INV-11, INV-32 (changement de secret et ses refus), INV-37 (`replaceSecretHash`), SC-06, SC-07, SC-11 (« je change le secret de C », « de P », « d'un client_id inconnu »), SC-12 (premier scénario : les lignes de l'empreinte, les chaînes mal formées pour ce changement), CON-02 (`ChangeClientSecretHandler`), CON-04 (`client_not_confidential`, l'ordre), CON-06 (« le secret d'un client est changé »), CON-08 (`replaceSecretHash`), DEC-05, DEC-16, DEC-22, DEC-23
- Files: create `src/Core/Application/Clients/ChangeClientSecretCommand.php`,
  `src/Core/Application/Clients/ChangeClientSecretHandler.php`,
  `tests/Core/Application/Clients/ChangeClientSecretHandlerTest.php` ; modify
  `src/Core/Domain/Jwt/RefusalReason.php`, `src/Core/Domain/Clients/Client.php`,
  `src/Core/Domain/Clients/ClientStoreInterface.php`, `src/Infrastructure/Persistence/DbalClientStore.php`,
  `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php`,
  `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStore.php`
- Read first:
  - `doc/specs/clients/spec.md`, INV-10, INV-11, CON-02, CON-04, CON-06, CON-08, DEC-05, DEC-16, DEC-22, SC-06,
    SC-07, SC-11 et SC-12.
  - `src/Core/Application/Clients/DisableClientHandler.php` — la traduction d'un `ClientChange`, à reprendre.
  - `src/Infrastructure/Persistence/DbalClientStore.php` — `disable` : l'écriture conditionnelle puis la lecture.
  - `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php` — le test des chaînes mal formées, à étendre.
  - « Constats d'essai du plan » — le troisième `UPDATE`.
  - « Test strategy » de ce plan.
- Test first:
  - `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php`, en plus et en modifiant un test :
    - SC-12 : remplacer l'empreinte d'un client confidentiel par `hash('sha256', random_bytes(32))` rend `Applied`,
      et le client relu est égal au client ajouté, sauf `secretHash`. Deux lignes : actif, désactivé. Un autre
      client, ajouté à côté, se relit inchangé.
      `it_should_replace_the_secret_hash_of_a_confidential_client_and_change_nothing_else`.
    - SC-12 : pour un `client_id` inconnu, `ClientNotFound` ; pour un client public, `NotApplicable`. Dans les deux
      cas, le client public et un client confidentiel ajouté à côté se relisent inchangés.
      `it_should_not_replace_the_secret_hash_of_a_client_that_is_unknown_or_public`.
    - SC-12 et INV-37 : `it_should_find_no_client_to_change_for_a_string_that_is_not_a_client_id` vérifie aussi que
      `replaceSecretHash` rend `ClientNotFound` pour les quatre chaînes.
  - `tests/Core/Application/Clients/ChangeClientSecretHandlerTest.php`, un `TestCase` avec `InMemoryClientStore`,
    un `MockClock` et un `TestHandler`. Les clients s'enregistrent, se désactivent et se réactivent par leurs
    handlers.
    - SC-06 : C enregistré à `T0`, nom `Billing API`, secret S1. À `T0 + 60`, le handler rend S2 : S2 a l'alphabet
      et diffère de S1 ; le client du stockage a `secretHash` égal à `hash('sha256', S2)` ; son `clientId`, son nom,
      sa méthode `ClientSecret` et son `createdAt` `T0` n'ont pas changé, et il est `ClientState::Active` ; vérifier
      S2 pour C rend `Valid`, S1 pour C `WrongSecret`.
      `it_should_replace_the_secret_and_stop_accepting_the_old_one`.
    - SC-07, « un client désactivé » : C de secret S1 désactivé à `T0` ; à `T0 + 60`, le handler rend S2. Le client
      du stockage a toujours `disabledAt` `T0` ; vérifier S2 pour C rend `DisabledClient` ; après réactivation,
      vérifier S2 rend `Valid` et S1 `WrongSecret`.
      `it_should_change_the_secret_of_a_disabled_client_and_leave_it_disabled`.
    - SC-07, « un changement refusé », les trois lignes, par un fournisseur : un `client_id` que personne ne porte
      et le `client_id` de C dans l'autre casse rendent `client_not_found`, P rend `client_not_confidential`.
      Ensuite C a le même `secretHash` qu'avant, et celui de P est `null`.
      `it_should_refuse_to_change_the_secret_of_a_client_that_is_unknown_or_public`.
    - SC-11, « je change le secret de C » : exactement un log, `Level::Warning`, de contexte `['client_id' => <C>]`.
      `it_should_log_a_change_of_secret_as_a_warning`.
    - SC-11, « je change le secret de P » et « d'un client_id inconnu », par un fournisseur : aucun log.
      `it_should_log_nothing_when_it_refuses_a_change_of_secret`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Clients/ChangeClientSecretHandlerTest.php`, puis les
     deux classes concrètes de la suite de contrat. Expected: fail, `ChangeClientSecretHandler` et
     `replaceSecretHash` n'existent pas.
  2. `Client` : ajouter `public function withSecretHash(string $secretHash): self`, par
     `clone($this, ['secretHash' => $secretHash])`.
  3. `ClientStoreInterface` : ajouter `replaceSecretHash(string $clientId, string $secretHash): ClientChange`.
  4. `InMemoryClientStore` : `ClientNotFound` si `find` rend `null`, `NotApplicable` si le `secretHash` du client
     est `null`, sinon `Client::withSecretHash` remplace l'ancien client, et le résultat est `Applied`.
  5. `DbalClientStore` : `ClientNotFound` sans requête si `ClientId::isWellFormed($clientId)` est faux. Sinon
     `UPDATE client SET secret_hash = ? WHERE client_id = ? AND authentication_method = 'client_secret'`, puis le
     même résultat que `disable` et `enable` : `Applied` si une ligne est touchée, sinon `ClientNotFound` ou
     `NotApplicable` selon ce que `find` rend. Cette suite commune aux trois changements n'est écrite qu'une fois
     dans la classe.
  6. `RefusalReason` : ajouter `ClientNotConfidential = 'client_not_confidential'`.
  7. `final readonly class ChangeClientSecretCommand` : `public string $clientId`.
     `ChangeClientSecretHandler::__construct(private ClientStoreInterface $clients, private LoggerInterface $logger)`,
     `__invoke(ChangeClientSecretCommand $command): string` : tire un secret par `ClientSecret::generate()`, appelle
     `replaceSecretHash` avec `ClientSecret::hash` de ce secret, sans lire le client avant. `ClientNotFound` lève
     `ClientRefusedException::clientNotFound()` ; `NotApplicable` lève une `ClientRefusedException` de motif
     `client_not_confidential` et de message `'The client is public: it has no secret.'` ; `Applied` journalise
     `$this->logger->warning('Client secret changed', ['client_id' => $command->clientId])` et rend le secret. Le
     log ne porte ni le secret ni son empreinte.
  8. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  9. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les cinq tests du handler et la suite de contrat passent, pour le double et pour l'adaptateur, et
  `make ci` est vert.

### T07 — Lister les clients

- Status: done
- Implements: INV-17, SC-10, SC-12 (premier scénario : « tous les clients se relisent dans l'ordre »), CON-02 (`ListClientsHandler`), CON-05 (l'ordre), CON-08 (`all`), DEC-18
- Files: create `src/Core/Application/Clients/ListClientsQuery.php`,
  `src/Core/Application/Clients/ListClientsHandler.php`, `src/Core/Application/Clients/ListedClient.php`,
  `tests/Core/Application/Clients/ListClientsHandlerTest.php` ; modify
  `src/Core/Domain/Clients/ClientStoreInterface.php`, `src/Infrastructure/Persistence/DbalClientStore.php`,
  `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php`,
  `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStore.php`
- Read first:
  - `doc/specs/clients/spec.md`, INV-17, CON-02, CON-05, CON-08, DEC-18, SC-10 et SC-12.
  - `src/Core/Application/Keys/ListKeysHandler.php:12-42`, `ListedKey.php:7-14`, `ListKeysQuery.php` — le modèle.
  - `tests/Core/Application/Keys/ListKeysHandlerTest.php:37-63` et `:80-91` — forme des tests.
  - `src/Infrastructure/Persistence/DbalKeyStore.php:57-64` et
    `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php:33-40` — `all` et son tri, dans l'adaptateur et dans
    le double.
  - `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php:181-206` — le test de l'ordre, octet par octet.
- Test first:
  - `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php`, en plus :
    - SC-12 : `all()` rend `[]` pour un stockage vide. Puis quatre clients, construits par `new Client(...)` sur un
      préfixe commun de 21 caractères tiré au hasard : `<préfixe>-` créé à `T0 + 1`, `<préfixe>a` et `<préfixe>B`
      créés à `T0`, `<préfixe>z` créé à `T0 - 1`, ajoutés dans cet ordre, l'un public, un autre désactivé. `all()`
      les rend dans l'ordre `z`, `B`, `a`, `-`, chacun égal au client ajouté : une majuscule précède une minuscule
      octet par octet, pas dans un ordre linguistique.
      `it_should_return_all_clients_by_creation_instant_then_client_id`.
  - `tests/Core/Application/Clients/ListClientsHandlerTest.php`, un `TestCase` avec `InMemoryClientStore` et un
    `MockClock`. Les clients s'enregistrent et se désactivent par leurs handlers, avec un `NullLogger`.
    - SC-10, « tous les clients, dans l'ordre » : B (`client_secret`, `Billing API`) à `T0`, M (`none`,
      `Mobile app`) à `T0 + 10`, B2 (`client_secret`, `Billing API`) à `T0 + 20`, puis B2 désactivé. La liste est
      égale, par `assertEquals`, à
      `[new ListedClient(<B>, 'Billing API', 'client_secret', 'active', T0), new ListedClient(<M>, 'Mobile app', 'none', 'active', T0 + 10), new ListedClient(<B2>, 'Billing API', 'client_secret', 'disabled', T0 + 20)]`,
      et les propriétés d'un élément, lues par `get_object_vars`, sont exactement `clientId`, `name`,
      `authenticationMethod`, `state`, `createdAt`.
      `it_should_list_each_client_in_the_order_of_creation`.
    - SC-10, « deux clients créés au même instant » : deux enregistrements à `T0` ; les `clientId` de la liste sont
      les deux `clientId` rendus, triés par `sort($ids, \SORT_STRING)`.
      `it_should_list_clients_registered_at_the_same_instant_by_client_id`.
    - SC-10, « aucun client » : `assertSame([], $listed)`. `it_should_list_nothing_without_clients`.
- Steps:
  1. Write the tests. Run `make test R=tests/Core/Application/Clients/ListClientsHandlerTest.php`, puis les deux
     classes concrètes de la suite de contrat. Expected: fail, `ListClientsHandler` et `all` n'existent pas.
  2. `ClientStoreInterface` : ajouter `all(): array`, avec `@return list<Client>`.
  3. `InMemoryClientStore::all()` : trié par `createdAt`, puis par `strcmp` des `clientId`.
     `DbalClientStore::all()` : le `SELECT` de la classe, `ORDER BY created_at, client_id COLLATE "C"`.
  4. `final readonly class ListClientsQuery {}`. `final readonly class ListedClient` : `public string $clientId`,
     `public string $name`, `public string $authenticationMethod`, `public string $state`, `public int $createdAt`,
     dans cet ordre. `ListClientsHandler::__construct(private ClientStoreInterface $clients)`,
     `__invoke(ListClientsQuery $query): array`, avec `@return list<ListedClient>` : un élément par client de
     `all()`, dans son ordre, avec `$client->authenticationMethod->value` et `$client->state()->value`. Aucun
     logger.
  5. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  6. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les trois tests du handler et la suite de contrat passent, pour le double et pour l'adaptateur, et
  `make ci` est vert.

### T08 — Les cinq commandes des clients, et la preuve qu'aucun secret ne sort

- Status: done
- Implements: INV-09 (la colonne), INV-18, INV-30, INV-31, INV-32 (« je liste », le canal `app`), INV-37 (en commande), SC-11 (« je liste »), SC-13, SC-14, SC-15, CON-01, DEC-01, DEC-13, DEC-14, DEC-18, DEC-23
- Files: create `src/UserInterface/Cli/RegisterClientConsoleCommand.php`,
  `src/UserInterface/Cli/ListClientsConsoleCommand.php`,
  `src/UserInterface/Cli/ChangeClientSecretConsoleCommand.php`,
  `src/UserInterface/Cli/DisableClientConsoleCommand.php`, `src/UserInterface/Cli/EnableClientConsoleCommand.php`,
  `tests/UserInterface/Cli/ClientConsoleCommandsTest.php`, `tests/UserInterface/ClientSecretsTest.php`
- Read first:
  - `doc/specs/clients/spec.md`, CON-01, INV-18, INV-30, INV-31, DEC-14, DEC-23, SC-13, SC-14 et SC-15.
  - `src/UserInterface/Cli/GenerateKeyConsoleCommand.php:16-46` — une commande à un argument déclaré facultatif,
    contrôlé par `ConsoleProtocol::filledArgument`, un refus traduit, une ligne en `OUTPUT_RAW`.
  - `src/UserInterface/Cli/ListKeysConsoleCommand.php:15-46` — une liste, un instant par `gmdate`.
  - `src/UserInterface/Cli/ConsoleProtocol.php:16-41` — `refuse`, `refuseUsage`, `filledArgument`.
  - `tests/UserInterface/Cli/KeyConsoleCommandsTest.php:16-27`, `:84-124`, `:198-261` — noyau démarré, horloge
    remplacée dans le container, `CommandTester` avec `capture_stderr_separately`, fournisseur de refus avec une
    valeur de remplacement, `TestHandler` posé sur `monolog.logger`, `assertSucceededWith`.
  - `tests/UserInterface/KeySecretsTest.php:54-111` — le test qui parcourt les sorties et les logs.
- Test first:
  - `tests/UserInterface/Cli/ClientConsoleCommandsTest.php`, un `KernelTestCase` contre la base réelle. Le noyau
    démarre par `self::bootKernel()`, l'horloge est un `MockClock` posé par
    `self::getContainer()->set('clock', $clock)`, réglé à `2026-12-18T09:00:00Z`. Une commande se lance par
    `(new CommandTester($application->find($name)))->execute($input, ['capture_stderr_separately' => true])`. Les
    arguments s'appellent `method`, `name` et `client_id`.
    - SC-13, « enregistrer, lister, désactiver, réactiver, changer le secret », dans l'ordre du scénario, l'horloge
      avancée de dix secondes avant le second enregistrement. Chaque commande rend le code 0, une sortie d'erreur
      vide, et la sortie standard exacte du scénario : `"client_id <id1>\nclient_secret <s1>\n"`, comparée à
      `/\Aclient_id ([A-Za-z0-9_-]{22})\nclient_secret ([A-Za-z0-9_-]{43})\n\z/` ; `"client_id <id2>\n"` ;
      `"<id2> disabled\n"` ;
      `"<id1> client_secret active 2026-12-18T09:00:00Z Billing API\n<id2> none disabled 2026-12-18T09:00:10Z Mobile app\n"` ;
      `"<id2> active\n"` ; puis `"client_id <id1>\nclient_secret <s2>\n"`, `<s2>` dans l'alphabet et différent de
      `<s1>`. `it_should_write_the_lines_of_each_command_during_the_life_of_a_client`.
    - SC-13, « aucun client » : code 0, sortie standard vide. `it_should_list_nothing_without_clients`.
    - SC-14, les dix-huit lignes, par un fournisseur qui donne la commande, ses arguments et le motif. Avant, trois
      clients sont créés par les commandes : un confidentiel actif, un confidentiel désactivé, un public ; le
      fournisseur les désigne par trois valeurs de remplacement, comme `KeyConsoleCommandsTest.php:19` et `:115`.
      Un argument absent du scénario est absent du tableau d'entrée ; un argument `""` y vaut la chaîne vide.
      `inconnu` est le texte `inconnu`. Le code est 1, la sortie standard est vide, et la sortie d'erreur se compare
      à `'/\A' . $reason . ': \S[^\n]*\n\z/'`. `it_should_write_the_reason_of_a_refusal_on_the_error_output`.

      | Commande | Arguments | Motif |
      |---|---|---|
      | `app:clients:register` | aucun | `invalid_usage` |
      | `app:clients:register` | `method` : `client_secret` | `invalid_usage` |
      | `app:clients:register` | `method` : `client_secret`, `name` : vide | `invalid_usage` |
      | `app:clients:register` | `method` : vide, `name` : `Billing API` | `invalid_usage` |
      | `app:clients:register` | `method` : `none`, `name` : vide | `invalid_usage` |
      | `app:clients:register` | `method` : `client_secret_basic`, `name` : `Billing API` | `unsupported_authentication_method` |
      | `app:clients:register` | `method` : `none`, `name` : `"a\nb"` | `invalid_client_name` |
      | `app:clients:change-secret` | aucun | `invalid_usage` |
      | `app:clients:change-secret` | `client_id` : `inconnu` | `client_not_found` |
      | `app:clients:change-secret` | `client_id` : `"\xFF"` | `client_not_found` |
      | `app:clients:change-secret` | `client_id` : le client public | `client_not_confidential` |
      | `app:clients:disable` | aucun | `invalid_usage` |
      | `app:clients:disable` | `client_id` : `inconnu` | `client_not_found` |
      | `app:clients:disable` | `client_id` : 10 000 fois `a` | `client_not_found` |
      | `app:clients:disable` | `client_id` : le client désactivé | `client_already_disabled` |
      | `app:clients:enable` | aucun | `invalid_usage` |
      | `app:clients:enable` | `client_id` : `inconnu` | `client_not_found` |
      | `app:clients:enable` | `client_id` : le client actif | `client_already_active` |

    - SC-11, « je liste » : un `TestHandler` posé par
      `self::getContainer()->get('monolog.logger')->pushHandler($logs)`, un client enregistré, `$logs->clear()`,
      puis `app:clients:list` : aucun log du canal `app`. `it_should_log_nothing_when_listing_the_clients`.
  - `tests/UserInterface/ClientSecretsTest.php`, un `KernelTestCase` de la même forme, avec un `TestHandler` posé
    sur `monolog.logger` avant la première commande.
    - SC-15 : les neuf commandes du scénario, dans son ordre. Les sept premières rendent le code 0, les deux
      dernières le code 1. S1 se lit dans la sortie standard de la première, S2 dans celle du premier
      `app:clients:change-secret`. `substr_count` de S1 dans la sortie standard de la première commande vaut 1,
      celui de S2 dans celle du changement vaut 1. Les valeurs interdites sont S1, S2 et
      `Base64Url::decode` de chacun. Aucune n'apparaît dans une autre sortie standard, dans une sortie d'erreur,
      dans le message d'un log ni dans `print_r($record->context, true)` ; aucune n'apparaît dans une colonne lue
      par `SELECT client_id, name, authentication_method, secret_hash, created_at::text AS created_at, disabled_at::text AS disabled_at FROM client`.
      La colonne `secret_hash` du premier client vaut `hash('sha256', S2)`, celle du client public est `null`. Les
      logs du canal `app` sont exactement cinq : deux enregistrements, un changement de secret, une désactivation,
      une réactivation. `it_should_show_a_secret_once_and_keep_only_its_hash`.
- Steps:
  1. Write the tests. Run `make test R=tests/UserInterface/Cli/ClientConsoleCommandsTest.php` puis
     `make test R=tests/UserInterface/ClientSecretsTest.php`. Expected: fail, les commandes n'existent pas.
  2. Écrire les cinq commandes, `final class … extends Command`, chacune avec son handler en seul argument du
     constructeur et l'attribut `#[AsCommand(name: …, description: …)]`, description en anglais :
     - `RegisterClientConsoleCommand`, `app:clients:register`, arguments `method` puis `name` ;
     - `ListClientsConsoleCommand`, `app:clients:list`, sans argument ;
     - `ChangeClientSecretConsoleCommand`, `app:clients:change-secret`, argument `client_id` ;
     - `DisableClientConsoleCommand`, `app:clients:disable`, argument `client_id` ;
     - `EnableClientConsoleCommand`, `app:clients:enable`, argument `client_id`.

     Chaque argument est déclaré `InputArgument::OPTIONAL` et lu par `ConsoleProtocol::filledArgument` : s'il rend
     `null`, la commande rend `ConsoleProtocol::refuseUsage($output, <phrase en anglais>)` avant d'appeler le
     handler. Une `ClientRefusedException` devient
     `ConsoleProtocol::refuse($output, $refusal->reason, $refusal->getMessage())`. Chaque ligne s'écrit par
     `$output->writeln(…, OutputInterface::OUTPUT_RAW)` : `client_id <clientId>`, puis `client_secret <secret>` si
     le secret n'est pas `null` ; `<clientId> disabled` ; `<clientId> active` ; et, pour la liste,
     `sprintf('%s %s %s %s %s', $client->clientId, $client->authenticationMethod, $client->state, gmdate('Y-m-d\TH:i:s\Z', $client->createdAt), $client->name)`.
     `ListClientsConsoleCommand` ne rattrape rien : son handler ne refuse rien. Aucune commande n'écrit autre
     chose, et aucune ne journalise.
  3. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run
     `make ci`. Expected: pass.
- Done when: les quatre tests de `ClientConsoleCommandsTest` et celui de `ClientSecretsTest` passent, et `make ci`
  est vert.

### T09 — Le `README.md` documente les longueurs

- Status: done
- Implements: CON-07, DEC-10
- Files: modify `README.md`
- Read first:
  - `doc/specs/clients/spec.md`, CON-07 et DEC-10.
  - `README.md:64-97` — les sections « Commandes » et « À savoir », entre lesquelles la section s'ajoute.
- Test first: aucun test : CON-07 dit que ce texte se vérifie à la relecture.
- Steps:
  1. Ajouter, entre « Commandes » et « À savoir », une section `## Valeurs émises par le serveur`, en français :
     - une phrase qui dit que le serveur tire lui-même ces valeurs, à l'enregistrement d'un client
       (`app:clients:register`) et au changement d'un secret (`app:clients:change-secret`) ;
     - ce tableau :

       | Valeur | Longueur | Alphabet |
       |---|---|---|
       | `client_id` | 22 caractères | `A-Z`, `a-z`, `0-9`, `-`, `_` (base64url, RFC 4648 §5, sans remplissage) |
       | `client_secret` | 43 caractères | le même |

     - une phrase qui dit que ces longueurs peuvent grandir, et qu'un client ne doit donc pas les supposer fixes,
       avec la citation du brouillon OAuth 2.1, §1.7.1 : « Implementations MUST NOT assume that a value they receive
       fits within a particular length ».
  2. Run `grep -c '22 caractères\|43 caractères' README.md`. Expected: au moins 2. Run `make ci`. Expected: pass.
  3. Refactor the text of this task in the listed file: remove duplication, clarify names. Run `make ci`. Expected:
     pass.
- Done when: la section est dans `git diff origin/main -- README.md`, avec ses deux longueurs, son alphabet et la
  phrase sur leur croissance, et `make ci` est vert.

### T10 — La méthode d'authentification dit si un client a un secret

- Status: done
- Implements: section 6 de la spec (« Il garde la méthode choisie à l'enregistrement, sans la déduire de l'empreinte », « Elle dit si un client qui s'en sert a un secret »), DEC-07, DEC-11. Tâche ajoutée le 18 décembre 2026 après une revue d'architecture, avec l'accord de Nicolas : T03 faisait redéduire la méthode de l'empreinte par `Client::register`, et T06 écrivait la valeur `client_secret` dans une requête. Diviser cette valeur en deux, comme DEC-11 le prévoit, aurait demandé de changer les deux. Pour ces deux points, T10 remplace ce que disent T03 et T06.
- Files: modify `src/Core/Domain/Clients/AuthenticationMethod.php`, `src/Core/Domain/Clients/Client.php`, `src/Core/Application/Clients/RegisterClientHandler.php`, `src/Infrastructure/Persistence/DbalClientStore.php`
- Read first:
  - `doc/specs/clients/spec.md`, DEC-07, DEC-11, DEC-22, CON-05, CON-08 et la section 6 (« Core/Domain »).
  - Les quatre fichiers à modifier.
  - `tests/Core/Application/Clients/RegisterClientHandlerTest.php`, `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php` et `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStore.php` — les tests qui couvrent déjà ce comportement, et la condition du double.
- Test first: aucun test nouveau, et aucun test ne change : le comportement reste le même. Les tests de `RegisterClientHandlerTest` (méthode et empreinte d'un client confidentiel et d'un client public) et la suite de contrat (`it_should_replace_the_secret_hash_of_a_confidential_client_and_change_nothing_else`, `it_should_not_replace_the_secret_hash_of_a_client_that_is_unknown_or_public`) le couvrent.
- Steps:
  1. Run `make test R=tests/Core/Application/Clients/RegisterClientHandlerTest.php` et `make test R=tests/Infrastructure/Persistence/DbalClientStoreTest.php`. Expected: pass.
  2. `AuthenticationMethod` : ajouter `public function usesSecret(): bool`, qui rend `$this === self::ClientSecret`.
  3. `Client::register` : recevoir la méthode, `register(string $clientId, string $name, AuthenticationMethod $authenticationMethod, ?string $secretHash, int $now): self`, et la garder telle quelle. La déduction depuis `$secretHash` disparaît. Aucune garde nouvelle : la cohérence entre la méthode et l'empreinte est tenue par le handler et par la contrainte du CON-05 (DEC-25).
  4. `RegisterClientHandler` : tirer un secret si `$authenticationMethod->usesSecret()`, et passer la méthode à `Client::register`.
  5. `DbalClientStore::replaceSecretHash` : la condition `authentication_method = 'client_secret'` devient `secret_hash IS NOT NULL`, comme dans le double. La contrainte `client_secret_hash_presence_check` rend les deux équivalentes.
  6. `ClientSecret::verify` et `InMemoryClientStore` ne changent pas : ils lisent déjà l'empreinte absente.
  7. Run `make test`. Expected: pass. Run `make ci`. Expected: pass.
- Done when: `grep -rn "AuthenticationMethod::ClientSecret\|'client_secret'" src` ne rend que le cas de l'énumération dans `AuthenticationMethod.php`, `git diff -- tests` ne rend rien, et `make ci` est vert.
