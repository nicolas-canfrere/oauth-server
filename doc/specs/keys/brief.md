---
feature: keys
status: approved
branch: feat/keys
date: 2026-12-14
---

# Brief — keys

## Problem

La feature `jwt` signe et vérifie un JWT avec **une** clé, que l'appelant donne dans un fichier JWK. Un serveur
d'autorisation ne garde pas une clé pour toujours. Il la remplace par précaution (plus une clé sert longtemps, plus une
fuite passée inaperçue coûte cher), en urgence (la clé a fui), et pour s'y être exercé.

Au moment du remplacement, deux choses vivent hors du serveur :

- **des jetons déjà signés**, encore valides, que des clients présenteront pendant toute leur durée de vie ;
- **des copies de la clé publique**, que les API protégées gardent en cache.

D'où deux pannes, toutes deux sans attaquant :

| Erreur | Effet |
| --- | --- |
| Sortir l'ancienne clé publique du JWKS trop tôt | Des jetons valides sont refusés partout |
| Signer avec la nouvelle clé trop tôt | Les API dont le cache est ancien ne la connaissent pas, et refusent des jetons valides |

Il faut donc trois choses, qu'aucune n'existe aujourd'hui dans `src/` :

- **un document** où le serveur publie plusieurs clés publiques à la fois : le JWK Set, ou JWKS (RFC 7517 §5) ;
- **un nom** qui dit quelle clé a signé un jeton : `kid`, que la RFC 7638 propose de calculer comme une empreinte de
  la clé ;
- **un calendrier** qui dit quand une clé entre et sort. Aucune RFC visée ne l'impose : c'est là que sont les choix de
  la feature.

Le calendrier de départ a quatre états. Leurs noms sont provisoires (question Q1), et l'état « annoncée » dépend de
la question C6 :

| État | Dans le JWKS | Signe | Ses jetons sont acceptés |
| --- | --- | --- | --- |
| Annoncée | oui | non | sans objet : elle n'a rien signé |
| Active | oui | oui | oui |
| Retirée | oui | non | oui |
| Supprimée | non | non | non |

Deux délais le règlent. Le **délai d'annonce** sépare la création d'une clé du moment où elle peut signer : il laisse
aux caches le temps de se renouveler. Le **délai de rétention** sépare le moment où une clé cesse de signer de sa
suppression : il laisse à ses jetons le temps d'expirer. Une clé « retirée » est donc encore publiée ; seule une clé
« supprimée » sort du JWKS.

## Users

- **Les étapes suivantes du projet** : l'émission des access tokens et des ID tokens signera avec la clé active du
  serveur ; l'API protégée de démonstration et les métadonnées du serveur liront ou déclareront le JWKS ;
  l'authentification des clients lira les JWKS des clients.
- **Les API protégées**, qui lisent le JWKS publié pour vérifier les jetons du serveur. Aucune n'existe encore dans le
  projet.
- **Nicolas**, qui étudie les standards : il crée des clés, fait une rotation, lit le JWKS et vérifie des jetons à la
  main, et constate ce qu'une suppression de clé refuse.

## Success

- **Critère de l'étape : un JWT signé avant une rotation se vérifie encore avec le JWKS publié après elle.** Un test
  le prouve, et il se constate à la main.
- Un JWT signé par la nouvelle clé après la rotation se vérifie avec le même JWKS.
- Une fois l'ancienne clé supprimée, donc sortie du JWKS, un JWT qu'elle a signé est refusé.
- L'exemple chiffré de la RFC 7638 §3.1 passe en test : la clé RSA publiée a pour empreinte SHA-256
  `NzbLsXh8uDCcd-6MNwXF4W_7noWXFZAfHkxZsRGC9Xs`. C'est la preuve externe de la feature (sous réserve de la question
  C1).
- Le JWKS publié ne contient aucun membre privé (`d`, `p`, `q`, `dp`, `dq`, `qi`) ni aucune clé `oct`, quelles que
  soient les clés stockées.
- Les deux attaques que `jwt` refuse le restent quand la clé est choisie dans un ensemble : `alg: none`, et la
  confusion d'algorithme. Le `kid` d'un jeton choisit une clé parmi celles du serveur, il ne choisit jamais
  l'algorithme.
- Chaque exigence de la liste « Exigences visées » (section Constraints) est citée par un invariant de la spec, ou
  écartée avec sa raison.
