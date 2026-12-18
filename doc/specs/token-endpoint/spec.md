---
feature: token-endpoint
status: approved
state: in-progress
created: 2026-12-18
completed: none
brief: doc/specs/token-endpoint/brief.md
ticket: none
services: oauth-server
depends-on: doc/specs/clients/spec.md
---

# Spec — token-endpoint

Cette spec s'appuie sur celle de `clients` (`doc/specs/clients/spec.md`), approuvée, dont le code est sur la
branche d'où part cette feature : elle cite ce code tel qu'il est dans le dépôt. Un identifiant de cette autre
spec s'écrit toujours avec son préfixe : « `clients` DEC-17 ». Un identifiant sans préfixe est de cette spec.

« Le brouillon » désigne le brouillon OAuth 2.1, révision 18, du 11 décembre 2026
(`https://www.ietf.org/archive/id/draft-ietf-oauth-v2-1-18.txt`). Une exigence se cite par son identifiant :
`OAUTH21-18-3.2-5` (standard, révision, section, numéro) ou `RFC7617-2-1`. Le texte de chaque exigence citée est
recopié en section 4.1.

## 1. Intent

### 1.1 Problem

Le serveur sait enregistrer un client et dire si un secret présenté est le sien (`clients` CON-03), mais aucune
route ne reçoit de requête d'un client : `src/` n'a que `GET /ready` et `GET /.well-known/jwks.json`. Une
application enregistrée n'a donc aucune adresse où s'authentifier, et les features suivantes (`client_credentials`,
code d'autorisation, refresh tokens) n'ont rien où brancher leur grant. Recevoir cette requête demande ce que le
dépôt n'a pas : lire un formulaire sans perdre les répétitions (`$_POST` les perd), authentifier le client,
répondre une erreur au format d'OAuth sans confirmer à un inconnu qu'un client confidentiel existe, et limiter la
force brute.

### 1.2 Goal

`POST /token` reçoit un formulaire, authentifie un client confidentiel par son secret, présenté dans le corps ou
par HTTP Basic, identifie un client public par son seul `client_id`, puis refuse tout grant. Un client identifié reçoit `unsupported_grant_type` en `400` : ce refus est le succès de
la feature, il prouve que l'authentification a réussi. Un formulaire mal formé reçoit `invalid_request`, un client
qui n'est pas identifié `invalid_client`, sans que la réponse distingue un client inconnu d'un secret faux, et
dix échecs d'un même client depuis une même adresse, dans les cinq minutes qui suivent le premier, bloquent les
tentatives suivantes jusqu'à la fin de ces cinq minutes.

### 1.3 Non-goals

- Donner un jeton. Aucun grant n'est géré : ni `client_credentials`, ni code d'autorisation, ni refresh token. Les
  erreurs `unauthorized_client`, `invalid_scope` et `invalid_grant` attendent ces étapes.
- L'authentification par signature (`private_key_jwt`), et `client_secret_jwt`, qui obligerait à garder le secret
  lisible, contre `clients` DEC-04.
- Enregistrer un client pour l'une des deux façons de présenter un secret (`client_secret_basic`,
  `client_secret_post`) : DEC-02.
- Le réglage de l'identifiant de l'émetteur (`issuer`) : il arrive avec la première étape qui le lit.
- Les scopes et les droits des clients, les adresses de redirection, les en-têtes CORS (`OAUTH21-18-3.2-6`).
- Le membre `error_uri`, facultatif dans le brouillon.
- Mettre en place TLS, refuser une requête reçue en `http`, et déclarer des proxys de confiance : DEC-11.
- Une limite par adresse IP seule, une limite sur les requêtes réussies, et tout réglage du seuil ou de la fenêtre
  (DEC-08, DEC-09).
- Dire à un client bloqué qu'il l'est, par un statut `429` ou un en-tête `Retry-After` : DEC-10.
- Journaliser une authentification réussie : le grant le fera, à l'étape qui en gère un (DEC-12).
- Toute modification des classes existantes de `Core/Domain/Clients`, de la table `client` et des commandes
  `app:clients:*`. `Core/Domain/Clients` ne reçoit que le port du CON-04.
- L'enregistrement dynamique (RFC 7591, RFC 7592) et toute route d'administration.

## 2. Glossary

« Opérateur » garde le sens de `keys` (`doc/specs/keys/spec.md:74`), « refus » et « instant courant » celui de
`jwt`, que `keys` reprend (`doc/specs/keys/spec.md:48`), comme dans `clients` (`doc/specs/clients/spec.md:52-54`).
Un instant est une heure Unix en secondes entières. Les termes de la première partie du tableau viennent de
`clients` et gardent leur sens ; ceux de la seconde sont créés par cette feature.

| Term | Definition | Name in the code |
|---|---|---|
| client | Une application enregistrée auprès du serveur (`doc/specs/clients/spec.md:58`) | `src/Core/Domain/Clients/Client.php:10` |
| `client_id` | L'identifiant d'un client : 22 caractères pris dans `A-Z`, `a-z`, `0-9`, `-` et `_`. Il n'est pas secret | `src/Core/Domain/Clients/ClientId.php:9` |
| `client_id` bien formé | Une chaîne qui a la forme d'un `client_id`, qu'un client la porte ou non | `ClientId::isWellFormed`, `src/Core/Domain/Clients/ClientId.php:16` |
| client confidentiel, client public | Un client de méthode d'authentification `client_secret` ; un client de méthode `none`, qui n'a ni secret ni empreinte du secret | `src/Core/Domain/Clients/AuthenticationMethod.php:12-13` |
| actif, désactivé | Les deux états d'un client | `src/Core/Domain/Clients/ClientState.php:9-10` |
| secret | Les 43 caractères que le serveur a tirés pour un client confidentiel. Le `client_secret` du protocole | `src/Core/Domain/Clients/ClientSecret.php:9` |
| secret présenté | Une chaîne quelconque que quelqu'un donne comme étant le secret d'un client. Dans cette feature : la valeur de `client_secret` dans le corps, ou le mot de passe de l'en-tête Basic | `$presentedSecret`, `src/Core/Domain/Clients/ClientSecret.php:21` |
| vérifier un secret | Dire si un secret présenté est celui d'un client, par l'opération de `clients` CON-03 | `ClientSecret::verify`, `src/Core/Domain/Clients/ClientSecret.php:21` |
| stockage des clients | Le port qui garde les clients, son double en mémoire et son adaptateur PostgreSQL | `src/Core/Domain/Clients/ClientStoreInterface.php:7` |
| token endpoint | La route `POST /token` (CON-01) | new |
| paramètre | Un couple nom et valeur du corps de la requête, au format `application/x-www-form-urlencoded` | new |
| paramètre connu | L'un des sept paramètres de DEC-15. Tout autre paramètre est un paramètre inconnu | new |
| paramètre sans valeur | Un paramètre dont la valeur est la chaîne vide, avec ou sans signe `=` | new |
| en-tête Basic | Un en-tête `Authorization` dont le schéma est `Basic`, sans tenir compte de la casse | new |
| requête lue | Ce que la lecture tire d'une requête bien formée : la valeur de `grant_type`, le `client_id` présenté ou son absence, le secret présenté ou son absence, et si la requête porte un en-tête `Authorization` (CON-02) | new |
| `client_id` présenté | La valeur de `client_id` dans le corps, ou l'identifiant de l'en-tête Basic. Une chaîne quelconque, bien formée ou non | new |
| refus de lecture | Un refus décidé sur la requête seule, sans consulter le stockage des clients ni les compteurs d'échecs. Sa réponse dit quelle règle la requête viole (DEC-13) | new |
| authentifier un client | Décider, pour un `client_id` présenté, un secret présenté ou son absence et une adresse IP, si la requête vient du client désigné, par le cas d'usage du CON-03 | new |
| client identifié | Le résultat d'une authentification réussie (CON-03) : le `client_id` du client, et s'il est authentifié. Un client confidentiel identifié est authentifié : il a présenté son secret. Un client public identifié ne l'est pas : il n'a présenté que son `client_id` (DEC-06) | new |
| réponse commune | La réponse du cas 11 du CON-01, celle de tout échec d'authentification | new |
| échec d'authentification | Un refus décidé par le cas d'usage du CON-03. Sa réponse ne dit pas sa cause (DEC-13) | new |
| cause | Ce qui a fait échouer une authentification, écrit dans le log : l'une de `unknown_client`, `disabled_client`, `wrong_secret`, `missing_secret`, `unexpected_secret` et `throttled` (CON-03) | new |
| adresse IP | L'adresse de l'émetteur de la requête, telle que Symfony la rapporte sans proxy de confiance déclaré (DEC-11) | `Request::getClientIp()`, `vendor/symfony/http-foundation/Request.php:891` |
| couple | Un `client_id` bien formé et une adresse IP. La clé d'un compteur d'échecs (DEC-08) | new |
| compteur d'échecs | Pour un couple : le nombre d'échecs d'authentification depuis l'ouverture de sa fenêtre, et l'instant de cette ouverture (CON-04) | new |
| fenêtre | Les 300 secondes qui suivent le premier échec compté d'un couple (DEC-09). Un compteur d'échecs dont la fenêtre est finie est expiré | new |
| seuil | Dix échecs dans une fenêtre (DEC-09) | new |
| couple bloqué | Un couple dont le compteur d'échecs a atteint le seuil et n'est pas expiré | new |
| compteurs d'échecs (port) | Le port de `Core` qui dit si un couple est bloqué et note un échec (CON-04), son double en mémoire et son adaptateur PostgreSQL | new, sur le modèle de `src/Core/Domain/Clients/ClientStoreInterface.php:7` |
| erreur OAuth | La réponse d'erreur du token endpoint : un objet JSON avec les membres `error` et `error_description` (CON-01) | new |
| défi | L'en-tête de réponse `WWW-Authenticate: Basic` avec son `realm` (CON-01) | new |

## 3. Invariants

Une exigence citée entre crochets a son texte en section 4.1. « Répondre `invalid_request` », « répondre
`invalid_client` » et « répondre `unsupported_grant_type` » désignent l'erreur OAuth du CON-01 qui porte ce code.

Quand plusieurs des invariants INV-07 à INV-12 s'appliquent à une même requête, l'ordre des cas du CON-01 dit
lequel donne la réponse : le premier cas qui s'applique. Un client n'est identifié (INV-16, INV-20) que pour une
requête lue, donc qui ne tombe dans aucun des cas 1 à 10.

### 3.1 Business invariants

