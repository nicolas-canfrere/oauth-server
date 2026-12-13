---
feature: jwt
status: approved
spec: doc/specs/jwt/spec.md
base: a4f14b8b9e95cee38df64e2b63bdf48a55a9fa72
---

# Plan — jwt

## Commands

PHP et Composer ne tournent qu'en conteneur : tout passe par `make`.

- Run one test file: `make test R=tests/<chemin>/<Fichier>Test.php`
- Run the test suite: `make test`
- Checks:
  - `make format` — applique PHP CS Fixer ; `make check-format` le contrôle
  - `make static-code-analysis` — PHPStan `max`
  - `make deptrac` — règles d'architecture
  - `make lint-container` — conteneur de production
  - `make openapi-check` et `make openapi-lint` — `openapi.yaml` inchangé et valide
  - `make composer-audit` — failles connues
  - `make crap` — tests, couverture 100 % et CRAP < 9
  - `make mutation` — refait `make crap`, puis MSI 100 % sur tout `src/`. Pendant le build, ne passe pas
    `MUTATION_DIFF_BASE` : ce mode lit `git diff`, qui ignore les fichiers pas encore suivis par git, et conclurait
    « nothing to mutate »
  - `make ci MUTATION_DIFF_BASE=origin/main` — tout le gate, tel que la CI le lance sur une pull request. Ne vaut
    qu'une fois les fichiers commités
  - `docker build --target test -t oauth-server:ci . && DOCKER_COMPOSE_FILE=compose.ci.yaml make test-ci` — la
    suite dans l'image de la CI, qui ne contient que ce que le `Dockerfile` y copie
- Run locally: `make install`, puis `make console CMD="<commande Symfony>"`. La feature n'a aucune route HTTP :
  `make up` n'est pas nécessaire.

## Test strategy

| Level | Location | Covers |
|---|---|---|
| Unitaire, domaine | `tests/Core/Domain/Jwt/` | INV-01 à INV-12, INV-14, INV-17, INV-18, INV-23 (décodage base64url), INV-27, INV-40 (chargement), INV-54 ; SC-01, SC-02, SC-04, SC-09 à SC-15, SC-17 |
| Cas d'usage, par le handler | `tests/Core/Application/Jwt/` | INV-13, INV-16, INV-19 à INV-41, INV-55, INV-56 ; SC-03, SC-05 à SC-08, SC-16, SC-19 à SC-36, SC-41, SC-42 |
| Commande console, avec le conteneur de test | `tests/UserInterface/Cli/` | INV-15, INV-50 à INV-53, INV-55 (canal `app`) ; SC-18, SC-38, SC-39, SC-40, SC-41 |

Each test of a scenario is named in this plan, not in the test: aucun test ne porte un identifiant de la spec ou
du plan, ni en attribut (`#[Group('SC-07')]`), ni dans son nom, ni en commentaire. Décision de Nicolas pendant le
build : les tests survivent à cette feature, la spec et le plan non. Le lien entre un `SC-nn` ou un `INV-nn` et
ses tests est tenu par les tâches (« Test first ») et par `doc/specs/jwt/plan-traceability.md`. C'est un écart
accepté au standard du plan (« a test whose name or annotation carries the id »).

### Conventions for every task

Ces règles valent pour chaque tâche. Une tâche ne les répète pas.

**Tests**

- Forme imposée par `CONTRIBUTING.md:23-27` : attribut `#[Test]`, nom en snake_case qui commence par `it_should_`,
  blocs `// GIVEN`, `// WHEN` (une seule action), `// THEN`. Modèle :
  `tests/Shared/UserInterface/Http/ReadinessControllerTest.php`. Un test sans préparation n'a pas de bloc
  `// GIVEN` : ne recopie pas un argument de `#[DataProvider]` dans une variable pour en créer un.
- Un « Scenario Outline » de la spec devient une méthode de test avec `#[DataProvider('…')]`, un jeu de données
  nommé par ligne de la table « Examples ». Les lignes « accepté » et les lignes « refus » d'une même table vont
  dans deux méthodes différentes.
- Un refus se teste par son motif, jamais par son message. Dans le bloc `WHEN`, le test attrape l'exception avec
  `App\Tests\Support\Jwt\RefusalCaptureTrait` (créé par T02) ; le bloc `THEN` compare le motif.
- Squelette d'abord (`CONTRIBUTING.md:10-12` : un test n'échoue pas pour une classe absente). Avant d'écrire les
  tests d'une classe ou d'une méthode nouvelle, crée-la avec la signature donnée et un corps
  `throw new \LogicException('Not implemented.');`. Le test échoue alors sur cette exception ou sur son assertion.
- Clés : uniquement les JWK de `tests/Support/Jwt/rfc-vectors.json`, lues par
  `App\Tests\Support\Jwt\RfcVectors`, et des variantes fabriquées à partir d'elles. Aucun test ne génère de clé.
- Jetons fabriqués : `App\Tests\Support\Jwt\TokenForge`, qui utilise `hash_hmac`, `openssl_sign`, `base64_encode`
  et `strtr`. Il n'appelle jamais `src/`.
- Aucun mock d'une classe de `src/`, aucun `expects()`. L'horloge est `Symfony\Component\Clock\MockClock`.
- Aucune bibliothèque JWT, JWS, JWK ou JOSE, dans `src/` comme dans `tests/`.

**Code**

- Namespaces : `App\Core\Domain\Jwt`, `App\Core\Application\Jwt`, `App\UserInterface\Cli`. `tests/` est le miroir
  de `src/`, namespace `App\Tests\`.
- Chaque fichier commence par `declare(strict_types=1);`. Les classes sont `final`.
- Aucun commentaire, dans `src/` comme dans `tests/`, ne cite un identifiant de la spec, du plan ou du registre
  des exigences (`INV-12`, `CON-04`, `DEC-19`, `T15`, `RFC7518-3.2-2`). Décision de Nicolas après le build. Une RFC
  se cite en clair : « RFC 7518, section 3.2 ».
- Le message d'une `RefusalException` ou d'une `JwtRefusedException` est une phrase fixe en anglais. Il
  n'interpole aucune valeur lue dans la JWK, le jeton ou les claims (INV-15, Q-04 de la spec).
- Une branche qu'aucun test ne peut atteindre ne s'écrit pas : le gate exige 100 % de couverture et 100 % de MSI.
  N'ajoute ni `@phpstan-ignore`, ni `@codeCoverageIgnore`, ni exclusion dans `infection.json5`. Si un mutant te
  semble réellement équivalent, réponds `BLOCKED` avec le mutant.
- Une tâche est finie quand `make format`, `make static-code-analysis`, `make deptrac` et `make mutation` passent.

## Files

### Files to touch

| Action | File | Role | Justified by | Task |
|---|---|---|---|---|
| modify | `composer.json` | Ajoute `ext-openssl`, `ext-sodium`, `psr/clock`, `psr/log`, `symfony/clock` | Spec §4.2, DEC-12, DEC-13 | T01 |
| modify | `composer.lock` | Régénéré par Composer | Spec §4.2 | T01 |
| modify | `symfony.lock` | Seulement si Flex le réécrit | Spec §4.2 | T01 |
| modify | `config/reference.php` | Seulement si Symfony le régénère avec `symfony/clock`. Jamais à la main | Spec §4.2 | T01 |
| modify | `Dockerfile` | Copie les vecteurs dans l'image `test` de la CI | SC-01, SC-02 | T02 |
| create | `src/Core/Domain/Jwt/Base64Url.php` | Base64url strict | DEC-12, INV-23 | T01 |
| create | `src/Core/Domain/Jwt/RefusalReason.php` | Liste fermée des motifs | CON-04, DEC-14 | T02 |
| create | `src/Core/Domain/Jwt/RefusalException.php` | Refus du domaine | CON-04, DEC-14 | T02 |
| create | `src/Core/Domain/Jwt/Algorithm.php` | Les trois algorithmes et leur `kty` | INV-01 à INV-03, DEC-01 | T02 |
| create | `src/Core/Domain/Jwt/Json.php` | « Est un objet JSON en UTF-8 » | INV-04, INV-24, INV-32, DEC-03 | T02 |
| create | `src/Core/Domain/Jwt/Jwk.php` | Lecture typée des membres d'une JWK | INV-04, INV-12, CON-05 | T02 |
| create | `src/Core/Domain/Jwt/Key.php` | Clé : chargement, signature, vérification, forme publique | INV-01 à INV-14, INV-17, INV-18, INV-27, INV-28, INV-41, CON-05, CON-07 | T02, T03, T12 à T16 |
| create | `src/Core/Domain/Jwt/Der.php` | Signature ECDSA DER ↔ R‖S, `SubjectPublicKeyInfo` RSA | INV-18, INV-54, DEC-19 | T11, T13 |
| create | `src/Core/Domain/Jwt/Jws.php` | Produit et vérifie un JWS compact | INV-16, INV-22 à INV-30 | T04, T05, T06 |
| create | `src/Core/Domain/Jwt/DecodedJws.php` | Résultat d'une vérification de JWS | INV-27 | T05 |
| create | `src/Core/Domain/Jwt/Jwt.php` | Produit et vérifie un JWT | INV-16, INV-19 à INV-21, INV-31 à INV-40 | T04 à T09 |
| create | `src/Core/Domain/Jwt/DecodedJwt.php` | Résultat d'une vérification de JWT | CON-03 | T05 |
| create | `src/Core/Domain/Jwt/Expectations.php` | Attentes de l'appelant | INV-39 | T05 |
| create | `src/Core/Application/Jwt/JwtRefusedException.php` | Refus de `Core/Application` | CON-03 | T04 |
| create | `src/Core/Application/Jwt/SignJwtCommand.php` | Entrée du cas d'usage « signer » | CON-03 | T04 |
| create | `src/Core/Application/Jwt/SignJwtHandler.php` | Cas d'usage « signer » | CON-03 | T04 |
| create | `src/Core/Application/Jwt/VerifyJwtQuery.php` | Entrée du cas d'usage « vérifier » | CON-03 | T05 |
| create | `src/Core/Application/Jwt/VerifiedJwt.php` | Sortie du cas d'usage « vérifier » | CON-03 | T05 |
| create | `src/Core/Application/Jwt/VerifyJwtHandler.php` | Cas d'usage « vérifier », horloge et log | CON-03, INV-55, INV-56, DEC-13, DEC-22 | T05, T10 |
| create | `src/UserInterface/Cli/SignJwtConsoleCommand.php` | `app:jwt:sign` | CON-01, INV-50, INV-52, INV-53, DEC-20 | T17 |
| create | `src/UserInterface/Cli/VerifyJwtConsoleCommand.php` | `app:jwt:verify` | CON-02, INV-51 à INV-53, DEC-20 | T18 |
| create | `tests/Support/Jwt/RfcVectors.php` | Lit les vecteurs et fabrique des variantes de JWK | Spec §4.1 « Clés des tests » | T02, T13 |
| create | `tests/Support/Jwt/TokenForge.php` | Fabrique des jetons sans passer par `src/` | Spec §4.1 « Jetons d'attaque » | T03, T13, T14, T15 |
| create | `tests/Support/Jwt/RefusalCaptureTrait.php` | Attrape un refus pour en lire le motif | CON-04 | T02, T04 |
| create | `tests/Core/Domain/Jwt/Base64UrlTest.php` | | DEC-12 | T01 |
| create | `tests/Core/Domain/Jwt/JsonTest.php` | | INV-20 (contrôle « est un objet ») | T02 |
| create | `tests/Core/Domain/Jwt/RefusalExceptionTest.php` | | Le motif et le message d'un refus | T02 |
| create | `tests/Core/Domain/Jwt/KeyTest.php` | | SC-02, SC-09 à SC-15, SC-17 | T02, T03, T12 à T16 |
| create | `tests/Core/Domain/Jwt/DerTest.php` | | SC-04, DEC-19 | T11, T13 |
| create | `tests/Core/Domain/Jwt/JwsTest.php` | | SC-01 | T05, T14, T15 |
| create | `tests/Core/Application/Jwt/SignJwtHandlerTest.php` | | SC-03, SC-05, SC-16, SC-19, SC-20, SC-42 | T04, T12, T13, T14, T15 |
| create | `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | | SC-06 à SC-08, SC-16, SC-21 à SC-36, SC-41 | T05 à T10, T12 à T15 |
| create | `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php` | | SC-18, SC-39, SC-40 | T17 |
| create | `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` | | SC-18, SC-38 à SC-41 | T18 |

Le dépôt n'a aucun modèle pour `tests/Support/` : les seuls dossiers d'aide prévus par `CONTRIBUTING.md` sont les
doubles de ports (`tests/TestDoubles/`), et ces trois fichiers n'en sont pas. Ils ne testent aucune classe de
`src/` : la règle du miroir ne s'applique pas à eux, et à eux seuls.

### Files not to touch

- `doc/specs/jwt/spec.md`, `doc/specs/jwt/brief.md`, `doc/specs/jwt/plan.md` — la spec fait foi, le plan n'est
  modifié que par le build.
- `tests/Support/Jwt/rfc-vectors.json` — preuve externe, tirée du texte des RFC. Les tests le lisent.
- `infection.json5`, `phpstan.dist.neon`, `phpunit.dist.xml`, `deptrac.yaml`, `.php-cs-fixer.dist.php`, `Makefile`,
  `bin/crap-check`, `bin/coverage-check` — les gates ne s'abaissent pas (`AGENTS.md:30`).
- `config/services.php`, `config/packages/` — l'autowiring enregistre déjà toute classe de `src/`, et le service
  `clock` arrive avec `symfony/clock`.
