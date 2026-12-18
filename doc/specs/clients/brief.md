---
feature: clients
status: approved
branch: feat/clients
date: 2026-12-18
---

# Brief — clients

## Problem

Le serveur sait signer un jeton (features `jwt` et `keys`). Il ne sait pas **pour qui**. Avant de donner un jeton à
une application, il doit répondre à deux questions :

- **Est-ce que je la connais ?** Elle a été enregistrée, et elle a un identifiant, le `client_id`.
- **Est-ce vraiment elle ?** Le `client_id` n'est pas un secret : n'importe qui peut l'écrire dans une requête. Il
  faut une preuve. La plus simple est un secret partagé, le `client_secret`.

Un secret partagé a les défauts d'un mot de passe :

| Danger | Effet |
| --- | --- |
| Le secret se devine | L'attaquant obtient des jetons au nom du client |
| La base du serveur fuit | Tous les secrets fuient avec elle, s'ils sont gardés en clair |
| Le secret est relu ou journalisé après sa création | Il existe en clair ailleurs que chez le client |
| Le secret est livré dans une application mobile ou une page web | Chaque utilisateur en a une copie : ce n'est plus un secret |

Le dernier cas ne se corrige pas. Le brouillon OAuth 2.1 (révision 18, §2.1) en tire deux types de clients : les
**confidentiels**, qui peuvent garder un secret, et les **publics**, qui ne le peuvent pas.

Rien de cela n'existe dans `src/` : aucun client, aucune table de clients, aucun moyen de garder de quoi **vérifier**
un secret sans pouvoir le relire.

Cette feature est la première des deux de l'étape « clients et leur authentification par secret ». Elle construit le
**registre des clients**. La seconde, `token-endpoint`, viendra sur une branche partie de celle-ci : elle ajoutera la
route `POST /token` et s'en servira pour authentifier un client par son secret.

## Users

- **L'opérateur du serveur**, en console : il enregistre un client, liste les clients, change un secret, désactive
  et réactive un client.
- **La feature `token-endpoint`**, qui demandera au domaine si un secret présenté est celui d'un client. Elle
  n'existe pas encore.
- **Nicolas**, qui étudie le standard : il enregistre des clients des deux types, constate que le secret n'est
  montré qu'une fois, et lit ce que la base garde.

## Success

- Un opérateur enregistre en console un client **confidentiel** : la commande montre son `client_id` et son secret.
  Il enregistre un client **public** : la commande montre son `client_id`, et aucun secret n'est créé.
- Le secret n'est montré **qu'une fois**, par la commande qui le crée. Aucune commande ne le remontre, et il
  n'apparaît dans aucun log, aucun message d'exception et aucune colonne de la base : la base ne garde que son
  empreinte.
- Un opérateur liste les clients, avec pour chacun son identifiant, son nom, sa méthode d'authentification, son état
  et sa date de création.
- Un opérateur change le secret d'un client confidentiel : le nouveau secret est montré une fois, l'ancien cesse de
  valoir au même moment.
- Un opérateur désactive un client, puis le réactive.
- Le domaine sait dire si un secret présenté est celui d'un client. La réponse est « oui » pour le secret en cours
  d'un client confidentiel actif, et « non » pour un secret faux, un ancien secret, un client inconnu, un client
  public et un client désactivé. Des tests le prouvent ; rien ne l'expose en console ni en HTTP dans cette feature
  (voir Approach).
- Chaque exigence de la liste « Exigences visées » (section Constraints) est citée par un invariant de la spec, ou
  écartée avec sa raison.
- `make ci` est vert.

## Scope

### In scope

- **Le modèle d'un client** : identifiant, nom, méthode d'authentification, empreinte du secret, état, date de
  création (décision D2).
- **Tirer le `client_id` et le secret** avec l'aléa du système (D3, D4).
- **Garder l'empreinte du secret** et **comparer un secret présenté** à cette empreinte (D4, D8).
- **Garder les clients d'un lancement à l'autre** : un port de stockage, son double en mémoire, son adaptateur
  PostgreSQL et une migration qui crée la table.
- **Des commandes console** (D1) : enregistrer un client, lister les clients, changer un secret (D5), désactiver et
  réactiver un client (D6).
- **Documenter la longueur** du `client_id` et du secret (`OAUTH21-18-1.7.1-2`, question Q2).