| Id | Rule | Verified by |
|---|---|---|
| INV-01 | Le token endpoint MUST répondre `405` avec l'en-tête `Allow: POST` à toute requête dont la méthode n'est pas `POST` [OAUTH21-18-3.2-2] | SC-22 |
| INV-02 | Les paramètres MUST être lus dans le corps brut de la requête, décodés selon le CON-02 [OAUTH21-18-3.2.2-1, OAUTH21-18-2.4.1-1] | SC-01, SC-14 |
| INV-03 | Le token endpoint MUST NEVER lire un paramètre dans l'URL de la requête [OAUTH21-18-2.4.1-2] | SC-11 |
| INV-04 | Un paramètre inconnu MUST être ignoré, répété ou non, quelle que soit sa valeur [OAUTH21-18-3.2-3] | SC-08, SC-13 |
| INV-05 | Le nom d'un paramètre MUST être comparé aux noms des paramètres connus octet par octet, casse comprise [OAUTH21-18-1.9-1] | SC-08, SC-10 |
| INV-06 | Un paramètre connu sans valeur, présent une seule fois, MUST être traité comme absent [OAUTH21-18-3.2-4] | SC-06, SC-09 |
| INV-07 | Une requête où le nom d'un paramètre connu apparaît plus d'une fois MUST recevoir `invalid_request`, sauf si un cas précédent du CON-01 s'applique [OAUTH21-18-3.2-5, OAUTH21-18-3.2.4-2] | SC-07 |
| INV-08 | Une requête sans `grant_type` MUST recevoir `invalid_request`, sauf si un cas précédent du CON-01 s'applique [OAUTH21-18-3.2.2-2, OAUTH21-18-3.2.4-2] | SC-06, SC-10 |
| INV-09 | Une requête dont le type de média de `Content-Type`, sans ses paramètres et sans tenir compte de la casse (DEC-17), n'est pas `application/x-www-form-urlencoded`, ou dont la valeur d'un paramètre connu n'est pas de l'UTF-8 valide, MUST recevoir `invalid_request`, sauf si un cas précédent du CON-01 s'applique [OAUTH21-18-3.2.2-1, OAUTH21-18-3.2.4-2] | SC-12, SC-13 |
| INV-10 | Le `client_id` présenté et le secret présenté d'un en-tête Basic MUST être les deux parties que sépare le premier `:` de la valeur décodée du base64, chacune décodée ensuite du format des formulaires [OAUTH21-18-2.4.1-3, RFC7617-2-2, RFC7617-2-3] | SC-02, SC-14, SC-15, SC-16 |
| INV-11 | Une requête qui porte un en-tête Basic et un `client_secret` dans le corps, ou un en-tête Basic et un `client_id` différent dans le corps, ou un `client_secret` dans le corps sans `client_id` ni en-tête Basic, MUST recevoir `invalid_request`, sauf si un cas précédent du CON-01 s'applique [OAUTH21-18-3.2.4-2] | SC-19 |
| INV-12 | Une requête dont l'en-tête `Authorization` n'est pas un en-tête Basic, ou est un en-tête Basic illisible (CON-02), ou qui ne présente ni `client_id` ni `client_secret`, MUST recevoir `invalid_client`, sauf si un cas précédent du CON-01 s'applique [OAUTH21-18-3.2.4-3] | SC-17, SC-18, SC-21, SC-33 |
| INV-13 | Un client confidentiel MUST NEVER être identifié sans que le secret présenté soit son secret [OAUTH21-18-2.2-2, OAUTH21-18-3.2.2-3] | SC-04, SC-05 |
| INV-14 | Un client public qui présente un secret MUST NEVER être identifié [OAUTH21-18-3.2.2-4] | SC-04, SC-05 |
| INV-15 | Un client désactivé MUST NEVER être identifié | SC-04, SC-05 |
| INV-16 | Un client confidentiel actif qui présente son secret, et un client public actif qui ne présente aucun secret, MUST être identifiés, le premier comme authentifié et le second comme non authentifié, si leur couple n'est pas bloqué | SC-01, SC-02, SC-03 |
| INV-17 | Un échec d'authentification MUST recevoir `invalid_client` [OAUTH21-18-3.2.4-3] | SC-04, SC-05 |
| INV-18 | Deux échecs d'authentification, quelles que soient leurs causes, MUST recevoir des réponses identiques en statut, en en-têtes (hors `Date`) et en corps, quand les deux requêtes portent un en-tête `Authorization` ou qu'aucune n'en porte | SC-04, SC-05, SC-24 |
| INV-19 | Une réponse `invalid_client` MUST être un `401` avec le défi quand la requête porte un en-tête `Authorization`, quel que soit son schéma (DEC-18), et un `400` sans en-tête `WWW-Authenticate` sinon [OAUTH21-18-3.2.4-4, RFC7617-2-1] | SC-04, SC-05, SC-17, SC-21 |
| INV-20 | Une requête d'un client identifié MUST recevoir `unsupported_grant_type`, quelle que soit la valeur de `grant_type` [OAUTH21-18-3.2.4-5] | SC-01, SC-02, SC-03 |
| INV-21 | Une requête dont le client n'est pas identifié MUST NEVER recevoir `unsupported_grant_type` (DEC-04) | SC-23 |
| INV-22 | Une erreur OAuth MUST être un objet JSON servi en `application/json`, avec les deux membres `error` et `error_description`, tous deux des chaînes, et un en-tête `Cache-Control` qui contient `no-store` ; son statut MUST être `400`, sauf le `401` de l'INV-19 [OAUTH21-18-3.2.4-1, OAUTH21-18-3.2.4-8, OAUTH21-18-C.3-1] | Tout scénario dont la réponse est une erreur OAuth (règle en tête de la section 7), dont SC-01, SC-04, SC-05, SC-06, SC-17 |
| INV-23 | Les valeurs de `error` et de `error_description` MUST être l'un des textes du CON-01, qui n'utilisent que les caractères `%x20-21`, `%x23-5B` et `%x5D-7E`, et MUST NEVER contenir une valeur reçue [OAUTH21-18-3.2.4-7] | SC-29, SC-36 |
| INV-24 | Une authentification dont le couple est bloqué MUST échouer, même si le secret présenté est le secret du client [OAUTH21-18-2.4.1-4] | SC-24 |
| INV-25 | Un échec d'authentification dont le `client_id` présenté est bien formé MUST compter pour son couple, quelle que soit sa cause sauf `throttled` | SC-24 |
| INV-26 | Un échec d'authentification dont le `client_id` présenté n'est pas bien formé MUST NEVER créer ni changer un compteur d'échecs | SC-27 |
| INV-27 | Une authentification réussie MUST NEVER créer ni changer un compteur d'échecs | SC-28 |
| INV-28 | Un couple MUST n'être plus bloqué dès que 300 secondes ont passé depuis l'ouverture de sa fenêtre, et son échec suivant MUST ouvrir une fenêtre nouvelle avec un compteur à un | SC-25 |
| INV-29 | Les échecs d'un couple MUST NEVER bloquer un autre couple, qu'il diffère par le `client_id` ou par l'adresse IP | SC-26 |
| INV-30 | Chaque échec d'authentification MUST écrire un seul log, de niveau `notice`, ou `warning` pour la cause `throttled`, dont le contexte porte `cause`, `client_id` et `ip_address` (CON-03) | SC-04, SC-24, SC-27 |
| INV-31 | Un secret présenté MUST NEVER apparaître dans un log, un message d'exception ou une réponse | SC-29 |
| INV-32 | Le token endpoint MUST NEVER refuser une requête parce que la valeur d'un paramètre dépasse une longueur : une valeur longue reçoit la réponse de sa valeur. La limite du corps entier, que posent PHP et le serveur HTTP, est hors de cette règle (DEC-20) [OAUTH21-18-1.7.1-1] | SC-27 |
| INV-46 | Une exception qui n'est pas l'exception d'erreur OAuth MUST NEVER être rendue au format du CON-01 : l'écouteur la laisse sans réponse (DEC-27) | SC-35 |
| INV-33 | Un refus de lecture et une authentification réussie MUST NEVER écrire de log d'échec d'authentification, et un refus de lecture MUST NEVER créer ni changer un compteur d'échecs | SC-30, SC-01 |

### 3.2 Technical invariants

| Id | Rule | Verified by |
|---|---|---|
| INV-40 | Le double en mémoire et l'adaptateur PostgreSQL des compteurs d'échecs MUST passer la même suite de contrat abstraite | SC-31 |
| INV-42 | L'adaptateur PostgreSQL MUST supprimer tous les compteurs d'échecs expirés, de tous les couples, chaque fois qu'il note un échec | SC-31 |
| INV-43 | Une classe de `UserInterface` MUST NEVER dépendre de `Core/Domain` | `make deptrac` |
| INV-44 | `openapi.yaml` MUST être celui que génèrent les attributs `OA\` du code, et être valide | `make openapi-check`, `make openapi-lint` |
| INV-45 | La table du CON-05 et chacune de ses colonnes MUST porter un commentaire, posé par la migration qui les crée. Sa langue, l'anglais, et sa forme sont des règles de relecture (`doc/modules/postgresql.md:14-28`) | SC-34 |

INV-41 est retiré (DEC-28) : son numéro reste libre.

## 4. Constraints

### 4.1 Stack and conventions

- **Hexagonal, contrôlé par Deptrac.** `UserInterface` n'atteint que `Core/Application`, jamais `Core/Domain` ;
  `Core/Application` n'atteint aucune bibliothèque hors `Psr` et `Symfony\Component\Uid` (`deptrac.yaml:63-66`).
  Le contrôleur ne peut donc pas appeler `ClientSecret::verify`, et le cas d'usage ne reçoit que des types natifs.
- **Aucune bibliothèque OAuth2, OpenID Connect, JWT, JWS, JWK ou JOSE**, et aucune partie de Symfony Security
  (`AGENTS.md`, section « Non-negotiable »). `symfony/security-bundle` n'est pas installé (`composer.json:6-26`).
- **Test d'abord, comportement seulement**, sans mock d'une classe de `src/`. Le double en mémoire d'un port et son
  adaptateur passent la même suite de contrat abstraite (`CONTRIBUTING.md`, section « Tests »). Un cas d'usage se
  teste par son handler ; un log dont l'app dépend se teste par son niveau et son contexte, jamais par son texte.
- **Gates jamais abaissés** : 100 % de couverture, CRAP < 9, 100 % de MSI, PHPStan `max` (`AGENTS.md`).
- **Nommage** : `<Action>Controller`, `<Action>Command` + `<Action>Handler`, suffixes `Interface` et `Exception`
  (`AGENTS.md`, section « Conventions »). Un handler de `clients` ne rend ni ne lève un type de `Core/Domain` : il
  lève `ClientRefusedException`, qui porte un motif en chaîne (`src/Core/Application/Clients/ClientRefusedException.php:9-16`).
  Les motifs sont dans la liste commune (`src/Core/Domain/Jwt/RefusalReason.php:43-48`).
- **Routes par attributs** `#[Route]` (`config/routes.php:7-11`), services chargés depuis `src/` avec autowiring et
  autoconfiguration (`config/services.php:9-20`) : un résolveur d'argument placé dans `src/` est enregistré sans
  configuration (`vendor/symfony/framework-bundle/DependencyInjection/FrameworkExtension.php:756`), et un écouteur
  l'est s'il porte l'attribut `#[AsEventListener]` (`FrameworkExtension.php:821`). Modèle de contrôleur : `src/UserInterface/Http/GetJwkSetController.php:13-61`.
  Le dépôt n'a aucun modèle pour une route `POST`, un résolveur d'argument, un écouteur d'exception ni une réponse
  d'erreur : cette feature les crée.
- **`openapi.yaml` est généré** depuis les attributs `OA\`, jamais édité à la main, et commité avec le changement
  qui le régénère. Les tags sont déclarés dans `config/packages/nelmio_api_doc.php:19-22`.
- **Le format d'erreur du brouillon prime, pour cette route, sur Problem Details** que prescrit
  `doc/modules/http-api.md:12-13` (DEC-25).
- **Logs** : un refus est un événement normal, jamais un `error` (`doc/logs.md:25-26`) ; les valeurs vont dans le
  contexte (`doc/logs.md:30`) ; le canal `app` sort en direct en production (`config/packages/monolog.php:10`).
- **Migration écrite à la main**, jamais modifiée une fois publiée, avec `COMMENT ON TABLE` et `COMMENT ON COLUMN`
  en anglais (`doc/modules/postgresql.md`). Modèle : `migrations/Version20261218000000.php`. Les deux migrations
  existantes ne se modifient pas.
- **Aucun identifiant de cette spec dans le code** : ni attribut de groupe de test, ni commentaire qui cite un
  invariant, un scénario ou une décision. Les données de test vivent sous `tests/`.
- **Configuration en PHP seulement**, aucun `container_name`, `name:` racine ni port hôte fixe dans les fichiers
  compose (`AGENTS.md`).

#### Texte des exigences citées

Recopié le 18 décembre 2026 du brouillon et de la RFC 7617 (`https://www.rfc-editor.org/rfc/rfc7617`). Le niveau
`définition` désigne une phrase sans mot-clé RFC 2119 dont on ne peut s'écarter sans faire autre chose que le
protocole.

| Identifiant | Texte | Niveau |
|---|---|---|
| `OAUTH21-18-1.5-1` | « Implementations MUST use a mechanism to provide communication authentication, integrity, and confidentiality, such as Transport Layer Security (TLS) [TLS], to protect the exchange of cleartext credentials and tokens either in the content or in header fields from eavesdropping » | MUST |
| `OAUTH21-18-1.5-2` | « OAuth protocol URLs (URLs exposed by the AS, RS, and client) MUST NOT use the http scheme, except for loopback interface redirect URIs of native apps » | MUST NOT |
| `OAUTH21-18-1.7.1-1` | « Implementations MUST NOT assume that a value they receive fits within a particular length. » | MUST NOT |
| `OAUTH21-18-1.9-1` | « Unless otherwise noted, all the protocol parameter names and values are case sensitive. » | définition |
| `OAUTH21-18-2.2-2` | « The client identifier is not a secret; it is exposed to the resource owner and MUST NOT be used alone for client authentication. » | MUST NOT |
| `OAUTH21-18-2.4.1-1` | « To support confidential clients in possession of a client secret, the authorization server MUST support the client including the client credentials in the request content using the following parameters: "client_id": REQUIRED. […] "client_secret": REQUIRED. » | MUST |
| `OAUTH21-18-2.4.1-2` | « The parameters can only be transmitted in the request content and MUST NOT be included in the target URI. » | MUST NOT |
| `OAUTH21-18-2.4.1-3` | « When using the HTTP Basic authentication scheme as defined in Section 2 of [RFC7617] to authenticate with the authorization server, the client identifier is encoded using the application/x-www-form-urlencoded encoding algorithm per Appendix B, and the encoded value is used as the username; the client secret is encoded using the same algorithm and used as the password. » | définition |
| `OAUTH21-18-2.4.1-4` | « Since the client secret authentication method involves a password, the authorization server MUST protect any endpoint utilizing it against brute-force attacks. » | MUST |
| `OAUTH21-18-3.2-1` | « The token endpoint URL MUST NOT include a fragment component, and MAY include a query string component » | MUST NOT |
| `OAUTH21-18-3.2-2` | « The client MUST use the HTTP POST method when making requests to the token endpoint. » | MUST |
| `OAUTH21-18-3.2-3` | « The authorization server MUST ignore unrecognized request parameters sent to the token endpoint. » | MUST |
| `OAUTH21-18-3.2-4` | « Parameters sent without a value MUST be treated as if they were omitted from the request. » | MUST |
| `OAUTH21-18-3.2-5` | « Request and response parameters defined by this specification MUST NOT be included more than once. » | MUST NOT |
| `OAUTH21-18-3.2-6` | « Authorization servers that support browser-based applications […] MUST ensure the token endpoint supports the necessary CORS [WHATWG.CORS] header fields to allow the responses to be visible to the application. » | MUST |
| `OAUTH21-18-3.2.2-1` | « The client makes a request to the token endpoint by sending the following parameters using the form-encoded serialization format per Appendix C.2 with a character encoding of UTF-8 in the HTTP request content ». Annexe B : « When parsing data from content using this media type, the names and values resulting from reversing the name/value encoding consequently need to be treated as octet sequences, to be decoded using the UTF-8 character encoding scheme. » | définition |
| `OAUTH21-18-3.2.2-2` | « "grant_type": REQUIRED. Identifier of the grant type the client uses with the particular token request. » | REQUIRED |
| `OAUTH21-18-3.2.2-3` | « The authorization server MUST: require client authentication for confidential clients (or clients with other authentication requirements) ». Aussi §3.2.1 : « Confidential clients MUST authenticate with the authorization server » | MUST |
| `OAUTH21-18-3.2.2-4` | « The authorization server MUST: […] authenticate the client if client authentication is included. » | MUST |
| `OAUTH21-18-3.2.4-1` | « The authorization server responds with a 400 (Bad Request) status code (unless specified otherwise) and includes the following parameters with the response: "error": REQUIRED. A single ASCII [USASCII] error code from the following » | REQUIRED |
| `OAUTH21-18-3.2.4-2` | « "invalid_request": The request is missing a required parameter, includes an unsupported parameter value (other than grant type), repeats a parameter, includes multiple credentials, utilizes more than one mechanism for authenticating the client, contains a code_verifier although no code_challenge was sent in the authorization request, or is otherwise malformed. » | définition |
| `OAUTH21-18-3.2.4-3` | « "invalid_client": Client authentication failed (e.g., unknown client, no client authentication included, or unsupported authentication method). The authorization server MAY return a 401 (Unauthorized) status code to indicate which HTTP authentication schemes are supported. » | définition |
| `OAUTH21-18-3.2.4-4` | « If the client attempted to authenticate via the Authorization request header field (Section 11.6.2 of [HTTP]), the authorization server MUST respond with a 401 (Unauthorized) status code and include the WWW-Authenticate response header field (Section 11.6.1 of [HTTP]) matching the authentication scheme used by the client. » | MUST |
| `OAUTH21-18-3.2.4-5` | « "unsupported_grant_type": The authorization grant type is not supported by the authorization server. » | définition |
| `OAUTH21-18-3.2.4-7` | « Values for the error parameter MUST NOT include characters outside the set %x20-21 / %x23-5B / %x5D-7E. » La même phrase vaut pour `error_description`. | MUST NOT |
| `OAUTH21-18-3.2.4-8` | « The parameters are included in the content of the HTTP response using the application/json media type as defined in Appendix C.3. » | définition |
| `OAUTH21-18-C.3-1` | « Omitted parameters and parameters with no value SHOULD be omitted from the object and not represented by a JSON null value, unless otherwise specified. » | SHOULD |
| `RFC7617-2-1` | « The authentication parameter 'realm' is REQUIRED » | REQUIRED |
| `RFC7617-2-2` | « Note that both scheme and parameter names are matched case-insensitively. » | définition |
| `RFC7617-2-3` | « the first colon in a user-pass string separates user-id and password from one another; text after the first colon is part of the password. » | définition |
| `RFC7617-2-4` | « The user-id and password MUST NOT contain any control characters » | MUST NOT |