- `openapi.yaml` — généré, et la feature n'a aucune route.
- `src/Kernel.php`, `src/Shared/`, `tests/Shared/`, `tests/bootstrap.php` — code existant, hors de la feature.
- `compose.yaml`, `compose.test.yaml`, `compose.ci.yaml`, `.github/` — aucune ligne à changer ; dans le
  `Dockerfile`, seule la ligne de T02 s'ajoute, sans toucher au tag FrankenPHP.
- `AGENTS.md`, `CONTRIBUTING.md`, `README.md`, `doc/` hors de `doc/specs/jwt/` — règles et documentation du dépôt.

## Definition of Done

- [x] The test suite passes: `make test`.
- [x] Each check of "Commands" passes: `make ci MUTATION_DIFF_BASE=origin/main`, une fois les fichiers commités.
- [x] La suite passe dans l'image de la CI :
      `docker build --target test -t oauth-server:ci . && DOCKER_COMPOSE_FILE=compose.ci.yaml make test-ci`.
- [x] Each SC-nn of the spec has a test: pour SC-01 à SC-36 et SC-38 à SC-42, la ligne `SC-nn` de
      `doc/specs/jwt/plan-traceability.md` nomme un fichier de test qui existe et qui contient le cas. Aucun test
      ne porte d'identifiant : `grep -rnE "Group\('|SC-[0-9]|INV-[0-9]|DEC-[0-9]" tests/` ne rend rien.
- [x] Each INV-nn of the spec is checked by at least one test: chaque ligne `INV-nn` de la matrice
      `doc/specs/jwt/plan-traceability.md` cite un test, et `grep -rn "<nom du test>" tests/` le trouve. Cette
      matrice n'est écrite par aucune tâche : `spec-flow` la produit à partir de ce plan, avant son approbation.
- [x] No file outside "Files to touch" changed: `git diff --name-only <base> -- . ':!doc/specs/jwt'`.
- [x] No dependency outside section 4.2 of the spec was added: le diff du `require` de `composer.json` ne contient
      que `ext-openssl`, `ext-sodium`, `psr/clock`, `psr/log` et `symfony/clock`.
- [x] The app starts with the command "Run locally", and the nominal scenario SC-38 works by hand :
      1. `python3 -c "import json;print(json.dumps(json.load(open('tests/Support/Jwt/rfc-vectors.json'))['rfc7515-a1']['jwk']))" > var/a1.json`
      2. `make console CMD="app:jwt:sign --key=var/a1.json --alg=HS256 --typ=JWT '{\"iss\":\"joe\"}'"` écrit un JWT
         en trois parties, dont la première est `eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9`.
      3. `make console CMD="app:jwt:verify --key=var/a1.json --alg=HS256 --typ=JWT --iss=joe --no-aud --no-exp <ce JWT>"`
         écrit `{"alg":"HS256","typ":"JWT"}` puis `{"iss":"joe"}`.
      4. `make console CMD="app:jwt:verify --key=var/a1.json --alg=HS256 --typ=JWT --no-iss --no-aud --no-exp eyJhbGciOiJub25lIn0.e30."`
         échoue, et sa sortie d'erreur commence par `algorithm_mismatch:`.
- [x] Commits en Conventional Commits, en anglais (`CONTRIBUTING.md:106`) : `git log --format=%s <base>..HEAD`.
- [x] Forme des tests (`CONTRIBUTING.md:23-27`) : `grep -rnE "function test[A-Z_(]|@test" tests/` ne rend rien, et
      `grep -rhE "public function [a-z_0-9]+\(\)?.*: void" tests/Core tests/UserInterface | grep -v it_should_`
      ne rend rien.
- [x] Nommage (`AGENTS.md:44-45`, DEC-20) : `ls src/Core/Application/Jwt src/UserInterface/Cli` montre
      `SignJwtCommand`, `SignJwtHandler`, `VerifyJwtQuery`, `VerifyJwtHandler`, `SignJwtConsoleCommand`,
      `VerifyJwtConsoleCommand`.
- [x] Documents de la feature dans `doc/specs/jwt/`, en français (`AGENTS.md:7`) : `ls doc/specs/jwt`, et
      `ls docs 2>/dev/null` ne rend rien.
- [x] `tests/` est le miroir de `src/` (`CONTRIBUTING.md:21`) : chaque fichier `*Test.php` créé a le chemin de la
      classe qu'il teste, `tests/` à la place de `src/`. Seule exception : `tests/Support/Jwt/`.
- [x] Aucune bibliothèque interdite : `grep -iE "jwt|jose|jwk|oauth|openid" composer.json` ne rend rien.
- [x] Relecture avant fusion (spec §8.3, DEC-24) : `grep -n "hash_equals\|hash_hmac" src/Core/Domain/Jwt/Key.php`
      montre que le HMAC reçu se compare au HMAC calculé avec `hash_equals`, jamais avec `===`.

## Tasks

Status is one of: `todo`, `in-progress`, `blocked`, `done`. Only `build` changes it.

### T01 — Dépendances et base64url strict
- Status: done
- Implements: DEC-12, INV-23 (le décodage strict sur lequel il repose), spec §4.2
- Files: modify `composer.json`, `composer.lock`, `symfony.lock` et `config/reference.php` (ces deux derniers
  seulement si Composer ou Symfony les réécrivent) ; create `src/Core/Domain/Jwt/Base64Url.php`,
  `tests/Core/Domain/Jwt/Base64UrlTest.php`
- Read first: `composer.json:6-18` — le `require` actuel, trié ; `Makefile:39-40` — `make composer-update` ;
  `tests/Shared/UserInterface/Http/ReadinessControllerTest.php` — forme d'un test