### Out of scope

- **La route `POST /token`, HTTP Basic, la lecture du formulaire et la limitation de la force brute** : feature
  `token-endpoint`.
- **Un cas d'usage d'authentification dans `Core/Application`** et toute commande qui vérifie un secret : feature
  `token-endpoint` (D8).
- **La distinction entre le secret envoyé par l'en-tête `Authorization` et par le corps** (`client_secret_basic`,
  `client_secret_post`) : feature `token-endpoint` (D7).
- **L'authentification par signature** (`private_key_jwt`) et **le réglage de l'identifiant de l'émetteur**
  (`issuer`) : étapes suivantes.
- **Les grants et les scopes** d'un client : étape du premier flux, `client_credentials`.
- **Les adresses de redirection** : étape du code d'autorisation.
- **L'enregistrement dynamique** (RFC 7591, RFC 7592) et toute route HTTP d'administration.
- **Supprimer un client** (D6).
- **Deux secrets valables en même temps** (D5).
- **Tout champ d'un client hors de la liste de D2, et tout réglage** (variable d'environnement, paramètre) : cette
  feature n'en ajoute aucun.

## Constraints

- **Aucune bibliothèque OAuth2, OpenID Connect, JWT, JWS, JWK ou JOSE**, dans `src/` comme dans les tests
  (`AGENTS.md:24`).
- **Aucun algorithme cryptographique écrit à la main** : l'aléa et le hachage viennent de PHP, d'`ext-openssl` et
  d'`ext-sodium` (`AGENTS.md:24`).
- **Test d'abord, comportement seulement**, sans mock d'une classe de `src/`. Le double en mémoire d'un port et son
  adaptateur réel passent la même suite de contrat abstraite (`AGENTS.md:27`, `CONTRIBUTING.md:53`).
- **Gates jamais abaissés** : 100 % de couverture des instructions, CRAP < 9, 100 % de MSI, PHPStan `max`. Un agent
  n'ajoute jamais lui-même une entrée d'exclusion (`AGENTS.md:32`).
- **Architecture hexagonale contrôlée par Deptrac** (`AGENTS.md:20`) : `UserInterface` n'atteint que
  `Core/Application` ; `Core` expose des ports que `Infrastructure` implémente (`deptrac.yaml:62-69`).
- **Un secret de client n'apparaît jamais** dans un log, un message d'exception ou une colonne de la base, et dans la
  sortie d'une commande seulement à sa création.
- **Un refus est un événement normal**, jamais un log `error` (`AGENTS.md:75`). Les valeurs vont dans le contexte du
  log, pas dans le message (`AGENTS.md:77`).
- **Migration écrite à la main**, jamais modifiée une fois publiée, avec `COMMENT ON TABLE/COLUMN` en anglais dans la
  même migration (`AGENTS.md:85`, `doc/modules/postgresql.md`). La migration de `keys`
  (`migrations/Version20261214000000.php`) ne se modifie pas.
- **Configuration en PHP seulement** (`AGENTS.md:48`).
- **Aucun identifiant de spec dans le code** : ni attribut de groupe de test, ni commentaire qui cite un invariant,
  un scénario ou une décision.
- **Les fichiers de test** (vecteurs, fixtures) vivent sous `tests/`, jamais sous `doc/specs/`.
- Le texte suivi est le **brouillon OAuth 2.1, révision 18** du 11 décembre 2026
  (`https://www.ietf.org/archive/id/draft-ietf-oauth-v2-1-18.txt`). Les invariants de la spec citent ses exigences
  par leur identifiant (`OAUTH21-18-2.2-1` : standard, révision, section, numéro). La spec recopie le texte de chaque
  exigence qu'elle cite, **depuis le brouillon à cette adresse**, qui n'est pas copié dans le dépôt. Le tableau
  ci-dessous résume chaque exigence en une phrase : si un résumé et le texte du brouillon diffèrent, le brouillon fait
  foi et la spec le signale.

### Exigences visées

Extraites du texte du brouillon le 18 décembre 2026. Le niveau `définition` désigne une phrase sans mot-clé RFC 2119
dont on ne peut s'écarter sans faire autre chose que le protocole : il se traite comme un MUST.