Exigences visées par le brief et qu'aucun invariant ne cite, avec leur raison :

- `OAUTH21-18-1.5-1` et `OAUTH21-18-1.5-2` : écartées de la feature (DEC-11).
- `OAUTH21-18-3.2-1` : tenue par le CON-01, dont le chemin `/token` n'a pas de fragment. Un client HTTP n'envoie
  jamais le fragment d'une URL au serveur : aucun test ne peut en présenter un.
- `RFC7617-2-4` : vise le client. Un `client_id` et un secret émis par le serveur n'ont aucun caractère de contrôle
  (`README.md:86-97`), donc une valeur présentée qui en contient ne désigne aucun client et échoue par l'INV-13.

Un écart entre le résumé du brief et le texte : le brief résume `OAUTH21-18-3.2.4-2` par « paramètre répété », et
le texte dit « repeats a parameter » sans le limiter aux paramètres du brouillon. `OAUTH21-18-3.2-3` impose
d'ignorer un paramètre inconnu : cette spec lit donc « a parameter » comme « un paramètre connu » (INV-04, INV-07).

#### Comportements mesurés

Mesuré le 18 décembre 2026 dans l'image du projet (FrankenPHP 1.13.6, PHP 8.5.13, SAPI `frankenphp`), un cas par
ligne, par une requête `curl -X POST` vers un script servi depuis `public/`, qui n'est pas dans le dépôt :

```php
<?php
echo json_encode([
    'HTTP_AUTHORIZATION' => $_SERVER['HTTP_AUTHORIZATION'] ?? null,
    'PHP_AUTH_USER' => $_SERVER['PHP_AUTH_USER'] ?? null,
    'PHP_AUTH_PW' => $_SERVER['PHP_AUTH_PW'] ?? null,
    'input_length' => strlen(file_get_contents('php://input')),
]);
```

| En-tête ou corps envoyé | `HTTP_AUTHORIZATION` | `PHP_AUTH_USER`, `PHP_AUTH_PW` |
|---|---|---|
| `Authorization: Basic czZCaGRSa3F0Mzo3RmpmcDBaQnIxS3REUmJuZlZkbUl3` | l'en-tête tel quel | `s6BhdRkqt3`, `7Fjfp0ZBr1KtDRbnfVdmIw` |
| `Authorization: basic YWJjOmRlZg==` (schéma en minuscules) | tel quel | `abc`, `def` |
| `Authorization: Basic YWJjZGVm` (`abcdef`, sans `:`) | tel quel | absents |
| `Authorization: Basic %%%` | tel quel | absents |
| `Authorization: Basic YSUzQWI6cCtx` (`a%3Ab:p+q`) | tel quel | `a%3Ab`, `p+q` : PHP ne décode que le base64 |
| `Authorization: Basic YWJjOg==` (`abc:`) | tel quel | `abc`, absent |
| `Authorization: Bearer xyz` | tel quel | absents |
| Deux en-têtes, `Authorization: Basic YWJjOmRlZg==` et `Authorization: Basic eHl6OnV2dw==` | `Basic YWJjOmRlZg==, Basic eHl6OnV2dw==` | `abc`, non relevé |
| `Authorization;` envoyé par `curl` (valeur vide) | la chaîne vide | absents |
| `Authorization: Basic YWJjOmRlZg==` suivi de trois espaces | `Basic YWJjOmRlZg==`, sans les espaces | `abc`, non relevé |
| `Authorization: Basic`, une tabulation, `YWJjOmRlZg==` | tel quel, tabulation comprise | absents |
| Corps de 9 000 000 octets, `Content-Type: application/x-www-form-urlencoded` | — | `input_length` vaut 0 : au-delà de `post_max_size` (8 388 608 octets), le corps arrive vide |

- `Symfony\Component\HttpFoundation\ServerBag::getHeaders()` copie `HTTP_AUTHORIZATION` dans l'en-tête
  `AUTHORIZATION` (`vendor/symfony/http-foundation/ServerBag.php:29-31`) et le garde tel quel quand il existe
  (`ServerBag.php:84-86`). La lecture part donc de `$request->headers->get('Authorization')`, jamais de
  `PHP_AUTH_USER` ni de `PHP_AUTH_PW`, qui perdent les en-têtes illisibles.
- `Request::$request` est rempli depuis `$_POST`, qui perd les répétitions et change `client.id` en `client_id`
  (mesures du brief, `doc/specs/token-endpoint/brief.md:242-261`). Le corps brut se lit par
  `Request::getContent()` (`vendor/symfony/http-foundation/Request.php:1582`).
- `Request::getContentTypeFormat()` rend `form` pour `application/x-www-form-urlencoded` comme pour
  `multipart/form-data` (méthode : `vendor/symfony/http-foundation/Request.php:1472` ; table des formats :
  `Request.php:2104`) : il ne suffit pas à l'INV-09.
- Un en-tête `Cache-Control: no-store` posé sur une `Response` sort `no-store, private`
  (`vendor/symfony/http-foundation/ResponseHeaderBag.php:256-264`, lu dans le code, non mesuré).

### 4.2 Dependencies

- Allowed or to add: none. La feature n'utilise que ce qui est installé : `symfony/framework-bundle` 7.4,
  `doctrine/dbal` ^4.6, `doctrine/doctrine-migrations-bundle` ^4.0, `psr/clock`, `psr/log`,
  `nelmio/api-doc-bundle` (`composer.json:6-26`).
- Forbidden: `symfony/rate-limiter` et `symfony/lock` (DEC-07) ; `symfony/serializer` et `symfony/validator`
  (DEC-24) ; `symfony/security-bundle` ; toute bibliothèque OAuth2, OpenID Connect, JWT, JWS, JWK ou JOSE.

### 4.3 Decisions

Le dépôt ne tient pas d'ADR : aucun dossier ni fichier d'ADR n'y existe, les choix d'architecture sont dans
`doc/architecture/`. Chaque décision porte donc `ADR: none` et `Supersedes: none`.

Les décisions DEC-01 à DEC-15 ont été prises avec Nicolas le 18 décembre 2026, en réponse aux questions Q1 à Q12 du
brief.

#### DEC-01 — Un secret se présente dans le corps ou par HTTP Basic
- Choice: le token endpoint accepte `client_id` et `client_secret` dans le corps (`client_secret_post`), que le
  brouillon impose, et le schéma HTTP Basic (`client_secret_basic`), qu'il permet (§2.4.1, MAY).
- Rejected alternatives: le corps seulement.
- Reason: Basic est la méthode par défaut de la RFC 7591, et beaucoup de clients existants l'utilisent. Sans lui,
  un client qui envoie quand même l'en-tête devrait recevoir un `401` avec un défi (`OAUTH21-18-3.2.4-4`), donc
  l'annonce d'un schéma que le serveur ne gérerait pas.
- ADR: none
- Supersedes: none

#### DEC-02 — La méthode `client_secret` du registre ne se divise pas
- Choice: un client de méthode `client_secret` présente son secret par le corps ou par Basic, à son choix, requête
  par requête. `AuthenticationMethod` et la table `client` ne changent pas. Une « méthode non gérée »
  (`OAUTH21-18-3.2.4-3`) est un en-tête `Authorization` d'un autre schéma que Basic.
- Rejected alternatives: diviser en `client_secret_basic` et `client_secret_post`, un client étant enregistré pour
  l'une des deux (`clients` DEC-11 décrit la migration que cela demanderait).
- Reason: les deux façons prouvent la même chose, la connaissance du secret. Les séparer demande une migration, un
  changement de `app:clients:register` et un refus de plus, sans rien protéger.
- ADR: none
- Supersedes: none

#### DEC-03 — L'adresse est `POST /token`
- Choice: `/token`, sans préfixe.
- Rejected alternatives: `/oauth/token`.
- Reason: c'est l'adresse des exemples du brouillon (§2.4.1, §3.2.2), et la seule autre route du protocole,
  `/.well-known/jwks.json`, n'a pas de préfixe non plus (`src/UserInterface/Http/GetJwkSetController.php:19`).
- ADR: none
- Supersedes: none

#### DEC-04 — Les refus se décident dans l'ordre : forme, blocage, client, grant
- Choice: la requête est d'abord lue (`invalid_request`, ou `invalid_client` pour un en-tête `Authorization`
  illisible ou d'un autre schéma), puis le blocage de la force brute est consulté, puis le client est cherché et son
  secret présenté vérifié (`invalid_client`), puis le grant est refusé (`unsupported_grant_type`).
- Rejected alternatives: refuser le grant avant d'authentifier le client.
- Reason: celui qui ne présente aucun `client_id` identifiable n'apprend pas quels grants sont gérés. L'autre ordre évite une lecture en base, mais dans
  cette feature tout le monde recevrait `unsupported_grant_type` : l'authentification ne s'observerait jamais de
  l'extérieur. Le blocage passe avant la lecture du client pour qu'une tentative bloquée ne coûte ni lecture ni
  comparaison.
- ADR: none
- Supersedes: none

#### DEC-05 — `invalid_client` répond `401` si la requête porte un en-tête `Authorization`, `400` sinon
- Choice: avec un en-tête `Authorization`, quel que soit son schéma, la réponse est un `401` avec un défi
  `WWW-Authenticate: Basic` qui contient un `realm`. Sans cet en-tête, c'est un `400`, sans défi.
- Rejected alternatives: `401` partout.
- Reason: c'est la lecture la plus directe du §3.2.4. HTTP impose un défi avec tout `401` : un client qui a
  présenté son secret dans le corps recevrait un défi Basic, qui l'induit en erreur.
- ADR: none
- Supersedes: none

#### DEC-06 — Un client public est reconnu par son `client_id`
- Choice: un client public actif qui présente son `client_id` sans secret est identifié, puis reçoit
  `unsupported_grant_type` comme un client confidentiel. S'il présente un secret, par le corps ou par Basic, il
  reçoit `invalid_client`. Désactivé, il reçoit `invalid_client`.
- Rejected alternatives: refuser tout client public par `invalid_client` jusqu'au code d'autorisation.
- Reason: le brouillon n'exige pas de preuve d'un client public (§3.2.2 : `client_id` sert à « identification of
  public clients »), et les deux types de clients passent ainsi par le même chemin, que le code d'autorisation
  réutilisera. `OAUTH21-18-2.2-2` reste tenu : un client public est identifié, pas authentifié au sens du §2.2, et
  le champ `authenticated` du CON-03, faux pour lui, le dit au grant, qui n'accordera à un client public rien de ce qui demande une
  authentification. Conséquence acceptée : un `client_id` seul reçoit `unsupported_grant_type` s'il est celui d'un
  client public actif et `invalid_client` sinon, ce qui dit à un inconnu qu'un client public existe. Le
  `client_id` n'est pas secret. Un client public ne s'identifie que par le paramètre `client_id` du corps : un
  en-tête Basic sans mot de passe est illisible (DEC-19). Un secret présenté est vérifié (`OAUTH21-18-3.2.2-4`), et
  celui d'un client sans secret ne peut pas être le bon.
- ADR: none
- Supersedes: none

#### DEC-07 — La limite de la force brute se décide dans le cas d'usage, par un port, sur une table PostgreSQL
- Choice: le cas d'usage d'authentification consulte un port de `Core` avant de chercher le client, et y note
  chaque échec. L'adaptateur est écrit à la main sur Doctrine DBAL : une table, une migration, un incrément
  atomique en SQL. L'instant courant lui est passé en argument, comme à `DbalClientStore`
  (`src/Infrastructure/Persistence/DbalClientStore.php:76`).
- Rejected alternatives: le même port avec un adaptateur qui enveloppe `symfony/rate-limiter` ;
  `symfony/rate-limiter` appelé par le contrôleur, sans port.