- `make ci` est vert.

## Scope

Plusieurs lignes dépendent d'une question ouverte, citée entre parenthèses. La spec tranche.

### In scope

- **Générer une paire de clés** de signature pour le serveur, avec l'aléa du système, par `ext-openssl`.
- **Calculer l'empreinte d'une clé** selon la RFC 7638 (C1).
- **Écrire `kid`** dans l'en-tête des jetons signés par une clé du serveur, et **choisir la clé par le `kid`** du
  jeton à la vérification avec un ensemble de clés (C9).
- **Le JWK Set** (RFC 7517 §5) : l'écrire à partir des clés du serveur, et le lire (C13).
- **Le cycle de vie d'une clé** : ses états, les transitions entre eux, les deux délais qui les règlent (C6, C8), et
  la suppression immédiate d'une clé compromise (C12).
- **Garder les clés d'un lancement à l'autre** : un stockage (C3), la forme d'une clé stockée (C5) et la protection
  d'une clé privée stockée (C4).
- **Une route HTTP qui sert le JWKS** (C11). C'est la première route du serveur après la sonde `GET /ready` :
  `openapi.yaml` change.
- **Des commandes console** pour créer une clé et appliquer les transitions (C7).
- **Modifier ce que `jwt` a livré**, là où les questions C5, C9, C10 et C13 le demandent : l'en-tête produit par la
  signature, la vérification avec un ensemble de clés, la forme publique d'une clé, l'écriture d'une clé privée.

### Out of scope

- **Aller chercher un JWKS par son URL**, avec un cache : c'est le travail de l'API protégée, dans une étape
  suivante. Ici, un JWKS est lu depuis un texte ou un fichier qu'on donne.
- **Les clés des clients** et leur enregistrement.
- **Les clés symétriques du serveur.** Le serveur signe en asymétrique. Une clé `oct` ne s'approche jamais du JWKS.
- **Déclarer l'adresse du JWKS** (`jwks_uri`) dans les métadonnées du serveur (RFC 8414).
- **Le chiffrement JWE**, dont les JWK et JWK Set chiffrés de la RFC 7517 §7.
- **Les certificats** (`x5c`, `x5t`, `x5u`) : ignorés, comme dans `jwt`.
- **Révoquer un jeton** : supprimer une clé refuse tous ses jetons, pas un seul.
- **Une tâche planifiée** qui ferait tourner les clés sans intervention : c'est de l'exploitation (C7).
- **Émettre des jetons** par un flux OAuth : aucun access token n'existe encore, donc aucune durée de vie de jeton
  (C8).

## Constraints

- **Aucune bibliothèque JWT, JWS, JWK, JOSE ou OAuth2**, dans `src/` comme dans les tests (`AGENTS.md:24`).
- **Aucun algorithme cryptographique écrit à la main** : génération de clés, signatures, hachage, aléa et chiffrement
  viennent de PHP, d'`ext-openssl` et d'`ext-sodium` (`AGENTS.md:24`). Les deux extensions sont déjà au `require`
  (`composer.json:10-11`).
- **Test d'abord, comportement seulement**, sans mock d'une classe de `src/`. Le double en mémoire d'un port et son
  adaptateur réel passent la même suite de contrat abstraite (`AGENTS.md:27`, `CONTRIBUTING.md:53`).
- **Gates jamais abaissés** : 100 % de couverture des instructions, CRAP < 9, 100 % de MSI, PHPStan `max`. Un agent
  n'ajoute jamais lui-même une entrée d'exclusion (`AGENTS.md:32`).
- **Architecture hexagonale contrôlée par Deptrac** (`AGENTS.md:20`) : `UserInterface` n'atteint que
  `Core/Application` ; `Core` expose des ports que `Infrastructure` implémente (`deptrac.yaml:62-69`).
- **Une clé privée n'apparaît jamais** dans un log, un message d'exception, une réponse HTTP ou la sortie d'une
  commande.
- **Un refus est un événement normal**, jamais un log `error` (`AGENTS.md:59`).
- **Si une base de données entre** (C3) : migrations écrites à la main, avec `COMMENT ON TABLE/COLUMN` en anglais dans
  la même migration (`AGENTS.md:69`, `doc/modules/postgresql.md`) ; jamais de `container_name`, de `name:` racine ni
  de port d'hôte fixe dans les fichiers compose (`AGENTS.md:66`).