| Identifiant | Exigence | Niveau |
| --- | --- | --- |
| `OAUTH21-18-1.7.1-2` | La longueur des valeurs que le serveur émet est documentée. Ici : `client_id` et `client_secret` | SHOULD |
| `OAUTH21-18-2-1` | L'enregistrement contient le type du client, ce que demandent ses grants, et ce que le serveur exige en plus | MUST |
| `OAUTH21-18-2.1-2` | Un `client_id` n'est pas traité comme plusieurs types de clients | SHOULD NOT |
| `OAUTH21-18-2.2-1` | Le `client_id` est unique sur le serveur | définition |
| `OAUTH21-18-2.4-1` | Le serveur ne se fie à l'authentification que si la création et la remise du secret en ont gardé la confidentialité | MUST |
| `OAUTH21-18-7.7-1` | Un attaquant ne peut pas deviner les secrets des clients | MUST |
| `OAUTH21-18-7.7-2` | La probabilité de deviner une valeur tirée par le serveur est d'au plus 2^-128 | MUST |
| `OAUTH21-18-7.7-3` | Elle est d'au plus 2^-160 | SHOULD |
| `OAUTH21-18-8.1-1` | Le serveur n'exige pas de secret partagé d'une application native, ou la traite comme publique | MUST NOT |
| `OAUTH21-18-8.1.1-1` | Le type du client est écrit dans son enregistrement, et une application native y est publique | MUST |
| `OAUTH21-18-9.3.1-1` | Le serveur n'exige pas de secret partagé d'une application dans le navigateur, ou la traite comme publique | MUST NOT |
| `OAUTH21-18-A-1` | `client_id` et `client_secret` n'utilisent que l'ASCII imprimable (`%x20-7E`). Annexes A.1 et A.2 | définition |

Trois remarques du même texte, pour lire ces lignes :

- Le brouillon ne dit pas **comment** enregistrer un client (§2). Il remarque que les noms de la RFC 7591 servent
  aussi à un enregistrement manuel : `client_name`, et `token_endpoint_auth_method`, qui vaut `client_secret_basic`,
  `client_secret_post` ou `none`. `none` désigne un client public.
- Le serveur ne peut pas vérifier le type qu'on lui déclare. Le type est une décision de l'opérateur, et les lignes
  `8.1-1` et `9.3.1-1` tiennent si un client public ne peut pas recevoir de secret.
- `OAUTH21-18-2-1` : aucun grant n'est géré dans cette feature, donc aucun grant ne demande de donnée.

### Décisions prises au cadrage

Prises par Nicolas le 18 décembre 2026, une par une. La spec les reprend dans sa section « Decisions ».

| Code | Décision | Écarté, et pourquoi |
| --- | --- | --- |
| D1 | Un client s'enregistre et s'administre par des **commandes console** | Une route d'administration : aucune authentification ne peut la protéger tant que le serveur n'a pas de connexion des utilisateurs |
| D2 | L'enregistrement contient **seulement ce que cette étape utilise** : identifiant, nom, méthode d'authentification, secret, état, date de création | Les grants, les scopes et les adresses de redirection dès maintenant : ils seraient enregistrés sans que rien ne les lise. La liste de gauche est complète : un client n'a aucun autre champ |
| D3 | Le `client_id` est **une valeur aléatoire tirée par le serveur**, écrite en base64url. Le nom lisible est à côté | Un nom choisi par l'opérateur (`billing-api`) : il faudrait contrôler ses caractères et ses doublons. Le base64url, lui, n'est pas changé par l'encodage des formulaires, ce qui évite une erreur courante des clients avec HTTP Basic |
| D4 | Le serveur tire le secret (32 octets de `random_bytes`, soit 2^-256) et n'en garde que **l'empreinte SHA-256** | Argon2id ou bcrypt : un hachage lent protège un mot de passe faible, qu'on retrouve en essayant une liste. Aucune liste ne contient 256 bits de hasard, et 118 ms par vérification (mesuré dans l'image du projet, contre 0,0002 ms) offriraient à un inconnu de quoi occuper le serveur. Le scellement de `KeySeal` : réversible, le secret de scellement donnerait tous les secrets des clients |
| D5 | Un client a **un seul secret**. Le changer le remplace d'un coup | Deux secrets valables en même temps, pour changer sans coupure : recommandé au départ, écarté par Nicolas. Conséquence acceptée : le client est coupé entre le changement au serveur et sa propre mise à jour |
| D6 | Un client s'arrête en le **désactivant**, et se **réactive** | Le supprimer : des jetons émis plus tard désigneraient un client que plus rien ne décrit. Le désactiver sans retour : un client désactivé par erreur devrait être réenregistré sous un autre `client_id` |
| D7 | La méthode d'authentification est **fixée à l'enregistrement et ne change plus**. Elle a **deux valeurs** dans cette feature : par secret, ou `none`. Le type se déduit de la méthode : `none` fait un client public | Trois valeurs dès maintenant (`client_secret_basic`, `client_secret_post`, `none`) : la différence entre l'en-tête et le corps n'est lue que par `token-endpoint`, qui décidera s'il accepte HTTP Basic. Une méthode libre pour tout client confidentiel : l'authentification par signature devrait revenir dessus, pour empêcher un client qui signe de retomber sur un secret |
| D8 | La question « ce secret est-il celui de ce client ? » est **une opération de `Core/Domain`, testée seule**, sans cas d'usage dans `Core/Application` ni commande | Un handler dès maintenant : ses motifs de refus et ses logs dépendent de choix de `token-endpoint`, il serait réécrit. Une commande de contrôle : le secret passerait par la ligne de commande, et elle perd son intérêt dès que la route existe |