- Reason: toute route future qui authentifie un client (introspection, révocation) sera protégée sans rien
  refaire, et la cause du refus se journalise à un seul endroit. `symfony/rate-limiter` 7.4 lit l'heure par
  `microtime(true)` (`Policy/FixedWindowLimiter.php:69`, `Policy/Window.php:34`, lus le 18 décembre 2026 à
  `https://raw.githubusercontent.com/symfony/symfony/7.4/src/Symfony/Component/RateLimiter/` : le paquet n'est pas
  dans `vendor/`), sans horloge injectable : la fin de la fenêtre ne se teste pas sans
  attendre, et le double en mémoire et l'adaptateur ne pourraient pas passer la même suite de contrat. Son
  stockage par défaut, le cache sur fichiers, est propre à chaque conteneur.
- ADR: none
- Supersedes: none

#### DEC-08 — Les échecs se comptent par couple `client_id` et adresse IP, quelle que soit leur cause sauf `throttled`
- Choice: un échec d'authentification, sauf celui de cause `throttled`, compte pour le couple formé du `client_id`
  présenté et de l'adresse IP de la requête, que le client soit inconnu, désactivé, que le secret soit faux, absent
  ou inattendu. Un `client_id` qui n'a pas la forme d'un `client_id` (`clients` INV-02) n'est pas compté. Un succès
  ne remet pas le compteur à zéro. Les compteurs expirés sont supprimés à l'écriture d'un échec.
- Rejected alternatives: l'adresse IP seule ; le `client_id` seul ; ne compter que les secrets faux d'un client qui
  existe ; remettre le compteur à zéro au succès.
- Reason: le `client_id` est public : compter sur lui seul permettrait à n'importe qui de couper un client.
  L'adresse seule pénalise tous les clients qui la partagent. Compter toutes les causes fait qu'un blocage ne
  révèle pas qu'un client existe. Un `client_id` mal formé ne désigne aucun client, et sa forme est publique
  (`README.md:86-97`) : le compter laisserait un inconnu écrire des clés de longueur quelconque. Sans remise à
  zéro, le chemin du succès n'écrit rien. Limite acceptée : derrière un proxy qui n'est pas déclaré, toutes les
  requêtes ont la même adresse, et le couple revient au `client_id` seul (DEC-11). Il en va de même des requêtes
  dont Symfony ne rapporte aucune adresse : leur adresse est la chaîne vide (CON-03), qui forme un couple comme
  une autre.
- ADR: none
- Supersedes: none

#### DEC-09 — Dix échecs en cinq minutes, fixés dans le code
- Choice: fenêtre fixe de 300 secondes, ouverte par le premier échec d'un couple. Au dixième échec dans la
  fenêtre, toute tentative du couple est refusée jusqu'à la fin de la fenêtre, même avec le bon secret. Les deux
  valeurs sont des constantes.
- Rejected alternatives: deux variables d'environnement, comme `KEY_ANNOUNCEMENT_DELAY`
  (`config/services.php:14`) ; cinq échecs en quinze minutes ; une fenêtre glissante, qui demande de garder
  l'instant de chaque échec.
- Limite acceptée : la fenêtre est fixe. Neuf échecs juste avant sa fin et neuf juste après ne bloquent pas : un
  couple peut atteindre dix-huit échecs en un peu plus de 300 secondes sans blocage.
- Reason: avec un secret de 256 bits, le seuil exact ne change pas la sécurité : il borne le bruit. Deux réglages
  demandent leur contrôle et leurs tests, pour une valeur que personne n'a encore eu besoin de changer.
- ADR: none
- Supersedes: none

#### DEC-10 — Une tentative bloquée reçoit la même réponse `invalid_client` qu'un échec
- Choice: `400` ou `401` selon DEC-05, même corps, mêmes en-têtes. Ni statut `429`, ni `Retry-After`. Seul le log
  dit que la tentative était bloquée (DEC-12).
- Rejected alternatives: `429` avec `Retry-After` et un corps vide ; `429` avec un corps au format d'OAuth et un
  code hors de la liste du brouillon.
- Reason: aucun écart au brouillon, dont la liste des codes `error` est fermée (§3.2.4) et n'a pas de code pour ce
  refus ; `invalid_client` avec un en-tête `Authorization` impose un `401` (`OAUTH21-18-3.2.4-4`), donc ne peut pas
  voyager dans un `429`. Conséquence acceptée : un client légitime dont le couple est bloqué, et qui présente enfin le bon secret, reçoit
  `invalid_client` jusqu'à la fin de la fenêtre, sans explication dans la réponse. La durée de la réponse n'est
  pas égalisée, comme l'a décidé `clients` DEC-17 pour la vérification : elle peut distinguer un couple bloqué, un
  client inconnu et un secret faux. Aucun calcul factice n'est ajouté.
- ADR: none
- Supersedes: none

#### DEC-11 — TLS et le schéma de l'URL sont laissés au déploiement
- Choice: la route ne contrôle pas le schéma de la requête. `OAUTH21-18-1.5-1` et `OAUTH21-18-1.5-2` sont écartées
  de cette feature : TLS se termine devant l'application, hors du projet. La feature ne refuse aucune requête
  selon son schéma. « `http` n'est admis que pour `localhost` » est une règle de déploiement, sans code ni test
  ici. L'adresse IP d'une requête est celle que Symfony rapporte, sans
  proxy de confiance déclaré.
- Rejected alternatives: répondre `invalid_request` à une requête reçue en `http` dont l'hôte n'est pas
  `localhost`.
- Reason: refuser ne protège rien, le secret a déjà voyagé en clair quand le refus part. Derrière un proxy qui
  termine TLS, l'application voit `http` tant qu'aucun proxy de confiance n'est déclaré. Ils se déclarent par la
  variable d'environnement `SYMFONY_TRUSTED_PROXIES`, que Symfony lit par défaut (`config/reference.php:140`) et
  que le dépôt ne règle pas ; cette feature n'y change rien.
- ADR: none
- Supersedes: none

#### DEC-12 — Un échec d'authentification se journalise en `notice`, un blocage en `warning`, sur le canal `app`
- Choice: le cas d'usage écrit un log par échec d'authentification. Niveau `notice`, ou `warning` quand la tentative est
  refusée parce que le seuil est atteint. Contexte : la cause, le `client_id` présenté s'il a la forme d'un
  `client_id` et `null` sinon, et l'adresse IP. Jamais le secret. Une authentification réussie n'est pas
  journalisée. Un refus de lecture n'est pas journalisé : sa réponse dit sa cause (DEC-13).
- Rejected alternatives: tout en `info` ; ne pas journaliser l'adresse IP.
- Reason: un échec d'authentification est un événement normal, jamais un `error` (`doc/logs.md:25-26`), et le canal `app` sort en
  direct en production (`config/packages/monolog.php:10`, `doc/modules/security.md:9-10`). Un `client_id` présenté
  est une chaîne quelconque venue d'un inconnu. L'adresse IP est une donnée personnelle, gardée pour que
  l'opérateur identifie la source d'une attaque.
- ADR: none
- Supersedes: none

#### DEC-13 — `error_description` dit la cause quand elle ne révèle rien, et toute réponse porte `no-store`
- Choice: un refus de lecture a un texte propre à sa cause. Un échec d'authentification a un seul texte,
  `Client authentication failed.`. Les textes sont fixes, en anglais, et ne
  recopient aucune valeur reçue. Toute erreur OAuth porte un en-tête `Cache-Control` qui contient `no-store`.
- Rejected alternatives: un texte par code d'erreur ; aucun membre `error_description`.
- Reason: le développeur d'un client sait lequel de ses paramètres est en cause, et la réponse d'un échec
  d'authentification ne dit pas si un client confidentiel existe ; un client public actif se révèle (DEC-06). L'exemple d'erreur du brouillon porte `Cache-Control: no-store` (§3.2.4).
- ADR: none
- Supersedes: none

#### DEC-14 — Un résolveur d'argument lit la requête, un écouteur d'exception rend les erreurs
- Choice: un `ValueResolverInterface` construit l'objet de requête à partir de `Request::getContent()` et de
  l'en-tête `Authorization`, et lève une exception d'erreur OAuth si la forme est fausse. Un écouteur
  `kernel.exception` rend cette exception, et elle seule, au format du §3.2.4. Le contrôleur appelle le cas
  d'usage. Dans cette feature, toute réponse du token endpoint passe par cette exception, y compris celle d'un
  client identifié (cas 12 du CON-01).
- Rejected alternatives: tout dans le contrôleur, qui appelle un lecteur de formulaire et construit chaque réponse
  d'erreur, par lui-même ou par un rendu partagé : chaque route suivante devrait refaire ces deux appels.
- Reason: le brief retient les mécanismes de Symfony là où ils tiennent les règles du brouillon (sa décision D1).
  Les routes d'introspection et de révocation, qui ont la même authentification et le même format d'erreur,
  réutiliseront les deux.
- ADR: none
- Supersedes: none

#### DEC-15 — La lecture du formulaire connaît les sept paramètres du brouillon
- Choice: `grant_type`, `client_id`, `client_secret`, `code`, `code_verifier`, `refresh_token` et `scope`
  (brouillon §3.2.2, §2.4.1, §4.1.3, §4.2.1, §4.3.1). La répétition de l'un d'eux reçoit `invalid_request`. Tout
  autre paramètre est ignoré, répété ou non. La feature ne lit la valeur que des trois premiers.
- Rejected alternatives: les trois paramètres que la feature lit.
- Reason: `OAUTH21-18-3.2-5` vise les paramètres définis par le brouillon, pas ceux qu'un grant lit. Avec trois,
  `scope=a&scope=b` serait accepté aujourd'hui et refusé à l'étape qui lira `scope` : la réponse à une même requête
  changerait d'une étape à l'autre.
- ADR: none
- Supersedes: none

Les décisions DEC-16 à DEC-28 ont été retenues par Claude, à la rédaction ou en revue, et acceptées par Nicolas. DEC-16 à DEC-20 répondent à la question
Q11 du brief, DEC-22 à sa question Q13 ; DEC-23 et DEC-24 reprennent ses décisions D1 et D2.

#### DEC-16 — Une répétition se compte sur les noms, avant la règle du paramètre sans valeur
- Choice: `grant_type=&grant_type=a` reçoit `invalid_request`, bien que la première occurrence soit sans valeur.
- Rejected alternatives: écarter d'abord les paramètres sans valeur, puis compter ; la requête serait acceptée.
- Reason: `OAUTH21-18-3.2-5` interdit d'inclure un paramètre plus d'une fois, avec ou sans valeur. La règle existe
  parce que deux lecteurs d'une même requête peuvent en garder deux valeurs différentes, et c'est le cas ici : l'un
  lit le vide, l'autre `a`.
- ADR: none
- Supersedes: none

#### DEC-17 — Un type de contenu faux et une valeur qui n'est pas de l'UTF-8 reçoivent `invalid_request` ; une autre méthode reçoit le `405` de Symfony
- Choice: le type de média de `Content-Type` est ce qui précède le premier `;`, sans ses espaces ni tabulations
  de début et de fin. Il se compare à `application/x-www-form-urlencoded` sans tenir compte de la casse, et ses
  paramètres (`; charset=…`) sont ignorés ; tout autre type, ou l'absence de l'en-tête, reçoit
  `invalid_request`. Seules les valeurs des paramètres connus sont contrôlées en UTF-8. Une méthode autre que
  `POST` reçoit la réponse `405` que le routeur de Symfony produit, sans corps au format d'OAuth.
- Rejected alternatives: `415` pour le type de contenu ; contrôler aussi l'UTF-8 des paramètres inconnus ; rendre
  le `405` au format d'OAuth.
- Reason: ces deux cas sont « otherwise malformed » (`OAUTH21-18-3.2.4-2`), et un paramètre inconnu est ignoré tout
  entier (`OAUTH21-18-3.2-3`). Le brouillon n'a aucun code `error` pour une méthode fausse : c'est un refus HTTP.
- ADR: none
- Supersedes: none

#### DEC-18 — Tout défaut de l'en-tête `Authorization` reçoit `invalid_client` en `401`
- Choice: un en-tête `Authorization` d'un autre schéma que Basic, ou un en-tête Basic illisible (CON-02), reçoit
  `invalid_client`, `401`, avec le défi et un texte propre.
- Rejected alternatives: `invalid_request` en `400` pour un en-tête Basic illisible ; pour un autre schéma, un
  défi de ce schéma (`WWW-Authenticate: Bearer`), ou un `401` sans défi.
- Reason: le client a tenté de s'authentifier par l'en-tête, et `OAUTH21-18-3.2.4-4` impose alors le `401` et le
  défi. Un autre schéma est le cas « unsupported authentication method » de `OAUTH21-18-3.2.4-3`. Pour lui, le
  défi ne peut pas « correspondre au schéma utilisé » : le serveur n'émet pas le défi d'un schéma qu'il ne gère
  pas, et HTTP impose un défi avec tout `401`. Le défi Basic fait ce que `OAUTH21-18-3.2.4-3` donne pour rôle au
  `401` : « indicate which HTTP authentication schemes are supported ». Ces refus ne
  dépendent pas du registre des clients : leur texte dit leur cause sans rien révéler.
- ADR: none
- Supersedes: none

#### DEC-19 — Une requête présente un seul `client_id` et au plus un secret
- Choice: avec un en-tête Basic, un `client_secret` dans le corps reçoit `invalid_request`, comme un `client_id`
  du corps qui diffère de celui de l'en-tête ; un `client_id` du corps égal à celui de l'en-tête est accepté. Sans
  en-tête Basic, un `client_secret` sans `client_id` reçoit `invalid_request`. Une requête qui ne présente aucun
  `client_id` reçoit `invalid_client` en `400`, par un refus de lecture qui a son texte propre. Un en-tête Basic
  dont le mot de passe est vide est illisible, même pour un client public.
- Rejected alternatives: ignorer le `client_id` du corps quand un en-tête Basic est là ; faire décider l'absence de
  `client_id` par le cas d'usage, avec le texte commun ; lire un mot de passe vide comme l'absence de secret.
