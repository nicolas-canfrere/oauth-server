---
feature: token-endpoint
status: approved
branch: feat/token-endpoint
date: 2026-12-18
---

# Brief — token-endpoint

## Problem

Le serveur sait enregistrer un client et dire si un secret présenté est le sien (feature `clients`). Mais rien
n'appelle cette vérification : aucune route ne reçoit de requête d'un client. `src/` n'a que deux routes, toutes
deux en `GET` : `/ready` et `/.well-known/jwks.json`.

Le **token endpoint** est l'adresse où un client échange une preuve contre un jeton. Tous les grants y passent. La
requête est un formulaire envoyé en `POST` ; `grant_type` dit ce que le client demande. Le client présente son
secret de l'une de ces deux façons (brouillon OAuth 2.1, révision 18, §2.4.1) :

```http
POST /token HTTP/1.1
Content-Type: application/x-www-form-urlencoded

grant_type=client_credentials&client_id=s6BhdRkqt3&client_secret=7Fjfp0ZBr1KtDRbnfVdmIw
```

```http
POST /token HTTP/1.1
Authorization: Basic czZCaGRSa3F0Mzo3RmpmcDBaQnIxS3REUmJuZlZkbUl3
Content-Type: application/x-www-form-urlencoded

grant_type=client_credentials
```

| Nom de la RFC 7591 | Où est le secret | Pour le serveur |
| --- | --- | --- |
| `client_secret_post` | Dans le corps du formulaire | Obligatoire (§2.4.1, MUST) |
| `client_secret_basic` | Dans l'en-tête `Authorization`, schéma HTTP Basic (RFC 7617) | Facultatif (§2.4.1, MAY) |

Recevoir cette requête pose quatre problèmes que le dépôt ne résout pas encore :

1. **Lire le formulaire exactement.** Le brouillon interdit qu'un paramètre du standard soit répété, impose
   d'ignorer un paramètre inconnu, et traite un paramètre sans valeur comme absent (§3.2). `$_POST`, et donc
   `$request->request` de Symfony, ne le permettent pas (section Constraints, « Pièges mesurés »).
2. **Authentifier le client** : le chercher, vérifier sa preuve, et ne jamais accepter un `client_id` seul d'un
   client confidentiel.
3. **Répondre une erreur au format d'OAuth** : un objet JSON avec un membre `error`, dont le code vient d'une liste
   fermée (§3.2.4), sans confirmer à un inconnu qu'un client existe.
4. **Résister à la force brute** : toute route qui accepte un secret doit en être protégée (§2.4.1, MUST), en plus
   de la longueur du secret.

Cette feature est la seconde des deux de l'étape « clients et leur authentification par secret ». Aucun grant
n'est géré avant l'étape suivante : une requête bien formée d'un client authentifié reçoit donc
`unsupported_grant_type`. **Le succès de cette feature est une erreur** : recevoir ce code prouve que
l'authentification a réussi.

```mermaid
sequenceDiagram
    participant C as Client
    participant T as Token endpoint
    participant R as Registre des clients
    C->>T: POST, grant_type et preuve
    T->>T: le formulaire est-il bien formé ?
    Note over T: non : invalid_request
    T->>R: cherche client_id
    R-->>T: le client et l'empreinte de son secret
    T->>T: le secret est-il le bon ?
    Note over T: non, ou client inconnu : invalid_client
    T->>T: ce grant est-il géré ?
    Note over T: aucun ne l'est ici : unsupported_grant_type
    T-->>C: 400, unsupported_grant_type
```

L'ordre des trois contrôles du schéma est une supposition (question Q4).

## Users

- **Une application cliente enregistrée**, qui envoie une requête au token endpoint. Dans cette feature, elle n'en
  obtient qu'une erreur.
- **Un inconnu**, qui essaie des `client_id` et des secrets. Il ne doit rien apprendre, et ne pas pouvoir essayer
  sans limite.