- **Configuration en PHP seulement** (`AGENTS.md:48`) : le YAML d'une recette Flex se convertit dans le même commit.
- **`openapi.yaml` est généré** (`make openapi`), jamais édité à la main, et commité avec le changement qui le
  régénère (`AGENTS.md:43`).
- **Le brouillon OAuth 2.1 (révision 18)** ne dit rien des clés de signature du serveur. Le seul texte qui décrit une
  rotation est OpenID Connect Core §10.1.1, hors des standards visés ici : il inspire le calendrier sans l'imposer.
- Les invariants de la spec citent les exigences des RFC par leur identifiant (`RFC7638-3.3-1` : standard, section,
  numéro). La spec recopie le texte de chaque exigence qu'elle cite.

### Exigences visées

Extraites du texte des RFC le 14 décembre 2026. Le niveau `définition` désigne une phrase sans mot-clé RFC 2119 dont
on ne peut s'écarter sans calculer autre chose que ce que la RFC définit : il se traite comme un MUST. Le niveau
`conseil` désigne une mise en garde du texte, sans mot-clé.

| Identifiant | Exigence | Niveau |
| --- | --- | --- |
| `RFC7638-3-1` | L'empreinte se calcule sur un objet JSON qui ne contient que les membres obligatoires de la clé | définition |
| `RFC7638-3-2` | Cet objet n'a ni espace ni retour à la ligne, et ses membres sont triés par nom, dans l'ordre des points de code Unicode | définition |
| `RFC7638-3-3` | L'empreinte est le hachage des octets UTF-8 de cet objet | définition |
| `RFC7638-3.2-1` | Les membres hachés sont `crv`, `kty`, `x`, `y` pour une clé EC, `e`, `kty`, `n` pour une clé RSA, `k`, `kty` pour une clé symétrique | définition |
| `RFC7638-3.2.1-1` | L'empreinte d'une clé privée est celle de sa clé publique | définition |
| `RFC7638-3.3-1` | Les caractères des noms et des valeurs sont écrits sans échappement | MUST |
| `RFC7638-3.4-1` | L'application choisit la fonction de hachage. Ceux qui recalculent l'empreinte utilisent la même | définition |
| `RFC7638-7-1` | L'empreinte d'une clé symétrique n'est pas montrée à qui n'a pas la clé | conseil |
| `RFC7638-7-2` | Une clé n'est acceptée que dans son écriture correcte : sinon la même clé aurait plusieurs empreintes | conseil |
| `RFC7517-4.5-1` | Dans un ensemble, des clés différentes ont des `kid` différents | SHOULD |
| `RFC7517-5-1` | Un ensemble de clés a un membre `keys`, qui est un tableau | MUST |
| `RFC7517-5-2` | Les noms d'un ensemble sont uniques : un doublon fait refuser l'ensemble, ou seul le dernier est gardé | MUST |
| `RFC7517-5-3` | Un membre inconnu de l'ensemble est ignoré | MUST |
| `RFC7517-5-4` | Une clé inconnue ou incomplète est ignorée, sans refuser tout l'ensemble | SHOULD |
| `RFC7517-7-1` | Une clé privée ou secrète n'est accessible qu'à ceux qui y ont droit | MUST |
| `RFC7517-8.5.1-1` | Un ensemble de clés servi sous le type `application/jwk-set+json` est encodé en UTF-8 | SHOULD |
| `RFC7517-9.2-1` | Les clés privées et symétriques ne sont jamais divulguées. Déjà tenu par `jwt` pour les logs et les exceptions ; à tenir ici pour le stockage et la publication | MUST |
| `RFC7515-6-1` | L'émetteur donne de quoi identifier la clé (`kid`) | SHOULD |
| `RFC7515-6-2` | Si la clé qui a signé ne peut pas être déterminée, la vérification échoue | définition |
| `RFC7518-6.3.2-2` | L'émetteur d'une clé privée RSA ajoute `p`, `q`, `dp`, `dq` et `qi` | SHOULD |
| `RFC7518-6.4-1` | Une clé symétrique porte `alg`, sauf autre moyen de connaître l'algorithme | SHOULD |