- Reason: deux identifiants différents demandent de choisir lequel compte, ce que `OAUTH21-18-3.2.4-2` refuse.
  `client_id` accompagne toujours `client_secret` (`OAUTH21-18-2.4.1-1`, REQUIRED). L'absence de tout `client_id`
  est le cas « no client authentication included » de `OAUTH21-18-3.2.4-3` ; elle se lit sur la requête seule et
  ne dit rien du registre. Un en-tête Basic est une tentative d'authentification : sans mot de passe, elle est
  incomplète, et un client public n'en a pas besoin (DEC-06).
- ADR: none
- Supersedes: none

#### DEC-20 — L'application ne borne aucune longueur
- Choice: ni le corps, ni une valeur n'ont de limite propre à la feature. Les limites du serveur HTTP et de PHP
  restent : un corps de plus de `post_max_size` arrive vide (section 4.1) et reçoit donc `invalid_request`, faute
  de `grant_type`.
- Rejected alternatives: une limite sur le corps, avec un refus propre.
- Reason: `OAUTH21-18-1.7.1-1` interdit de supposer une longueur. Rien de ce que la feature garde ne grandit avec
  une valeur reçue : un secret présenté est haché, et seul un `client_id` bien formé est écrit dans un compteur
  d'échecs ou dans un log (DEC-08, DEC-12).
- ADR: none
- Supersedes: none

#### DEC-21 — Le `realm` du défi est `clients`
- Choice: `WWW-Authenticate: Basic realm="clients"`.
- Rejected alternatives: `token` ; le nom du serveur.
- Reason: un `realm` désigne l'espace où les mêmes identifiants valent (RFC 7617 §2). Ce sont ceux des clients,
  que les routes d'introspection et de révocation accepteront aussi.
- ADR: none
- Supersedes: none

#### DEC-22 — Le cas d'usage rend un client identifié, ou lève `ClientRefusedException` avec un seul motif
- Choice: le CON-03. Le résultat porte le `client_id` et si le client est authentifié, en types natifs. Tout
  échec lève `ClientRefusedException` avec le motif `client_authentication_failed`, ajouté à la liste commune
  `RefusalReason` : cette spec allonge d'un motif la liste fermée de `clients` CON-04
  (`doc/specs/clients/spec.md:577-598`), dont toutes les lignes restent vraies. La cause n'est ni dans l'exception ni dans son message : elle n'est que dans le log. Les six
  causes forment une liste propre à `Core/Application`.
- Rejected alternatives: un motif par cause dans `RefusalReason` ; rendre un résultat qui porte l'échec, sans
  exception ; rendre le `Client` du domaine.
- Reason: c'est la convention des handlers de `clients` (section 4.1). Si l'exception portait la cause,
  `UserInterface` pourrait la mettre dans la réponse ; sans elle, l'INV-18 tient par construction. Deptrac
  interdit à `UserInterface` de recevoir un type de `Core/Domain`.
- ADR: none
- Supersedes: none

#### DEC-23 — La requête se lit dans `UserInterface/Http`
- Choice: la lecture du corps et le décodage de l'en-tête `Authorization` vivent dans `UserInterface/Http`. C'est
  la décision D1 du brief, prise par Nicolas le 18 décembre 2026.
- Rejected alternatives: les mettre dans `Core`, le contrôleur passant le corps et l'en-tête bruts.
- Reason: Nicolas préfère s'appuyer sur les mécanismes de Symfony. Conséquence acceptée : ces règles se testent
  avec un objet `Request`.
- ADR: none
- Supersedes: none

#### DEC-24 — `#[MapRequestPayload]` n'est pas utilisé
- Choice: le formulaire se lit depuis le corps brut. C'est la décision D2 du brief.
- Rejected alternatives: `#[MapRequestPayload]` sur un DTO, que prescrit `doc/modules/http-api.md:10-11`.
- Reason: pour un formulaire il lit `$request->request->all()`, et ne se replie sur `getContent()` que si ce
  tableau est vide
  (`vendor/symfony/http-kernel/Controller/ArgumentResolver/RequestPayloadValueResolver.php:214`) : il lit donc
  `$_POST`, qui a déjà perdu les répétitions. Il demande `symfony/serializer`, qui n'est pas installé, et rend ses erreurs
  en `422` au format de Symfony.
- ADR: none
- Supersedes: none

#### DEC-25 — Le format d'erreur du brouillon prime sur Problem Details, pour cette route
- Choice: les erreurs du token endpoint sont des erreurs OAuth (CON-01), en `application/json`.
- Rejected alternatives: Problem Details (RFC 9457, `application/problem+json`), que prescrit
  `doc/modules/http-api.md:12-13` pour les erreurs d'une API.
- Reason: `OAUTH21-18-3.2.4-1` et `OAUTH21-18-3.2.4-8` fixent le format. Un client OAuth lit le membre `error`.
  `doc/modules/http-api.md` ne change pas : DEC-24, pour ses lignes 10-11, et cette décision, pour ses lignes
  12-13, sont ses deux exceptions.
- ADR: none
- Supersedes: none

#### DEC-26 — La table des compteurs d'échecs n'a pas de clé étrangère vers `client`
- Choice: le CON-05. `client_id` y est un texte de la forme d'un `client_id`, sans référence à la table `client`.
  L'adresse IP est un texte.
- Rejected alternatives: une clé étrangère vers `client.client_id` ; le type `inet` pour l'adresse.
- Reason: un échec compte aussi pour un `client_id` bien formé qu'aucun client ne porte (DEC-08). L'adresse est la
  chaîne que Symfony rapporte, comparée telle quelle.
- ADR: none
- Supersedes: none

#### DEC-27 — Une erreur inattendue garde la réponse `500` de Symfony
- Choice: l'écouteur ne rend que l'exception d'erreur OAuth. Toute autre exception (base indisponible, défaut du
  code) suit le traitement par défaut de Symfony.
- Rejected alternatives: rendre toute exception de la route au format d'OAuth.
- Reason: la liste des codes du §3.2.4 n'a pas de code pour une panne du serveur, et aucun autre code ne décrit
  ce cas.
- ADR: none
- Supersedes: none

#### DEC-28 — L'incrément atomique est une règle de conception, que cette feature ne teste pas à deux connexions
- Choice: la première instruction de `recordFailure` (CON-05) est atomique, pour que deux échecs simultanés d'un
  couple comptent pour deux. Aucun invariant ni scénario ne le vérifie : INV-41 et SC-32 sont retirés.
- Rejected alternatives: un scénario à deux connexions, dans un groupe `database-commit` lancé par une
  configuration PHPUnit sans annulation de transaction (`doc/modules/postgresql.md:83-89`), ou avec l'attribut
  `#[SkipDatabaseRollback]` de `dama/doctrine-test-bundle`.
- Reason: chaque test tourne dans une transaction annulée (`phpunit.dist.xml:43-45`), où deux connexions ne
  peuvent pas valider l'une avant l'autre. Le dépôt n'a pas de seconde configuration PHPUnit, et `keys` a reporté
  le même test à l'étape des refresh tokens (`doc/specs/keys/spec.md:464-470`), où un rejeu concurrent le rend
  nécessaire. Un échec perdu sous concurrence retarde le blocage d'un essai : c'est le risque déjà accepté en
  section 8.1.
- ADR: none
- Supersedes: none

## 5. Contracts

### 5.1 Synchronous APIs

#### CON-01 — `POST /token`

Route publique, version 1, sans version dans l'URL. Chemin : `/token`. Méthode : `POST` seulement (INV-01).

**Requête.** En-tête `Content-Type: application/x-www-form-urlencoded`. En-tête `Authorization: Basic …`
facultatif. Corps : les paramètres, lus selon le CON-02.

| Paramètre | Type | Présence |
|---|---|---|
| `grant_type` | chaîne non vide | obligatoire |
| `client_id` | chaîne non vide | obligatoire sans en-tête Basic |
| `client_secret` | chaîne non vide | facultatif ; interdit avec un en-tête Basic |
| `code`, `code_verifier`, `refresh_token`, `scope` | chaîne | connus, jamais lus : seule leur répétition compte |

**Réponse.** Toujours une erreur OAuth dans cette feature :

- statut `400`, ou `401` (INV-19) ;
- `Content-Type: application/json` ;
- `Cache-Control` qui contient `no-store` ;
- `WWW-Authenticate: Basic realm="clients"` avec le statut `401` seulement ;
- corps : `{"error":"<code>","error_description":"<texte>"}`, les deux membres toujours présents, aucun autre
  membre.

Les cas, dans l'ordre où ils se décident : le premier qui s'applique donne la réponse. Les lignes 1 à 10 sont les
refus de lecture.

| # | Cas | `error` | Statut | `error_description` |
|---|---|---|---|---|
| 1 | Le type de média de `Content-Type` n'est pas `application/x-www-form-urlencoded`, ou l'en-tête est absent | `invalid_request` | 400 | `The content type is not application/x-www-form-urlencoded.` |
| 2 | Le nom d'un paramètre connu apparaît plus d'une fois | `invalid_request` | 400 | `A parameter is repeated.` |
| 3 | La valeur d'un paramètre connu n'est pas de l'UTF-8 valide | `invalid_request` | 400 | `A parameter value is not valid UTF-8.` |
| 4 | L'en-tête `Authorization` est présent et n'est pas un en-tête Basic | `invalid_client` | 401 | `The authentication scheme is not supported.` |
| 5 | L'en-tête Basic est illisible (CON-02) | `invalid_client` | 401 | `The Authorization header is malformed.` |
| 6 | En-tête Basic, et `client_secret` dans le corps | `invalid_request` | 400 | `More than one client authentication is included.` |
| 7 | En-tête Basic, et `client_id` dans le corps différent de celui de l'en-tête : les deux valeurs décodées selon le CON-02 se comparent octet par octet | `invalid_request` | 400 | `The client_id parameter does not match the Authorization header.` |
| 8 | Pas d'en-tête Basic, `client_secret` dans le corps, pas de `client_id` | `invalid_request` | 400 | `The client_secret parameter requires the client_id parameter.` |
| 9 | Pas de `grant_type` | `invalid_request` | 400 | `The grant_type parameter is missing.` |
| 10 | Aucun `client_id` présenté | `invalid_client` | 400 | `No client authentication is included.` |
| 11 | Échec d'authentification (CON-03), quelle que soit sa cause | `invalid_client` | 401 avec un en-tête `Authorization`, 400 sinon | `Client authentication failed.` |
| 12 | Client identifié | `unsupported_grant_type` | 400 | `The grant type is not supported.` |

Hors de ce contrat : une autre méthode reçoit le `405` de Symfony avec `Allow: POST` (DEC-17), une erreur
inattendue son `500` (DEC-27).

`openapi.yaml` décrit la route sous un tag nouveau, `Token` : le corps `application/x-www-form-urlencoded` avec
`grant_type`, `client_id` et `client_secret`, les réponses `400` et `401` avec le schéma de l'erreur OAuth et leurs
en-têtes, et `security: []`.

#### CON-02 — La requête lue

Version 1. Ce que la lecture rend au contrôleur pour une requête qui ne tombe dans aucun des cas 1 à 10 du CON-01.

| Champ | Type | Valeur |
|---|---|---|
| `grant_type` | chaîne non vide | la valeur du paramètre |
| `client_id` présenté | chaîne non vide | l'identifiant de l'en-tête Basic, sinon la valeur du paramètre `client_id` |
| secret présenté | chaîne non vide, ou absent | le mot de passe de l'en-tête Basic, sinon la valeur du paramètre `client_secret`, sinon absent. Marqué `#[\SensitiveParameter]` |
| en-tête `Authorization` présent | booléen | vrai si la requête porte l'en-tête, même de valeur vide (`$request->headers->has('Authorization')`) |

**Lecture du corps**, à partir de `Request::getContent()` :

1. Le corps se coupe sur chaque `&`. Un morceau vide est ignoré.
2. Dans un morceau, le nom est ce qui précède le premier `=`, la valeur ce qui le suit. Sans `=`, tout le morceau
   est le nom et la valeur est vide.
3. Le nom et la valeur sont décodés du format des formulaires : `+` devient un espace, `%` suivi de deux chiffres
   hexadécimaux devient l'octet de cette valeur. C'est ce que fait `urldecode` de PHP.
4. Un nom décodé qui n'est pas, octet par octet, celui d'un paramètre connu désigne un paramètre inconnu : le
   morceau est ignoré.
5. Un paramètre connu sans valeur, présent une seule fois, est absent.

**Lecture de l'en-tête `Authorization`**, à partir de `$request->headers->get('Authorization')` :

1. Le schéma est ce qui précède le premier espace, ou tout l'en-tête s'il n'a pas d'espace. Un en-tête de valeur
   vide a un schéma vide : ce n'est pas un en-tête Basic (cas 4 du CON-01). Une tabulation ne sépare pas le
   schéma : `Basic` suivi d'une tabulation n'est pas un en-tête Basic. L'en-tête est un
   en-tête Basic si son schéma vaut `basic` sans tenir compte de la casse.
2. Le reste, sans ses espaces de début ni de fin, est décodé du base64 de la RFC 4648 §4 en mode strict
   (`base64_decode($reste, true)`).
3. La valeur décodée se coupe sur son premier `:` : l'identifiant avant, le mot de passe après.
4. L'identifiant et le mot de passe sont chacun décodés du format des formulaires, comme à l'étape 3 du corps.

Un en-tête Basic est **illisible** si le décodage du base64 échoue, si la valeur décodée n'a pas de `:`, si
l'identifiant ou le mot de passe est vide, ou si l'un des deux, une fois décodé, n'est pas de l'UTF-8 valide. Deux en-têtes `Authorization` dans une requête
arrivent joints par une virgule (section 4.1) : la règle les lit comme un seul en-tête, illisible.

#### CON-03 — Authentifier un client

Cas d'usage de `Core/Application` : `AuthenticateClientCommand` et `AuthenticateClientHandler`, sur le modèle de
`src/Core/Application/Clients/RegisterClientHandler.php:16-47`. Version 1.

**Entrée**, `AuthenticateClientCommand` :