Les durées citées en D4 ont été mesurées le 18 décembre 2026 dans l'image du projet (PHP 8.5.13), sur un secret de 43
caractères, avec les réglages par défaut d'Argon2id. Le script de mesure n'est pas dans le dépôt : la décision
s'appuie sur l'ordre de grandeur, pas sur la valeur exacte.

D5 et D7 ont une conséquence commune : D4 ne tient que parce que le serveur tire le secret. Aucune commande
n'accepte un secret choisi par l'opérateur.

D8 laisse dans `src/` une opération que seuls ses tests appellent jusqu'à `token-endpoint`. C'est voulu : les deux
features forment une étape, et la branche de la seconde part de celle-ci.

## Approach

**Retenue : le registre suit la forme de `keys`.**

- `Core/Domain/Clients` porte le modèle d'un client, le tirage de l'identifiant et du secret, l'empreinte, la
  comparaison d'un secret présenté (D8), l'état, et le **port** du stockage des clients. Il appelle directement
  `random_bytes`, `hash` et `hash_equals` : c'est du calcul sans entrée-sortie, comme la génération des clés dans
  `keys`.
- Le double en mémoire du port et son adaptateur PostgreSQL passent la même suite de contrat
  (`CONTRIBUTING.md:53`), comme `InMemoryKeyStore` et `DbalKeyStore`.
- `Core/Application/Clients` porte un cas d'usage par commande de l'opérateur. L'horloge est
  `Psr\Clock\ClockInterface`.
- `UserInterface/Cli` porte les commandes console, qui n'appellent que `Core/Application`.
- Une nouvelle migration crée la table des clients.

Écartées :

- **Un cas d'usage d'authentification dans cette feature**, ou une commande qui vérifie un secret : D8.
- **Les règles dans les commandes console ou dans l'adaptateur**, sans modèle du domaine : la règle « un client
  public n'a pas de secret » et la comparaison ne se testeraient que contre la base. Même raison que dans `keys`.
- **Un port pour l'aléa ou pour le hachage**, avec un adaptateur dans `Infrastructure` : le double serait une fausse
  cryptographie, et les handlers seraient testés contre elle. Même raison que dans `jwt` et `keys`.
- **Une seule feature pour le registre et la route** : la spec et la PR seraient trop grosses. Le découpage en deux
  features est décidé par Nicolas.

## Repository tooling

- Rules: `AGENTS.md`, `CONTRIBUTING.md`, `README.md`, `doc/architecture/single-domain.md`, `doc/logs.md`,
  `doc/modules/postgresql.md`
- Stack: PHP 8.5.13 (`composer.json:36`), Symfony 7.4 (`composer.json:18-25`), FrankenPHP 1.13.6 sans worker mode
  (`Dockerfile:8`), PostgreSQL 18 (`compose.yaml:33`), Doctrine DBAL 4 et Doctrine Migrations
  (`composer.json:12-14`), sans ORM. `ext-openssl` et `ext-sodium` sont au `require` (`composer.json:10-11`).
  `symfony/uid` n'est pas installé. PHP et Composer ne tournent qu'en conteneur, par `make` (`AGENTS.md:37`).