La RFC 8725 §3.10 s'applique aussi : le `kid` reçu vient peut-être d'un attaquant. Il sert à chercher une clé par
égalité stricte, et jamais à construire une requête, un chemin de fichier ou une URL.

## Approach

**Retenue : le cycle de vie est un modèle de `Core/Domain`, le stockage est un port.**

- `Core/Domain` porte les règles : l'empreinte, l'ensemble de clés (lu et écrit), l'état d'une clé et ses
  transitions, calculées à partir de dates et d'un instant donné par l'appelant. Il continue d'appeler directement
  `ext-openssl`, comme `jwt` le fait : la génération d'une clé est du calcul sans entrée-sortie.
- Le stockage des clés est un **port** de `Core`. Son double en mémoire et son adaptateur réel (C3) passent la même
  suite de contrat (`CONTRIBUTING.md:53`). C'est le premier port et le premier code d'`Infrastructure` du dépôt.
- `Core/Application` porte un cas d'usage par action : créer une clé, appliquer les transitions, supprimer une clé
  compromise, rendre le JWKS, et signer ou vérifier avec les clés du serveur ou un ensemble donné. L'horloge est
  `Psr\Clock\ClockInterface`, déjà utilisée par `VerifyJwtHandler`.
- `UserInterface` porte les commandes console et le contrôleur du JWKS, qui n'appellent que `Core/Application`.

Écartées :

- **Le cycle de vie dans les commandes console ou dans l'adaptateur de stockage**, sans modèle du domaine (état déduit
  de noms de fichiers ou d'une requête SQL). Les règles du calendrier, qui sont le cœur de la feature, ne se
  testeraient que contre le vrai stockage, et `UserInterface` porterait des règles métier.
- **Un port pour la génération des clés**, avec un adaptateur OpenSSL dans `Infrastructure`. Même raison que dans
  `jwt` : le double serait une fausse cryptographie, et les handlers seraient testés contre elle. Le coût en temps de
  la génération RSA pendant les tests se traite autrement (question Q2).