| Champ | Type | Contrainte |
|---|---|---|
| `clientId` | `string` | le `client_id` présenté ; une chaîne quelconque, non vide |
| `presentedSecret` | `?string` | le secret présenté, `null` s'il est absent ; `#[\SensitiveParameter]` |
| `ipAddress` | `string` | l'adresse IP ; la chaîne vide si Symfony n'en rapporte aucune |

**Sortie**, `IdentifiedClient` : `clientId` (`string`) et `authenticated` (`bool`).

**Erreur** : `ClientRefusedException` (`src/Core/Application/Clients/ClientRefusedException.php:9`), motif
`client_authentication_failed`, message `Client authentication failed.`. Le motif s'ajoute à
`src/Core/Domain/Jwt/RefusalReason.php`.

**Décision**, dans cet ordre, à l'instant courant lu une fois sur `Psr\Clock\ClockInterface` :

| # | Condition | Résultat | Cause |
|---|---|---|---|
| 1 | `clientId` est bien formé et son couple est bloqué (CON-04) | échec | `throttled` |
| 2 | Le stockage des clients ne rend aucun client pour `clientId` | échec | `unknown_client` |
| 3 | Un secret est présenté, et le client est public, actif ou désactivé | échec | `unexpected_secret` |
| 4 | Un secret est présenté, et le client est confidentiel et désactivé | échec | `disabled_client` |
| 5 | Un secret est présenté, et ce n'est pas le secret du client | échec | `wrong_secret` |
| 6 | Un secret est présenté, et c'est le secret du client | succès, `authenticated` vrai | — |
| 7 | Aucun secret n'est présenté, et le client est désactivé, confidentiel ou public | échec | `disabled_client` |
| 8 | Aucun secret n'est présenté, et le client est confidentiel et actif | échec | `missing_secret` |
| 9 | Aucun secret n'est présenté, et le client est public et actif | succès, `authenticated` faux | — |

Ligne 2 : le cas d'usage cherche le client par `ClientStoreInterface::find(string $clientId): ?Client`
(`src/Core/Domain/Clients/ClientStoreInterface.php:11`), qui accepte toute chaîne et rend `null` pour un
`client_id` qui n'est pas bien formé (`src/Infrastructure/Persistence/DbalClientStore.php:46-48`).

Lignes 3 à 6 : quand un secret est présenté, le cas d'usage appelle `ClientSecret::verify`
(`src/Core/Domain/Clients/ClientSecret.php:21-36`) avec le client trouvé, et ne compare aucun secret lui-même. La
réponse de `verify` (`src/Core/Domain/Clients/SecretVerification.php:9-13`) donne la ligne :

| Réponse de `verify` | Ligne | Cause |
|---|---|---|
| `public_client` | 3 | `unexpected_secret` |
| `disabled_client` | 4 | `disabled_client` |
| `wrong_secret` | 5 | `wrong_secret` |
| `valid` | 6 | — |

Lignes 7 à 9 : sans secret présenté, `verify` n'est pas appelé ; le cas d'usage lit l'état et la méthode
d'authentification du client.

**Effets d'un échec**, avant de lever l'exception :

- pour toute cause sauf `throttled`, si `clientId` est bien formé : l'échec est noté pour le couple (CON-04) ;
- un log sur le canal `app`, de niveau `notice`, ou `warning` pour `throttled`, avec ce contexte :

| Clé | Type | Valeur |
|---|---|---|
| `cause` | chaîne | l'une des six causes |
| `client_id` | chaîne ou `null` | `clientId` s'il est bien formé, `null` sinon |
| `ip_address` | chaîne | `ipAddress` |

Un succès n'écrit ni log ni compteur.

#### CON-04 — Les compteurs d'échecs (port)

Port de `Core/Domain/Clients`, `AuthenticationFailureCounterInterface`, sur le modèle de
`src/Core/Domain/Clients/ClientStoreInterface.php:7`. Deux fichiers nouveaux : son double en mémoire,
`tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounter.php`, et son adaptateur PostgreSQL,
`src/Infrastructure/Persistence/DbalAuthenticationFailureCounter.php`. Aucun fichier existant de ces deux dossiers
ne change. Version 1. Les deux opérations reçoivent un `client_id` bien
formé, une adresse IP et un instant `now` ; elles ne lisent pas l'horloge.

| Opération | Entrée | Sortie | Comportement |
|---|---|---|---|
| `isBlocked` | `string $clientId, string $ipAddress, int $now` | `bool` | Vrai si le couple a un compteur d'échecs dont le nombre est au moins 10 et dont la fenêtre n'est pas finie : `now` < instant d'ouverture + 300. Ne change rien |
| `recordFailure` | `string $clientId, string $ipAddress, int $now` | rien | Si le couple n'a pas de compteur, ou si sa fenêtre est finie : le compteur devient un échec, ouvert à `now`. Sinon son nombre augmente de un, et son instant d'ouverture ne change pas |

Aucune opération ne lève
d'erreur prévue : une panne de la base remonte telle quelle.

### 5.2 Messages and events

N/A : la feature n'émet et ne consomme aucun message ni événement.

### 5.3 Persistence

#### CON-05 — Table `client_authentication_failure`

Version 1. Créée par une migration nouvelle, écrite à la main, réversible : son `down` supprime la table. Aucune
erreur prévue : une violation de contrainte ou une panne de la base remonte telle quelle, comme au CON-04.

| Colonne | Type | Contrainte |
|---|---|---|
| `client_id` | `TEXT NOT NULL` | `CHECK (client_id ~ '^[A-Za-z0-9_-]{22}$')` |
| `ip_address` | `TEXT NOT NULL` | |
| `failures` | `INTEGER NOT NULL` | `CHECK (failures >= 1)` |
| `window_started_at` | `TIMESTAMP(0) WITH TIME ZONE NOT NULL` | |

- Clé primaire : `(client_id, ip_address)`. Aucune clé étrangère (DEC-26).
- Index sur `window_started_at`, pour la suppression des compteurs expirés.
- `COMMENT ON TABLE` et `COMMENT ON COLUMN` en anglais, sur le modèle de `migrations/Version20261218000000.php`.
- `recordFailure` exécute deux instructions SQL, dans cet ordre. La première, atomique, insère la ligne du couple
  ou la met à jour selon le CON-04 : une ligne expirée y repart à un échec, ouverte à `now`. La seconde
  supprime toute ligne dont `window_started_at` + 300 secondes ≤ `now` (INV-42) ; la ligne que la première vient
  d'écrire n'en fait jamais partie.
- Aucune donnée existante n'est modifiée. La table `client` ne change pas.

### 5.4 Impact on other services

N/A : aucun autre service ne consomme ni ne produit un contrat de cette feature. `POST /token` est une route
nouvelle, sans client existant. Le motif ajouté à `RefusalReason` (DEC-22) ne touche aucun code existant : rien dans
`src/` ni dans `tests/` n'énumère cette liste ni ne la parcourt par un `match`.

## 6. Design

Dans `UserInterface/Http` :

- **La lecture** (DEC-14) : un résolveur d'argument (`ValueResolverInterface`,
  `vendor/symfony/http-kernel/Controller/ValueResolverInterface.php:22`) qui construit la requête lue du CON-02, ou
  lève l'exception d'erreur OAuth pour les cas 1 à 10 du CON-01. Il ne résout que l'argument du type de la requête
  lue.
- **L'exception d'erreur OAuth** : elle porte le code, le texte, le statut et la présence du défi. Elle n'est
  levée que par la lecture et par le contrôleur.
- **L'écouteur** de `kernel.exception`, déclaré par l'attribut `#[AsEventListener]` : il rend l'exception d'erreur OAuth, et elle seule, en la réponse du
  CON-01 (DEC-27).
- **Le contrôleur** de `POST /token`, sur le modèle de `src/UserInterface/Http/GetJwkSetController.php:13-61` : il
  reçoit la requête lue, appelle le cas d'usage du CON-03 avec le `client_id` présenté, le secret présenté et
  l'adresse IP (`Request::getClientIp()`, ou la chaîne vide si elle est `null`). Sur `ClientRefusedException`, il
  lève l'erreur du cas 11 ; sinon celle du cas 12. Il ne rend aucune réponse de succès dans cette feature.

Dans `Core/Application/Clients` : `AuthenticateClientCommand`, `AuthenticateClientHandler`, `IdentifiedClient`
et la liste des six causes (CON-03). Le handler reçoit le stockage des clients, les compteurs d'échecs, l'horloge
et le logger.

Dans `Core/Domain/Clients` : le port `AuthenticationFailureCounterInterface` (CON-04). Rien d'autre n'y change.
Dans `Core/Domain/Jwt` : le motif `client_authentication_failed` s'ajoute à `RefusalReason`.

Dans `Infrastructure/Persistence` : l'adaptateur DBAL des compteurs d'échecs. Dans `migrations/` : la migration du
CON-05.

Dans `config/packages/nelmio_api_doc.php` : le tag `Token`.

### 6.1 Diagrams

#### Components

```mermaid
flowchart LR
    C[Client] -->|CON-01| R
    subgraph UI[UserInterface/Http]
        R[Lecture : résolveur d'argument, nouveau] -->|requête lue, CON-02| T[Contrôleur du token endpoint, nouveau]
        R -.->|exception d'erreur OAuth| L[Écouteur d'exception, nouveau]
        T -.->|exception d'erreur OAuth| L
    end
    subgraph APP[Core/Application/Clients]
        H[AuthenticateClientHandler, nouveau]
    end
    subgraph DOM[Core/Domain/Clients]
        S[ClientStoreInterface]
        V[ClientSecret::verify]
        F[AuthenticationFailureCounterInterface, nouveau]
    end
    subgraph INF[Infrastructure/Persistence]
        DS[DbalClientStore]
        DF[Adaptateur DBAL des compteurs d'échecs, nouveau]
    end
    T -->|CON-03| H
    H --> F
    H --> S
    H --> V
    DS -.->|implémente| S
    DF -.->|implémente, CON-04| F
    DS --> PG[(PostgreSQL : client)]
    DF --> PG2[(PostgreSQL : client_authentication_failure, nouveau, CON-05)]
    L -->|erreur OAuth, CON-01| C
```

#### Nominal flow

Un client confidentiel actif présente son secret dans le corps.

```mermaid
sequenceDiagram
    participant C as Client
    participant R as Lecture
    participant T as Contrôleur
    participant H as AuthenticateClientHandler
    participant F as Compteurs d'échecs
    participant S as Stockage des clients
    participant L as Écouteur d'exception
    C->>R: POST /token, CON-01
    R->>T: requête lue, CON-02
    T->>H: AuthenticateClientCommand, CON-03
    H->>F: isBlocked, CON-04
    F-->>H: faux
    H->>S: find(client_id)
    S-->>H: le client
    H->>H: ClientSecret::verify : valid
    H-->>T: IdentifiedClient
    T->>L: exception d'erreur OAuth, cas 12
    L-->>C: 400 unsupported_grant_type, CON-01
```

#### States

Le compteur d'échecs d'un couple.

```mermaid
stateDiagram-v2
    [*] --> Ouvert: premier échec, compteur à 1
    Ouvert --> Ouvert: échec, moins de 10 au total
    Ouvert --> Bloqué: dixième échec
    Ouvert --> Expiré: 300 secondes depuis l'ouverture
    Bloqué --> Expiré: 300 secondes depuis l'ouverture
    Expiré --> Ouvert: échec du couple, compteur à 1, fenêtre nouvelle
    Expiré --> [*]: supprimé quand un échec est noté, pour un couple quelconque
```

Dans l'état Bloqué, une authentification du couple échoue avec la cause `throttled` et ne change pas le compteur.

## 7. Scenarios

Dans tous les scénarios, sauf mention contraire : la requête est un `POST /token` avec
`Content-Type: application/x-www-form-urlencoded`, sans en-tête `Authorization`, depuis une même adresse IP ;
« le client C » est un client confidentiel actif de `client_id` `<C>` et de secret `<s>` ; « le client P » est un
client public actif de `client_id` `<P>`. « La réponse commune » est le cas 11 du CON-01.

Dans tout scénario, une réponse qui est une erreur OAuth porte `Content-Type: application/json` et un en-tête
`Cache-Control` qui contient `no-store` : chaque test d'une erreur OAuth le vérifie, que le scénario le redise ou
non (INV-22).

### SC-01 — Un client confidentiel présente son secret dans le corps
Verifies: INV-02, INV-16, INV-20, INV-22, INV-33
```gherkin
Scenario: secret dans le corps
  Given le client C
  When la requête a le corps "grant_type=client_credentials&client_id=<C>&client_secret=<s>"
  Then le statut est 400
  And l'en-tête Content-Type est "application/json"
  And l'en-tête Cache-Control contient "no-store"
  And il n'y a pas d'en-tête WWW-Authenticate
  And le corps est {"error":"unsupported_grant_type","error_description":"The grant type is not supported."}
  And aucun log d'échec d'authentification n'est écrit
```

Sur le cas d'usage du CON-03, avec le même `client_id` et le même secret : le résultat est un client identifié de
`clientId` `<C>` et d'`authenticated` vrai.

### SC-02 — Un client confidentiel présente son secret par HTTP Basic
Verifies: INV-10, INV-16, INV-20
```gherkin
Scenario: secret par Basic
  Given le client C
  When la requête porte "Authorization: Basic base64(<C>:<s>)" et le corps "grant_type=authorization_code"
  Then le statut est 400 et error vaut "unsupported_grant_type"
```

### SC-03 — Un client public est reconnu par son client_id
Verifies: INV-16, INV-20
```gherkin
Scenario: client public sans secret
  Given le client P
  When la requête a le corps "grant_type=refresh_token&client_id=<P>"
  Then le statut est 400 et error vaut "unsupported_grant_type"
```

Sur le cas d'usage du CON-03, avec le `client_id` `<P>` et sans secret : le résultat est un client identifié de
`clientId` `<P>` et d'`authenticated` faux.