- Run one test file: `make test R=tests/<chemin>/<Fichier>Test.php` (`Makefile:114`, `Makefile:119-120`)
- Run the test suite: `make test` (`Makefile:114`)
- Checks:
  - `make check-format` — PHP CS Fixer (`Makefile:84`) ; `make format` corrige (`Makefile:81`)
  - `make static-code-analysis` — PHPStan `max` (`Makefile:78`)
  - `make deptrac` — règles d'architecture (`Makefile:87`, `deptrac.yaml`)
  - `make lint-container` — container de production (`Makefile:90`)
  - `make openapi-check`, `make openapi-lint` — `openapi.yaml` à jour et valide (`Makefile:104`, `Makefile:109`).
    Cette feature n'ajoute aucune route : `openapi.yaml` ne doit pas changer
  - `make composer-audit` — failles connues (`Makefile:42`)
  - `make crap` — couverture 100 % et CRAP < 9 (`Makefile:129`)
  - `make mutation` — MSI 100 % (`Makefile:138`, `infection.json5`). Avec `MUTATION_DIFF_BASE=origin/main`, seules
    les lignes modifiées sont mutées, et un fichier neuf que git ne suit pas encore n'est pas muté. Sur un
    arbre non commité, la commande se lance sans base de diff. `MUTATION_THREADS=<n>` règle le nombre de processus
    (`Makefile:123`)
  - `make ci` — tout le gate (`Makefile:161`)