- **L'opérateur du serveur**, qui lit dans les logs la vraie cause d'un refus : la réponse HTTP ne la donne pas.
- **Les features suivantes** (`client_credentials`, code d'autorisation, refresh tokens), qui brancheront leur grant
  après l'authentification du client.
- **Nicolas**, qui étudie le standard : il lance des requêtes contre le serveur, dont les attaques qui doivent
  échouer.

## Success

- Un client confidentiel actif qui présente son secret en cours et un `grant_type` reçoit une erreur
  `unsupported_grant_type`, en `400`, dans un objet JSON servi en `application/json`.
- Un client inconnu, un client désactivé, un secret faux, un ancien secret et un client confidentiel sans preuve
  reçoivent tous `invalid_client`, avec **la même réponse** : pour une même façon de présenter la preuve (le corps,
  ou l'en-tête `Authorization`), le statut, les en-têtes et le corps de la réponse ne distinguent pas un cas de
  l'autre. Le statut peut différer d'une façon à l'autre (Q7). La durée de la réponse n'est pas égalisée : la spec
  de `clients` l'a décidé (DEC-17, `doc/specs/clients/spec.md:376-385`), parce que le `client_id` n'est pas un
  secret et que la lecture en base varie bien plus qu'un SHA-256. Le log du serveur, lui, porte la vraie cause.
- Une requête sans `grant_type`, ou avec un paramètre du standard répété, reçoit `invalid_request`.
- Un paramètre inconnu, répété ou non, ne change pas la réponse. `client.id=…` n'est pas lu comme `client_id`.
- Un secret présenté dans l'URL n'est jamais lu.
- Au-delà d'un seuil d'échecs d'authentification, une nouvelle tentative est refusée sans que le secret soit
  comparé. Le seuil, ce qui est compté et la réponse se décident dans la spec (Q3, décision D4).
- Un client public reçoit une réponse que la spec fixe pour chacun de ces cas : sans preuve, avec un secret, et
  désactivé (Q5, décision D4).
- Aucun secret présenté n'apparaît dans un log, un message d'exception ou une réponse.
- Chaque exigence de la liste « Exigences visées » (section Constraints) est citée par un invariant de la spec, ou
  écartée avec sa raison.
- `openapi.yaml` décrit la nouvelle route, et `make ci` est vert.

Si la question Q1 retient HTTP Basic :

- L'exemple du brouillon (§2.4.1) est accepté tel quel : l'en-tête
  `Basic czZCaGRSa3F0Mzo3RmpmcDBaQnIxS3REUmJuZlZkbUl3` donne l'identifiant `s6BhdRkqt3` et le secret
  `7Fjfp0ZBr1KtDRbnfVdmIw`.
- Un échec d'authentification par l'en-tête `Authorization` reçoit un `401` avec un défi
  `WWW-Authenticate: Basic` qui contient un `realm`.
- Une requête qui présente une preuve par l'en-tête **et** une par le corps reçoit `invalid_request`.

## Scope

### In scope

- **Une route `POST` du token endpoint** (adresse : question Q6), publique, décrite dans `openapi.yaml`.
- **La lecture du corps brut** au format `application/x-www-form-urlencoded`, en UTF-8, avec les trois règles du
  §3.2 du brouillon.
- **L'authentification d'un client par son secret**, présenté dans le corps ; et par HTTP Basic si Q1 le retient.
- **Un cas d'usage d'authentification dans `Core/Application`**, que la feature `clients` a reporté ici (sa décision
  D8) : il cherche le client dans le stockage, appelle la vérification du domaine, et journalise la vraie cause d'un
  refus.
- **Les erreurs `invalid_request`, `invalid_client` et `unsupported_grant_type`**, au format du §3.2.4.
- **La limitation de la force brute** (Q3).
- **Le sort d'un client public**, qui n'a pas de secret (Q5).

### Out of scope

- **Donner un jeton.** Aucun grant n'est géré : ni `client_credentials`, ni code d'autorisation, ni refresh token.
  Les erreurs `unauthorized_client`, `invalid_scope` et `invalid_grant` attendent ces étapes.
- **L'authentification par signature** (`private_key_jwt`) : étape suivante. `client_secret_jwt`, où le secret sert
  de clé HMAC, n'est pas prévu : il obligerait à garder le secret lisible, contre la décision D4 de `clients`.
- **Le réglage de l'identifiant de l'émetteur (`issuer`)** : il arrive avec la première étape qui le lit (décision
  de Nicolas, 18 décembre 2026). Rien ne le lirait ici.
- **Les scopes et les droits des clients** : étape du premier flux.
- **Les en-têtes CORS** (`OAUTH21-18-3.2-6`) et **les adresses de redirection** : étape du code d'autorisation. Avant
  elle, aucune application dans le navigateur n'a de flux.
- **`Cache-Control: no-store` comme exigence** (`OAUTH21-18-3.2.3-1`) : elle vise une réponse qui contient un jeton
  ou un secret, et aucune réponse de cette feature n'en contient. Que les erreurs portent quand même l'en-tête est
  la question Q10.
- **Le membre `error_uri`** : facultatif dans le brouillon, non prévu.
- **L'enregistrement dynamique** (RFC 7591, RFC 7592) et toute route d'administration.
- **Mettre en place TLS.** La stack de développement reste en HTTP sur `localhost` ; l'exploitation est hors du
  projet (question Q8).
- **Toute modification du registre des clients** hors de ce que Q2 décide.

## Constraints

- **Aucune bibliothèque OAuth2, OpenID Connect, JWT, JWS, JWK ou JOSE**, dans `src/` comme dans les tests, et
  **aucune partie de Symfony Security qui traite des jetons OAuth2 ou OpenID Connect** (`AGENTS.md`, section
  « Non-negotiable »). `symfony/security-bundle` n'est pas installé (`composer.json:6-26`).
- **Aucun algorithme cryptographique écrit à la main** : l'aléa et le hachage viennent de PHP, d'`ext-openssl` et
  d'`ext-sodium` (`AGENTS.md`, même section).
- **Test d'abord, comportement seulement**, sans mock d'une classe de `src/`. Le double en mémoire d'un port et son
  adaptateur réel passent la même suite de contrat abstraite (`CONTRIBUTING.md:53`).
- **Gates jamais abaissés** : 100 % de couverture des instructions, CRAP < 9, 100 % de MSI, PHPStan `max`. Un agent
  n'ajoute jamais lui-même une entrée d'exclusion (`AGENTS.md`, même section).
- **Architecture hexagonale contrôlée par Deptrac** : `UserInterface` n'atteint que `Core/Application`, jamais
  `Core/Domain` ; `Core/Application` n'atteint aucune bibliothèque tierce hors `Psr` et `Symfony\Component\Uid`
  (`deptrac.yaml:46-49`, `deptrac.yaml:63-66`). Le
  contrôleur ne peut donc pas appeler lui-même la vérification du domaine, et un cas d'usage ne peut pas appeler
  directement un composant Symfony.
- **Un secret présenté n'apparaît jamais** dans un log, un message d'exception ou une réponse.
- **Un refus est un événement normal**, jamais un log `error` (`doc/logs.md:25-26`). Les valeurs vont dans le
  contexte du log, pas dans le message (`doc/logs.md:30`). Un refus d'authentification qu'on veut voir à coup sûr en
  production s'écrit sur un canal applicatif (`doc/modules/security.md:9-10`).
- **Configuration en PHP seulement** (`AGENTS.md`, section « Conventions »). Un YAML créé par une recette Flex se
  convertit dans le même commit (`doc/modules/README.md:3-5`).
- **`openapi.yaml` est généré**, jamais édité à la main, et commité avec le changement qui le régénère (`AGENTS.md`,
  section « Generated files »). La documentation n'est jamais servie.
- **Aucun `container_name`, aucun `name:` racine, aucun port hôte fixe** dans les fichiers compose (`AGENTS.md`,
  section « Pitfalls »).
- **Migration écrite à la main**, jamais modifiée une fois publiée, avec `COMMENT ON` en anglais
  (`doc/modules/postgresql.md`). Les deux migrations existantes ne se modifient pas.
- **Aucun identifiant de spec dans le code** : ni attribut de groupe de test, ni commentaire qui cite un invariant,
  un scénario ou une décision.
- **Les fichiers de test** (vecteurs, fixtures) vivent sous `tests/`, jamais sous `doc/specs/`.
- Le texte suivi est le **brouillon OAuth 2.1, révision 18** du 11 décembre 2026
  (`https://www.ietf.org/archive/id/draft-ietf-oauth-v2-1-18.txt`), et la **RFC 7617**
  (`https://www.rfc-editor.org/rfc/rfc7617`). Les invariants de la spec citent leurs exigences par leur identifiant
  (`OAUTH21-18-3.2-5` : standard, révision, section, numéro). La spec recopie le texte de chaque exigence qu'elle
  cite, **depuis le texte à ces adresses**, qui n'est pas copié dans le dépôt. La première est l'adresse d'archive
  de la révision 18 : son contenu ne change pas quand une révision suivante paraît. Les tableaux ci-dessous résument
  chaque exigence en une phrase : si un résumé et le texte diffèrent, le texte fait foi et la spec le signale.

### Exigences visées

Extraites des deux textes le 18 décembre 2026. Le niveau `définition` désigne une phrase sans mot-clé RFC 2119 dont
on ne peut s'écarter sans faire autre chose que le protocole : il se traite comme un MUST. REQUIRED se traite
comme un MUST.

| Identifiant | Exigence | Niveau | Remarque |
| --- | --- | --- | --- |
| `OAUTH21-18-1.5-1` | Les secrets et les jetons ne circulent que sur un canal protégé, comme TLS | MUST | Question Q8 |
| `OAUTH21-18-1.5-2` | Les URL exposées par le serveur n'utilisent pas `http` | MUST NOT | Décidé par Nicolas le 18 décembre 2026 : une URL du serveur en `http` est admise pour `localhost` seulement, c'est un écart. Non décidé : ce que la route fait pour le tenir (Q8) |
| `OAUTH21-18-1.7.1-1` | Le serveur ne suppose pas qu'une valeur reçue tient dans une longueur donnée | MUST NOT | Question Q11 |
| `OAUTH21-18-1.9-1` | Les noms et les valeurs des paramètres sont sensibles à la casse | définition | |
| `OAUTH21-18-2.2-2` | Le `client_id` seul n'authentifie pas un client | MUST NOT | |
| `OAUTH21-18-2.4.1-1` | Le serveur accepte `client_id` et `client_secret` dans le corps de la requête | MUST | |
| `OAUTH21-18-2.4.1-2` | Ces paramètres ne sont pas transmis dans l'URL | MUST NOT | Vise le client. Côté serveur : ne jamais les y lire |
| `OAUTH21-18-2.4.1-3` | Avec Basic, l'identifiant et le secret sont chacun encodés au format des formulaires avant le base64 | définition | Seulement si Q1 retient Basic |
| `OAUTH21-18-2.4.1-4` | Toute route qui accepte un secret est protégée contre la force brute | MUST | Question Q3 |
| `OAUTH21-18-3.2-1` | L'URL du token endpoint n'a pas de fragment | MUST NOT | |
| `OAUTH21-18-3.2-2` | Les requêtes au token endpoint utilisent `POST` | MUST | Vise le client. Côté serveur : refuser les autres méthodes |
| `OAUTH21-18-3.2-3` | Un paramètre inconnu est ignoré | MUST | |
| `OAUTH21-18-3.2-4` | Un paramètre sans valeur est traité comme absent | MUST | |
| `OAUTH21-18-3.2-5` | Un paramètre défini par le standard n'est pas répété | MUST NOT | |
| `OAUTH21-18-3.2.2-1` | Les paramètres sont lus dans le corps, au format des formulaires, en UTF-8 | définition | Couvre aussi l'annexe B |
| `OAUTH21-18-3.2.2-2` | `grant_type` est présent | REQUIRED | |
| `OAUTH21-18-3.2.2-3` | Un client confidentiel doit s'authentifier | MUST | Aussi au §3.2.1 |
| `OAUTH21-18-3.2.2-4` | Si une authentification est présente, elle est vérifiée | MUST | Même quand le client est public |
| `OAUTH21-18-3.2.4-1` | Une erreur répond `400`, sauf indication contraire, avec un code `error` de la liste | REQUIRED | |
| `OAUTH21-18-3.2.4-2` | `invalid_request` : paramètre obligatoire absent, paramètre répété, plusieurs preuves ou plusieurs méthodes d'authentification, requête mal formée | définition | |
| `OAUTH21-18-3.2.4-3` | `invalid_client` : client inconnu, authentification absente, fausse ou d'une méthode non gérée | définition | |
| `OAUTH21-18-3.2.4-4` | Après un échec par `Authorization`, la réponse est un `401` avec un `WWW-Authenticate` du même schéma | MUST | |
| `OAUTH21-18-3.2.4-5` | `unsupported_grant_type` : le serveur ne gère pas ce grant | définition | |
| `OAUTH21-18-3.2.4-7` | `error` et `error_description` n'utilisent que les caractères `%x20-21`, `%x23-5B` et `%x5D-7E` | MUST NOT | ASCII imprimable, sans `"` ni `\` |
| `OAUTH21-18-3.2.4-8` | L'erreur est un objet JSON servi en `application/json` | définition | |
| `OAUTH21-18-C.3-1` | Un membre sans valeur est absent du JSON, et non écrit `null` | SHOULD | |
| `RFC7617-2-1` | Le défi `Basic` contient un `realm` | REQUIRED | Seulement si Q1 retient Basic, comme les trois suivantes |
| `RFC7617-2-2` | Le nom du schéma se compare sans tenir compte de la casse | définition | |
| `RFC7617-2-3` | Le premier `:` sépare l'identifiant du mot de passe ; les suivants font partie du mot de passe | définition | |
| `RFC7617-2-4` | L'identifiant et le mot de passe n'ont aucun caractère de contrôle | MUST NOT | Vise le client. Côté serveur : un `client_id` et un secret émis n'en ont jamais |

Preuves externes, dans les deux textes : l'exemple Basic du §2.4.1 (section Success), et l'exemple d'encodage de
l'annexe B du brouillon, `+%25%26%2B%C2%A3%E2%82%AC`, qui décode en ` %&+£€` (un espace, puis cinq caractères).

Deux remarques du brouillon, pour lire ces lignes :

- C'est l'inverse d'OAuth 2.0, qui imposait Basic et déconseillait le corps. Le brouillon a changé d'avis à cause
  des erreurs d'encodage : avec Basic, le client encode deux fois, et la première étape est souvent oubliée.
- Le brouillon range le client inconnu et le mauvais secret sous le même code `invalid_client`. Leur donner la même
  description évite de confirmer qu'un client existe.

### Pièges mesurés

Vérifiés le 18 décembre 2026 dans l'image du projet (PHP 8.5.13). Les scripts de mesure ne sont pas dans le dépôt.

| Règle | Ce que fait `$_POST` |
| --- | --- |
| Un paramètre du standard n'est pas répété | `grant_type=a&grant_type=b` donne `b`, sans rien signaler |
| Un paramètre inconnu est ignoré | `x.y=1` devient `x_y`. Donc `client.id=…`, un paramètre inconnu, serait lu comme `client_id` |
| Un paramètre sans valeur compte comme absent | `scope=` donne une chaîne vide |
| — | `client_id[]=z` donne un tableau là où le code attend une chaîne |

- `Symfony\Component\HttpFoundation\Request::$request` est rempli depuis `$_POST`
  (`vendor/symfony/http-foundation/Request.php:301`). Le corps brut se lit par `Request::getContent()`.
- Les deux premières règles se combinent : `foo=1&foo=2` est **accepté**, car `foo` est inconnu, donc ignoré.
- Avec Basic, **PHP ne décode que le base64** : pour l'identifiant `a:b`, envoyé `a%3Ab`, `PHP_AUTH_USER` vaut
  `a%3Ab`. Et le `+` veut dire espace dans le format des formulaires : c'est `urldecode` qui convient, non
  `rawurldecode`.
- Un `client_id` et un secret émis par le serveur n'utilisent que l'alphabet base64url (`README.md:86-97`) :
  l'encodage des formulaires ne les change pas. Un client qui oublie la première étape de l'encodage envoie donc la
  même chose.

### Décisions prises au cadrage

| Code | Décision | Écarté, et pourquoi |
| --- | --- | --- |
| D1 | **La lecture du formulaire et le décodage de l'en-tête `Authorization` vivent dans `UserInterface/Http`**, avec les mécanismes de Symfony là où ils tiennent les règles du brouillon. Décision de Nicolas, 18 décembre 2026 | Les mettre dans `Core`, le contrôleur passant le corps et l'en-tête bruts : recommandé au départ, parce que ces règles se testeraient sans HTTP. Écarté par Nicolas, qui préfère s'appuyer sur Symfony. Conséquence acceptée : ces règles se testent par des requêtes HTTP |
| D2 | **`#[MapRequestPayload]` n'est pas utilisé pour le formulaire.** Constat de Claude, à partir du code de Symfony | Nicolas le souhaitait « si cela est possible ». Ce ne l'est pas : pour un formulaire, il lit `$request->request->all()` (`vendor/symfony/http-kernel/Controller/ArgumentResolver/RequestPayloadValueResolver.php:214`), donc `$_POST`, qui a déjà perdu les répétitions et changé `client.id` en `client_id` (« Pièges mesurés »). Il demande aussi `symfony/serializer`, qui n'est pas installé, et rend ses erreurs en `422` au format de Symfony |
| D3 | **Le réglage de l'`issuer` n'est pas dans cette feature.** Décision de Nicolas, 18 décembre 2026 | L'ajouter ici avec un contrôle au démarrage : rien ne le lirait |
| D4 | **Les questions Q1 à Q13 se tranchent dans la spec, pas dans ce brief.** Décision de Nicolas, 18 décembre 2026. Ce brief fixe le problème, le périmètre, les exigences visées et l'approche. Un critère de succès qui renvoie à une question n'est pas encore testable : il dit ce qui doit être vrai, et la spec en fait un invariant testable une fois la question tranchée. C'est le cas de la force brute (Q3) et du client public (Q5) | Trancher Q3 et Q5, ou Q1 à Q7, dès le cadrage, comme le brief de `clients` l'a fait pour ses huit décisions : écarté, parce que chacun de ces choix a des conséquences de détail (seuil, stockage, réponse, cas limites) qui se décident mieux ensemble, section par section de la spec |

## Approach

**Retenue (D1) : la requête se lit dans `UserInterface/Http`, l'authentification se décide dans `Core`.**

- `UserInterface/Http` porte la route, la lecture du corps brut, le décodage de l'en-tête `Authorization` et la
  mise en forme des erreurs. Il s'appuie sur les points d'extension de Symfony qui laissent lire le corps brut : un
  résolveur d'argument de contrôleur (`ValueResolverInterface`) qui construit un objet de requête à partir de
  `Request::getContent()`, et un écouteur d'exception (`kernel.exception`) qui rend une erreur au format d'OAuth.
  Le choix exact entre ces mécanismes est la question Q12.
- `Core/Application` porte le cas d'usage d'authentification : il reçoit un `client_id` et une preuve déjà extraits,
  cherche le client par le port de stockage existant, appelle la vérification du domaine existante, journalise la
  cause, et rend un résultat qui n'est pas un type de `Core/Domain` (convention de `clients`).
- `Core/Domain/Clients` n'est pas modifié, sauf si Q2 divise la méthode d'authentification.
- La limitation de la force brute se place selon Q3. Si elle se décide dans `Core`, elle passe par un port, dont
  l'adaptateur est dans `Infrastructure` (Deptrac, section Constraints).

Écartées :

- **La lecture du formulaire dans `Core`** : D1.
- **`#[MapRequestPayload]`** : D2.
- **Un authenticator de Symfony Security** : `symfony/security-bundle` n'est pas installé, et le projet écrit le
  protocole lui-même (section Constraints).
- **Le contrôleur appelle directement la vérification du domaine** : Deptrac l'interdit (`deptrac.yaml:66`).

## Repository tooling

- Rules: `AGENTS.md`, `CONTRIBUTING.md`, `README.md`, `doc/architecture/single-domain.md`, `doc/logs.md`,
  `doc/modules/http-api.md`, `doc/modules/security.md`, `doc/modules/postgresql.md`
- Stack: PHP 8.5.13 (`composer.json:36`), Symfony 7.4 (`composer.json:18-25`), FrankenPHP sans worker mode
  (`Dockerfile:8`, `AGENTS.md` section « Pitfalls »), PostgreSQL 18 (`compose.yaml:33`), Doctrine DBAL 4 et Doctrine
  Migrations (`composer.json:12-14`), sans ORM. Ne sont **pas** installés : `symfony/rate-limiter`, `symfony/lock`,
  `symfony/security-bundle`, `symfony/serializer`, `symfony/validator` (`composer.json:6-26`). `symfony/cache` est
  présent par dépendance, avec une configuration vide (`config/packages/cache.php`). Les fichiers compose n'ont ni
  Redis ni autre cache partagé (`compose.yaml:4-45`). PHP et Composer ne tournent qu'en conteneur, par `make`.
- Run one test file: `make test R=tests/<chemin>/<Fichier>Test.php` (`Makefile:114`, `Makefile:119`)
- Run the test suite: `make test` (`Makefile:114`)
- Checks:
  - `make check-format` — PHP CS Fixer (`Makefile:84`) ; `make format` corrige (`Makefile:81`)
  - `make static-code-analysis` — PHPStan `max` (`Makefile:78`)
  - `make deptrac` — règles d'architecture (`Makefile:87`, `deptrac.yaml`)
  - `make lint-container` — container de production (`Makefile:90`)
  - `make openapi-check`, `make openapi-lint` — `openapi.yaml` à jour et valide (`Makefile:104`, `Makefile:109`) ;
    `make openapi` le régénère (`Makefile:99`). Cette feature ajoute une route : `openapi.yaml` change
  - `make composer-audit` — failles connues (`Makefile:42`)
  - `make crap` — couverture 100 % et CRAP < 9 (`Makefile:129`)
  - `make mutation` — MSI 100 % (`Makefile:138`, `infection.json5`). Avec `MUTATION_DIFF_BASE=origin/main`, seules
    les lignes modifiées sont mutées
  - `make ci` — tout le gate (`Makefile:161`)
- Run locally: `make install && make up` (http://localhost:8080, `Makefile:63`), `make migrate` (`Makefile:56`) ; une
  commande Symfony se lance par `make console CMD="…"` (`Makefile:52`) ; une dépendance s'ajoute par
  `make composer-cli` (`Makefile:46`)
- CI: `.github/workflows/run-code-compliance-checks.yaml`, appelé sur pull request et sur push sur `main` : les
  checks de `make ci`, avec `MUTATION_THREADS=4` (`run-code-compliance-checks.yaml:33-58`)
- Contribution rules:
  - branches : aucune convention écrite ; les branches existantes suivent `<type>/<sujet>` (`feat/clients`), d'où
    `feat/token-endpoint`. Elle part de `feat/clients`, qui n'est pas encore fusionnée dans `main`
  - commits : Conventional Commits, en anglais (`CONTRIBUTING.md:112-115`)
  - PR : titre du commit principal, corps en anglais en quatre sections `Why`, `What`, `Deployment`, `Tests`
    (`CONTRIBUTING.md:117-139`)
  - tests : attribut `#[Test]`, nom `it_should_…`, blocs `GIVEN` / `WHEN` / `THEN` (`CONTRIBUTING.md:23-27`) ; un cas
    d'usage se teste par son handler (`CONTRIBUTING.md:46-47`) ; `tests/` est le miroir de `src/` ; les doubles
    vivent dans `tests/TestDoubles/` ; un log dont l'app dépend se teste par son niveau et son contexte, jamais par
    son texte (`CONTRIBUTING.md:65-66`) ; données uniques par test (`CONTRIBUTING.md:83`)
  - nommage : `<Action>Controller`, `<Action>Command` / `<Action>Query` + `<Action>Handler`, suffixes `Interface`,
    `Exception` (`AGENTS.md`, section « Conventions »)
  - dépendances Composer : carets explicites (`^x.y`), paquets Symfony en `7.4.*` (même section)
  - commentaires : aucun par défaut (`AGENTS.md`, section « Comments »)
  - documents de la feature dans `doc/specs/<feature>/`, en français (`AGENTS.md`)
  - changelog : none found
- ADR: none found. Les choix d'architecture sont dans `doc/architecture/`.

## Existing code

- `src/Core/Domain/Clients/ClientSecret.php:21-36` — `ClientSecret::verify(?Client $client, string
  $presentedSecret): SecretVerification` : la vérification que cette feature appelle. Elle reçoit le client déjà lu,
  ou `null`, et ne lit ni le stockage ni l'horloge. Le secret est marqué `#[\SensitiveParameter]`.
- `src/Core/Domain/Clients/SecretVerification.php:7-14` — ses cinq réponses : `valid`, `unknown_client`,
  `public_client`, `disabled_client`, `wrong_secret`. Les quatre dernières donnent la vraie cause à journaliser.
  `public_client` est rendu **avant** l'état : un client public désactivé répond `public_client`.
- `src/Core/Domain/Clients/ClientStoreInterface.php:11` — `find(string $clientId): ?Client`. Il accepte toute
  chaîne d'octets : le double et l'adaptateur rendent `null` si la forme n'est pas celle d'un `client_id`
  (`src/Core/Domain/Clients/ClientId.php:16-19`, 22 caractères base64url), sans rien envoyer à la base.
- `src/Core/Domain/Clients/Client.php:10-19`, `:48-51` — un client : identifiant, nom, méthode, empreinte du secret
  (nulle pour un client public), instants de création et de désactivation ; `state()` rend `Active` ou `Disabled`.
- `src/Core/Domain/Clients/AuthenticationMethod.php:10-18` — deux valeurs, `client_secret` et `none`. La spec de
  `clients` (DEC-11) prévoit que, si cette feature divise `client_secret` en deux, une migration nouvelle réécrit
  les lignes et change la contrainte de la table (Q2).
- `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStore.php` — le double en mémoire du stockage, à réutiliser
  pour tester le cas d'usage.
- `src/Core/Application/Clients/ClientRefusedException.php:9-21` — l'exception de refus des cas d'usage de
  `clients` : un motif en chaîne et un message. Aucun handler de `clients` ne rend ni ne lève un type de
  `Core/Domain`.
- `src/Core/Domain/Jwt/RefusalReason.php:43-48` — les motifs de refus des clients, dans la liste commune.
  Aucun ne décrit l'échec d'une authentification : `unsupported_authentication_method` (ligne 43) refuse, à
  l'enregistrement, un nom de méthode qui n'est ni `client_secret` ni `none`
  (`src/Core/Domain/Clients/AuthenticationMethod.php:20-26`).
- `src/Core/Application/Clients/RegisterClientHandler.php` — un handler de `clients` : horloge
  `Psr\Clock\ClockInterface`, log `info` avec `client_id` dans le contexte. Modèle pour le cas d'usage.
- `src/UserInterface/Http/GetJwkSetController.php:13-61` — la seule route du protocole : contrôleur `final
  readonly` invocable, `#[Route]` avec `methods`, attributs `OA\` avec `security: []` et un `tags`, réponse
  construite à la main avec son `Content-Type`. Modèle pour le contrôleur. Il n'y a **aucun** modèle dans le dépôt
  pour une route `POST`, pour lire un corps, pour un résolveur d'argument, pour un écouteur d'exception ni pour une
  réponse d'erreur.
- `tests/UserInterface/Http/GetJwkSetControllerTest.php:18` — le test d'une route : `WebTestCase`, requêtes par
  `KernelBrowser`, données préparées par les commandes console. Modèle pour les tests de la route.
- `tests/UserInterface/ClientSecretsTest.php:17`, `:29-70` — un test qui parcourt les logs et les sorties et échoue
  si un secret s'y trouve. Modèle pour prouver qu'un secret présenté ne sort pas.
- `config/routes.php:7-11` — les routes viennent des attributs `#[Route]` des contrôleurs.
- `config/services.php:9-20` — services chargés depuis `src/` avec autowiring et autoconfiguration : un résolveur
  d'argument ou un écouteur placé dans `src/` est enregistré sans configuration.
- `config/packages/nelmio_api_doc.php:19-22` — les tags OpenAPI déclarés : `Health` et `Keys`. La nouvelle route en
  demande un.
- `doc/modules/http-api.md:12-13` — la fiche du socle prescrit, pour les erreurs d'une API, Problem Details
  (RFC 9457, `application/problem+json`). Le format d'erreur du §3.2.4 du brouillon est autre : la spec dit que le
  protocole prime sur cette fiche, pour cette route.
- `config/packages/monolog.php:10` — un seul canal applicatif, `app`, qui sort en direct ; les autres canaux sont
  bufferisés en production.
- `README.md:86-97` — la section « Valeurs émises par le serveur », qui cite déjà le §1.7.1 du brouillon.

## Open questions

Chacune se décide dans la spec, avec Nicolas (décision D4) : aucune n'est une lacune à combler dans ce brief. Quand
une supposition est donnée, elle est de Claude, pas de Nicolas.

- **Q1. Accepter HTTP Basic, en plus du corps ?** Supposition : oui. C'est la méthode par défaut de la RFC 7591, et
  beaucoup de clients existants l'utilisent. Sans Basic, les lignes `RFC7617-2-*` et `OAUTH21-18-2.4.1-3` sortent
  de la feature ; il reste à dire ce que reçoit un client qui envoie quand même cet en-tête
  (`OAUTH21-18-3.2.4-4`).
- **Q2. La méthode `client_secret` du registre se divise-t-elle ?** Si Q1 retient Basic : un client à secret
  peut-il utiliser l'en-tête ou le corps à son choix, ou est-il enregistré pour l'un des deux
  (`client_secret_basic`, `client_secret_post`) ? Diviser demande une migration et change la commande
  `app:clients:register` (DEC-11 de `clients`). Supposition : ne pas diviser ; un client à secret utilise l'un ou
  l'autre. La spec dit alors ce que vaut « méthode non gérée » dans `OAUTH21-18-3.2.4-3`.
- **Q3. Comment limiter la force brute** (`OAUTH21-18-2.4.1-4`) ? Supposition : compter les échecs par couple
  `client_id` et adresse IP avec `symfony/rate-limiter`, et répondre `429` au-delà d'un seuil. Bloquer sur le seul
  `client_id`, qui est public, permettrait à n'importe qui de couper un client. Autres options : compter par adresse
  IP seule ; s'en remettre aux 256 bits du secret, ce qui ne tient pas le MUST. La spec règle aussi :
  - où vivent les compteurs. Le dépôt n'a que le cache sur fichiers et PostgreSQL ;
  - le seuil, la fenêtre, et s'ils sont des réglages ;
  - l'adresse IP derrière un proxy : sans proxy de confiance configuré, l'adresse vue est celle du proxy ;
  - le corps de la réponse `429` : le brouillon n'a aucun code `error` pour ce refus ;
  - si la limite se décide dans `UserInterface` ou dans `Core`, par un port (section Approach) ;
  - si un succès remet le compteur à zéro.
- **Q4. Dans quel ordre refuser ?** Supposition : la forme (`invalid_request`), puis l'authentification
  (`invalid_client`), puis le grant (`unsupported_grant_type`). Un inconnu n'apprend pas quels grants sont gérés.
  L'autre ordre évite une lecture en base, mais renseigne tout le monde. La spec place aussi le contrôle de la
  force brute dans cet ordre.
- **Q5. Que faire d'un client public ?** Supposition : le reconnaître par son `client_id` sans preuve, puis refuser
  le grant comme pour les autres, pour que les deux types passent par le même chemin. L'autre option, le refuser
  par `invalid_client` jusqu'au code d'autorisation, donnerait une réponse fausse : le brouillon n'exige pas de
  preuve d'un client public. La spec dit aussi ce que reçoit un client public **désactivé**, et un client public
  qui présente quand même un secret (`OAUTH21-18-3.2.2-4`).
- **Q6. Quelle adresse ?** Supposition : `POST /token`, celle des exemples du brouillon. Autre option :
  `POST /oauth/token`.
- **Q7. Quel statut pour `invalid_client` ?** Supposition : `401` avec le défi Basic si le client a utilisé
  l'en-tête `Authorization`, `400` sinon. `401` partout est permis aussi, mais HTTP impose un défi avec tout `401`.
  La spec fixe la valeur du `realm` (`RFC7617-2-1`).
- **Q8. Que fait le serveur de `OAUTH21-18-1.5-1` et `1.5-2` ?** TLS relève du déploiement, qui est hors du projet,
  et la stack de développement sert `http://localhost:8080`. La règle est décidée : `http` n'est admis que pour
  `localhost`. Ce qui reste ouvert est son application : la spec dit si la route refuse elle-même une requête reçue
  en `http` hors de `localhost`, et par quelle réponse, ou si la règle est laissée au déploiement et les deux
  exigences écartées avec cette raison.
- **Q9. Que journalise le cas d'usage ?** Le niveau, le canal, et le contexte : au moins la cause
  (`SecretVerification`) et le `client_id` présenté, qui vient d'un inconnu et peut être une chaîne quelconque.
  Jamais le secret.
- **Q10. Quels textes pour `error_description`, et quels en-têtes sur une erreur ?** Les textes n'utilisent que les
  caractères de `OAUTH21-18-3.2.4-7` et ne recopient aucune valeur reçue. L'exemple d'erreur du brouillon porte
  `Cache-Control: no-store` : supposition, les erreurs de cette route le portent aussi.
- **Q11. Que fait la route des requêtes hors du cas nominal ?** Une autre méthode que `POST`
  (`OAUTH21-18-3.2-2`) ; un `Content-Type` qui n'est pas `application/x-www-form-urlencoded` ; un corps qui n'est
  pas de l'UTF-8 valide ; un corps très long (`OAUTH21-18-1.7.1-1` interdit de supposer une longueur, mais pas de
  borner ce qu'on accepte) ; un en-tête `Authorization` d'un autre schéma que Basic, ou un Basic mal formé ; le
  même `client_id` dans l'en-tête et dans le corps ; un `client_secret` sans `client_id`.
- **Q12. Quels mécanismes de Symfony, exactement** (D1) ? Un résolveur d'argument qui construit l'objet de requête,
  ou une lecture dans le contrôleur ; un écouteur `kernel.exception` qui rend les erreurs, ou des réponses
  construites par le contrôleur. La spec dit quelle liste de paramètres « définis par le standard » la lecture
  connaît (`OAUTH21-18-3.2-5`), alors qu'aucun grant n'est géré.
- **Q13. Quelle forme pour le résultat du cas d'usage ?** Il doit porter le client authentifié pour les features
  suivantes, sans exposer un type de `Core/Domain` à `UserInterface`. La spec dit aussi où vivent les motifs de
  refus de l'authentification : dans `RefusalReason`, ou dans une liste propre.