### SC-04 — Les échecs d'authentification par le corps ont la même réponse
Verifies: INV-13, INV-14, INV-15, INV-17, INV-18, INV-19, INV-22, INV-30
```gherkin
Scenario Outline: échec par le corps
  Given <situation>
  When la requête a le corps <corps>
  Then le statut est 400
  And il n'y a pas d'en-tête WWW-Authenticate
  And le corps est {"error":"invalid_client","error_description":"Client authentication failed."}
  And les en-têtes, hors Date, sont les mêmes que pour toute autre ligne de ce tableau
  And un seul log de niveau notice est écrit, de contexte cause=<cause>, client_id=<client_id du log>, ip_address=l'adresse de la requête

  Examples:
    | situation | corps | cause | client_id du log |
    | aucun client de client_id <X>, bien formé | grant_type=a&client_id=<X>&client_secret=<s> | unknown_client | <X> |
    | le client C | grant_type=a&client_id=<C>&client_secret=<autre> | wrong_secret | <C> |
    | le client C, dont le secret a été changé de <s> en <s2> | grant_type=a&client_id=<C>&client_secret=<s> | wrong_secret | <C> |
    | le client C, désactivé | grant_type=a&client_id=<C>&client_secret=<s> | disabled_client | <C> |
    | le client C | grant_type=a&client_id=<C> | missing_secret | <C> |
    | le client C, désactivé | grant_type=a&client_id=<C> | disabled_client | <C> |
    | le client P | grant_type=a&client_id=<P>&client_secret=<s> | unexpected_secret | <P> |
    | le client P, désactivé | grant_type=a&client_id=<P>&client_secret=<s> | unexpected_secret | <P> |
    | le client P, désactivé | grant_type=a&client_id=<P> | disabled_client | <P> |
```

### SC-05 — Les échecs d'authentification par Basic ont la même réponse, en 401
Verifies: INV-13, INV-14, INV-15, INV-17, INV-18, INV-19, INV-22
```gherkin
Scenario Outline: échec par Basic
  Given <situation>
  When la requête porte "Authorization: Basic base64(<identifiant>:<mot de passe>)" et le corps "grant_type=a"
  Then le statut est 401
  And l'en-tête WWW-Authenticate est Basic realm="clients"
  And le corps est {"error":"invalid_client","error_description":"Client authentication failed."}
  And les en-têtes, hors Date, sont les mêmes que pour toute autre ligne de ce tableau

  Examples:
    | situation | identifiant | mot de passe |
    | aucun client de client_id <X>, bien formé | <X> | <s> |
    | le client C | <C> | <autre> |
    | le client C, désactivé | <C> | <s> |
    | le client P | <P> | <s> |
```

### SC-06 — Sans grant_type, la requête est refusée
Verifies: INV-06, INV-08, INV-22
```gherkin
Scenario Outline: grant_type absent ou sans valeur
  Given le client C
  When la requête a le corps <corps>
  Then le statut est 400
  And le corps est {"error":"invalid_request","error_description":"The grant_type parameter is missing."}

  Examples:
    | corps |
    | client_id=<C>&client_secret=<s> |
    | grant_type=&client_id=<C>&client_secret=<s> |
    | grant_type&client_id=<C>&client_secret=<s> |
```

### SC-07 — Un paramètre connu répété est refusé
Verifies: INV-07
```gherkin
Scenario Outline: paramètre connu répété
  Given le client C
  When la requête a le corps <corps>
  Then le statut est 400
  And le corps est {"error":"invalid_request","error_description":"A parameter is repeated."}

  Examples:
    | corps |
    | grant_type=a&grant_type=a&client_id=<C>&client_secret=<s> |
    | grant_type=a&client_id=<C>&client_secret=<s>&client_secret=<s> |
    | grant_type=a&client_id=<C>&client_secret=<s>&scope=x&scope=y |
    | grant_type=&grant_type=a&client_id=<C>&client_secret=<s> |
```

### SC-08 — Un paramètre inconnu est ignoré
Verifies: INV-04, INV-05
```gherkin
Scenario Outline: paramètre inconnu
  Given le client C et le client P
  When la requête a le corps <corps>
  Then la réponse est <réponse>

  Examples:
    | corps | réponse |
    | grant_type=a&client_id=<C>&client_secret=<s>&foo=1&foo=2 | le cas 12 du CON-01 |
    | grant_type=a&client_id=<C>&client_secret=<s>&client_id[]=z | le cas 12 du CON-01 |
    | grant_type=a&client.id=<P> | le cas 10 du CON-01 |
```

### SC-09 — Un client_secret sans valeur est absent
Verifies: INV-06
```gherkin
Scenario: client_secret sans valeur
  Given le client C
  When la requête a le corps "grant_type=a&client_id=<C>&client_secret="
  Then la réponse est la réponse commune
  And le log porte cause=missing_secret
```

### SC-10 — Les noms des paramètres sont sensibles à la casse
Verifies: INV-05, INV-08
```gherkin
Scenario: nom en majuscules
  Given le client C
  When la requête a le corps "Grant_Type=a&client_id=<C>&client_secret=<s>"
  Then le corps est {"error":"invalid_request","error_description":"The grant_type parameter is missing."}
```

### SC-11 — Un secret dans l'URL n'est jamais lu
Verifies: INV-03
```gherkin
Scenario: identifiants dans l'URL
  Given le client C
  When la requête va à "/token?client_id=<C>&client_secret=<s>" avec le corps "grant_type=a"
  Then le statut est 400
  And le corps est {"error":"invalid_client","error_description":"No client authentication is included."}
```

### SC-12 — Le type de contenu doit être celui des formulaires
Verifies: INV-09
```gherkin
Scenario Outline: type de contenu
  Given le client C
  When la requête a le Content-Type <type> et le corps "grant_type=a&client_id=<C>&client_secret=<s>"
  Then la réponse est <réponse>

  Examples:
    | type | réponse |
    | application/json | le cas 1 du CON-01 |
    | multipart/form-data; boundary=x | le cas 1 du CON-01 |
    | aucun en-tête Content-Type | le cas 1 du CON-01 |
    | application/x-www-form-urlencoded; charset=UTF-8 | le cas 12 du CON-01 |
    | APPLICATION/X-WWW-FORM-URLENCODED | le cas 12 du CON-01 |
    | application/x-www-form-urlencoded ; charset=UTF-8, avec un espace avant le point-virgule | le cas 12 du CON-01 |
```

### SC-13 — Une valeur qui n'est pas de l'UTF-8 est refusée pour un paramètre connu seulement
Verifies: INV-04, INV-09
```gherkin
Scenario Outline: valeur non UTF-8
  Given le client C
  When la requête a le corps <corps>
  Then la réponse est <réponse>

  Examples:
    | corps | réponse |
    | grant_type=%FF&client_id=<C>&client_secret=<s> | le cas 3 du CON-01 |
    | grant_type=a&client_id=<C>&client_secret=<s>&scope=%C3 | le cas 3 du CON-01 |
    | grant_type=a&client_id=<C>&client_secret=<s>&foo=%FF | le cas 12 du CON-01 |
```

### SC-14 — L'exemple d'encodage de l'annexe B du brouillon est décodé
Verifies: INV-02, INV-10
```gherkin
Scenario Outline: secret " %&+£€"
  Given un client confidentiel actif de client_id <D>, dont l'empreinte du secret est le SHA-256 des neuf octets 20 25 26 2B C2 A3 E2 82 AC
  When la requête est <requête>
  Then le statut est 400 et error vaut "unsupported_grant_type"

  Examples:
    | requête |
    | le corps "grant_type=a&client_id=<D>&client_secret=+%25%26%2B%C2%A3%E2%82%AC" |
    | l'en-tête "Authorization: Basic base64(<D>:+%25%26%2B%C2%A3%E2%82%AC)" et le corps "grant_type=a" |
```

Ce client ne peut pas venir de `app:clients:register`, qui tire le secret : le test l'écrit dans le stockage des
clients.

### SC-15 — L'exemple Basic du brouillon est lu
Verifies: INV-10
```gherkin
Scenario: exemple du §2.4.1
  When la lecture reçoit une requête qui porte "Authorization: Basic czZCaGRSa3F0Mzo3RmpmcDBaQnIxS3REUmJuZlZkbUl3" et le corps "grant_type=refresh_token&refresh_token=tGzv3JOkF0XG5Qx2TlKWIA"
  Then la requête lue porte le client_id présenté "s6BhdRkqt3" et le secret présenté "7Fjfp0ZBr1KtDRbnfVdmIw"
```

`s6BhdRkqt3` n'est pas un `client_id` bien formé : aucune réponse HTTP ne peut montrer qu'il a été lu. Ce scénario
se vérifie sur la requête lue.

### SC-16 — Le schéma Basic en minuscules, et un secret qui contient « : »
Verifies: INV-10
```gherkin
Scenario Outline: variantes de l'en-tête Basic
  When la lecture reçoit une requête qui porte l'en-tête <en-tête> et le corps "grant_type=a"
  Then la requête lue porte le client_id présenté <client_id> et le secret présenté <secret>

  Examples:
    | en-tête | client_id | secret |
    | Authorization: basic base64(abc:def) | abc | def |
    | Authorization: BASIC   base64(abc:def), avec trois espaces | abc | def |
    | Authorization: Basic base64(a:b:c) | a | b:c |
    | Authorization: Basic base64(a%3Ab:p+q) | a:b | "p q" |
```

### SC-17 — Un autre schéma que Basic est refusé
Verifies: INV-12, INV-19
```gherkin
Scenario Outline: schéma non géré
  Given le client C
  When la requête porte l'en-tête <en-tête> et le corps "grant_type=a&client_id=<C>&client_secret=<s>"
  Then le statut est 401
  And l'en-tête WWW-Authenticate est Basic realm="clients"
  And le corps est {"error":"invalid_client","error_description":"The authentication scheme is not supported."}

  Examples:
    | en-tête |
    | Authorization: Bearer xyz |
    | Authorization: Basicxyz |
    | Authorization: Basic, une tabulation, puis base64(<C>:<s>) |
    | Authorization: avec une valeur vide |
```

### SC-18 — Un en-tête Basic illisible est refusé
Verifies: INV-12
```gherkin
Scenario Outline: en-tête Basic illisible
  When la requête porte l'en-tête <en-tête> et le corps "grant_type=a"
  Then le statut est 401
  And l'en-tête WWW-Authenticate est Basic realm="clients"
  And le corps est {"error":"invalid_client","error_description":"The Authorization header is malformed."}

  Examples:
    | en-tête |
    | Authorization: Basic %%% |
    | Authorization: Basic base64(abcdef) |
    | Authorization: Basic base64(:def) |
    | Authorization: Basic base64(abc:) |
    | Authorization: Basic base64(<P>:), où <P> est le client_id du client P |
    | Authorization: Basic |
    | deux en-têtes Authorization: Basic base64(abc:def) et Authorization: Basic base64(xyz:uvw), reçus comme "Basic YWJjOmRlZg==, Basic eHl6OnV2dw==" |
    | Authorization: Basic base64(abc:%FF) |
```

### SC-19 — Deux présentations dans une requête sont refusées
Verifies: INV-11
```gherkin
Scenario Outline: présentation double ou incomplète
  Given le client C
  When la requête porte <en-tête> et le corps <corps>
  Then la réponse est <réponse>

  Examples:
    | en-tête | corps | réponse |
    | Authorization: Basic base64(<C>:<s>) | grant_type=a&client_secret=<s> | le cas 6 du CON-01 |
    | Authorization: Basic base64(<C>:<s>) | grant_type=a&client_id=<P> | le cas 7 du CON-01 |
    | Authorization: Basic base64(a+b:<s>) | grant_type=a&client_id=a%20b | la réponse commune en 401 : les deux valeurs décodées sont égales ("a b"), la requête est lue |
    | aucun en-tête Authorization | grant_type=a&client_secret=<s> | le cas 8 du CON-01 |
```

### SC-20 — Le même client_id dans l'en-tête Basic et dans le corps est accepté
Verifies: INV-16
```gherkin
Scenario: client_id répété à l'identique entre l'en-tête et le corps
  Given le client C
  When la requête porte "Authorization: Basic base64(<C>:<s>)" et le corps "grant_type=a&client_id=<C>"
  Then le statut est 400 et error vaut "unsupported_grant_type"
```

### SC-21 — Une requête qui ne présente aucun client_id est refusée
Verifies: INV-12, INV-19
```gherkin
Scenario: aucune identification
  When la requête a le corps "grant_type=a"
  Then le statut est 400
  And il n'y a pas d'en-tête WWW-Authenticate
  And le corps est {"error":"invalid_client","error_description":"No client authentication is included."}
```

### SC-22 — Une autre méthode que POST est refusée
Verifies: INV-01
```gherkin
Scenario: GET
  When une requête "GET /token?grant_type=a" arrive
  Then le statut est 405
  And l'en-tête Allow est "POST"
```

### SC-23 — Un inconnu n'apprend pas que le grant n'est pas géré
Verifies: INV-21
```gherkin
Scenario Outline: ordre des refus
  Given le client C
  When la requête a le corps <corps>
  Then error vaut <error>

  Examples:
    | corps | error |
    | grant_type=a&client_id=<C>&client_secret=<autre> | invalid_client |
    | client_id=<C>&client_secret=<autre> | invalid_request |
```

### SC-24 — Au dixième échec, le couple est bloqué
Verifies: INV-18, INV-24, INV-25, INV-30
```gherkin
Scenario Outline: blocage, quelle que soit la cause des échecs
  Given <situation>
  And dix requêtes de corps <corps>, à l'instant t
  When une onzième requête de même corps arrive à l'instant t + 299
  Then la réponse est la réponse commune, identique à celle des dix premières
  And un seul log de niveau warning est écrit, de contexte cause=throttled, client_id=<client_id>, ip_address=l'adresse de la requête

  Examples:
    | situation | corps | client_id |
    | le client C | grant_type=a&client_id=<C>&client_secret=<autre> | <C> |
    | aucun client de client_id <X>, bien formé | grant_type=a&client_id=<X>&client_secret=<s> | <X> |
    | le client C, désactivé | grant_type=a&client_id=<C>&client_secret=<s> | <C> |
    | le client C | grant_type=a&client_id=<C> | <C> |
    | le client P | grant_type=a&client_id=<P>&client_secret=<s> | <P> |
```