- Run locally: `make install && make up` (http://localhost:8080, `Makefile:63`), `make migrate` (`Makefile:56`) ; une
  commande Symfony se lance par `make console CMD="…"` (`Makefile:52`) ; `make generate-migration` crée une
  migration vide à écrire à la main (`Makefile:59`)
- CI: `.github/workflows/run-code-compliance-checks.yaml`, appelé sur pull request
  (`.github/workflows/on-pull-request.yaml`) et sur push sur `main` (`.github/workflows/on-push-on-main.yaml`) : les
  checks de `make ci`, avec `MUTATION_THREADS=4` (`run-code-compliance-checks.yaml:57`)
- Contribution rules:
  - branches : aucune convention écrite ; les branches existantes suivent `<type>/<sujet>` (`feat/keys`,
    `fix/mutation-timeout`), d'où `feat/clients`
  - commits : Conventional Commits, en anglais (`CONTRIBUTING.md:112-115`)
  - PR : titre du commit principal, corps en anglais en quatre sections `Why`, `What`, `Deployment`, `Tests`
    (`CONTRIBUTING.md:117-139`)
  - tests : attribut `#[Test]`, nom `it_should_…`, blocs `GIVEN` / `WHEN` / `THEN`, et pas de `GIVEN` sans mise en
    place (`CONTRIBUTING.md:23-27`) ; un cas d'usage se teste par son handler ; une classe du domaine n'a ses propres
    tests que pour une règle qui mérite d'être épinglée seule (`CONTRIBUTING.md:46-47`) ; un adaptateur
    `Infrastructure` se teste contre la vraie base ; `tests/` est le miroir de `src/` ; les doubles vivent dans
    `tests/TestDoubles/` ; données uniques par test (`CONTRIBUTING.md:83`)
  - nommage : `<Action>Command` / `<Action>Query` + `<Action>Handler`, suffixes `Interface`, `Exception`
    (`AGENTS.md:49`)
  - commentaires : aucun par défaut (`AGENTS.md:57`)
  - documents de la feature dans `doc/specs/<feature>/`, en français (`AGENTS.md:7`)
  - changelog : none found
- ADR: none found. Les choix d'architecture sont dans `doc/architecture/`.

## Existing code

- `src/Core/Domain/Keys/KeyStoreInterface.php:7-23` — le port du stockage des clés : `add`, `find`, `all`, et une
  opération par changement d'état. Modèle pour le port des clients.
- `src/Core/Domain/Keys/ServerKey.php:7-43` — une clé du serveur : objet `readonly`, instants en secondes Unix, état
  **déduit** de deux instants (`activatedAt`, `retiredAt`) sans champ d'état. Modèle pour le client et son état.
- `src/Core/Domain/Keys/KeySeal.php:25-30` — le seul code qui protège un secret aujourd'hui. Il est réversible
  (`open`, ligne 32) : il ne convient pas à un secret de client (D4). `KeySeal.php:15` montre l'usage de
  `#[\SensitiveParameter]` sur un secret.
- `src/Core/Domain/Jwt/Base64Url.php:9` — `Base64Url::encode(string $bytes)`, base64url sans remplissage. À
  réutiliser pour écrire le `client_id` et le secret.
- `src/Core/Domain/Jwt/RefusalReason.php:37-42` — la liste fermée des motifs de refus. Elle vit dans `Jwt` et
  contient déjà les motifs de `keys` (`key_not_found`, `invalid_configuration`). Aucun motif ne parle d'un client.
- `src/Infrastructure/Persistence/DbalKeyStore.php:21-33` — l'adaptateur DBAL de `keys` : SQL écrit à la main, une
  ligne lue vers un objet du domaine (`:124-135`), instants lus par `EXTRACT(EPOCH FROM …)::bigint` et écrits par
  `to_timestamp(?)` (`:23-28`, `:40-41`), tri déterministe (`:61`). Modèle pour l'adaptateur des clients.
- `migrations/Version20261214000000.php:21-65` — la seule migration : `CREATE TABLE signing_key`, contraintes
  `CHECK`, et un `COMMENT ON` par table et par colonne. Modèle pour la table des clients.
- `tests/Infrastructure/Persistence/SigningKeyTableTest.php:21` — un test échoue si une table ou une colonne n'a pas
  de commentaire. Il couvrira la nouvelle table.
- `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php:17` — la suite de contrat du port des clés, dont héritent
  `tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStoreTest.php` et
  `tests/Infrastructure/Persistence/DbalKeyStoreTest.php`. Modèle pour la suite du port des clients.
- `src/Core/Application/Keys/GenerateKeyHandler.php:25-46` — un cas d'usage de création : il tire la valeur, l'ajoute
  au stockage, journalise en `info` avec les valeurs dans le contexte, et rend l'identifiant.
  `RemoveKeyHandler.php:18-26` — un refus quand l'identifiant est inconnu, et un log `warning` pour un geste grave.
- `src/Core/Application/Keys/KeyRefusedException.php:7-15` — l'exception de refus des cas d'usage de `keys` : un
  motif et un message. `ListKeysHandler.php:23-41` et `ListedKey.php:7-14` — une liste rendue en objets de
  `Core/Application`, que la commande met en forme.
- `src/UserInterface/Cli/ConsoleProtocol.php:16-41` — les aides communes des commandes : `refuse` écrit
  `<motif>: <message>` sur la sortie d'erreur et rend un code d'échec, `refuseUsage` fait de même avec le motif
  `invalid_usage`, `filledArgument` et `option` lisent l'entrée. À réutiliser.
- `src/UserInterface/Cli/GenerateKeyConsoleCommand.php:16-46`, `ListKeysConsoleCommand.php:15-46`,
  `RemoveKeyConsoleCommand.php:16-46` — les commandes `app:keys:generate`, `app:keys:list` et `app:keys:remove` :
  une ligne par résultat, écrite en `OUTPUT_RAW`. Modèles pour les commandes des clients.
- `tests/UserInterface/Cli/KeyConsoleCommandsTest.php:16` — les tests des commandes de `keys`, dans un seul fichier.
  `tests/UserInterface/KeySecretsTest.php:55` — un test qui parcourt les logs et les sorties d'une rotation et
  échoue si une valeur secrète s'y trouve. Modèle pour prouver qu'un secret de client ne sort pas.
- `config/services.php:9-20` — les services sont chargés depuis `src/` avec l'autowiring. Les trois réglages de
  `keys` y sont liés à des variables d'environnement (`.env:37-42`). Cette feature n'ajoute aucun réglage.
- `config/packages/monolog.php:19` — en production, les logs vont sur la sortie standard. Les logs d'un handler s'y
  mêlent donc à la sortie de la commande qui l'appelle, ce que `keys` a accepté (`doc/specs/keys/spec.md:498-509`).
  Ici, la sortie de la commande contient un secret : le log du handler ne doit pas le contenir.
- `deptrac.yaml:63-66` — `Core/Domain` ne peut dépendre que de `Shared`, `Psr` et `Symfony\Component\Uid`.

## Open questions

Chacune se décide dans la spec. Quand une supposition est donnée, elle est de Claude, pas de Nicolas.

- **Q1. Quelle longueur pour le `client_id` ?** Le secret fait 32 octets, soit 43 caractères en base64url (D4).
  Supposition : le `client_id` fait 16 octets, soit 22 caractères. Il n'est pas secret et n'a besoin que d'être
  unique ; plus court, il ne se confond pas à l'œil avec un secret ou avec le `kid` d'une clé (43 caractères).
- **Q2. Où documenter les longueurs** (`OAUTH21-18-1.7.1-2`) ? Le dépôt n'a aucun document destiné à ceux qui
  développent un client. Supposition : une section du `README.md`.
- **Q3. Quels noms pour les deux valeurs de la méthode** (D7), dans le code, la base et la sortie des commandes ?
  `none` vient de la RFC 7591. La valeur « par secret » n'a pas de nom dans la RFC 7591, qui ne connaît que
  `client_secret_basic` et `client_secret_post`. `token-endpoint` peut avoir à la diviser en deux : la spec dit ce
  que deviendrait une ligne déjà enregistrée. Supposition : `client_secret` et `none`, les mêmes textes dans le
  code, dans la base et dans la sortie de la liste ; si `token-endpoint` divise la première valeur, une nouvelle
  migration réécrit les lignes.
- **Q4. Le nom d'un client** : est-il obligatoire, quels caractères et quelle longueur accepte-t-il, deux clients
  peuvent-ils porter le même ? Supposition : obligatoire et non vide, non unique, puisque le `client_id` identifie.
- **Q5. Comment l'opérateur choisit-il le type à l'enregistrement ?** Une option, deux commandes, un argument ?
  Et quels noms pour les commandes ? Supposition : le préfixe `app:clients:`, comme `app:keys:`.
- **Q6. Sous quelle forme la commande montre-t-elle le `client_id` et le secret ?** Les commandes de `keys` écrivent
  une ligne `<kid> <état>`. La spec fixe la forme, et dit ce que le handler journalise (au plus le `client_id`, le
  nom et la méthode, jamais le secret).
- **Q7. Comment l'état se garde-t-il ?** Supposition : un instant de désactivation, nul tant que le client est actif,
  comme `keys` déduit l'état de ses instants. Réactiver l'efface.
- **Q8. Que font les commandes dans les cas limites ?** Changer le secret d'un client public (supposition : refusé,
  `OAUTH21-18-8.1-1`), d'un client désactivé, d'un client inconnu ; désactiver un client déjà désactivé ; réactiver
  un client actif. Un client réactivé retrouve-t-il son secret ? Supposition : oui, la désactivation ne touche pas à
  l'empreinte.