- Test first: `tests/Core/Domain/Jwt/Base64UrlTest.php`
  - `Base64Url::encode` : `''` → `''` ; `'A'` → `'QQ'` ; `"\xfb\xff"` → `'-_8'` ; `"\x00\x00\x00"` → `'AAAA'`.
  - `Base64Url::decode` rend les octets : `'QQ'` → `'A'` ; `''` → `''` ; `'-_8'` → `"\xfb\xff"`.
  - `Base64Url::decode` rend `null` : `"QQ\n"`, `'QQ '`, `'QQ=='`, `'Q+'`, `'Q/8'`, `'Q'`, `'QR'` (autre écriture
    de l'octet `A`).
- Steps:
  1. Dans `composer.json`, ajoute au `require`, à leur place dans l'ordre alphabétique : `"ext-openssl": "*"`,
     `"ext-sodium": "*"`, `"psr/clock": "^1.0"`, `"psr/log": "^3.0"`, `"symfony/clock": "7.4.*"`. Lance
     `make composer-update R="psr/clock psr/log symfony/clock"`. Expected : `composer.lock` est régénéré et
     `vendor/symfony/clock` existe. Le dépôt a `bump-after-update` (`composer.json:26`) : si Composer réécrit
     `^1.0` ou `^3.0` avec la version installée (`^3.0.2`), garde ce qu'il a écrit. N'ajoute aucune autre
     dépendance.
  2. Crée `Base64Url` en squelette, écris les tests. Run `make test R=tests/Core/Domain/Jwt/Base64UrlTest.php`.
     Expected : fail sur `LogicException`.
  3. Écris `final class Base64Url` avec `public static function encode(string $bytes): string` et
     `public static function decode(string $text): ?string`. Les deux passent par `sodium_bin2base64` et
     `sodium_base642bin` avec `SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING` (DEC-12). `decode` rend `null` quand
     `sodium_base642bin` lève `SodiumException`.
  4. Run `make test R=tests/Core/Domain/Jwt/Base64UrlTest.php`. Expected : pass.
  5. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make lint-container`,
     `make mutation`. Expected : pass.
- Done when: les tests passent, `composer.json` a les cinq lignes, et `make mutation` rend 100 % de MSI.

### T02 — Motifs, algorithmes, et chargement d'une clé `oct`
- Status: done
- Implements: INV-01, INV-02, INV-03, INV-04, INV-06, INV-11, INV-12, INV-13 (ce que la clé permet), INV-40
  (ordre du chargement), CON-04 (« Charger une clé »), CON-05, DEC-03, DEC-08, DEC-14, SC-09, SC-10, SC-11,
  SC-14, SC-15
- Files: create `src/Core/Domain/Jwt/RefusalReason.php`, `RefusalException.php`, `Algorithm.php`, `Json.php`,
  `Jwk.php`, `Key.php` ; create `tests/Support/Jwt/RfcVectors.php`, `tests/Support/Jwt/RefusalCaptureTrait.php`,
  `tests/Core/Domain/Jwt/KeyTest.php`, `tests/Core/Domain/Jwt/JsonTest.php`,
  `tests/Core/Domain/Jwt/RefusalExceptionTest.php` ; modify `Dockerfile` (une ligne)
- Read first: spec CON-04 « Charger une clé » et CON-05 — l'ordre des contrôles et les membres ; spec §4.1
  « Objet JSON » ; `src/Core/Domain/Jwt/Base64Url.php` ; `tests/Support/Jwt/rfc-vectors.json` ;
  `Dockerfile` stage `test` (`COPY tests tests`)
- Test first: `tests/Core/Domain/Jwt/JsonTest.php`, `tests/Core/Domain/Jwt/RefusalExceptionTest.php`, puis
  `tests/Core/Domain/Jwt/KeyTest.php`, sur `Key::fromJwk`
  - `JsonTest` : `Json::members` rend `null` pour `'[]'`, `'"abc"'`, `'42'`, `'null'` et
    `'{'` ; rend `[]` pour `'{}'` ; rend `['a' => 1]` pour `'{"a":1}'`. `Json::object` rend `null` pour les mêmes
    cinq textes, et un `\stdClass` pour `'{}'` ; pour `'{"a":{"0":"b"},"c":["d"]}'`, `a` est un `\stdClass` et `c`
    vaut `['d']`. Le chargement d'une clé ne distingue pas
    `[]` de `{}` (les deux n'ont pas de `kty`) : seul ce test direct épingle le contrôle « est un objet ».
  - `RefusalExceptionTest` : une `RefusalException` construite avec un motif et un message rend ce motif par
    `$exception->reason` et ce message par `getMessage()`. C'est le seul test qui lit un message : les tests de
    refus comparent le motif.
  - SC-09 : les neuf lignes de la table. « La clé est liée à HS256 » :
    `Algorithm::HS256 === $key->algorithm()`. Ajoute deux lignes qui épinglent `oct` ↔ `HS256` (INV-02) : la JWK
    `rfc7515-a1` chargée avec `RS256`, puis avec `ES256` → `key_algorithm_mismatch`.
  - SC-10 : les lignes dont l'algorithme est `HS256` (`[]`, `"abc"`, sans `kty`, `kty` qui
    vaut 1, sans `k`, `k` qui vaut 42, `k` suivi de `=`, `alg` qui vaut 5). Ajoute : `kid` qui vaut 7 →
    `malformed_key` (INV-04) ; le texte `pas du JSON` → `malformed_key`.
  - SC-11 : les deux lignes `oct`. Une `k` de 31 octets est
    `{"kty":"oct","k":"<base64url de 31 octets 0x01>"}`.
  - SC-14 : les dix lignes. Ajoute, pour INV-11 : `key_ops` qui vaut l'objet
    `{"a":"sign"}`, puis l'objet `{"0":"sign"}` → `malformed_key`.
  - SC-15 : le scénario « La dernière valeur d'un doublon compte », avec le texte JSON écrit
    à la main.
  - INV-13 : sans `key_ops`, `canSign()` et `canVerify()` rendent `true` ; avec
    `["verify"]`, `canSign()` rend `false` et `canVerify()` `true` ; avec `["sign"]`, l'inverse.
  - INV-40, une ligne par frontière de l'ordre du CON-04 :
    - `kty` `"OKP"` et `alg` qui vaut 5 → `unsupported_key` (2 avant 3) ;
    - `use` `"enc"`, sans `alg` ni algorithme de l'appelant → `unsupported_key` (4 avant 5) ;
    - `alg` `"none"` dans la JWK et `RS256` donné par l'appelant → `unsupported_algorithm` (6 avant 7) ;
    - `alg` `"HS256"` dans la JWK et `HS512` donné par l'appelant → `unsupported_algorithm` (6 avant 7) ;
    - `k` de 31 octets, chargée avec `RS256` → `key_algorithm_mismatch` (7 avant 8).
- Steps:
  1. Crée les fichiers d'aide des tests :
     - `RfcVectors` (`final class`, méthodes statiques). Il lit `tests/Support/Jwt/rfc-vectors.json` par un
       chemin relatif à `__DIR__`. `jwk(string $vector): array` rend les membres ;
       `jwkJson(string $vector, array $set = [], array $remove = []): string` rend le texte JSON de la JWK après
       avoir retiré les membres de `$remove` puis posé ceux de `$set` ; `token(string $vector): string` ;
       `b64(string $bytes): string` encode en base64url avec `base64_encode`, `strtr` et `rtrim`.
     - `RefusalCaptureTrait` : `private static function captureRefusal(callable $action): RefusalException`, qui
       appelle `$action`, rend la `RefusalException` levée, et échoue avec `self::fail()` si rien n'est levé.
  2. Dans le `Dockerfile`, stage `test`, ajoute sous `COPY tests tests` la ligne
     `COPY doc/specs/jwt/vectors doc/specs/jwt/vectors`. L'image de la CI ne contient pas `doc/` : sans cette
     ligne, les tests qui lisent les vecteurs y échouent.
  3. Crée les squelettes, écris les tests. Run `make test R=tests/Core/Domain/Jwt/KeyTest.php`. Expected : fail
     sur `LogicException`.
  4. Écris :
     - `enum RefusalReason: string`, un cas par motif du CON-04 sauf `invalid_usage`, nom en PascalCase, valeur
       égale au motif : `MalformedKey = 'malformed_key'`, `UnsupportedKey`, `AlgorithmRequired`,
       `UnsupportedAlgorithm`, `KeyAlgorithmMismatch`, `WeakKey`, `InvalidKey`, `KeyCannotSign`,
       `KeyCannotVerify`, `NoPublicForm`, `InvalidType`, `InvalidClaims`, `InvalidExpectations`,
       `MalformedToken`, `UnsupportedCriticalParameter`, `AlgorithmMismatch`, `InvalidSignature`,
       `UnexpectedType`, `MalformedClaims`, `IssuerMismatch`, `AudienceMismatch`, `MissingExpiration`,
       `Expired`, `NotYetValid`.
     - `final class RefusalException extends \DomainException`, constructeur
       `(public readonly RefusalReason $reason, string $message)`.
     - `enum Algorithm: string` : `HS256`, `RS256`, `ES256`, valeurs identiques aux noms ;
       `public function keyType(): string` rend `'oct'`, `'RSA'`, `'EC'`.
     - `final class Json` : `public static function members(string $json): ?array` rend les membres décodés en
       mode tableau, ou `null` si le texte n'est pas un objet JSON en UTF-8. Le contrôle « est un objet » se fait
       sur le décodage sans mode tableau (`instanceof \stdClass`) : `[]`, `"abc"` et `42` rendent `null`, `{}`
       rend `[]`. `public static function object(string $json): ?\stdClass` rend ce décodage sans mode tableau,
       ou `null` dans les mêmes cas ; `members` s'appuie sur `object` et n'a aucune branche inatteignable.
     - `final readonly class Jwk` : lecture des membres d'une JWK. `public static function fromJson(string $json): self`
       (refus `malformed_key` si `Json::object` rend `null`). Les membres sont `get_object_vars` de cet objet :
       seul le premier niveau devient un tableau PHP. Une valeur imbriquée garde la forme du décodage sans mode
       tableau, où un tableau JSON est une liste PHP et un objet JSON un `\stdClass`. Ainsi `key_ops` donné comme
       un objet JSON n'est pas un `array` et se refuse avec `malformed_key` (INV-11). `array_is_list` sur le mode
       tableau ne suffirait pas : `{"0":"sign"}` y devient une liste ; `has(string $name): bool` ;
       `value(string $name): mixed` ; `string(string $name): string` (refus `malformed_key` si le membre manque
       ou n'est pas une chaîne) ; `optionalString(string $name): ?string` (`null` si absent, refus
       `malformed_key` si présent et pas une chaîne) ; `bytes(string $name): string` (le membre obligatoire
       décodé avec `Base64Url::decode`, refus `malformed_key` s'il manque, n'est pas une chaîne ou n'est pas du
       base64url strict).
     - `final class Key` : `public static function fromJwk(string $jwk, ?string $algorithm): self`,
       `public function algorithm(): Algorithm`, `public function canSign(): bool`,
       `public function canVerify(): bool`. Le chargement applique les contrôles du CON-04 dans l'ordre 1 à 8,
       pour une JWK `oct`. `canSign()` : la clé est privée, et `key_ops` est absent ou contient `sign`. Une clé `oct` est toujours privée : T02 n'écrit que la condition sur `key_ops`, et T12 ajoute la condition « privée » avec la première clé publique.
       `canVerify()` : `key_ops` est absent ou contient `verify`. La clé contrôle `kid` mais ne le garde pas : une propriété écrite et jamais lue échoue à PHPStan. T16 l'ajoute avec son lecteur.
     - `RSA` et `EC` ne sont pas encore des `kty` connus : T12 et T13 les ajoutent. D'ici là, ils sont refusés
       avec `unsupported_key`, comme tout autre `kty`, sans branche à part.
  5. Run `make test R=tests/Core/Domain/Jwt/KeyTest.php`. Expected : pass.
  6. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: les tests passent, aucune méthode n'a un CRAP ≥ 9, et `make mutation` rend 100 % de MSI.

### T03 — Signer et vérifier en `HS256`
- Status: done
- Implements: INV-13, INV-17 (`HS256`), INV-27 (`HS256`), INV-12, RFC7518-3.2-2 (spec §4.1, DEC-24), SC-02, SC-15
- Files: modify `src/Core/Domain/Jwt/Key.php`, `tests/Core/Domain/Jwt/KeyTest.php` ; create
  `tests/Support/Jwt/TokenForge.php`
- Read first: `src/Core/Domain/Jwt/Key.php` ; spec DEC-24 — pourquoi `hash_equals`
- Test first: `tests/Core/Domain/Jwt/KeyTest.php`
  - SC-02, vecteurs `rfc7515-a1` (chargé avec `HS256`) et `rfc7520-44` : la clé signe les
    deux premières parties du JWS, point compris ; `RfcVectors::b64()` du résultat est la troisième partie.
  - SC-15, scénario « Un membre inconnu est ignoré » : la clé chargée reproduit la signature
    du vecteur `rfc7515-a1`.
  - INV-27 : `verify()` rend `true` pour l'entrée de signature et la signature du vecteur
    `rfc7515-a1` ; `false` si un octet de l'entrée change ; `false` pour la signature réduite à ses 31 premiers
    octets ; `false` pour la signature vide.
  - INV-13 : avec `key_ops` `["verify"]`, `sign()` est refusé avec `key_cannot_sign` ; avec
    `["sign"]`, `verify()` est refusé avec `key_cannot_verify`.
- Steps:
  1. Crée `TokenForge` (`final class`, méthodes statiques, aucun appel à `src/`) :
     `hs256(string $vector, string $headerJson, string $payload): string` rend le jeton
     `b64(en-tête).b64(contenu).b64(HMAC SHA-256)`, calculé avec `hash_hmac` et la `k` décodée du vecteur ;
     `fromParts(string $headerPart, string $payloadPart, string $signaturePart): string` colle trois parties
     déjà encodées. Il sert à partir de T05.
  2. Ajoute les squelettes de `sign` et `verify`, écris les tests. Run
     `make test R=tests/Core/Domain/Jwt/KeyTest.php`. Expected : fail sur `LogicException`.
  3. Dans `Key` : `public function sign(string $signingInput): string` rend les octets bruts de la signature,
     `public function verify(string $signingInput, string $signature): bool`. `sign` refuse avec
     `key_cannot_sign` si `canSign()` est faux ; `verify` refuse avec `key_cannot_verify` si `canVerify()` est
     faux. `HS256` : `hash_hmac('sha256', …, binaire)`. `verify` compare avec `hash_equals`, jamais avec `===`.
  4. Run `make test R=tests/Core/Domain/Jwt/KeyTest.php`. Expected : pass.
  5. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: les deux signatures publiées `HS256` sont reproduites octet pour octet, et `make mutation` passe.

### T04 — Cas d'usage « signer un JWT »
- Status: done
- Implements: INV-13, INV-16, INV-19, INV-20, INV-21, CON-03 (`SignJwtCommand`, `SignJwtHandler`,
  `JwtRefusedException`), CON-04 (« Signer un JWT »), CON-06, DEC-17, DEC-21, DEC-26, SC-05, SC-16, SC-19, SC-20
- Files: create `src/Core/Domain/Jwt/Jws.php`, `src/Core/Domain/Jwt/Jwt.php`,
  `src/Core/Application/Jwt/JwtRefusedException.php`, `SignJwtCommand.php`, `SignJwtHandler.php`,
  `tests/Core/Application/Jwt/SignJwtHandlerTest.php` ; modify `tests/Support/Jwt/RefusalCaptureTrait.php`
- Read first: spec CON-03, CON-06, INV-16, INV-19 à INV-21 ; `src/Core/Domain/Jwt/Key.php`, `Json.php`,
  `Base64Url.php` ; `CONTRIBUTING.md:46-47` — un cas d'usage se teste par son handler
- Test first: `tests/Core/Application/Jwt/SignJwtHandlerTest.php`. Le handler se construit par
  `new SignJwtHandler()`. `K-HS` est `RfcVectors::jwkJson('rfc7515-a1')` avec l'algorithme `'HS256'`.
  - SC-05 : les deux scénarios. Le JWT attendu du premier est donné dans la spec.
  - SC-19 : les six types refusés, et le type accepté. Ajoute le type `"JWT\n"` →
    `invalid_type`.
  - SC-20 : les quatorze claims refusés et les quatre acceptés. `{"iss":"é"}` en ISO-8859-1
    est `"{\"iss\":\"\xe9\"}"`. Ajoute `{"aud":{"0":"b"}}` → `invalid_claims` : un objet JSON n'est pas un tableau
    (CON-06), même quand le mode tableau de `json_decode` le rend comme une liste.
  - SC-16, troisième ligne : `K-HS` dont `key_ops` vaut `["verify"]` → `key_cannot_sign`.
  - CON-04, ordre de la signature : `K-HS` avec `key_ops` `["verify"]`, type `""` et claims
    `[]` → `key_cannot_sign` ; `K-HS`, type `""` et claims `[]` → `invalid_type`.
  - CON-03 : la JWK `rfc7515-a1` avec `algorithm` à `null` → `JwtRefusedException` dont
    `reason` vaut `'algorithm_required'` (un refus du chargement est traduit avec le même motif).
  - Le message traduit : le message de la `JwtRefusedException` est celui de la `RefusalException` du domaine
    pour la même JWK (comparés entre eux, sans texte écrit en dur). Sans ce test, rien ne voit le message d'une
    `JwtRefusedException` avant les commandes de T17.
- Steps:
  1. Dans `RefusalCaptureTrait`, ajoute
     `private static function captureJwtRefusal(callable $action): JwtRefusedException`, sur le même modèle que
     `captureRefusal`.
  2. Crée les squelettes, écris les tests. Run `make test R=tests/Core/Application/Jwt/SignJwtHandlerTest.php`.
     Expected : fail sur `LogicException`.
  3. Écris :
     - `Jws` (`final class`) : `public static function sign(string $headerJson, string $payload, Key $key): string`
       rend `base64url(en-tête) "." base64url(contenu) "." base64url(signature)`, la signature étant
       `$key->sign()` de l'entrée de signature.
     - `Jwt` (`final class`) : `public static function sign(string $type, string $claimsJson, Key $key): string`.
       Dans l'ordre : `key_cannot_sign` si `$key->canSign()` est faux ; `invalid_type` (INV-19, ancres `\A` et
       `\z`) ; `invalid_claims` (INV-20, INV-21) ; puis `Jws::sign` avec l'en-tête exact
       `{"alg":"<algorithme>","typ":"<type>"}` (INV-16) et le texte des claims tel que reçu. Le type des claims
       enregistrés du CON-06 se contrôle sur le décodage sans mode tableau, où un tableau JSON est une liste PHP
       et un objet JSON un `\stdClass`. Un nombre est fini quand il est un `int`, ou un `float` pour lequel
       `is_finite` est vrai.
     - `final class JwtRefusedException extends \RuntimeException`, constructeur
       `(public readonly string $reason, string $message)`.
     - `final readonly class SignJwtCommand`, constructeur
       `(public string $jwk, public ?string $algorithm, public string $type, public string $claims)`.
     - `final readonly class SignJwtHandler` : `public function __invoke(SignJwtCommand $command): string`. Il
       charge la clé avec `Key::fromJwk`, appelle `Jwt::sign`, et traduit toute `RefusalException` en
       `JwtRefusedException` avec `$refusal->reason->value` et le même message.
  4. Run `make test R=tests/Core/Application/Jwt/SignJwtHandlerTest.php`. Expected : pass.
  5. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: le JWT de SC-05 est produit octet pour octet, et `make deptrac` et `make mutation` passent.

### T05 — Cas d'usage « vérifier un JWT » : attentes, forme compacte, signature
- Status: done
- Implements: INV-13, INV-22, INV-23, INV-24 (l'en-tête est un objet JSON), INV-27, INV-32 (le contenu est un
  objet JSON), INV-39, INV-40, CON-03 (`VerifyJwtQuery`, JWT vérifié), CON-04 (« Vérifier un JWT », étapes 1, 2,
  3, 7, et l'objet JSON des étapes 4 et 9), DEC-13, SC-01, SC-16, SC-21, SC-22, SC-25, SC-29, SC-35, SC-36
- Files: create `src/Core/Domain/Jwt/DecodedJws.php`, `DecodedJwt.php`, `Expectations.php`,
  `src/Core/Application/Jwt/VerifyJwtQuery.php`, `VerifiedJwt.php`, `VerifyJwtHandler.php`,
  `tests/Core/Domain/Jwt/JwsTest.php`, `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` ; modify
  `src/Core/Domain/Jwt/Jws.php`, `src/Core/Domain/Jwt/Jwt.php`
- Read first: spec CON-03, CON-04 « Vérifier un JWT », §6 et §7 « Conventions des scénarios » ;
  `src/Core/Domain/Jwt/Jws.php`, `Jwt.php`, `Key.php`, `Json.php` ; `src/Core/Application/Jwt/SignJwtHandler.php`
  — la traduction d'un refus ; `tests/Support/Jwt/TokenForge.php`
- Test first:
  - `tests/Core/Domain/Jwt/JwsTest.php` — SC-01, vecteurs `rfc7515-a1` (chargé avec
    `HS256`) et `rfc7520-44` : `Jws::verify` rend un `DecodedJws` dont `payload` est le décodage de la deuxième
    partie du JWS.
  - `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Le handler se construit, dans une méthode privée du
    test, par `new VerifyJwtHandler(new MockClock(new \DateTimeImmutable('@' . $now)))`. Sauf mention contraire,
    la requête a `type: 'JWT'`, `issuer: null`, `audience: null`, `expirationRequired: false`, et la tolérance
    par défaut. `K-HS` est `RfcVectors::jwkJson('rfc7515-a1')` avec l'algorithme `'HS256'`.
    - CON-03 : le JWS du vecteur `rfc7515-a1` avec `K-HS` rend un `VerifiedJwt` dont
      `headerJson` et `claimsJson` sont les décodages des deux premières parties, `header['alg']` vaut
      `'HS256'` et `claims['iss']` vaut `'joe'`.
    - SC-21 : les huit lignes.
    - SC-22 : les lignes `[]`, `"HS256"`, `{"alg":"HS256","typ":"JWT"` (accolade
      manquante), le même texte complet suivi de `x`, l'en-tête dont `x` contient l'octet `0xff`, et la chaîne
      vide. Les jetons viennent de `TokenForge::hs256`.
    - SC-25 : les quatre lignes dont la clé est `K-HS` ou celle de `rfc7520-44`.
    - SC-29 : les lignes « la chaîne vide », `[]`, `It's a dangerous business` et
      `{"iss":"<octet 0xff>"}` → `malformed_claims`.
    - SC-16, quatrième ligne → `key_cannot_verify`.
    - SC-35 : les cinq lignes → `invalid_expectations`. Ajoute les bornes admises : avec la
      tolérance 0, puis 300, le JWS du vecteur `rfc7515-a1` est accepté.
    - SC-36, second « Scenario Outline » (« La clé et les attentes passent avant le
      jeton ») : les trois lignes.
  - Valeurs par défaut de la requête : une `VerifyJwtQuery` construite sans ses deux derniers arguments a
    `expirationRequired` à `true` et `leeway` à 30 (CON-03, INV-39). `Jwt::verify` ne lit pas encore ces attentes
    en T05 : sans ce test, rien ne voit ces valeurs avant T09.
- Steps:
  1. Crée les squelettes, écris les tests. Run `make test R=tests/Core/Domain/Jwt/JwsTest.php` et
     `make test R=tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Expected : fail sur `LogicException`.
  2. Écris :
     - `final readonly class DecodedJws`, constructeur
       `(public string $headerJson, public string $payload, public array $header)`, `$header` étant l'en-tête
       décodé en mode tableau.
     - `Jws::verify(string $token, Key $key): DecodedJws` (statique). Étape 3 du CON-04 : exactement trois
       parties, chacune en base64url strict, sinon `malformed_token`. Étape 4, première moitié : l'en-tête est
       un objet JSON en UTF-8 (`Json::members`), sinon `malformed_token`. Étape 7 : `$key->verify()` de l'entrée
       de signature telle que reçue (les deux premières parties et leur point) ; `false` donne
       `invalid_signature`. Les contrôles d'`alg`, de `kid` et de `crit` (étapes 4 à 6) sont l'objet de T06 :
       ne les écris pas ici.
     - `final readonly class Expectations`, constructeur
       `(public string $type, public ?string $issuer, public ?string $audience, public bool $expirationRequired, public int $leeway)`.
       Il refuse avec `invalid_expectations` un type vide, un émetteur ou une audience qui est la chaîne vide,
       une tolérance hors de 0 à 300 (INV-39). `null` est la dispense.
     - `final readonly class DecodedJwt`, constructeur
       `(public string $headerJson, public string $claimsJson, public array $header, public array $claims)`.
     - `Jwt::verify(string $token, Key $key, Expectations $expectations, int $now): DecodedJwt` (statique).
       Étape 2 : `key_cannot_verify` si `$key->canVerify()` est faux. Puis `Jws::verify`. Puis, première moitié
       de l'étape 9 : le contenu est un objet JSON en UTF-8, sinon `malformed_claims`. Les étapes 8 à 14
       arrivent avec T07, T08 et T09 : `$expectations` et `$now` ne servent pas encore.
     - `final readonly class VerifyJwtQuery`, constructeur, dans cet ordre :
       `public string $token, public string $jwk, public ?string $algorithm, public string $type, public ?string $issuer, public ?string $audience, public bool $expirationRequired = true, public int $leeway = self::DEFAULT_LEEWAY`,
       avec `public const int DEFAULT_LEEWAY = 30;`.
     - `final readonly class VerifiedJwt`, constructeur
       `(public string $headerJson, public string $claimsJson, public array $header, public array $claims)`. Les
       deux tableaux sont typés `array<int|string, mixed>`.
     - `final readonly class VerifyJwtHandler`, constructeur `(private ClockInterface $clock)` avec
       `Psr\Clock\ClockInterface` ; `public function __invoke(VerifyJwtQuery $query): VerifiedJwt`. Dans
       l'ordre : `Key::fromJwk`, `new Expectations(…)`, `Jwt::verify` avec
       `$this->clock->now()->getTimestamp()`. Toute `RefusalException` devient une `JwtRefusedException` de même
       motif et de même message. Le handler ne rend aucun type de `Core/Domain`.
  3. Run les deux fichiers de test. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make lint-container`,
     `make mutation`. Expected : pass.
- Done when: les JWS `HS256` des RFC sont acceptés, les jetons mal formés ou mal signés sont refusés avec le
  motif attendu, et `make mutation` passe.

### T06 — Contrôles de l'en-tête : `alg`, `kid`, `crit`
- Status: done
- Implements: INV-24, INV-25, INV-26, INV-29, INV-30, CON-04 (« Vérifier un JWT », étapes 4 à 6), DEC-02, DEC-16,
  DEC-23, SC-07, SC-22, SC-23, SC-24, SC-26, SC-27
- Files: modify `src/Core/Domain/Jwt/Jws.php`, `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`
- Read first: `src/Core/Domain/Jwt/Jws.php` ; spec CON-04 « Vérifier un JWT » ;
  `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` — la construction du handler et de la requête
- Test first: `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Attentes par défaut : type `JWT`, les trois
  dispenses. Les jetons viennent de `TokenForge::hs256('rfc7515-a1', …)`.
  - SC-22 : les lignes `{"typ":"JWT"}`, `{"alg":256,"typ":"JWT"}` et
    `{"alg":"HS256","typ":"JWT","kid":7}` → `malformed_token`.
  - SC-23 : les cinq en-têtes refusés, et le scénario accepté. Ajoute
    `{"alg":"HS256","typ":"JWT","crit":null}` → `unsupported_critical_parameter` (« quelle que soit sa valeur »).
  - SC-24 : les cinq lignes.
  - SC-07, ligne `K-HS` : le jeton est `b64({"alg":"none","typ":"JWT"}).b64({"iss":"joe"}).`,
    signature vide → `algorithm_mismatch`.
  - SC-26 : les deux scénarios.
  - SC-27, « Doublon dans l'en-tête » : les deux lignes, en-tête écrit à la main.
  - CON-04, ordre : en-tête `{"alg":7,"crit":["x"]}` → `malformed_token` (4 avant 5) ;
    en-tête `{"alg":"RS256","crit":["x"]}` → `unsupported_critical_parameter` (5 avant 6).
  - Tests qui passent avant le code, parce que le contrôle n'existe pas encore et que la signature est bonne : le
    scénario accepté de SC-23, la ligne `HS256` de SC-24, les deux scénarios de SC-26, la première ligne de SC-27.
- Steps:
  1. Écris les tests. Run `make test R=tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Expected : les
     nouveaux tests de refus échouent, avec le motif `invalid_signature` ou sans aucun refus.
  2. Dans `Jws::verify`, entre le décodage de l'en-tête et la signature, dans cet ordre : `alg` manquant ou qui
     n'est pas une chaîne, ou `kid` présent qui n'est pas une chaîne → `malformed_token` ; `crit` présent, quelle
     que soit sa valeur, `null` compris → `unsupported_critical_parameter` ; `alg` différent, caractère pour
     caractère, de `$key->algorithm()->value` → `algorithm_mismatch`. Aucun autre paramètre n'est lu (INV-29).
  3. Run `make test R=tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: un jeton `alg: none` est refusé avec `algorithm_mismatch`, et `make mutation` passe.

### T07 — Type du jeton et types des claims
- Status: done
- Implements: INV-31, INV-32, CON-04 (« Vérifier un JWT », étapes 8 et 9), CON-06, DEC-04, DEC-15, DEC-25, SC-28,
  SC-29
- Files: modify `src/Core/Domain/Jwt/Jwt.php`, `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`
- Read first: `src/Core/Domain/Jwt/Jwt.php` — le contrôle des claims écrit pour la signature (INV-20), à
  réutiliser ; spec INV-31, CON-06
- Test first: `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Attentes par défaut : les trois dispenses.
  Jetons de `TokenForge::hs256('rfc7515-a1', …)`.
  - SC-28 : les neuf lignes.
  - SC-29 : les deux lignes acceptées, et les lignes `{"iss":1}` à `{"nbf":-1e400}`. Ajoute
    `{"aud":{"0":"b"}}` → `malformed_claims`.
  - CON-04, ordre : en-tête `{"alg":"HS256","typ":"at+jwt"}` et contenu `[]`, type attendu
    `JWT` → `unexpected_type` (8 avant 9).
  - Tests qui passent avant le code : les lignes acceptées de SC-28 et de SC-29.
- Steps:
  1. Écris les tests. Run `make test R=tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Expected : les
     nouveaux tests de refus échouent, parce qu'aucun refus n'est levé.
  2. Dans `Jwt::verify`, après `Jws::verify` : étape 8, `unexpected_type` si `typ` manque, n'est pas une chaîne,
     ou diffère de `$expectations->type` ; les deux valeurs se comparent en minuscules, après ajout du préfixe
     `application/` à celle qui ne contient pas `/` (INV-31). Étape 9 : `malformed_claims` si le contenu n'est
     pas un objet JSON en UTF-8, ou si un claim enregistré présent n'a pas le type du CON-06. Le contrôle des
     types est le même qu'à la signature, avec un autre motif : une seule implémentation. La règle des URI
     (INV-21) ne s'applique pas ici (DEC-25).
  3. Run `make test R=tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: SC-28 et SC-29 passent en entier, et `make mutation` passe.

### T08 — Émetteur et audience
- Status: done
- Implements: INV-30 (claims), INV-33, INV-34, INV-35, CON-04 (« Vérifier un JWT », étapes 10 et 11), DEC-09,
  SC-27, SC-30, SC-31
- Files: modify `src/Core/Domain/Jwt/Jwt.php`, `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`
- Read first: `src/Core/Domain/Jwt/Jwt.php`, `Expectations.php` ; spec INV-33 à INV-35
- Test first: `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Type attendu `JWT`, dispense d'expiration.
  Jetons de `TokenForge::hs256('rfc7515-a1', '{"alg":"HS256","typ":"JWT"}', <claims>)`.
  - SC-30 : les huit lignes de « L'émetteur », l'audience étant dispensée. La forme NFD de `é` est
    `"e\u{0301}"`, la forme NFC `"\u{00e9}"`.
  - SC-31 : les neuf lignes de « L'audience », l'émetteur étant dispensé.
  - SC-27, « Doublon dans les claims », claims écrits à la main.
  - CON-04, ordre : claims `{"iss":"eve","aud":"autre"}`, émetteur `joe`, audience `api` →
    `issuer_mismatch` (10 avant 11).
  - Tests qui passent avant le code : les lignes acceptées de SC-30 et de SC-31.
- Steps:
  1. Écris les tests. Run `make test R=tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Expected : les
     nouveaux tests de refus échouent, parce qu'aucun refus n'est levé.
  2. Dans `Jwt::verify`, après l'étape 9. Étape 10 : si `$expectations->issuer` n'est pas `null`,
     `issuer_mismatch` quand `iss` manque ou n'est pas, caractère pour caractère (`===`), cet émetteur ; avec
     `null`, aucun contrôle. Étape 11 : si `$expectations->audience` n'est pas `null`, `audience_mismatch` quand
     `aud` manque, ou n'est ni cette audience ni un tableau qui la contient (comparaison stricte) ; avec `null`,
     `audience_mismatch` dès que `aud` est présent, tableau vide compris (INV-35).
  3. Run `make test R=tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: SC-30, SC-31 et SC-27 passent en entier, et `make mutation` passe.

### T09 — Expiration, `nbf`, tolérance et ordre complet
- Status: done
- Implements: INV-33, INV-36, INV-37, INV-38, INV-39, INV-40, CON-04 (« Vérifier un JWT », étapes 12 à 14),
  DEC-05, DEC-06, SC-06, SC-32, SC-33, SC-34, SC-36
- Files: modify `src/Core/Domain/Jwt/Jwt.php`, `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`
- Read first: `src/Core/Domain/Jwt/Jwt.php` ; spec INV-36 à INV-40 ;
  `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` — l'instant courant se donne à la construction du handler
- Test first: `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Type attendu `JWT`, dispenses d'émetteur et
  d'audience sauf mention contraire. « Sans dispense d'expiration » : `expirationRequired: true`. « La tolérance
  par défaut » : le champ `leeway` n'est pas passé à `VerifyJwtQuery`.
  - SC-32 : les neuf lignes.
  - SC-33 : les deux lignes.
  - SC-34 : les quatre lignes, avec la dispense d'expiration.
  - SC-06 : le scénario, instant courant 1300819379, tolérance 0, sans dispense
    d'expiration.
  - SC-36, premier « Scenario Outline » : les dix lignes, instant courant 2000. « Signé par
    la clé de rfc7520-44 » : `TokenForge::hs256('rfc7520-44', …)`. Pour « aucun en-tête ni aucun claim n'est
    rendu », le test constate que l'appel lève une `JwtRefusedException`, donc ne rend rien, et que son message
    ne contient ni `eve`, ni `autre`, ni `at+jwt`.
  - Tests qui passent avant le code : les lignes acceptées de SC-32, SC-33 et SC-34, SC-06, et les sept premières
    lignes de SC-36.
- Steps:
  1. Écris les tests. Run `make test R=tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Expected : les
     nouveaux tests de refus échouent, parce qu'aucun refus n'est levé.
  2. Dans `Jwt::verify`, après l'étape 11. Étape 12 : `missing_expiration` si `exp` manque et que
     `$expectations->expirationRequired` est vrai. Étape 13 : si `exp` est présent, avec ou sans dispense,
     `expired` quand `$now >= exp + leeway`. Étape 14 : si `nbf` est présent, `not_yet_valid` quand
     `$now < nbf - leeway`. `exp` et `nbf` peuvent être des décimaux : ne les convertis pas en entier.
  3. Run `make test R=tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: les quatorze étapes du CON-04 sont appliquées dans l'ordre, et `make mutation` passe.

### T10 — Un refus de vérification est journalisé
- Status: done
- Implements: INV-55, INV-56, DEC-22, SC-41
- Files: modify `src/Core/Application/Jwt/VerifyJwtHandler.php`,
  `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`
- Read first: `src/Core/Application/Jwt/VerifyJwtHandler.php` ; `CONTRIBUTING.md:65-81` — tester un log par son
  niveau et son contexte avec `Monolog\Handler\TestHandler` ; `doc/logs.md:9-32`
- Test first: `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Le handler se construit maintenant par
  `new VerifyJwtHandler(new MockClock(…), new Logger('app', [$logs]))`, `$logs` étant un `TestHandler`. Change la
  méthode privée qui construit le handler pour tous les tests du fichier.
  - SC-41, « Log d'un refus » : les trois lignes. `$logs->getRecords()` a exactement un
    enregistrement, de niveau `Level::Info`, dont le contexte est exactement `['reason' => '<motif>']`. Ni son
    message ni l'encodage JSON de son contexte ne contiennent le jeton, la valeur `k` de la JWK, ni `eve`.
  - SC-41, « Aucun log sans refus » : instant courant 1300819379, `$logs->getRecords()` est vide.
- Steps:
  1. Écris les tests et adapte la construction du handler. Run
     `make test R=tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Expected : fail, aucun
     log n'est écrit (PHP ignore un argument en trop passé à un constructeur).
  2. `VerifyJwtHandler` : constructeur `(private ClockInterface $clock, private LoggerInterface $logger)` avec
     `Psr\Log\LoggerInterface`. Pour toute `RefusalException`, venue de la clé, des attentes ou du jeton, il
     écrit un log `info` dont le message est un texte fixe en anglais et le contexte `['reason' => <motif>]`,
     puis lève la `JwtRefusedException`. Un JWT accepté n'écrit rien. Ni `SignJwtHandler` ni le domaine ne
     reçoivent de journal.
  3. Run `make test R=tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make lint-container`,
     `make mutation`. Expected : pass.
- Done when: chaque refus de `VerifyJwtHandler` produit un log `info` et un seul, et `make mutation` passe.

### T11 — Signature ECDSA : DER ↔ R‖S
- Status: done
- Implements: INV-18, INV-54, DEC-19, SC-04
- Files: create `src/Core/Domain/Jwt/Der.php`, `tests/Core/Domain/Jwt/DerTest.php`
- Read first: spec INV-18, INV-54, DEC-19, SC-04
- Test first: `tests/Core/Domain/Jwt/DerTest.php`
  - SC-04 : les quatre lignes. Le test assemble la signature DER à la main :
    `0x30 <longueur> 0x02 <longueur de R> <R> 0x02 <longueur de S> <S>`, un entier dont le premier octet est
    ≥ `0x80` étant précédé d'un octet nul. Il vérifie que `Der::ecdsaSignatureToRaw` rend 64 octets, R puis S,
    chacun complété à gauche par des octets nuls, et que `Der::rawToEcdsaSignature` de ce résultat rend la
    signature DER de départ.
  - Entier nul (INV-27, INV-28 : une signature forgée de 64 octets se refuse, elle ne lève pas d'erreur PHP) :
    `Der::rawToEcdsaSignature(str_repeat("\x00", 64))` rend exactement les huit octets
    `30 06 02 01 00 02 01 00`, et `Der::rawToEcdsaSignature` de 32 octets nuls suivis de 32 octets `0x01` rend
    `30 25 02 01 00 02 20` suivi des 32 octets `0x01`. Un entier DER nul s'écrit `02 01 00` : son contenu fait
    un octet, jamais zéro. Lire `$content[0]` sur une chaîne vide émet un avertissement PHP, que PHPUnit
    compte comme un échec. Remplacer cette lecture par `$content[0] ?? "\x00"` ne suffit pas : l'entier
    s'écrirait `02 00`, sans contenu.
- Steps:
  1. Crée le squelette, écris les tests. Run `make test R=tests/Core/Domain/Jwt/DerTest.php`. Expected : fail
     sur `LogicException`.
  2. `final class Der` : `public static function ecdsaSignatureToRaw(string $der): string` et
     `public static function rawToEcdsaSignature(string $raw): string`. `$der` vient toujours d'`openssl_sign`
     et `$raw` fait toujours 64 octets (INV-28 le garantit en amont) : n'écris aucun contrôle de forme, aucun
     test ne pourrait l'atteindre. `$raw` vient d'un jeton : ses octets sont quelconques, R ou S peut être nul. Pour P-256, toutes les longueurs DER tiennent sur un octet.
  3. Run `make test R=tests/Core/Domain/Jwt/DerTest.php`. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: l'aller-retour des quatre exemples rend les octets de départ, et `make mutation` passe.

### T12 — Chargement d'une clé `EC`
- Status: done
- Implements: INV-04, INV-08, INV-09, INV-13, INV-26, INV-40, CON-04 (« Charger une clé », étapes 2, 3 et 9),
  CON-05, DEC-19, SC-07, SC-10, SC-12, SC-16
- Files: modify `src/Core/Domain/Jwt/Key.php`, `tests/Core/Domain/Jwt/KeyTest.php`,
  `tests/Core/Application/Jwt/SignJwtHandlerTest.php`, `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`
- Read first: `src/Core/Domain/Jwt/Key.php`, `Jwk.php` ; spec CON-04 « Charger une clé », CON-05, DEC-19 ;
  `tests/Support/Jwt/RfcVectors.php`
- Test first:
  - `tests/Core/Domain/Jwt/KeyTest.php`
    - SC-12 : les sept lignes. Les variantes se fabriquent avec `RfcVectors::jwkJson` et
      `RfcVectors::b64`.
    - SC-10 : les lignes `rfc7515-a3` sans `x`, sans `crv`, et dont `crv` vaut 256 →
      `malformed_key`.
    - INV-13 : la JWK `rfc7515-a3` chargée avec `ES256` est liée à `ES256`, `canSign()`
      rend `true` ; sans son membre `d`, `canSign()` rend `false` et `canVerify()` `true`.
    - INV-02 : la JWK `rfc7515-a3` chargée avec `HS256` → `key_algorithm_mismatch`.
  - `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` — SC-07, ligne `K-EC-pub` (la JWK
    `rfc7515-a3` sans `d`, algorithme `ES256`) → `algorithm_mismatch`.
  - `tests/Core/Application/Jwt/SignJwtHandlerTest.php` — SC-16, ligne `K-EC-pub` : signer
    un JWT de type `JWT` et de claims `{}` → `key_cannot_sign`.
  - Garde, dans `tests/Core/Domain/Jwt/KeyTest.php` : la JWK `rfc7515-a3` chargée avec `ES256`, puis
    `sign('x')` → `\LogicException` ; sa forme sans `d`, puis `verify('x', hash_hmac('sha256', 'x', '', true))` →
    `\LogicException`. Deux tests, une action chacun. T15 les remplace par les tests de `ES256`.
  - DEC-19 nomme la comparaison de `x` et `y` ; cette tâche compare les PEM publics (voir l'étape 2). L'écart
    de texte est connu et se règle dans la spec au contrôle de dérive : ne le traite pas ici.
- Steps:
  1. Écris les tests. Run les trois fichiers de test. Expected : fail, la clé `EC` est refusée avec
     `unsupported_key`.
  2. Dans `Key::fromJwk`, accepte `kty` `EC`, dans l'ordre du CON-04 : étape 2, `unsupported_key` si `crv` est
     une chaîne autre que `P-256` ; étape 3, `malformed_key` si `crv` manque ou n'est pas une chaîne, si `x` ou
     `y` manque, n'est pas du base64url strict ou ne fait pas 32 octets, si `d` est présent et ne fait pas 32
     octets ; étapes 4 à 8 comme pour `oct` ; étape 9, `invalid_key`. La clé est privée si `d` est présent.
     Constaté en PHP 8.5.13 avec OpenSSL 3.5.7 :
     - `openssl_pkey_new(['ec' => ['curve_name' => 'prime256v1', 'x' => …, 'y' => …]])` construit la clé
       publique sans en générer, et rend `false` pour un point hors de la courbe. Avec `'d'` en plus, il
       construit la clé privée, et accepte un `d` qui ne correspond pas au point.
     - Pour contrôler `d` (INV-09) : construis une clé avec `d` seul, et compare le PEM public que rend
       `openssl_pkey_get_details(…)['key']` pour cette clé à celui de la clé construite avec `x` et `y`. Ne
       compare pas les octets `x` et `y` du tableau `ec` : OpenSSL y retire les octets nuls de tête.
     - Ne garde aucune clé OpenSSL dans `Key` en T12 : construis-les pour ces contrôles, puis ne retiens que
       « la clé est privée », que `canSign()` lit. Une propriété que rien ne lit échoue à PHPStan, et la lire
       dans une condition toujours vraie laisse un mutant équivalent. T15 garde les clés quand `sign` et
       `verify` les lisent.
     - Un seul endroit transforme un `false` d'OpenSSL en `invalid_key`, et T13 le réutilisera pour `RSA`. Seul
       le point hors de la courbe de SC-12 peut l'atteindre.
     - Constaté : `openssl_pkey_new` rend `false` pour un point hors de la courbe sans avertissement PHP. Ne
       mets pas d'opérateur `@`. La ligne « le dernier bit de y est inversé » de SC-12 couvre ce chemin.
     `sign` et `verify` pour `ES256` arrivent avec T15 : n'écris ici aucune branche pour eux.
     Garde, décidée par Nicolas pendant le build : tant que `sign` et `verify` ne sont pas écrits pour un
     algorithme, `Key::sign()` et `Key::verify()` lèvent `\LogicException('Not implemented.')` pour toute clé
     dont l'algorithme n'est pas `HS256`, après les refus `key_cannot_sign` et `key_cannot_verify`. Sans elle,
     une clé `EC` passerait par le calcul `HS256` avec un secret vide, et un jeton `ES256` signé par ce HMAC
     serait accepté. C'est une `\LogicException`, pas une `RefusalException` : ce n'est pas un refus de la
     spec, c'est du code pas encore écrit. T15 retire la garde pour `ES256`.
  3. Run les trois fichiers de test. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: SC-12 passe en entier, aucune méthode de `Key` n'a un CRAP ≥ 9, et `make mutation` passe.

### T13 — Chargement d'une clé `RSA`
- Status: done
- Implements: INV-02, INV-04, INV-05, INV-07, INV-10, INV-13, INV-26, CON-04 (« Charger une clé »), CON-05,
  DEC-19, SC-07, SC-08, SC-10, SC-11, SC-13, SC-16
- Files: modify `src/Core/Domain/Jwt/Key.php`, `src/Core/Domain/Jwt/Der.php`,
  `tests/Core/Domain/Jwt/KeyTest.php`, `tests/Core/Domain/Jwt/DerTest.php`, `tests/Support/Jwt/RfcVectors.php`,
  `tests/Support/Jwt/TokenForge.php`, `tests/Core/Application/Jwt/SignJwtHandlerTest.php`,
  `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`
- Read first: `src/Core/Domain/Jwt/Key.php` — le chargement `EC` et l'endroit unique qui rend `invalid_key` ;
  `src/Core/Domain/Jwt/Der.php` ; spec CON-05, DEC-19, INV-05, INV-07, INV-10
- Test first:
  - `tests/Core/Domain/Jwt/DerTest.php` — DEC-19 : pour `n` et `e` du vecteur `rfc7515-a2`,
    `Der::rsaSubjectPublicKeyInfo` rend les octets DER du PEM public qu'OpenSSL donne pour la même clé
    (`RfcVectors::rsaPublicPem('rfc7515-a2')`, corps décodé avec `base64_decode`).
  - `tests/Core/Domain/Jwt/KeyTest.php`
    - SC-10 : les lignes `rfc7515-a2` sans `n`, sans `e`, et dont `n` est précédé d'un octet
      nul puis réencodé → `malformed_key`. Ajoute : `d` précédé d'un octet nul → `malformed_key` (INV-05).
    - SC-11 : les deux lignes `RSA`. Le `n` de 2 047 bits est celui de `rfc7515-a2` dont le
      premier octet est remplacé par `0x7f`.
    - SC-13 : les quatre lignes. « Liée et privée » : `algorithm()` rend `RS256` et
      `canSign()` rend `true`. Ajoute : `p` seul présent sans `d` ni les quatre autres → `malformed_key`.
    - SC-08, « Une clé RSA ne se lie pas à HS256 ».
    - INV-13 : la JWK `rfc7515-a2` sans `d`, `p`, `q`, `dp`, `dq`, `qi` : `canSign()` rend
      `false`, `canVerify()` `true`.
    - INV-40 : `oth` qui vaut `[]` et `qi` retiré → `malformed_key` (3 avant 4) ; `n` de
      2 047 bits chargé avec `HS256` → `key_algorithm_mismatch` (7 avant 8).
  - `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`
    - SC-07, ligne `K-RS-pub` → `algorithm_mismatch`.
    - SC-08, « Un HS256 calculé avec une clé publique RSA » : le jeton est
      `TokenForge::hs256WithSecret(RfcVectors::rsaPublicPem('rfc7515-a2'), '{"alg":"HS256","typ":"JWT"}', '{}')`,
      vérifié avec `K-RS-pub` → `algorithm_mismatch`.
  - `tests/Core/Application/Jwt/SignJwtHandlerTest.php` — SC-16, ligne `K-RS-pub` →
    `key_cannot_sign`.
  - Garde, dans `tests/Core/Domain/Jwt/KeyTest.php` : la JWK `rfc7515-a2` chargée avec `RS256`, puis
    `sign('x')` → `\LogicException` ; sa forme publique, puis `verify('x', hash_hmac('sha256', 'x', '', true))` →
    `\LogicException`. Avant le code, le chargement échoue avec `unsupported_key` ; une fois la clé `RSA`
    chargée, la garde de T12 les fait passer sans autre code. T14 les remplace.
- Steps:
  1. Aides des tests. Dans `RfcVectors` : `rsaPrivateKey(string $vector): \OpenSSLAsymmetricKey`, construite
     avec `openssl_pkey_new(['rsa' => ['n' => …, 'e' => …, 'd' => …, 'p' => …, 'q' => …, 'dmp1' => dp, 'dmq1' => dq, 'iqmp' => qi]])`
     à partir des membres décodés, sans rien générer ; `rsaPublicPem(string $vector): string`, le
     `openssl_pkey_get_details(…)['key']` de cette clé ; `publicJwkJson(string $vector): string`, la JWK sans
     `d`, `p`, `q`, `dp`, `dq`, `qi`. Dans `TokenForge` :
     `hs256WithSecret(string $secret, string $headerJson, string $payload): string`.
  2. Crée le squelette de `Der::rsaSubjectPublicKeyInfo`, écris les tests. Run les quatre fichiers de test.
     Expected : fail sur `LogicException`, ou parce que la clé `RSA` est refusée avec `unsupported_key`.
  3. `Der::rsaSubjectPublicKeyInfo(string $modulus, string $exponent): string` (statique) rend le DER
     `SubjectPublicKeyInfo` d'une clé RSA : `SEQUENCE { SEQUENCE { OID 1.2.840.113549.1.1.1, NULL }, BIT STRING { SEQUENCE { INTEGER n, INTEGER e } } }`.
     Un entier dont le premier octet est ≥ `0x80` est précédé d'un octet nul. Écris l'encodage des longueurs
     par une seule formule générale (forme courte sous 128, forme longue au-delà), sans branche par taille.
  4. Dans `Key::fromJwk`, accepte `kty` `RSA`, dans l'ordre du CON-04 : étape 3, `malformed_key` si `n` ou `e`
     manque ou n'est pas du base64url strict, si un entier présent parmi `n`, `e`, `d`, `p`, `q`, `dp`, `dq`,
     `qi` commence par un octet nul, si une partie seulement de `p`, `q`, `dp`, `dq`, `qi` est présente, ou si
     l'un d'eux est présent sans `d` ; étape 4, `unsupported_key` si `oth` est présent ; étape 8, `weak_key` si
     `n` fait moins de 2 048 bits ; étape 9, `invalid_key`. La clé est privée si `d` est présent.
     Ne construis aucune clé OpenSSL en T13 : OpenSSL ne refuse aucune clé RSA (constaté avec `e` à 0 ou 1, un
     `n` pair, un `d` faux), donc l'étape 9 ne peut rien refuser ici, et un appel dont rien ne lit le résultat
     laisse des mutants équivalents. T13 s'arrête aux contrôles des membres, à `weak_key` et à « la clé est
     privée ». `Der::rsaSubjectPublicKeyInfo` est écrit et testé ici par `DerTest` ; T14 l'utilise.
     `sign` et `verify` pour `RS256` arrivent avec T14 : n'écris ici aucune branche pour eux.
     La garde écrite en T12 couvre déjà une clé `RSA` : `Key::sign()` et `Key::verify()` lèvent
     `\LogicException('Not implemented.')` pour toute clé dont l'algorithme n'est pas `HS256`. Ne la change pas.
     T14 la retire pour `RS256`.
  5. Run les quatre fichiers de test. Expected : pass.
  6. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: SC-13 et les lignes `RSA` de SC-10 et SC-11 passent, la confusion d'algorithme est refusée, et
  `make mutation` passe.

### T14 — Signer et vérifier en `RS256`
- Status: done
- Implements: INV-17 (`RS256`), INV-27, INV-41, CON-04 (`invalid_key` à la signature, `invalid_signature`),
  DEC-27, SC-01, SC-02, SC-25, SC-42
- Files: modify `src/Core/Domain/Jwt/Key.php`, `tests/Core/Domain/Jwt/KeyTest.php`,
  `tests/Core/Domain/Jwt/JwsTest.php`, `tests/Support/Jwt/TokenForge.php`,
  `tests/Core/Application/Jwt/SignJwtHandlerTest.php`, `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`
- Read first: `src/Core/Domain/Jwt/Key.php` — `sign` et `verify` en `HS256`, les deux clés OpenSSL d'une clé
  `RSA` ; spec INV-41, DEC-27, spec §8.1 (ligne « Une branche d'erreur d'OpenSSL ») ;
  `tests/Support/Jwt/RfcVectors.php`
- Test first:
  - `tests/Core/Domain/Jwt/KeyTest.php` — SC-02, vecteurs `rfc7515-a2` et `rfc7520-41`,
    chargés avec `RS256`.
  - `tests/Core/Domain/Jwt/JwsTest.php` — SC-01, vecteurs `rfc7515-a2` et `rfc7520-41`,
    avec la JWK sans ses membres privés (`RfcVectors::publicJwkJson`), chargée avec `RS256`. Ajoute : le JWS du
    vecteur `rfc7515-a2` est aussi accepté avec la JWK privée complète.
  - `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` — SC-25, les trois lignes `RSA`.
    Le jeton de la troisième vient de
    `TokenForge::rsa('rfc7515-a2', '{"alg":"RS256"}', '{}', OPENSSL_ALGO_SHA512)`.
  - `tests/Core/Application/Jwt/SignJwtHandlerTest.php` — SC-42.
  - HMAC à secret vide (INV-27) : un jeton d'en-tête `{"alg":"RS256","typ":"JWT"}` dont la signature est
    `hash_hmac('sha256', <entrée de signature>, '', true)`, vérifié avec la forme publique de `rfc7515-a2` →
    `invalid_signature`. Ce test épingle qu'une clé `RSA` ne passe plus par le calcul `HS256`.
- Steps:
  1. Dans `TokenForge`, ajoute `rsa(string $vector, string $headerJson, string $payload, int $algorithm): string`,
     qui signe avec `openssl_sign` et `RfcVectors::rsaPrivateKey($vector)`.
  2. Écris les tests. Run les quatre fichiers de test. Expected : fail, `Key` ne sait ni signer ni vérifier en
     `RS256`.
  3. `Key::sign()` et `Key::verify()` lèvent `\LogicException('Not implemented.')` pour toute clé qui n'est pas
     `HS256` (garde de T12). Écris `RS256` : la garde ne vaut plus que pour `ES256`. Retire de `KeyTest.php` les
     deux tests de la garde qui utilisent `rfc7515-a2` ; ceux de `rfc7515-a3` restent jusqu'à T15.
     `Key::fromJwk` ne construit pas encore les clés OpenSSL d'une JWK `RSA` : construis-les maintenant au
     chargement et garde-les dans `Key`, `sign` et `verify` les lisent. Constaté en PHP 8.5.13 avec OpenSSL
     3.5.7 :
     - clé publique : `openssl_pkey_get_public` du PEM (`-----BEGIN PUBLIC KEY-----`) qui enveloppe
       `Der::rsaSubjectPublicKeyInfo`. Construis-la toujours, même pour une clé privée : `openssl_verify`
       refuse, avec un avertissement PHP, une clé privée RSA construite par composants. Comme pour `EC`, ne
       garde aucune clé OpenSSL dans `Key` en T13 : ne retiens que « la clé est privée ». T14 garde les clés
       quand `sign` et `verify` les lisent.
     - clé privée : `openssl_pkey_new(['rsa' => […]])` avec `n`, `e`, `d`, et `p`, `q`, `dmp1`, `dmq1`, `iqmp`
       quand la JWK porte `p`, `q`, `dp`, `dq`, `qi`.
     - OpenSSL ne refuse aucune de ces clés RSA, même avec un `d` ou un `e` faux : le `false` d'OpenSSL passe
       par l'endroit unique écrit pour `EC`, sans nouvelle branche.
     - OpenSSL lit un PEM dont le base64 tient sur une seule ligne (constaté avec 392 caractères) : écris-le
       avec `base64_encode`, sans `chunk_split`, pour ne laisser aucune largeur de ligne que rien ne teste. Ne garde pas encore celles d'une JWK `EC`
     (T15). Dans `Key` : `sign` en `RS256` appelle `openssl_sign(…, OPENSSL_ALGO_SHA256)` avec la clé privée, puis
     vérifie la signature produite avec la clé publique (INV-41). Une seule instruction refuse avec
     `invalid_key` : quand `openssl_sign` rend `false` ou que cette vérification ne rend pas 1. N'écris pas de
     branche pour le seul échec d'`openssl_sign` : aucune clé chargée ne l'atteint. Écris ce contrôle pour
     « une signature asymétrique », pas pour `RS256` seul : T15 le réutilise pour `ES256`. `verify` en `RS256`
     rend `true` quand `openssl_verify(…, OPENSSL_ALGO_SHA256)` avec la clé publique rend exactement 1, `false`
     pour tout autre résultat.
  4. Run les quatre fichiers de test. Expected : pass.
  5. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: les deux signatures publiées `RS256` sont reproduites, SC-42 est refusé avec `invalid_key`, et
  `make mutation` passe.

### T15 — Signer et vérifier en `ES256`
- Status: done
- Implements: INV-18, INV-27, INV-28, INV-41, DEC-07, DEC-19, SC-01, SC-03, SC-25
- Files: modify `src/Core/Domain/Jwt/Key.php`, `tests/Core/Domain/Jwt/KeyTest.php`, `tests/Core/Domain/Jwt/JwsTest.php`,
  `tests/Core/Application/Jwt/SignJwtHandlerTest.php`, `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`,
  `tests/Support/Jwt/TokenForge.php`
- Read first: `src/Core/Domain/Jwt/Key.php` — la signature asymétrique et son contrôle (INV-41) ;
  `src/Core/Domain/Jwt/Der.php` ; spec INV-18, INV-28
- Test first:
  - `tests/Core/Domain/Jwt/JwsTest.php` — SC-01, vecteur `rfc7515-a3`, JWK sans `d`,
    chargée avec `ES256`.
  - `tests/Core/Application/Jwt/SignJwtHandlerTest.php` — SC-03 : un seul test signe 200
    JWT avec `SignJwtHandler` et `K-EC`, vérifie que la troisième partie de chacun se décode en 64 octets, et
    que `VerifyJwtHandler` accepte chacun avec `K-EC-pub`, type `JWT` et les trois dispenses.
  - `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` — SC-25, les quatre lignes `EC`.
    Les variantes du JWS `rfc7515-a3` se fabriquent en décodant sa troisième partie, en changeant les octets,
    puis avec `TokenForge::fromParts`.
  - HMAC à secret vide (INV-27) : un jeton d'en-tête `{"alg":"ES256","typ":"JWT"}` dont la signature est
    `hash_hmac('sha256', <entrée de signature>, '', true)`, vérifié avec la forme publique de `rfc7515-a3` →
    `invalid_signature`. Ce test épingle qu'une clé `EC` ne passe plus par le calcul `HS256`.
- Steps:
  1. Écris les tests. Run les trois fichiers de test. Expected : fail, `Key` ne sait ni signer ni vérifier en
     `ES256`.
  2. Retire la garde `\LogicException('Not implemented.')` de `Key::sign()` et `Key::verify()`, et les deux
     tests de `KeyTest.php` qui l'épinglent avec `rfc7515-a3` : les trois algorithmes sont écrits, plus aucune
     branche ne doit rester pour « pas encore écrit ».
     `Key::fromJwk` construit déjà la clé publique (avec `x` et `y`) et la clé privée OpenSSL d'une JWK `EC`
     sans les garder : garde-les maintenant dans `Key`, comme T14 l'a fait pour `RSA`. Dans `Key` : `sign` en
     `ES256` appelle `openssl_sign(…, OPENSSL_ALGO_SHA256)` avec la clé privée, passe
     par le contrôle de la signature asymétrique déjà écrit (INV-41), puis rend `Der::ecdsaSignatureToRaw` de
     la signature DER : 64 octets. `verify` en `ES256` rend `false` si la signature ne fait pas exactement 64
     octets (INV-28) ; sinon il la convertit avec `Der::rawToEcdsaSignature` et rend `true` quand
     `openssl_verify` avec la clé publique rend exactement 1. Constaté : pour une signature de 64 octets nuls,
     `openssl_verify` rend 0 ou −1, sans avertissement PHP.
  3. Run les trois fichiers de test. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: le JWS `ES256` de la RFC 7515 est accepté, les 200 JWT de SC-03 font l'aller-retour, et
  `make mutation` passe sans mutant sauté.

### T16 — Forme publique d'une clé
- Status: done
- Implements: INV-14, CON-07, DEC-18, SC-17
- Files: modify `src/Core/Domain/Jwt/Key.php`, `tests/Core/Domain/Jwt/KeyTest.php`
- Read first: `src/Core/Domain/Jwt/Key.php` ; spec INV-14, CON-07
- Test first: `tests/Core/Domain/Jwt/KeyTest.php`
  - SC-17 : les trois scénarios. Le texte attendu se compare avec `assertSame`, ordre des
    membres compris.
  - INV-14 : la forme publique de la JWK `rfc7515-a2` (sans `kid`, clé privée complète,
    chargée avec `RS256`) est exactement `{"kty":"RSA","alg":"RS256","n":"<n>","e":"AQAB"}` : aucun membre privé.
- Steps:
  1. Crée le squelette de `publicJwk`, écris les tests. Run `make test R=tests/Core/Domain/Jwt/KeyTest.php`.
     Expected : fail sur `LogicException`.
  2. `public function publicJwk(): string` dans `Key`. `Key::fromJwk` contrôle déjà `kid` sans le garder :
     ajoute à `Key` la propriété privée qui le garde (`?string`), remplie au chargement. Pour `RSA` et `EC` : le texte JSON, sans espace, des
     membres `kty`, `alg`, `kid` s'il était présent, puis `n` et `e`, ou `crv`, `x` et `y`, dans cet ordre, avec
     l'écriture base64url de la JWK lue. Encode avec `json_encode(…, JSON_THROW_ON_ERROR)`, sans autre option.
     Pour `oct` : refus `no_public_form`.
  3. Run `make test R=tests/Core/Domain/Jwt/KeyTest.php`. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected : pass.
- Done when: SC-17 passe, et `make mutation` passe.

### T17 — Commande `app:jwt:sign`
- Status: done
- Implements: INV-15, INV-50, INV-52, INV-53, CON-01, CON-04 (`invalid_usage`), DEC-11, DEC-20, SC-18, SC-39, SC-40
- Files: create `src/UserInterface/Cli/SignJwtConsoleCommand.php`,
  `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`
- Read first: spec CON-01, INV-50, INV-52, INV-53 ; `src/Core/Application/Jwt/SignJwtHandler.php`,
  `SignJwtCommand.php`, `JwtRefusedException.php` ; `config/services.php` — toute classe de `src/` est déjà un
  service ; `tests/Support/Jwt/RfcVectors.php`
- Test first: `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`, qui étend
  `Symfony\Bundle\FrameworkBundle\Test\KernelTestCase`. La commande s'obtient par
  `(new Application(self::bootKernel()))->find('app:jwt:sign')`
  (`Symfony\Bundle\FrameworkBundle\Console\Application`) et se lance avec
  `Symfony\Component\Console\Tester\CommandTester`, par
  `execute([...], ['capture_stderr_separately' => true])`. La sortie standard est `getDisplay()`, la sortie
  d'erreur `getErrorOutput()`, le code `getStatusCode()`. Un fichier de clé est un fichier temporaire
  (`tempnam(sys_get_temp_dir(), 'jwk')`), supprimé dans `tearDown`.
  - INV-50 : `--key=<rfc7515-a1> --alg=HS256 --typ=JWT '{"iss":"joe","exp":1300819380}'`
    rend le code 0, et la sortie standard est exactement le JWT de SC-05 suivi de `"\n"`.
  - SC-39 : les quatre lignes `app:jwt:sign`. Code 1, sortie standard vide, sortie d'erreur
    qui commence par `<motif>:`.
  - SC-40 : les cinq lignes `app:jwt:sign`. Une option absente n'est pas passée à
    `execute` ; `--key=` est `['--key' => '']`. Ajoute, pour INV-53 : une option donnée sans valeur, `--typ`
    seul (`['--typ' => null]`), puis `--key` seul → code 1, `invalid_usage:` en tête de la sortie d'erreur.
  - SC-18 : les trois lignes `app:jwt:sign`. Pour chaque membre `k`, `d`, `p`, `q`, `dp`,
    `dq`, `qi` du fichier, ni la sortie standard ni la sortie d'erreur ne contiennent sa valeur base64url, ni
    ses octets décodés.
  - INV-52 : lancée sans `capture_stderr_separately`, avec une option `--typ` absente, la
    commande rend le code 1 et `getDisplay()` commence par `invalid_usage:`.
- Steps:
  1. Crée le squelette de la commande (`configure` complet, `execute` qui lève `LogicException`), écris les
     tests. Run `make test R=tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`. Expected : fail sur
     `LogicException`.
  2. `#[AsCommand(name: 'app:jwt:sign', description: '…')] final class SignJwtConsoleCommand extends Command`,
     constructeur `(private readonly SignJwtHandler $handler)`. `configure` déclare les options `key`, `alg`,
     `typ` en `InputOption::VALUE_OPTIONAL` et l'argument `claims` en `InputArgument::OPTIONAL` : c'est la
     commande qui contrôle leur présence. Pas `VALUE_REQUIRED` : pour une option donnée sans valeur (`--typ`
     seul), Symfony Console lèverait sa propre erreur avant `execute`, sans le motif `invalid_usage` (INV-52,
     INV-53). Avec `VALUE_OPTIONAL`, cette option vaut `null`, comme une option absente. `execute` :
     - `invalid_usage` si `--key`, `--typ` ou `claims` vaut `null`, ou si le fichier de clé n'est pas lisible.
       Une valeur vide compte comme donnée. Lecture du fichier : `is_file($path)` d'abord, car
       `file_get_contents('')` lève `ValueError` ; puis un `file_get_contents` dont le `false` est le même refus,
       dans la même condition, sans branche à part.
     - appelle le handler avec `new SignJwtCommand(jwk, alg, typ, claims)` ;
     - succès : écrit le JWT et un saut de ligne sur la sortie standard, avec `OutputInterface::OUTPUT_RAW`, et
       rend `Command::SUCCESS` ;
     - `JwtRefusedException` ou usage invalide : n'écrit rien sur la sortie standard, écrit `<motif>: <message>`
       et un saut de ligne sur la sortie d'erreur, et rend `Command::FAILURE`. La sortie d'erreur est
       `$output->getErrorOutput()` quand `$output` est une `ConsoleOutputInterface`, `$output` sinon.
     Le motif `invalid_usage` est une constante de la commande : `UserInterface` n'atteint pas `Core/Domain`.
  3. Run `make test R=tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make lint-container`,
     `make mutation`. Expected : pass.
- Done when: `make console CMD="list app"` montre `app:jwt:sign`, les tests passent, et `make mutation` passe.

### T18 — Commande `app:jwt:verify`
- Status: done
- Implements: INV-15, INV-51, INV-52, INV-53, INV-55 (canal `app`), CON-02, CON-04 (`invalid_usage`), DEC-11,
  DEC-20, DEC-22, SC-18, SC-38, SC-39, SC-40, SC-41
- Files: create `src/UserInterface/Cli/VerifyJwtConsoleCommand.php`,
  `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`
- Read first: spec CON-02, INV-51 à INV-53 ; `src/UserInterface/Cli/SignJwtConsoleCommand.php` et son test — la
  même forme ; `src/Core/Application/Jwt/VerifyJwtHandler.php`, `VerifyJwtQuery.php`, `VerifiedJwt.php`
- Test first: `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`, qui étend `KernelTestCase`. Les deux
  commandes s'obtiennent par `(new Application(self::bootKernel()))->find(…)` et se lancent avec
  `CommandTester`, par `execute([...], ['capture_stderr_separately' => true])`. Une option sans valeur se passe
  par `'--no-iss' => true`. L'instant courant se fixe après `bootKernel` et avant `find`, par
  `self::getContainer()->set('clock', new MockClock(new \DateTimeImmutable('@<instant>')))`. Si le conteneur
  répond que le service `clock` est déjà initialisé, utilise à la place
  `Symfony\Component\Clock\Clock::set(new MockClock(…))` et remets l'horloge d'origine dans `tearDown`.
  - SC-38 : les trois lignes de l'aller-retour, et le scénario « Un jeton signé par une clé
    est refusé avec une autre ». La forme publique d'une clé vient de
    `Key::fromJwk(…)->publicJwk()`, écrite dans un fichier temporaire.
  - INV-51 : un JWT signé avec les claims `{"note":"<info>x</info>"}` est rendu tel quel sur
    la sortie standard, balises comprises.
  - SC-39 : les six lignes `app:jwt:verify`, instant courant 1300819379.
  - SC-40 : les dix lignes `app:jwt:verify`. Ajoute, pour INV-53 : une option donnée sans valeur
    (`['--typ' => null]`, puis `['--iss' => null]` sans `--no-iss`) → code 1, `invalid_usage:` en tête de la
    sortie d'erreur ; et `['--leeway' => null]` se comporte comme `--leeway` absent (tolérance par défaut).
  - SC-18 : la ligne `app:jwt:verify`.
  - INV-52 : lancée sans `capture_stderr_separately` et sans `--typ`, la commande rend le
    code 1 et `getDisplay()` commence par `invalid_usage:`.
  - INV-55 : un `Monolog\Handler\TestHandler` est ajouté par
    `self::getContainer()->get('monolog.logger')->pushHandler(…)` ; après la première commande de SC-39
    (`algorithm_mismatch`), il a un enregistrement dont `channel` vaut `'app'`, de niveau `Level::Info`, et de
    contexte `['reason' => 'algorithm_mismatch']`.
- Steps:
  1. Crée le squelette de la commande (`configure` complet, `execute` qui lève `LogicException`), écris les
     tests. Run `make test R=tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`. Expected : fail sur
     `LogicException`.
  2. `#[AsCommand(name: 'app:jwt:verify', description: '…')] final class VerifyJwtConsoleCommand extends Command`,
     constructeur `(private readonly VerifyJwtHandler $handler)`. `configure` : options `key`, `alg`, `typ`,
     `iss`, `aud`, `leeway` en `InputOption::VALUE_OPTIONAL` (pas `VALUE_REQUIRED` : pour une option donnée sans
     valeur, Symfony Console lèverait sa propre erreur avant `execute`, sans motif ; avec `VALUE_OPTIONAL` elle
     vaut `null`, comme une option absente) ; `no-iss`, `no-aud`, `no-exp` en
     `InputOption::VALUE_NONE` ; argument `token` en `InputArgument::OPTIONAL`. `execute` :
     - `invalid_usage` si `--key`, `--typ` ou `token` vaut `null` ; si `--iss` et `--no-iss` sont donnés tous
       les deux, ou aucun des deux ; de même pour `--aud` et `--no-aud` ; si `--leeway` est donné et que
       `filter_var($leeway, FILTER_VALIDATE_INT)` rend `false` ; si le fichier de clé n'est pas lisible, lu
       comme dans `SignJwtConsoleCommand`. Une valeur vide compte comme donnée : `--iss=` passe `''` au handler.
     - appelle le handler avec un `VerifyJwtQuery` : `issuer` vaut `null` avec `--no-iss`, `audience` vaut `null`
       avec `--no-aud`, `expirationRequired` vaut `false` avec `--no-exp`, `leeway` vaut l'entier donné, ou
       `VerifyJwtQuery::DEFAULT_LEEWAY` sans `--leeway` ;
     - succès : écrit `headerJson`, un saut de ligne, `claimsJson`, un saut de ligne sur la sortie standard,
       avec `OutputInterface::OUTPUT_RAW`, et rend `Command::SUCCESS` ;
     - refus ou usage invalide : comme `SignJwtConsoleCommand`, `<motif>: <message>` sur la sortie d'erreur,
       rien sur la sortie standard, `Command::FAILURE`.
     La commande n'a pas d'horloge : seul `VerifyJwtHandler` en lit une.
  3. Run `make test R=tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`. Expected : pass.
  4. Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour.
     Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make lint-container`,
     `make openapi-check`, `make openapi-lint`, `make composer-audit`, `make mutation`. Expected : pass.
- Done when: un JWT signé par `app:jwt:sign` est accepté par `app:jwt:verify` avec la clé correspondante et
  refusé avec une autre, et tous les checks de « Commands » passent.

### T19 — Nettoyage de `src/` : les constats Minor des relectures
- Status: done
- Implements: aucun identifiant nouveau. Demandée par Nicolas après le build : appliquer les constats Minor que les
  relectures de T01 à T18 ont laissés ouverts. Aucun comportement ne change.
- Files: modify `src/Core/Domain/Jwt/Key.php`, `src/Core/Domain/Jwt/Der.php`, `src/Core/Domain/Jwt/Jwt.php`,
  `src/UserInterface/Cli/VerifyJwtConsoleCommand.php`
- Read first: les quatre fichiers, en entier ; `tests/Core/Domain/Jwt/KeyTest.php` et `DerTest.php` pour savoir
  ce qui est épinglé
- Test first: aucun test nouveau. C'est un refactor : `make test` passe avant et après, sans modifier un seul
  fichier de `tests/`. Si un point de la liste ne peut pas se faire sans changer un test ou un comportement, ne
  le fais pas et dis-le dans ton rapport.
- Steps:
  1. Run `make test`. Expected : pass.
  2. Applique chaque point ci-dessous. Un point déjà réglé par une tâche précédente se saute : dis-le.
     - `Key.php`, `fromOctJwk`, `fromRsaJwk`, `fromEcJwk`, `declaredUsage`, `operations`, `checkUsage` : le
       paramètre nommé `$members` contient un `Jwk`. Renomme-le `$jwk`.
     - `Key.php`, `built()` : le nom ne dit pas ce que fait la méthode. Renomme-la pour dire qu'elle rend la
       valeur d'OpenSSL ou refuse avec `invalid_key` quand OpenSSL rend `false`, et corrige son docblock : il
       dit « le seul endroit » alors que la méthode sert plusieurs appels.
     - `Key.php`, `fromEcJwk` et `ecPrivateKey` : les deux appels `openssl_pkey_new(['ec' => ['curve_name' => …]])`
       répètent la même mise en place. Sors-la dans une méthode privée.
     - `Key.php`, `fromEcJwk` : l'appel `…->string('crv');` dont la valeur est jetée ne sert qu'à refuser un
       `crv` absent ou qui n'est pas une chaîne (CON-04, étape 3). Dis-le par un commentaire d'une ligne.
     - `Key.php`, `fromRsaJwk` : même chose pour l'appel `self::rsaInteger(…, 'e');` dont la valeur est jetée.
     - `Key.php`, `verifiedWithOpenSsl` : la condition `$this->publicKey !== null &&` ne peut jamais être
       fausse. Passe la clé publique en paramètre, comme `signedWithOpenSsl` reçoit la clé privée, et retire la
       condition.
     - `Key.php`, `signedWithOpenSsl` : `openssl_sign(…) ? $written : null` écrit une branche pour le seul
       échec d'`openssl_sign`. Écris une seule condition, qui refuse avec `invalid_key` quand `openssl_sign`
       rend `false` ou que la vérification ne rend pas 1. Si PHPStan `max` refuse toute écriture sans cette
       branche, garde le code actuel et dis-le.
     - `Key.php`, `sign` et `verify` : la décision « `ES256` » est écrite à trois endroits (conversion dans
       `sign`, test inversé puis branche dans `verify`). Regroupe la conversion DER ↔ R‖S dans des méthodes
       privées nommées. Le contrôle de longueur d'INV-28 reste avant la conversion.
     - `Key.php`, `verify`, commentaire du contrôle de longueur `ES256` : dis le cas qu'il protège. Une
       signature de plus de 64 octets perdrait un octet nul de tête de S dans `Der::integer()`, et pourrait se
       vérifier : la longueur se contrôle donc avant la conversion (INV-28).
     - `Key.php`, docblock du constructeur : aligne les lignes `@param` sur une seule largeur.
     - `Der.php`, `ecdsaSignatureToRaw` : S est lu comme « tout ce qui suit », sans lire son octet de longueur.
       Dis dans le docblock que l'entrée est exactement la sortie d'`openssl_sign`, deux entiers sans octet en
       trop.
     - `Der.php`, `length` : son docblock donne une formule générale que le code ne tient pas pour une
       longueur 0. Dis dans le docblock que la longueur n'est jamais 0 ici. N'ajoute pas de branche.
     - `Jwt.php` : si une condition mêle `||` et `&&` sans parenthèses (par exemple
       `\is_int($value) || \is_float($value) && is_finite($value)`), ajoute les parenthèses. Même chose dans `Key::bind`.
     - `VerifyJwtConsoleCommand.php`, docblock de la classe : il dit que la commande contrôle que l'émetteur
       et l'audience « sont donnés ». Écris la règle réelle : la clé, le type et le jeton sont donnés ;
       exactement un de `--iss` et `--no-iss`, et exactement un de `--aud` et `--no-aud`.
  3. Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make lint-container`,
     `make mutation`. Expected : pass, MSI 100 %.
- Résultat : deux points laissés tels quels. `verifiedWithOpenSsl` garde `$this->publicKey !== null &&` : passer
  la clé en paramètre demande de rétrécir un type nullable dans `sign`, ce qui crée une branche inatteignable ou
  un mutant survivant. `signedWithOpenSsl` garde `openssl_sign(…) ? $written : null` : PHPStan `max` refuse
  l'écriture en une seule condition, `$signature` y étant `mixed`.
- Done when: `git diff --stat` ne montre que les quatre fichiers, `make test` passe sans changement dans `tests/`,
  et `make mutation` rend 100 % de MSI.

### T20 — Nettoyage de `tests/` : les constats Minor des relectures
- Status: done
- Implements: aucun identifiant nouveau, sauf INV-04 pour le cas « clé `EC` sans `y` ». Demandée par Nicolas
  après le build : appliquer les constats Minor que les relectures de T01 à T18 ont laissés ouverts dans les
  tests. `src/` ne change pas.
- Files: modify `tests/Support/Jwt/RfcVectors.php`, `tests/Support/Jwt/RefusalCaptureTrait.php`,
  `tests/Core/Domain/Jwt/Base64UrlTest.php`, `tests/Core/Domain/Jwt/KeyTest.php`,
  `tests/Core/Domain/Jwt/DerTest.php`, `tests/Core/Domain/Jwt/JwsTest.php`,
  `tests/Core/Application/Jwt/SignJwtHandlerTest.php`, `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`,
  `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`, `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`
- Read first: `CONTRIBUTING.md:21-27` — forme d'un test ; les dix fichiers ; spec §4.1 « Clés des tests »
- Test first: les cas nouveaux ci-dessous. Tous passent avant tout changement de `src/` : `src/` ne change pas.
  - `KeyTest`, JWK mal formée (INV-04) : la JWK `rfc7515-a3` sans `y`, chargée avec `ES256` → `malformed_key`,
    à côté des jeux « sans `x` » et « sans `crv` ».
  - `DerTest` : pour chaque ligne de SC-04, `Der::rawToEcdsaSignature(Der::ecdsaSignatureToRaw($der))` rend
    `$der` (l'aller-retour enchaîné, en plus des deux sens déjà testés).
  - `SignJwtHandlerTest`, test de la clé RSA dont le `d` est faux (SC-42) : affirme aussi que la clé chargée
    est liée à `RS256` (`Algorithm::RS256 === $key->algorithm()`), pas seulement qu'elle peut signer.
  - `VerifyJwtConsoleCommandTest`, test du log d'un refus (INV-55) : affirme qu'il y a exactement un
    enregistrement du canal `app`, pas « au moins un ».
  - `SignJwtConsoleCommandTest` et `VerifyJwtConsoleCommandTest` (INV-53, « fichier de clé illisible ») : un
    fichier de clé temporaire passé en `chmod 0000` → code 1, `invalid_usage:` en tête de la sortie d'erreur.
    Ajoute ce test seulement si le processus de test n'est pas `root` dans le conteneur (un `chmod` n'arrête pas
    `root`) : vérifie-le avec `make sh` puis `id -u`, ou une commande équivalente. S'il est `root`, n'ajoute
    pas le test et dis-le dans ton rapport.
- Steps:
  1. Run `make test`. Expected : pass.
  2. Ajoute les cas de « Test first ». Run `make test`. Expected : pass.
  3. Applique chaque point ci-dessous. Un point déjà réglé se saute : dis-le. Aucun test ne porte d'identifiant
     de la spec ou du plan, ni dans son nom, ni en attribut, ni en commentaire.
     - `Base64UrlTest` : les trois tests ont un bloc `// GIVEN` qui ne fait que recopier l'argument du data
       provider (`$input = $bytes;`). Retire ces blocs et passe l'argument directement à l'action du `// WHEN`.
     - `RfcVectors` : rends publique la lecture des octets d'un membre d'une JWK de vecteur (décodage
       base64url), et ajoute la lecture du membre tel qu'il est écrit. Sers-t'en partout où un test refait ce
       décodage à la main : `KeyTest::ecMember`, `KeyTest::rsaMember`, `KeyTest::writtenMember`,
       `DerTest::bytes`, l'aide `payload` de `JwsTest`, l'aide `rsaJwkWithWrongD` de `SignJwtHandlerTest`. Retire
       les aides devenues inutiles.
     - `RfcVectors` et `KeyTest` : retire les gardes et les replis qu'aucun vecteur ne peut atteindre (par
       exemple `\is_string($k) ? … : ''`). Quand PHPStan demande un type, affirme-le avec `self::assertIsString`
       dans un test, ou lève `\UnexpectedValueException` dans une aide : pas de valeur de repli silencieuse.
     - `KeyTest::signedVector` : un décodage raté de la signature du vecteur devient `''`. Lève
       `\UnexpectedValueException`, comme `TokenForge::secret()`.
     - `KeyTest` : le découpage `explode('.', RfcVectors::token(…))` est écrit plusieurs fois. Garde-le à un
       seul endroit.
     - `KeyTest` : `it_should_refuse_a_key_whose_type_or_usage_is_not_supported` couvre surtout des refus
       `malformed_key`. Renomme-le `it_should_refuse_a_key_whose_type_usage_or_operations_are_invalid`.
     - `RefusalCaptureTrait` : `captureJwtRefusal` recopie le corps de `captureRefusal`. Garde un seul corps,
       dans une méthode privée qui reçoit la classe attendue ; les deux méthodes publiques l'appellent et
       gardent leur type de retour.
     - `VerifyJwtHandlerTest` : renomme
       `it_should_require_the_expiration_and_allow_a_30_second_leeway_unless_the_query_says_otherwise` en
       `it_should_default_to_an_expiration_requirement_and_a_30_second_leeway`.
     - `VerifyJwtHandlerTest::timedQuery` : la même `VerifyJwtQuery` est construite dans les deux branches
       d'un ternaire. Construis-la une fois, avec `$leeway ?? VerifyJwtQuery::DEFAULT_LEEWAY`.
     - `VerifyJwtHandlerTest::handler` : le paramètre `$logs` a `new TestHandler()` pour valeur par défaut.
       Ajoute un commentaire d'une ligne : les tests qui ne lisent pas le log écrivent dans un handler jeté.
     - `DerTest`, cas des modules RSA de 2, 127 et 128 octets : ils construisent des clés avec
       `openssl_pkey_new` à partir de membres inventés, ce que la spec §4.1 « Clés des tests » interdit. Garde
       les trois cas, mais compare le résultat de `Der::rsaSubjectPublicKeyInfo` à une valeur attendue écrite
       en hexadécimal dans le test. Retire tout appel à `openssl_pkey_new` et `openssl_pkey_get_details` de
       `DerTest`. La comparaison au PEM public de `rfc7515-a2`, qui passe par `RfcVectors`, reste.
     - `SignJwtConsoleCommandTest`, ligne `absent key file` : le chemin relatif `absent.json` dépend du
       dossier courant. Utilise le chemin d'un fichier temporaire créé puis supprimé.
  4. Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make mutation`. Expected :
     pass, MSI 100 %, et `grep -rnE "Group\('|SC-[0-9]|INV-[0-9]|DEC-[0-9]" tests/` ne rend rien.
- Résultat : le test du fichier de clé illisible (`chmod 0000`) n'est pas ajouté. Le processus de test est `root`
  dans le conteneur `php` (`id -u` rend 0), et un `chmod` n'arrête pas `root`.
- Done when: `git diff --stat` ne montre que des fichiers de `tests/`, `make mutation` rend 100 % de MSI, et
  `grep -rn "openssl_pkey_new" tests/Core` ne rend rien.

### T21 — Aucun identifiant de la spec dans le code
- Status: todo
- Implements: aucun identifiant nouveau. Deux décisions de Nicolas après le build.
  1. Les vecteurs sont un jeu de données des tests : le fichier `doc/specs/jwt/vectors/rfc-vectors.json` est
     déplacé vers `tests/Support/Jwt/rfc-vectors.json`. C'est déjà fait : `RfcVectors` lit le nouveau chemin, et
     la ligne `COPY doc/specs/jwt/vectors doc/specs/jwt/vectors` que T02 avait ajoutée au `Dockerfile` est
     retirée, puisque l'image de la CI copie déjà `tests/`. Cette tâche n'y touche pas.
  2. Aucun commentaire du code ne cite un identifiant de la spec, du plan ou du registre des exigences. Le code
     survit à cette feature ; la spec et le plan, non.
- Files: modify tous les fichiers de `src/Core/Domain/Jwt/`, `src/Core/Application/Jwt/` et
  `src/UserInterface/Cli/` qui portent un tel identifiant, et ceux de `tests/` s'il en reste
- Read first: chaque fichier à modifier, en entier ; la spec, pour savoir ce que dit chaque identifiant que tu
  retires
- Test first: aucun test nouveau. Seuls des commentaires changent : `make test` passe avant et après.
- Steps:
  1. Liste les identifiants :
     `grep -rnE "\b(CON|INV|DEC|SC|Q)-[0-9]+|\bT[0-9]{2}\b|RFC[0-9]+-[0-9.]+-[0-9]+|spec\.md|plan\.md" src tests`.
  2. Pour chaque ligne trouvée, retire l'identifiant et garde le sens du commentaire.
     - Un identifiant entre parenthèses en fin de phrase (`… (INV-53).`) se retire avec ses parenthèses, si la
       phrase dit déjà la règle.
     - Un commentaire qui ne dit rien sans son identifiant se réécrit : il énonce la règle elle-même, en une
       phrase, avec les mots de la spec. Par exemple « Steps 3 to 7 of CON-04 » devient la liste courte de ce
       que ces étapes contrôlent ; « INV-33: `iss` is the expected issuer » devient « `iss` is the expected
       issuer ».
     - Une référence à une RFC publiée reste, écrite en clair : « RFC 7518, section 3.2 », jamais sous la forme
       d'un identifiant du registre (`RFC7518-3.2-2`).
     - Un commentaire qui n'a plus rien à dire se supprime (`AGENTS.md` : un commentaire dit le pourquoi, jamais
       le quoi).
     - Ne change aucune ligne de code, aucun nom, aucun message d'exception.
  3. Run la commande de l'étape 1. Expected : aucune ligne.
  4. Run `make test`, `make format`, `make static-code-analysis`, `make deptrac`, `make lint-container`,
     `make mutation`. Expected : pass, MSI 100 %.
- Done when: la commande de l'étape 1 ne rend rien, `git diff` ne montre que des lignes de commentaire, et
  `make mutation` rend 100 % de MSI.