Il en va de même par Basic : avec le client C, dix requêtes qui portent
`Authorization: Basic base64(<C>:<autre>)` et le corps `grant_type=a` écrivent chacune un log `notice` de cause
`wrong_secret`, et la onzième reçoit la réponse commune en `401`, avec un log `warning` de cause `throttled`.

Avec le client C et dix requêtes de la première ligne, une onzième qui présente le secret `<s>` à l'instant
`t + 299` reçoit aussi la réponse commune, avec le même log (INV-24).

### SC-25 — À la fin de la fenêtre, le couple n'est plus bloqué
Verifies: INV-28
```gherkin
Scenario: fin de fenêtre
  Given le client C
  And dix échecs d'authentification du couple à l'instant t
  When le client C présente son secret à l'instant t + 300
  Then il est identifié
  And un échec du couple à l'instant t + 300, suivi d'une authentification avec le bon secret à t + 301, donne un client identifié
```

### SC-26 — Un couple bloqué ne bloque pas les autres
Verifies: INV-29
```gherkin
Scenario Outline: autre couple
  Given le client C et un autre client confidentiel actif C2
  And dix échecs d'authentification pour <C> depuis l'adresse 192.0.2.1
  When <qui> présente son secret depuis l'adresse <adresse>
  Then il est identifié

  Examples:
    | qui | adresse |
    | le client C | 192.0.2.2 |
    | le client C2 | 192.0.2.1 |
```

### SC-27 — Un client_id mal formé ou très long n'est jamais compté
Verifies: INV-26, INV-30, INV-32
```gherkin
Scenario Outline: client_id mal formé
  When onze requêtes de corps "grant_type=a&client_id=<valeur>&client_secret=<secret>" arrivent
  Then chacune reçoit la réponse commune
  And chacune écrit un log de niveau notice, de contexte cause=unknown_client, client_id=null
  And aucun compteur d'échecs n'existe

  Examples:
    | valeur | secret |
    | abc | x |
    | 100 000 fois le caractère "a" | x |
    | un client_id bien formé suivi de "%00" | x |
```

Une valeur longue reçoit la réponse de sa valeur : avec le client C, le corps
`grant_type=a&client_id=<C>&client_secret=` suivi de 100 000 fois `a` reçoit la réponse commune, cause
`wrong_secret`.

### SC-28 — Une authentification réussie ne change pas le compteur
Verifies: INV-27
```gherkin
Scenario: succès entre des échecs
  Given le client C
  And neuf échecs d'authentification du couple à l'instant t
  And une authentification réussie du client C à l'instant t + 1
  When un dixième échec du couple arrive à t + 2, puis le client C présente son secret à t + 3
  Then cette dernière authentification échoue, cause throttled
```

### SC-29 — Un secret présenté ne sort jamais
Verifies: INV-23, INV-31
```gherkin
Scenario: secret absent des sorties
  Given le client C
  When des requêtes présentent des secrets reconnaissables, dans le corps et par Basic, dans chaque cas des SC-01 à SC-24 où un secret est présenté
  Then aucun de ces secrets, ni son encodage en base64, n'apparaît dans une réponse, dans un log ni dans le message d'une exception
  And aucune valeur de paramètre reçue n'apparaît dans error ni dans error_description
```

Modèle : `tests/UserInterface/ClientSecretsTest.php:29-70`.

### SC-30 — Un refus de lecture n'écrit ni log d'échec ni compteur
Verifies: INV-33
```gherkin
Scenario: refus de lecture répété
  Given le client C
  When onze requêtes de corps "client_id=<C>&client_secret=<autre>" arrivent, sans grant_type
  Then chacune reçoit "invalid_request"
  And aucun log d'échec d'authentification n'est écrit
  And une requête de corps "grant_type=a&client_id=<C>&client_secret=<s>" reçoit ensuite "unsupported_grant_type"
```

### SC-31 — Le double et l'adaptateur des compteurs d'échecs tiennent le même contrat
Verifies: INV-40, INV-42
```gherkin
Scenario: suite de contrat du CON-04
  Given la suite de contrat abstraite des compteurs d'échecs
  When elle s'exécute sur le double en mémoire, puis sur l'adaptateur PostgreSQL
  Then un couple sans échec n'est pas bloqué
  And un couple n'est pas bloqué après neuf échecs à l'instant t, et l'est après le dixième
  And un couple bloqué à t l'est encore à t + 299, et ne l'est plus à t + 300
  And un échec noté à t + 100 ne déplace pas la fin de la fenêtre ouverte à t
  And un échec noté à t + 300 ouvre une fenêtre nouvelle : neuf autres échecs sont nécessaires pour bloquer
  And les échecs d'un couple ne bloquent ni le même client_id à une autre adresse, ni un autre client_id à la même adresse
```

Propre à l'adaptateur : après un échec noté à `t` pour un couple et un échec noté à `t + 300` pour un autre couple,
la table ne garde que la ligne du second. Après un échec noté à `t` puis un autre à `t + 300` pour le même couple,
la table garde sa ligne, avec un échec.

SC-32 est retiré (DEC-28) : son numéro reste libre.

### SC-33 — Entre deux défauts d'une requête, l'ordre du CON-01 décide
Verifies: INV-09, INV-11, INV-12
```gherkin
Scenario Outline: deux défauts
  Given le client C
  When la requête porte <en-tête>, le Content-Type <type> et le corps <corps>
  Then la réponse est <réponse>

  Examples:
    | en-tête | type | corps | réponse |
    | Authorization: Bearer xyz | application/x-www-form-urlencoded | client_id=<C>&client_secret=<s> | le cas 4 du CON-01 |
    | Authorization: Basic %%% | application/x-www-form-urlencoded | grant_type=a&client_secret=<s> | le cas 5 du CON-01 |
    | Authorization: Bearer xyz | application/json | grant_type=a&client_id=<C>&client_secret=<s> | le cas 1 du CON-01 |
    | Authorization: Basic base64(<C>:<s>) | application/x-www-form-urlencoded | client_secret=<s> | le cas 6 du CON-01 |
    | aucun en-tête Authorization | application/x-www-form-urlencoded | client_secret=<s> | le cas 8 du CON-01 |
```

### SC-34 — La table des compteurs d'échecs et ses colonnes sont commentées
Verifies: INV-45
```gherkin
Scenario: commentaires de la table
  Given la base après les migrations
  When on lit les commentaires de la table client_authentication_failure et de ses quatre colonnes
  Then aucun n'est absent ni vide
```

Ce test existe : `tests/Infrastructure/Persistence/SigningKeyTableTest.php:20-46` contrôle toutes les tables du
schéma, donc la table nouvelle dès que sa migration existe, sans changer.

### SC-35 — L'écouteur ne rend que l'exception d'erreur OAuth
Verifies: INV-46
```gherkin
Scenario: autre exception
  When l'écouteur reçoit l'événement d'une exception qui n'est pas l'exception d'erreur OAuth, par exemple une RuntimeException
  Then il ne pose aucune réponse sur l'événement
```

### SC-36 — Les textes d'erreur n'utilisent que les caractères permis
Verifies: INV-23
```gherkin
Scenario: caractères des textes
  When on prend chacun des trois codes error et des douze textes error_description du CON-01
  Then chacun ne contient que des caractères de %x20-21, %x23-5B et %x5D-7E
```

## 8. Risks, observability and rollout

### 8.1 Risks

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Quand des émetteurs partagent une adresse (proxy qui n'est pas déclaré, NAT, sortie commune), dix échecs envoyés par l'un d'eux bloquent un client pour tous ceux de cette adresse pendant cinq minutes | Certaine derrière un proxy non déclaré, possible ailleurs | Élevé : un client coupé | Hors de cette feature (DEC-11). Le log `warning` de cause `throttled` le montre. La première mise en service derrière un proxy déclare les proxys de confiance |
| Un attaquant qui change d'adresse, ou de `client_id`, n'est jamais bloqué | Probable | Faible : un secret fait 256 bits (`clients` DEC-04), la limite borne le bruit | Aucune ici. Une limite par adresse relève du serveur HTTP |
| Un attaquant remplit la table des compteurs avec des `client_id` bien formés tirés au hasard | Possible | Moyen : une ligne par requête, pendant cinq minutes | Les compteurs expirés sont supprimés à chaque échec noté (INV-42) ; la taille est bornée par le débit des requêtes sur cinq minutes |
| Entre la consultation du blocage et l'écriture de l'échec, des requêtes simultanées du même couple dépassent le seuil de quelques essais | Probable sous attaque | Négligeable | Accepté : chaque essai est compté par une instruction atomique (CON-05, DEC-28), le blocage suit |
| Un client légitime dont le couple est bloqué reçoit `invalid_client` avec le bon secret, sans explication | Possible après un changement de secret | Moyen : diagnostic trompeur | Accepté (DEC-10). Le log `warning` de cause `throttled` dit la cause à l'opérateur ; vider la table lève le blocage |
| Un corps de plus de `post_max_size` arrive vide et reçoit `invalid_request` pour un `grant_type` absent | Faible | Faible : texte d'erreur trompeur | Accepté (DEC-20) |
| Le test d'une route passe l'en-tête `Authorization` autrement que FrankenPHP | Faible | Moyen : un décodage juste en test et faux en production | Mesuré des deux côtés (section 4.1, Q-14) : l'en-tête brut arrive tel quel dans les deux cas. Aucun test ne tourne contre FrankenPHP : accepté |
| Un `client_id` seul reçoit `unsupported_grant_type` pour un client public actif et `invalid_client` sinon : un inconnu apprend qu'un client public existe | Certaine | Faible : le `client_id` n'est pas secret, et un client public n'a rien à protéger par une authentification | Accepté (DEC-06) |
| Une source qui insiste sur un couple bloqué écrit un log `warning` par tentative, sans plafond, sur un canal qui sort en direct | Possible sous attaque | Moyen : volume de logs | Accepté : chaque log décrit un événement (`doc/logs.md:32`) ; limiter le débit d'une source relève du serveur HTTP |
| La durée de la réponse distingue un couple bloqué, un client inconnu et un secret faux | Certaine | Faible : le `client_id` n'est pas secret, et la lecture en base varie plus qu'un SHA-256 | Accepté (DEC-10, `clients` DEC-17) |
| Une panne de la base pendant l'authentification rend un `500` au format de Symfony | Faible | Faible | Accepté (DEC-27) |

### 8.2 Observability

- Logs: un log par échec d'authentification, canal `app`, niveau `notice`, ou `warning` pour la cause `throttled`,
  contexte du CON-03. L'adresse IP est la seule donnée personnelle (DEC-12). Aucun log pour un refus de lecture ni
  pour un succès. Jamais un secret présenté (INV-31).
- Metrics: none. Le dépôt n'a pas de métriques.
- Correlation: none. La feature n'émet aucun message, et le dépôt ne propage pas d'identifiant de requête.

### 8.3 Rollout

- Feature flag: none
- Deployment order: la migration du CON-05, puis le code. La route n'a aucun client avant son déploiement.
- Rollback: redéployer le code précédent, puis le `down` de la migration, qui supprime la table et ses compteurs.
  Aucune autre donnée n'est touchée.

## 9. Open questions and assumptions

Q-01 à Q-13 sont les questions Q1 à Q13 du brief, dans le même ordre.

| Id | Question or assumption | Status | Answer |
|---|---|---|---|
| Q-01 | Accepter HTTP Basic ? | resolved | Oui : DEC-01 |
| Q-02 | Diviser la méthode `client_secret` ? | resolved | Non : DEC-02 |
| Q-03 | Comment limiter la force brute ? | resolved | DEC-07 à DEC-10 |
| Q-04 | Dans quel ordre refuser ? | resolved | DEC-04 |
| Q-05 | Que faire d'un client public ? | resolved | DEC-06 |
| Q-06 | Quelle adresse ? | resolved | `POST /token` : DEC-03 |
| Q-07 | Quel statut pour `invalid_client` ? | resolved | DEC-05, et le `realm` : DEC-21 |
| Q-08 | Que fait le serveur de `OAUTH21-18-1.5-1` et `1.5-2` ? | resolved | Laissé au déploiement : DEC-11 |
| Q-09 | Que journalise le cas d'usage ? | resolved | DEC-12, CON-03 |
| Q-10 | Quels textes et quels en-têtes sur une erreur ? | resolved | DEC-13, CON-01 |
| Q-11 | Que fait la route hors du cas nominal ? | resolved | DEC-16 à DEC-20 |
| Q-12 | Quels mécanismes de Symfony, et quelle liste de paramètres ? | resolved | DEC-14, DEC-15 |
| Q-13 | Quelle forme pour le résultat du cas d'usage ? | resolved | DEC-22 |
| Q-14 | Le client HTTP des tests de Symfony passe-t-il l'en-tête `Authorization` brut, comme FrankenPHP ? | resolved | Oui. Mesuré le 18 décembre 2026 (PHP 8.5.13, PHPUnit 13.5.2), dix cas : un test `WebTestCase` jetable envoie `$client->request('POST', '/probe-not-a-route', server: ['HTTP_AUTHORIZATION' => $header], content: 'grant_type=a')`, puis compare `$client->getRequest()->headers->get('Authorization')` à `$header` et `getContent()` au corps. Les dix en-têtes arrivent tels quels : l'exemple du brouillon, `basic` en minuscules, sans `:`, `Basic %%%`, encodé en pourcents, mot de passe vide, `Bearer xyz`, deux en-têtes joints par une virgule, la valeur vide, et une tabulation après `Basic` |