- **Q9. Que répond l'opération de D8 ?** Un simple oui ou non, ou la raison du non (client inconnu, public,
  désactivé, secret faux) ? `token-endpoint` répondra la même erreur dans tous ces cas, mais voudra journaliser la
  vraie cause. La spec dit aussi qui cherche le client dans le stockage, puisqu'aucun handler ne le fait ici. Le
  critère de succès ne fixe que les cas et leur réponse, oui ou non ; les entrées et le type de la réponse sont à
  décider. Supposition : l'opération reçoit le client déjà lu dans le stockage, ou rien s'il est inconnu, et le
  secret présenté ; elle répond par un résultat typé qui porte la raison d'un non.
- **Q10. Que montre la liste ?** Les colonnes et leur ordre, le tri, la forme de la date, et si les clients
  désactivés y figurent. Supposition : tous les clients, triés par date de création puis par identifiant, comme
  `app:keys:list`.
- **Q11. Où vivent les motifs de refus des clients ?** Dans `RefusalReason`, qui est dans `Core/Domain/Jwt` et
  contient déjà ceux de `keys`, ou dans une liste propre aux clients.
- **Q12. Que fait l'ajout d'un `client_id` déjà pris ?** `keys` suppose que le cas ne se produit pas, parce que le
  `kid` est une empreinte (`doc/specs/keys/spec.md:530`). La spec dit si la même supposition vaut pour un
  identifiant aléatoire, et ce que la base garantit (`OAUTH21-18-2.2-1`).