- **Une feature par brique** (empreinte et JWKS d'abord, cycle de vie et stockage ensuite). Le critère de l'étape
  demande les deux : une rotation sans JWKS, ou un JWKS sans rotation, ne le prouve pas.

## Repository tooling

- Rules: `AGENTS.md`, `CONTRIBUTING.md`, `README.md`, `doc/architecture/single-domain.md`, `doc/logs.md`,
  `doc/modules/postgresql.md`, `doc/modules/http-api.md`
- Stack: PHP 8.5.13 (`composer.json:33`), Symfony 7.4 (`composer.json`), FrankenPHP 1.13.6 sans worker mode
  (`Dockerfile:8`), PHPUnit 13, Infection 0.35, PHPStan 2, Deptrac 4. `ext-openssl` et `ext-sodium` sont au `require`
  (`composer.json:10-11`) ; `pdo_pgsql` est dans l'image (`Dockerfile:31`). Aucun paquet Doctrine n'est installé
  (`composer.json`). PHP et Composer ne tournent qu'en conteneur, par `make` (`AGENTS.md:37`).
- Run one test file: `make test R=tests/<chemin>/<Fichier>Test.php` (`Makefile:107-110`)
- Run the test suite: `make test` (`Makefile:107`)
- Checks:
  - `make check-format` — PHP CS Fixer (`Makefile:77`) ; `make format` corrige
  - `make static-code-analysis` — PHPStan `max` (`Makefile:71`, `phpstan.dist.neon`)
  - `make deptrac` — règles d'architecture (`Makefile:80`, `deptrac.yaml`)
  - `make lint-container` — container de production (`Makefile:83`)
  - `make openapi-check`, `make openapi-lint` — `openapi.yaml` à jour et valide (`Makefile:97`, `Makefile:102`)
  - `make composer-audit` — failles connues (`Makefile:42`)
  - `make crap` — couverture 100 % et CRAP < 9 (`Makefile:119`)
  - `make mutation MUTATION_DIFF_BASE=origin/main` — MSI 100 % sur les lignes modifiées (`Makefile:127`,
    `infection.json5`)
  - `make ci` — tout le gate (`Makefile:149`)
- Run locally: `make install && make up` (http://localhost:8080) ; une commande Symfony se lance par
  `make console CMD="…"` (`Makefile:52`)
- CI: `.github/workflows/run-code-compliance-checks.yaml`, appelé sur pull request et sur push sur `main` : PHP CS
  Fixer, PHPStan, Deptrac, lint du container, `openapi-check`, `openapi-lint`, `composer-audit`, puis tests avec CRAP
  et mutation. Il utilise `compose.ci.yaml`, qui n'a aujourd'hui qu'un service `php`.
- Contribution rules:
  - branches : aucune convention écrite ; les branches existantes suivent `<type>/<sujet>` (`feat/jwt`,
    `refactor/jwt-key`), d'où `feat/keys`
  - commits : Conventional Commits, en anglais (`CONTRIBUTING.md:112`)
  - PR : titre du commit principal, corps en anglais en quatre sections `Why`, `What`, `Deployment`, `Tests`
    (`CONTRIBUTING.md:117`)
  - tests : attribut `#[Test]`, nom `it_should_…`, blocs `GIVEN` / `WHEN` / `THEN` (`CONTRIBUTING.md:23`) ; un cas
    d'usage se teste par son handler ; un adaptateur `Infrastructure` se teste contre le vrai service ; `tests/` est
    le miroir de `src/` ; les doubles vivent dans `tests/TestDoubles/`, qui n'existe pas encore
  - nommage : `<Action>Controller`, `<Action>Command` / `<Action>Query` + `<Action>Handler`, suffixes `Interface`,
    `Exception` (`AGENTS.md:49`)
  - documents de la feature dans `doc/specs/<feature>/`, en français (`AGENTS.md:7`)
  - changelog : none found
- ADR: none found. Les choix d'architecture sont dans `doc/architecture/`.

## Existing code

- `src/Core/Domain/Jwt/Key.php:45` — `Key::fromJwk(string $jwk, ?string $algorithm)` : le seul moyen d'obtenir une
  clé. Il lit une JWK publique ou privée et contrôle chaque membre. Rien ne génère de clé.
- `src/Core/Domain/Jwt/Key.php:65-77` — `publicJwk()` : écrit `kty`, `alg`, `kid` s'il était dans la JWK, puis `n` et
  `e`, ou `crv`, `x` et `y`. Il **écrit** les membres publics, il ne retire pas les privés. Une clé `oct` est refusée
  avec `no_public_form`. Rien n'écrit une clé privée (décision DEC-18 de `doc/specs/jwt/spec.md:442`). La forme
  publique est fixée par l'invariant INV-14 de la même spec (`doc/specs/jwt/spec.md:92`).
- `src/Core/Domain/Jwt/Key.php:274` — le `kid` d'une JWK est lu, contrôlé (une chaîne) et gardé tel quel. Rien ne le
  calcule.
- `src/Core/Domain/Jwt/Key.php:177-185` et `:240-248` — une clé n'a qu'une écriture acceptée : un entier RSA qui
  commence par un octet nul est refusé, une coordonnée EC fait 32 octets exactement. L'empreinte RFC 7638 en dépend
  (`RFC7638-7-2`).
- `src/Core/Domain/Jwt/Key.php:316-325` — une clé chargée est liée à un seul algorithme pour toute sa vie (DEC-08,
  `doc/specs/jwt/spec.md:352`). Choisir une clé, c'est donc choisir l'algorithme.
- `src/Core/Domain/Jwt/Jwt.php:32` — `Jwt::sign` écrit l'en-tête `{"alg":…,"typ":…}`, sans `kid`.
- `src/Core/Domain/Jwt/Jws.php:25` — `Jws::verify(string $token, Key $key)` reçoit une seule clé.
  `Jws.php:48-66` contrôle qu'un `kid` reçu est une chaîne et n'en fait rien (DEC-16, `doc/specs/jwt/spec.md:424`), et
  refuse un jeton dont l'`alg` n'est pas l'algorithme de la clé.
- `src/Core/Domain/Jwt/RefusalReason.php` — la liste fermée des motifs de refus. Aucun ne dit « clé inconnue » ni
  « `kid` absent ».
- `src/Core/Domain/Jwt/JsonObject.php` et `Jwk.php` — lecture typée d'un objet JSON, où un nom en double garde sa
  dernière valeur. À réutiliser pour lire un JWK Set.
- `src/Core/Domain/Jwt/Base64Url.php` — encodage et décodage strict, à réutiliser pour l'empreinte.
- `src/Core/Application/Jwt/SignJwtHandler.php:20` et `VerifyJwtHandler.php:32` — les deux cas d'usage chargent la
  clé depuis le texte JWK de la commande ou de la requête. `VerifyJwtHandler` reçoit déjà `Psr\Clock\ClockInterface`
  et journalise chaque refus avec son seul motif.
- `src/UserInterface/Cli/SignJwtConsoleCommand.php:22` et `VerifyJwtConsoleCommand.php:24` — `app:jwt:sign` et
  `app:jwt:verify`, avec `--key <fichier JWK>`. Un usage incorrect est refusé avec le motif `invalid_usage`, écrit
  sur la sortie d'erreur. Modèles pour les nouvelles commandes.
- `src/Shared/UserInterface/Http/ReadinessController.php` — le seul contrôleur HTTP, avec ses attributs `OA\`.
  Modèle pour le contrôleur du JWKS.
- `src/Infrastructure/` et `tests/TestDoubles/` n'existent pas : aucun port, aucun adaptateur, aucune suite de
  contrat à copier. La règle est décrite dans `CONTRIBUTING.md:53`, avec des noms d'exemple.
- `compose.yaml`, `compose.test.yaml`, `compose.ci.yaml` — un seul service, `php`. Aucune base, aucun paquet
  Doctrine, aucun dossier `migrations/`, aucune cible `migrate` dans le `Makefile`. `doc/modules/postgresql.md`
  décrit pas à pas ce qu'il faut ajouter.
- `.env:19` — `APP_SECRET` est vide. Aucun secret d'application n'est défini.
- `infection.json5:14,21` — `timeout: 10` et `maxTimeouts: 0`. `jwt` n'a généré aucune clé pendant ses tests (clés
  fixes des RFC, `tests/Support/Jwt/rfc-vectors.json`) pour rester sous ce délai.
- `tests/Support/Jwt/RfcVectors.php`, `TokenForge.php` — clés et jetons de test de `jwt`, réutilisables.

## Open questions

Chacune se décide dans la spec. L'option citée en premier est la proposition de départ.

### Choix du calendrier et de la publication

- **C1. Quel `kid` ?** L'empreinte SHA-256 de la RFC 7638 : unique par construction, recalculable par n'importe qui,
  sans compteur ni registre, 43 caractères ; ou un identifiant aléatoire ou une date, plus court, mais dont il faut
  garantir soi-même l'unicité, et la RFC 7638 sort alors de la feature.
- **C2. Combien de clés actives ?** Une par algorithme, `RS256` et `ES256`, l'appelant qui signe disant lequel il
  veut ; ou une seule, en `RS256`.
- **C3. Où garder les clés ?** En base PostgreSQL, qui entre dans le projet avec cette feature : les états et les
  dates d'une clé sont des données, et plusieurs instances du serveur doivent voir les mêmes clés ; ou dans des
  fichiers, sans base à installer, l'état se déduisant de noms de fichiers ou de dates. **Ce choix élargit la
  feature** : Doctrine DBAL, migrations, service `postgres` dans les trois fichiers compose, cibles du `Makefile`,
  isolation des tests.
- **C4. Comment protéger une clé privée stockée ?** La chiffrer avec `ext-sodium` (`secretbox`), sous un secret
  d'application gardé hors du stockage ; ou la stocker en clair et s'en remettre aux droits d'accès ; ou écrire JWE,
  que la RFC 7517 §7 recommande, et faire entrer un standard entier dans la feature.
- **C5. Sous quelle forme stocker une clé ?** Une JWK privée, relue par `Key::fromJwk`, seul chemin de chargement
  déjà contrôlé ; ou un PEM, format natif d'OpenSSL, qui demande un second chargeur. **La première option revient sur
  DEC-18 de `jwt`** : une clé saura écrire sa forme privée.
- **C6. Annoncer une clé avant de signer avec ?** Oui, avec l'état « annoncée », où la clé est publiée sans signer : c'est ce qui
  évite la seconde panne ; ou non, la nouvelle clé signe dès sa création, et l'on compte sur les API pour relire le
  JWKS quand elles voient un `kid` inconnu.
- **C7. Qui déclenche les changements d'état ?** Une commande console lancée par un humain, qui n'applique que ce que
  les dates permettent ; ou un planificateur.
- **C8. Quelles durées ?** Deux réglages explicites, délai d'annonce et délai de rétention, avec des valeurs
  par défaut prudentes ; ou déduire la rétention d'une « durée de vie maximale d'un jeton », qui n'existe pas encore.
- **C9. Un jeton sans `kid`, ou au `kid` inconnu ?** Refusé dans les deux cas, avec deux motifs nouveaux ; ou, sans
  `kid`, essayer chaque clé du bon algorithme (RFC 7515, annexe D).
- **C10. Quels membres dans le JWKS ?** La forme publique de `jwt`, plus `"use":"sig"` ; ou la forme de `jwt` telle
  quelle. **La première option modifie l'invariant INV-14 de `jwt`.**
- **C11. Quelle route, et quelles en-têtes ?** `GET /jwks`, `Content-Type: application/jwk-set+json` (RFC 7517 §8.5)
  et un `Cache-Control: max-age` inférieur ou égal au délai d'annonce ; ou `/.well-known/jwks.json`, nom
  d'usage qui n'est enregistré nulle part ; ou `application/json`.
- **C12. La suppression d'une clé compromise, dans cette feature ?** Oui, une commande qui supprime une clé
  sur-le-champ ; ou plus tard.
- **C13. Lire un JWKS, dès cette feature ?** Oui, depuis un texte ou un fichier : `app:jwt:verify` reçoit un JWKS au
  lieu d'une clé, ce qui rend le critère observable à la main ; ou seulement le produire.

### Autres questions

- **Q1. Les noms des états d'une clé et des deux délais.** Provisoires : « annoncée », « active », « retirée »,
  « supprimée » ; « délai d'annonce », « délai de rétention ». Les noms anglais du code se fixent avec eux.
- **Q2. Comment tester sans générer une clé RSA à chaque test ?** La génération d'une clé RSA de 2 048 bits est
  lente et de durée variable, et `infection.json5` saute un mutant dont les tests dépassent 10 secondes. Supposition :
  un seul test génère réellement chaque type de clé ; les autres partent de clés fixes.
- **Q3. Comment la spec de `keys` modifie-t-elle celle de `jwt` ?** C5, C9, C10 et C13 touchent INV-14, DEC-16 et
  DEC-18 de `doc/specs/jwt/spec.md`, déjà approuvée et livrée. Supposition : la spec de `keys` écrit des décisions
  qui les remplacent (champ `Supersedes`), sans rouvrir le fichier de `jwt`.
- **Q4. Que faire des deux exigences sur les clés symétriques ?** `RFC7518-6.4-1` et `RFC7638-7-1` visent des clés
  `oct`, que le serveur ne génère, ne stocke ni ne publie ici. Supposition : la première est reportée à l'étape des
  clients ; la seconde est tenue par construction, si l'empreinte d'une clé `oct` ne se calcule pas ou ne sort jamais.
- **Q5. Où vit le secret de C4 ?** `APP_SECRET` est vide (`.env:19`). Supposition : une variable d'environnement
  propre aux clés, sans valeur commitée hors des environnements `dev` et `test`.
- **Q6. Que deviennent `app:jwt:sign` et `app:jwt:verify` ?** Supposition : `--key <fichier JWK>` reste, pour les
  manipulations de `jwt` ; signer avec la clé active du serveur et vérifier avec un JWKS s'ajoutent.
- **Q7. Que se passe-t-il au premier lancement, quand aucune clé n'existe ?** Le JWKS est-il vide (`{"keys":[]}`), et
  la première clé créée attend-elle le délai avant de signer ?
- **Q8. Que fait la signature quand aucune clé n'est active** pour l'algorithme demandé ?
- **Q9. Que fait la lecture d'un JWKS devant une clé qu'elle ne peut pas charger, ou devant deux clés de même
  `kid` ?** `Key::fromJwk` refuse une JWK mal formée quand elle est chargée seule. Supposition : dans un ensemble, une
  clé au `kty` inconnu, incomplète ou hors des valeurs gérées est ignorée sans refuser les autres, comme
  `RFC7517-5-4` le demande, pour qu'un émetteur puisse ajouter un type de clé nouveau ; un nom de membre en double
  dans l'ensemble garde sa dernière valeur, comme dans `jwt`. Le cas de deux clés de même `kid` n'a pas de
  proposition : refuser l'ensemble, ou refuser tout jeton qui porte ce `kid`.
