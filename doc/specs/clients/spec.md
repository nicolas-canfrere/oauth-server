---
feature: clients
status: approved
state: in-progress
created: 2026-12-18
completed: none
brief: doc/specs/clients/brief.md
ticket: none
services: oauth-server
depends-on: doc/specs/keys/spec.md
---

# Spec — clients

Cette spec s'appuie sur celle de `keys` (`doc/specs/keys/spec.md`), déjà livrée. Un identifiant de cette autre spec
s'écrit toujours avec son préfixe : « `keys` CON-05 ». Un identifiant sans préfixe est de cette spec.

## 1. Intent

### 1.1 Problem

Le serveur sait signer un jeton, mais il ne connaît aucune application à qui le donner. `src/` n'a ni client, ni
table de clients, ni moyen de garder de quoi vérifier un secret sans pouvoir le relire. Or un secret partagé a les
défauts d'un mot de passe : il se devine s'il est faible, il fuit avec la base s'il y est en clair, et il n'est plus
un secret dès qu'il est livré dans une application mobile ou une page web. Ceux qui le subissent sont l'opérateur,
qui n'a aucun moyen d'enregistrer un client, et la feature suivante, `token-endpoint`, qui devra authentifier un
client.

### 1.2 Goal

Un opérateur enregistre en console un client confidentiel ou public, liste les clients, change un secret, désactive
et réactive un client. Le secret d'un client confidentiel est tiré par le serveur et montré une seule fois, par la
commande qui le crée ; la base n'en garde que l'empreinte. Le domaine sait dire si un secret présenté est celui d'un
client, et pourquoi il ne l'est pas.

### 1.3 Non-goals

- La route `POST /token`, HTTP Basic, la lecture du formulaire et la limitation de la force brute : feature
  `token-endpoint`.
- Un cas d'usage d'authentification dans `Core/Application`, et toute commande qui vérifie un secret (DEC-08).
- La distinction entre un secret envoyé par l'en-tête `Authorization` et par le corps (`client_secret_basic`,
  `client_secret_post`) : feature `token-endpoint` (DEC-07).
- L'authentification par signature (`private_key_jwt`) et le réglage de l'identifiant de l'émetteur.
- Les grants, les scopes et les adresses de redirection d'un client.
- L'enregistrement dynamique (RFC 7591, RFC 7592) et toute route HTTP d'administration.
- Supprimer un client (DEC-06), et changer son nom ou sa méthode d'authentification.
- Deux secrets valables en même temps (DEC-05), et un secret choisi par l'opérateur (DEC-04).
- Tout champ d'un client hors de la liste de DEC-02, et tout réglage (variable d'environnement, paramètre).

## 2. Glossary

« Opérateur » garde le sens de `keys` (`doc/specs/keys/spec.md:74`), et « refus », « motif » et « instant courant »
celui de `jwt`, que `keys` reprend (`doc/specs/keys/spec.md:48`). Un instant est une heure Unix en secondes
entières.

| Term | Definition | Name in the code |
|---|---|---|
| client | Une application enregistrée auprès du serveur : `client_id`, nom, méthode d'authentification, empreinte du secret, instant de création, instant de désactivation. Il n'a aucun autre champ (DEC-02) | new |
| `client_id` | L'identifiant d'un client : 22 caractères tirés par le serveur (INV-02). Il n'est pas secret | new |
| nom | Le texte lisible qui décrit un client, donné par l'opérateur (INV-04). Le `client_name` de la RFC 7591 | new |
| méthode d'authentification | L'une de `client_secret` et `none`, fixée à l'enregistrement (DEC-07, DEC-11) | `client_secret`, `none` ; new |
| client confidentiel | Un client dont la méthode d'authentification est `client_secret` | new |
| client public | Un client dont la méthode d'authentification est `none`. Il n'a ni secret ni empreinte du secret | new |
| secret | Les 43 caractères que le serveur tire pour un client confidentiel (INV-07). Le `client_secret` du protocole. Dans cette spec, « secret » seul ne désigne que lui : le `$secret` de `src/Core/Domain/Jwt/HmacSecret.php:10` et celui de `src/Core/Domain/Keys/KeySeal.php:13` gardent leur sens | new |
| empreinte du secret | Le SHA-256 du secret, en 64 chiffres hexadécimaux minuscules (INV-09). Toujours écrit « empreinte du secret » : « empreinte » seul désigne celle d'une clé dans `keys` | new |
| secret présenté | Une chaîne quelconque que quelqu'un donne comme étant le secret d'un client | new |
| vérifier un secret | Dire si un secret présenté est celui d'un client, par l'opération du CON-03 | new |
| état | L'un de « actif » et « désactivé ». Il se déduit de l'instant de désactivation (DEC-15) | `active`, `disabled` ; new |
| actif | État d'un client sans instant de désactivation | `active` ; new |
| désactivé | État d'un client qui a un instant de désactivation : la vérification d'un secret répond non pour lui | `disabled` ; new |
| enregistrer | Créer un client | `app:clients:register` ; new |
| changer le secret | Remplacer d'un coup le secret d'un client confidentiel par un secret nouveau (DEC-05) | `app:clients:change-secret` ; new |
| désactiver, réactiver | Faire passer un client actif à l'état désactivé ; l'inverse | `app:clients:disable`, `app:clients:enable` ; new |
| stockage des clients | Le port de `Core/Domain` qui garde les clients (CON-08), son double en mémoire et son adaptateur PostgreSQL | `ClientStoreInterface` ; new, sur le modèle de `src/Core/Domain/Keys/KeyStoreInterface.php:7` |

## 3. Invariants

Chaque règle cite entre crochets les exigences du brouillon OAuth 2.1 qu'elle applique. Leur texte est en section
4.1.

### 3.1 Business invariants

**Enregistrer un client**

| Id | Rule | Verified by |
|---|---|---|
| INV-01 | Enregistrer un client MUST ajouter au stockage un client actif qui porte la méthode d'authentification et le nom donnés, et l'instant courant pour instant de création [OAUTH21-18-2-1, OAUTH21-18-8.1.1-1] | SC-01, SC-02 |
| INV-02 | Le `client_id` d'un client enregistré MUST faire 22 caractères pris dans `A-Z`, `a-z`, `0-9`, `-` et `_`, qui se décodent du base64url en 16 octets [OAUTH21-18-1.7.1-2, OAUTH21-18-2.2-1, OAUTH21-18-A-1] | SC-01, SC-03 |
| INV-03 | `RegisterClientHandler` MUST refuser avec `unsupported_authentication_method`, sans ajouter de client, une méthode d'authentification qui n'est pas, caractère pour caractère, `client_secret` ou `none`, vide comprise. En commande, un argument vide est refusé avant (INV-31) | SC-04 |
| INV-04 | `RegisterClientHandler` MUST refuser avec `invalid_client_name`, sans ajouter de client, un nom qui n'est pas de l'UTF-8 valide, qui ne fait pas de 1 à 255 caractères Unicode, vide compris, ou qui contient un caractère de la catégorie Unicode `Cc` (U+0000 à U+001F, U+007F à U+009F), `Zl` (U+2028) ou `Zp` (U+2029). Tout autre nom MUST être enregistré tel quel, octet pour octet. En commande, un argument vide est refusé avant (INV-31) | SC-01, SC-04 |
| INV-05 | Enregistrer MUST NEVER refuser un nom parce qu'un autre client le porte | SC-03 |
| INV-06 | La méthode d'authentification d'un client, son `client_id`, son nom et son instant de création MUST NEVER changer après l'enregistrement [OAUTH21-18-2.1-2] | SC-06, SC-08 |

**Le secret**

| Id | Rule | Verified by |
|---|---|---|
| INV-07 | Le secret créé à l'enregistrement d'un client confidentiel, ou par un changement de secret, MUST faire 43 caractères pris dans `A-Z`, `a-z`, `0-9`, `-` et `_`, qui se décodent du base64url en 32 octets [OAUTH21-18-1.7.1-2, OAUTH21-18-7.7-1, OAUTH21-18-7.7-2, OAUTH21-18-7.7-3, OAUTH21-18-A-1] | SC-01, SC-03, SC-06 |
| INV-08 | Enregistrer un client public MUST NEVER créer de secret : le résultat n'en porte pas, et le client enregistré n'a pas d'empreinte du secret [OAUTH21-18-8.1-1, OAUTH21-18-9.3.1-1] | SC-02 |
| INV-09 | L'empreinte du secret enregistrée MUST être le SHA-256 des 43 octets ASCII du secret, écrit en 64 chiffres hexadécimaux minuscules. Le stockage MUST NEVER contenir le secret lui-même [OAUTH21-18-2.4-1] | SC-01, SC-15 |
| INV-10 | Changer le secret d'un client confidentiel, actif ou désactivé, MUST remplacer son empreinte du secret par celle d'un secret nouveau (INV-07), différent de celui qu'il remplace, rendre ce secret, et ne rien changer d'autre : l'état du client reste le même | SC-06, SC-07 |
| INV-11 | Changer le secret MUST être refusé avec `client_not_found` si aucun client n'a ce `client_id`, et avec `client_not_confidential` si le client est public. Rien ne change alors dans le stockage [OAUTH21-18-8.1-1, OAUTH21-18-9.3.1-1] | SC-07 |

**Désactiver et réactiver**

| Id | Rule | Verified by |
|---|---|---|
| INV-12 | Désactiver un client actif MUST lui donner l'instant courant pour instant de désactivation, sans toucher à son empreinte du secret | SC-08 |
| INV-13 | Réactiver un client désactivé MUST effacer son instant de désactivation, sans toucher à son empreinte du secret : le secret qui valait avant la désactivation vaut à nouveau | SC-08 |
| INV-14 | Désactiver et réactiver MUST être refusés avec `client_not_found` si aucun client n'a ce `client_id`. Désactiver un client désactivé MUST être refusé avec `client_already_disabled`, et réactiver un client actif avec `client_already_active`. Rien ne change alors dans le stockage | SC-09 |

**Vérifier un secret**

| Id | Rule | Verified by |
|---|---|---|
| INV-15 | Vérifier un secret MUST répondre `valid` si, et seulement si, le client existe, est confidentiel, est actif, et que le SHA-256 du secret présenté, pris octet pour octet sans le modifier, est égal à son empreinte du secret. Pour un client public, la réponse MUST NEVER être `valid`, quel que soit le secret présenté [OAUTH21-18-8.1-1, OAUTH21-18-9.3.1-1] | SC-05, SC-06, SC-08 |
| INV-16 | Quand la réponse n'est pas `valid`, elle MUST être celle du premier contrôle en échec, dans l'ordre du CON-03 : `unknown_client`, `public_client`, `disabled_client`, `wrong_secret` | SC-05 |

**Lister**

| Id | Rule | Verified by |
|---|---|---|
| INV-17 | La liste des clients MUST contenir chaque client, quel que soit son état, dans l'ordre de l'instant de création puis du `client_id` comparé octet par octet, avec son `client_id`, son nom, sa méthode d'authentification, son état et son instant de création, et rien d'autre | SC-10 |

**Garder le secret confidentiel**

| Id | Rule | Verified by |
|---|---|---|
| INV-18 | Un secret MUST être écrit une seule fois : sur la sortie standard de la commande qui le crée (CON-01). La sortie d'erreur d'une commande, la sortie standard de toute autre commande, le message d'un refus, le message et le contexte d'un log, et les colonnes de la table du CON-05 MUST NEVER contenir un secret, ni les 32 octets qu'il encode [OAUTH21-18-2.4-1] | SC-15 |

### 3.2 Technical invariants

| Id | Rule | Verified by |
|---|---|---|
| INV-30 | En cas de succès, une commande du CON-01 MUST écrire elle-même sur la sortie standard les lignes de son contrat et rien d'autre, et rendre le code 0 | SC-13 |
| INV-31 | En cas de refus, une commande du CON-01 MUST rendre le code 1, ne rien écrire elle-même sur la sortie standard, et écrire sur la sortie d'erreur une ligne qui commence par le motif suivi de `:`. Un argument manquant ou donné vide MUST se comporter comme un refus de motif `invalid_usage`. Ce que Symfony Console rejette lui-même avant d'appeler la commande (option inconnue, argument en trop) n'est pas un refus au sens de cette règle | SC-14 |
| INV-32 | Chaque événement du CON-06 MUST produire exactement un log, au niveau et avec le contexte que le CON-06 lui donne, sur le canal `app`. Un handler du CON-02 MUST NEVER produire d'autre log | SC-11 |
| INV-33 | Le double en mémoire du stockage des clients et son adaptateur PostgreSQL MUST passer la même suite de contrat | SC-12 |
| INV-34 | Il MUST NEVER exister deux clients de même `client_id` : la table du CON-05 refuse le second par sa clé primaire [OAUTH21-18-2.2-1] | SC-12 |
| INV-35 | La table du CON-05 MUST refuser une ligne dont la méthode d'authentification n'est ni `client_secret` ni `none`, une ligne `none` qui a une empreinte du secret, une ligne `client_secret` qui n'en a pas, et une empreinte du secret qui n'est pas faite de 64 chiffres hexadécimaux minuscules [OAUTH21-18-8.1-1, OAUTH21-18-8.1.1-1, OAUTH21-18-9.3.1-1] | SC-12 |
| INV-37 | Une chaîne d'octets qui n'est pas faite de 22 caractères pris dans `A-Z`, `a-z`, `0-9`, `-` et `_` MUST NEVER désigner un client : le stockage des clients rend pour elle l'absence de client ou le résultat `ClientNotFound` (CON-08), sans erreur, qu'elle soit vide, très longue ou de l'UTF-8 invalide | SC-12, SC-14 |
| INV-36 | La table du CON-05 et chacune de ses colonnes MUST porter un commentaire, posé par la migration qui les crée. Sa langue, l'anglais, et sa forme sont des règles de relecture (`doc/modules/postgresql.md:14-28`) | SC-16 |

## 4. Constraints

### 4.1 Stack and conventions

- **Couches** (`AGENTS.md:20`, `deptrac.yaml:62-69`) : `Core/Domain` porte le client, ses règles et le port du
  stockage ; `Core/Application` porte les cas d'usage ; `Infrastructure` porte l'adaptateur PostgreSQL ;
  `UserInterface` porte les commandes, qui n'appellent que `Core/Application`.
- **Cryptographie** (`AGENTS.md:24`) : `random_bytes`, `hash('sha256', …)` et `hash_equals` sont appelés depuis
  `Core/Domain`, comme `keys` le fait pour `random_bytes` et `sodium_crypto_secretbox`
  (`src/Core/Domain/Keys/KeySeal.php:25-30`). Aucun algorithme n'est écrit, et aucun port ne cache l'aléa ni le
  hachage. Les 16 octets d'un `client_id` et les 32 octets d'un secret viennent de `random_bytes`, appelé à chaque
  opération : c'est une règle de conception, qu'un test ne peut pas observer.
- **Tests** (`CONTRIBUTING.md:46-61`) : un cas d'usage se teste par son handler, avec le double en mémoire du port ;
  l'adaptateur se teste contre PostgreSQL ; les deux passent la même suite abstraite (INV-33). La vérification d'un
  secret (CON-03) a ses propres tests : c'est une règle du domaine qu'aucun handler n'appelle (DEC-08).
- **Nommage** (`AGENTS.md:49`) : `<Action>Command` ou `<Action>Query` + `<Action>Handler`, et
  `<Action>ConsoleCommand` comme `src/UserInterface/Cli/GenerateKeyConsoleCommand.php:17`.
- **Base de données** (`AGENTS.md:85`, `doc/modules/postgresql.md`) : une migration nouvelle, écrite à la main. La
  migration de `keys` (`migrations/Version20261214000000.php`) ne se modifie pas.
- **Logs** (`AGENTS.md:75-77`, `doc/logs.md`) : un refus est un événement normal, jamais un `error` ; les valeurs
  vont dans le contexte.
- **Secrets** : un paramètre qui reçoit un secret porte `#[\SensitiveParameter]`, comme
  `src/Core/Domain/Keys/KeySeal.php:15`.
- **Configuration** (`config/services.php:9-20`) : les services sont chargés depuis `src/` avec l'autowiring. Cette
  feature n'ajoute aucun réglage.
- **OpenAPI** : cette feature n'ajoute aucune route, `openapi.yaml` ne change pas.
- **Aucun identifiant de cette spec dans le code**, tests et commentaires compris. Les données de test vivent dans
  les dossiers de tests du dépôt.

**Constats d'essai.** PHP 8.5.13, libsodium 1.0.18, dans le conteneur `php` du dépôt, le 18 décembre 2026.

| Constat | Code exécuté | Étendue |
|---|---|---|
| Le base64url de 16 octets fait 22 caractères de `A-Z`, `a-z`, `0-9`, `-`, `_`, et `urlencode` ne le change pas | `Base64Url::encode(random_bytes(16))` (`src/Core/Domain/Jwt/Base64Url.php:9`), comparé à `/\A[A-Za-z0-9_-]{22}\z/` et à son `urlencode` | 10 000 tirages, tous différents |
| Le base64url de 32 octets fait 43 caractères du même alphabet, et `urlencode` ne le change pas | le même code avec `random_bytes(32)` et `{43}` | 10 000 tirages, tous différents |
| `hash('sha256', …)` rend 64 chiffres hexadécimaux minuscules | `hash('sha256', Base64Url::encode(random_bytes(32)))`, comparé à `/\A[0-9a-f]{64}\z/` | 1 secret |
| La règle du nom (INV-04) tient en une expression : elle rend 1 pour `Billing API`, `Facturation é€`, trois espaces, `a` + U+00A0 + `b`, `a` + U+200B + `b` et 255 fois `é` ; 0 pour la chaîne vide, 256 fois `é`, et un nom qui contient U+0000, U+0009, U+000A (au milieu ou à la fin), U+007F, U+0085, U+2028 ou U+2029 ; `false` pour l'octet `0xFF` | `preg_match('/\A[^\p{Cc}\p{Zl}\p{Zp}]{1,255}\z/u', $nom)` | Les 17 cas cités |
| PostgreSQL refuse un paramètre `text` qui n'est pas de l'UTF-8 valide, par une erreur (SQLSTATE 22021) et non par l'absence de ligne ; la chaîne vide, 10 000 fois `a` et `a` + U+0000 + `b` ne rendent aucune ligne, sans erreur | `PDO::prepare('SELECT kid FROM signing_key WHERE kid = ?')` puis `execute([$valeur])`, avec `pdo_pgsql` | Les 4 valeurs citées, dont l'octet `0xFF` |
| `client` n'est pas un mot-clé de PostgreSQL 18.7 (le service `postgres` du dépôt) : une table de ce nom se crée, avec une clé primaire `client_id` et les deux contraintes `CHECK` de `secret_hash` (CON-05) | `SELECT catcode FROM pg_get_keywords() WHERE word = 'client'`, qui ne rend aucune ligne ; puis `CREATE TABLE client (…)` et deux `INSERT`, dans une transaction annulée | 1 cas |

**Exigences du standard.** Le texte suivi est le brouillon OAuth 2.1, révision 18, du 11 décembre 2026
(`https://www.ietf.org/archive/id/draft-ietf-oauth-v2-1-18.txt`), lu à cette adresse le 18 décembre 2026. Un
identifiant se lit « standard, révision, section, numéro ». « définition » : phrase sans mot-clé RFC 2119, dont on
ne s'écarte pas sans faire autre chose que le protocole ; elle se traite comme un MUST.

| Identifiant | Texte du brouillon | Niveau | Appliquée par |
|---|---|---|---|
| `OAUTH21-18-1.7.1-2` | §1.7.1 : « The party that issues a value SHOULD document its length, and SHOULD take into account the limits of the components that will carry it. » | SHOULD | INV-02 et INV-07 fixent les deux longueurs ; le CON-07 les documente |
| `OAUTH21-18-2-1` | §2 : « Client registration MUST include: the client type as described in Section 2.1, client details needed by the grant type in use, such as redirect URIs as described in Section 2.3, and any other information required by the authorization server (e.g., application name, website, description, logo image, the acceptance of legal terms). » | MUST | INV-01 : la méthode d'authentification dit le type, et le serveur exige un nom. Aucun grant n'est géré : aucun ne demande de donnée (DEC-02) |
| `OAUTH21-18-2.1-2` | §2.1 : « A single client_id SHOULD NOT be treated as more than one type of client. » | SHOULD NOT | INV-06 |
| `OAUTH21-18-2.2-1` | §2.2 : « The client identifier is unique in the context of an authorization server. » | définition | INV-02, INV-34 |
| `OAUTH21-18-2.4-1` | §2.4 : « The authorization server MUST only rely on client authentication if the process of issuance/registration and distribution of the underlying credentials ensures their confidentiality. » | MUST | INV-09, INV-18. Ce que l'opérateur fait du secret après l'avoir lu est hors du serveur |
| `OAUTH21-18-7.7-1` | §7.7 : « The authorization server MUST prevent attackers from guessing access tokens, authorization codes, refresh tokens, resource owner passwords, and client credentials. » | MUST | INV-07, pour les secrets des clients. La limitation de la force brute est dans `token-endpoint` |
| `OAUTH21-18-7.7-2` | §7.7 : « The probability of an attacker guessing generated tokens (and other credentials not intended for handling by end-users) MUST be less than or equal to 2^(-128) […] » | MUST | INV-07 : 32 octets d'aléa, soit 2^-256 |
| `OAUTH21-18-7.7-3` | §7.7 : « […] and SHOULD be less than or equal to 2^(-160). » | SHOULD | INV-07 |
| `OAUTH21-18-8.1-1` | §8.1 : « […] authorization servers MUST NOT require client authentication of native app clients using a shared secret […] Authorization servers that still require a statically included shared secret for native app clients MUST treat the client as a public client (as defined in Section 2.1) and not accept the secret as proof of the client's identity. » | MUST NOT | INV-08, INV-11, INV-15, INV-35 : un client public ne peut pas recevoir de secret, et aucun secret ne vaut pour lui |
| `OAUTH21-18-8.1.1-1` | §8.1.1 : « […] native apps are classified as public clients, as defined in Section 2.1, and MUST be registered with the authorization server as such. Authorization servers MUST record the client type in the client registration details in order to identify and process requests accordingly. » | MUST | INV-01, INV-35 pour le second MUST. Le premier dépend de l'opérateur : le serveur ne peut pas vérifier qu'une application est native (section 8.1) |
| `OAUTH21-18-9.3.1-1` | §9.3.1 : « […] authorization servers MUST NOT require client authentication of browser-based applications using a shared secret […] Authorization servers that still require a statically included shared secret for browser-based applications MUST treat the client as a public client (as defined in Section 2.1), and not accept the secret as proof of the client's identity. » | MUST NOT | INV-08, INV-11, INV-15, INV-35 |
| `OAUTH21-18-A-1` | Annexe A : « VSCHAR = %x20-7E », A.1 : « client-id = *VSCHAR », A.2 : « client-secret = *VSCHAR » | définition | INV-02, INV-07 : l'alphabet du base64url est inclus dans `%x20-7E` |

Un écart entre le brief et le brouillon : la phrase de `OAUTH21-18-1.7.1-2` porte un second SHOULD, « take into
account the limits of the components that will carry it », que le résumé du brief ne reprend pas (Q-14).

### 4.2 Dependencies

- Allowed or to add : none. `ext-sodium` (`composer.json:11`) et `doctrine/dbal` sont déjà là.
- Forbidden : toute bibliothèque OAuth2, OpenID Connect, JWT, JWS, JWK ou JOSE (`AGENTS.md:24`) ;
  `symfony/password-hasher` et Symfony Security (DEC-04) ; `symfony/uid` (DEC-03) ; `doctrine/orm`.

### 4.3 Decisions

Les décisions DEC-01 à DEC-08 ont été prises par Nicolas au cadrage, le 18 décembre 2026, une par une (D1 à D8 du
brief).

#### DEC-01 — Un client s'enregistre et s'administre par des commandes console
- Choice: cinq commandes (CON-01). Aucune route HTTP.
- Rejected alternatives: une route d'administration.
- Reason: aucune authentification ne peut protéger une route tant que le serveur n'a pas de connexion des
  utilisateurs.
- ADR: none
- Supersedes: none

#### DEC-02 — L'enregistrement contient seulement ce que cette étape utilise
- Choice: `client_id`, nom, méthode d'authentification, empreinte du secret, instant de création, instant de
  désactivation, dont l'état se déduit (DEC-15). La liste est complète : un client n'a aucun autre champ.
- Rejected alternatives: les grants, les scopes et les adresses de redirection dès maintenant.
- Reason: ils seraient enregistrés sans que rien ne les lise. Aucun grant n'est géré, donc aucun ne demande de
  donnée (`OAUTH21-18-2-1`).
- ADR: none
- Supersedes: none

#### DEC-03 — Le `client_id` est une valeur aléatoire tirée par le serveur
- Choice: des octets de `random_bytes`, écrits en base64url. Le nom lisible est à côté.
- Rejected alternatives: un nom choisi par l'opérateur (`billing-api`) ; un UUID de `symfony/uid`.
- Reason: un nom choisi demande de contrôler ses caractères et ses doublons. Le base64url n'est pas changé par
  l'encodage des formulaires (section 4.1, constats d'essai), ce qui évite une erreur courante des clients avec
  HTTP Basic. `symfony/uid` n'est pas installé, et `random_bytes` suffit.
- ADR: none
- Supersedes: none

#### DEC-04 — Le serveur tire le secret et n'en garde que l'empreinte SHA-256
- Choice: 32 octets de `random_bytes`, soit une probabilité de 2^-256 de le deviner, et le SHA-256 du secret dans le
  stockage. Aucune entrée d'une commande ou d'un cas d'usage ne porte un secret choisi par l'appelant.
- Rejected alternatives: Argon2id ou bcrypt ; le scellement de `KeySeal`
  (`src/Core/Domain/Keys/KeySeal.php:25-32`).
- Reason: un hachage lent protège un mot de passe faible, qu'on retrouve en essayant une liste. Aucune liste ne
  contient 256 bits de hasard, et 118 ms par vérification (Argon2id par défaut, contre 0,0002 ms pour SHA-256,
  mesurés le 18 décembre 2026 dans l'image du projet sur un secret de 43 caractères : un ordre de grandeur, le
  script n'est pas dans le dépôt) offriraient à un inconnu de quoi occuper le serveur. Le scellement est
  réversible : le secret de scellement donnerait tous les secrets des clients. Cette décision ne tient que parce
  que le serveur tire le secret.
- ADR: none
- Supersedes: none

#### DEC-05 — Un client a un seul secret, remplacé d'un coup
- Choice: changer le secret remplace l'empreinte du secret. L'ancien secret cesse de valoir au même moment.
- Rejected alternatives: deux secrets valables en même temps, pour changer sans coupure.
- Reason: choix de Nicolas, contre la recommandation initiale. Conséquence acceptée : le client est coupé entre le
  changement au serveur et sa propre mise à jour.
- ADR: none
- Supersedes: none

#### DEC-06 — Un client s'arrête en le désactivant, et se réactive
- Choice: deux états, actif et désactivé. Aucune suppression.
- Rejected alternatives: supprimer le client ; le désactiver sans retour.
- Reason: des jetons émis plus tard désigneraient un client que plus rien ne décrit. Sans retour, un client
  désactivé par erreur devrait être réenregistré sous un autre `client_id`.
- ADR: none
- Supersedes: none

#### DEC-07 — La méthode d'authentification est fixée à l'enregistrement, et a deux valeurs
- Choice: par secret, ou `none`. Elle ne change plus (INV-06). Le type se déduit de la méthode : `none` fait un
  client public.
- Rejected alternatives: trois valeurs dès maintenant (`client_secret_basic`, `client_secret_post`, `none`) ; une
  méthode libre pour tout client confidentiel.
- Reason: la différence entre l'en-tête et le corps n'est lue que par `token-endpoint`, qui décidera s'il accepte
  HTTP Basic. Une méthode libre obligerait l'authentification par signature à revenir dessus, pour empêcher un
  client qui signe de retomber sur un secret.
- ADR: none
- Supersedes: none

#### DEC-08 — Vérifier un secret est une opération de `Core/Domain`, testée seule
- Choice: l'opération du CON-03, sans cas d'usage dans `Core/Application` ni commande. Jusqu'à `token-endpoint`,
  seuls ses tests l'appellent : c'est voulu, les deux features forment une étape et la branche de la seconde part
  de celle-ci.
- Rejected alternatives: un handler d'authentification dès maintenant ; une commande de contrôle.
- Reason: les motifs de refus et les logs d'un handler dépendent de choix de `token-endpoint`, il serait réécrit.
  Avec une commande, le secret passerait par la ligne de commande, et elle perd son intérêt dès que la route existe.
- ADR: none
- Supersedes: none

Les décisions DEC-09 à DEC-24 ont été retenues à la rédaction ; DEC-12 et DEC-22 ont été corrigées après la première
relecture de cette spec. DEC-09 à DEC-20 répondent aux questions ouvertes du
brief, à partir de ses suppositions. Nicolas les a toutes confirmées le 18 décembre 2026.

#### DEC-09 — Le `client_id` fait 16 octets, soit 22 caractères
- Choice: 16 octets de `random_bytes`.
- Rejected alternatives: 32 octets, comme le secret.
- Reason: le `client_id` n'est pas secret et n'a besoin que d'être unique : 2^128 valeurs y suffisent (DEC-20).
  Plus court, il ne se confond pas à l'œil avec un secret ni avec le `kid` d'une clé de `keys`, qui font 43 caractères.
- ADR: none
- Supersedes: none

#### DEC-10 — Les longueurs sont documentées dans le `README.md`
- Choice: une section du `README.md` (CON-07).
- Rejected alternatives: un document nouveau pour ceux qui développent un client ; les métadonnées du serveur.
- Reason: le dépôt n'a aucun document destiné aux développeurs de clients, et deux longueurs ne justifient pas d'en
  créer un. Les métadonnées de la RFC 8414 n'ont pas de champ pour cela.
- ADR: none
- Supersedes: none

#### DEC-11 — Les deux méthodes s'écrivent `client_secret` et `none`
- Choice: les mêmes textes dans le code, dans la base, dans l'argument de `app:clients:register` et dans la sortie
  de la liste. `none` vient de la RFC 7591. `client_secret` n'y existe pas : il couvre `client_secret_basic` et
  `client_secret_post`, que cette feature ne distingue pas (DEC-07).
- Rejected alternatives: `client_secret_post`, la seule méthode que le brouillon impose au serveur ; `secret`.
- Reason: `client_secret_post` affirmerait un choix que `token-endpoint` n'a pas fait. Si cette feature divise la
  valeur en deux, une migration nouvelle réécrit les lignes `client_secret` et change la contrainte du CON-05.
- ADR: none
- Supersedes: none

#### DEC-12 — Le nom est obligatoire, non unique, sans caractère de contrôle
- Choice: la règle de l'INV-04 : ni caractère de contrôle, ni séparateur de ligne ou de paragraphe. Le nom n'est ni
  rogné ni normalisé. Deux clients peuvent porter le même (INV-05).
- Rejected alternatives: un nom facultatif ; un nom unique ; un alphabet restreint à l'ASCII ; aucune limite de
  longueur.
- Reason: le `client_id` identifie, le nom décrit. Un saut de ligne, un autre caractère de contrôle ou un
  séparateur Unicode de ligne (U+2028, U+2029), que certains outils coupent comme un saut de ligne, casserait la
  ligne que la liste écrit par client (CON-01). 255 caractères suffisent à une
  description d'une ligne.
- ADR: none
- Supersedes: none

#### DEC-13 — Cinq commandes `app:clients:*`, et la méthode en premier argument
- Choice: `app:clients:register <méthode> <nom>`, sans valeur par défaut pour la méthode, puis `list`,
  `change-secret`, `disable` et `enable` (CON-01).
- Rejected alternatives: une option `--public` ; deux commandes d'enregistrement ; `client_secret` par défaut.
- Reason: le type est une décision de l'opérateur (`OAUTH21-18-8.1.1-1`), il l'écrit à chaque fois. Un argument
  accepte sans changer de forme la méthode que l'authentification par signature ajoutera. C'est la forme de
  `app:keys:generate <algorithme>` (`src/UserInterface/Cli/GenerateKeyConsoleCommand.php:27`).
- ADR: none
- Supersedes: none

#### DEC-14 — Une ligne étiquetée par valeur montrée
- Choice: les commandes qui montrent un secret écrivent `client_id <client_id>` puis `client_secret <secret>`, une
  valeur par ligne (CON-01). Les commandes d'état écrivent `<client_id> <état>`, comme celles de `keys`.
- Rejected alternatives: une seule ligne `<client_id> <secret>` ; du JSON.
- Reason: un secret montré une seule fois ne doit pas pouvoir se confondre avec l'identifiant. Deux lignes
  étiquetées se lisent à l'œil et se découpent par un script.
- ADR: none
- Supersedes: none

#### DEC-15 — L'état se déduit d'un instant de désactivation
- Choice: un instant de désactivation, absent tant que le client est actif. Réactiver l'efface. Aucun champ d'état.
- Rejected alternatives: un champ d'état ; un booléen.
- Reason: le précédent de `keys` (`src/Core/Domain/Keys/ServerKey.php:36-43`) : un état et un instant peuvent se
  contredire, l'instant seul ne le peut pas. L'instant dit en plus depuis quand.
- ADR: none
- Supersedes: none

#### DEC-16 — Les cas limites des commandes
- Choice: changer le secret d'un client désactivé est permis, et le laisse désactivé (INV-10). Désactiver un client
  désactivé et réactiver un client actif sont refusés (INV-14). Un client réactivé retrouve son secret (INV-13).
- Rejected alternatives: refuser de changer le secret d'un client désactivé ; accepter sans rien faire une
  désactivation ou une réactivation sans effet ; effacer l'empreinte du secret à la désactivation.
- Reason: après une compromission, l'opérateur désactive, change le secret, puis réactive : le premier refus
  l'obligerait à réactiver avec le secret compromis. Un refus dit à l'opérateur qu'il s'est trompé de client, comme
  `key_not_announced` dans `keys`. Effacer l'empreinte ferait de la désactivation un geste sans retour, contre
  DEC-06.
- ADR: none
- Supersedes: none

#### DEC-17 — La vérification reçoit le client déjà lu, et répond par une valeur parmi cinq
- Choice: le CON-03. L'appelant cherche le client dans le stockage et passe le client, ou son absence. La réponse
  est l'une des cinq valeurs du CON-03 : quatre disent pourquoi c'est non. L'opération ne lève rien, ne journalise rien et ne lit ni le stockage ni l'horloge. Les
  deux empreintes sont comparées par `hash_equals` ; l'opération ne cherche pas à durer autant dans chaque cas.
- Rejected alternatives: un simple booléen ; une opération qui lit elle-même le stockage ; calculer un SHA-256 même
  sans client, pour égaliser les durées.
- Reason: `token-endpoint` répondra la même erreur dans tous les cas de non, mais voudra journaliser la vraie
  cause. Une opération sans entrée-sortie se teste seule (DEC-08). Égaliser les durées ne cacherait rien : le
  `client_id` n'est pas un secret (brouillon §2.2), et la lecture en base de l'appelant varie bien plus qu'un
  SHA-256.
- ADR: none
- Supersedes: none

#### DEC-18 — La liste montre tous les clients, le nom en dernier
- Choice: une ligne par client, désactivés compris, dans l'ordre de l'INV-17 :
  `<client_id> <méthode> <état> <instant de création> <nom>`.
- Rejected alternatives: cacher les clients désactivés ; le nom en deuxième champ ; montrer l'instant de
  désactivation.
- Reason: un client désactivé se réactive par son `client_id`, qu'il faut pouvoir retrouver. Le nom peut contenir
  des espaces : en dernier, les quatre premiers champs se découpent toujours. L'instant de désactivation n'est pas
  demandé par le brief.
- ADR: none
- Supersedes: none

#### DEC-19 — Les motifs des clients rejoignent la liste unique, avec leur propre exception de refus
- Choice: les six motifs du CON-04 s'ajoutent à `RefusalReason` (`src/Core/Domain/Jwt/RefusalReason.php:7`), et le
  domaine lève la `RefusalException` existante (`src/Core/Domain/Jwt/RefusalException.php:7`). Les handlers lèvent
  une `ClientRefusedException` nouvelle dans `Core/Application`.
- Rejected alternatives: une liste de motifs propre aux clients ; déplacer `RefusalReason` hors de `Jwt` ;
  réutiliser `KeyRefusedException`.
- Reason: `keys` a déjà mis ses motifs dans cette liste (`keys` CON-05) : une seconde liste ferait deux
  conventions. Déplacer la liste changerait du code livré, hors du périmètre. Enregistrer un client ne refuse aucune
  clé : une exception par famille de cas d'usage est la règle de `keys` DEC-24.
- ADR: none
- Supersedes: none

#### DEC-20 — Le port suppose un `client_id` nouveau à l'ajout
- Choice: ajouter un client dont le `client_id` est déjà enregistré est hors du contrat du port. Le double en
  mémoire remplace le client, PostgreSQL refuse l'écriture par sa clé primaire (INV-34), et la suite de contrat ne
  couvre pas ce cas. Le handler ne retente pas : l'exception de la base n'est pas rattrapée.
- Rejected alternatives: retirer un `client_id` tant qu'il est pris ; un résultat « déjà présent » rendu par
  l'ajout.
- Reason: aucun contrat de cette spec n'ajoute un client sous un `client_id` existant : l'INV-33 ne porte que sur
  le contrat du port, et l'INV-06 sur les opérations des CON-01, CON-02 et CON-08. Deux tirages de 16 octets ne coïncident pas : il faudrait de l'ordre de 2^64 clients pour qu'une
  collision devienne probable. C'est la règle de `keys` DEC-27, et la base empêche de toute façon d'écraser un
  client.
- ADR: none
- Supersedes: none

#### DEC-21 — L'empreinte du secret s'écrit en hexadécimal, dans une colonne `text`
- Choice: les 64 chiffres hexadécimaux minuscules que rend `hash('sha256', …)`.
- Rejected alternatives: les 32 octets bruts dans une colonne `bytea` ; le base64url de ces octets.
- Reason: une colonne `bytea` demande une liaison et une lecture particulières
  (`src/Infrastructure/Persistence/DbalKeyStore.php:15-18`), sans rien apporter ici. En base64url, l'empreinte du secret
  ferait 43 caractères du même alphabet que le secret : en hexadécimal, les deux ne se confondent pas, et une
  contrainte de la table refuse un secret écrit par erreur dans cette colonne (INV-35).
- ADR: none
- Supersedes: none

#### DEC-22 — Chaque changement est une opération du port, qui n'écrit que ce qu'elle change
- Choice: remplacer l'empreinte du secret, désactiver et réactiver sont trois opérations du port (CON-08). Chacune
  contrôle que le client existe et que le changement s'applique, rend un résultat qui le dit, et ne change rien
  sinon. Dans l'adaptateur PostgreSQL, chacune est une seule écriture conditionnelle, qui ne touche que sa colonne
  (par exemple `UPDATE client SET disabled_at = … WHERE client_id = ? AND disabled_at IS NULL`). Si elle ne touche
  aucune ligne, une lecture dit pourquoi : aucun client n'a ce `client_id`, ou le changement ne s'applique pas.
  Confirmé par Nicolas le 18 décembre 2026, après la première relecture de cette spec.
- Rejected alternatives: une opération « enregistrer le client » qui réécrit toute la ligne ; un handler qui lit le
  client, décide, puis écrit ; une transaction qui verrouille la ligne (`SELECT … FOR UPDATE`), comme l'activation
  de `keys`.
- Reason: réécrire toute la ligne perdrait un changement fait entre la lecture et l'écriture : une désactivation
  effacée par un changement de secret lancé en même temps. Un contrôle dans le handler suivi d'une écriture
  laisserait dans le handler une branche qu'aucun test ne peut atteindre. Une écriture conditionnelle est atomique
  à elle seule : le verrou serait une règle qu'aucun test ne vérifie. L'activation de `keys` touche deux lignes,
  celle-ci une seule. La concurrence réelle n'est toujours pas testée (Q-13).
- ADR: none
- Supersedes: none

#### DEC-23 — Les logs des handlers se mêlent à la sortie des commandes en production
- Choice: comme `keys` DEC-25. En production, le canal `app` écrit sur la sortie standard
  (`config/packages/monolog.php:69-77`) : la ligne de log d'un enregistrement ou d'un changement de secret s'y
  ajoute aux lignes de la commande. Aucun log ne contient un secret (INV-18). INV-30 et INV-31 ne portent que sur
  ce que la commande écrit elle-même, et leurs scénarios tournent dans l'environnement de test, où le canal `app`
  n'écrit pas sur la sortie standard. Changer un secret et désactiver un client sont journalisés en `warning`.
- Rejected alternatives: envoyer les logs des commandes sur la sortie d'erreur ; ne rien journaliser ; `info` pour
  tous les événements.
- Reason: le précédent de `keys`. Un changement de secret et une désactivation arrêtent d'un coup un client qui
  marchait : ce sont les événements qu'on cherche le lendemain, comme la suppression d'une clé dans `keys` CON-13.
- ADR: none
- Supersedes: none

#### DEC-24 — La table s'appelle `client`
- Choice: `client`, au singulier, comme `signing_key`.
- Rejected alternatives: `oauth_client` ; `clients`.
- Reason: la base ne sert qu'à ce serveur, un préfixe n'y distingue rien. `client` n'est pas un mot-clé de
  PostgreSQL (section 4.1, constats d'essai).
- ADR: none
- Supersedes: none

#### DEC-25 — `Client` ne contrôle pas l'accord entre la méthode et l'empreinte
- Choice: `Client::register` reçoit la méthode et l'empreinte, et les garde telles quelles. Le handler, son seul
  appelant, tire un secret si, et seulement si, la méthode en demande un ; la contrainte
  `client_secret_hash_presence_check` (CON-05) refuse une ligne incohérente. Ajoutée le 18 décembre 2026 après une
  revue d'architecture. Confirmée par Nicolas le même jour.
- Rejected alternatives: déduire la méthode de l'empreinte, qui interdirait de diviser `client_secret` (DEC-11) ; une
  garde dans `Client::register`.
- Reason: aucun comportement attendu n'atteint cette garde, et le constructeur public, dont l'adaptateur se sert, ne
  contrôle pas non plus cette paire.
- ADR: none
- Supersedes: none

## 5. Contracts

### 5.1 Synchronous APIs

#### CON-01 — Commandes console des clients

```text
bin/console app:clients:register <méthode> <nom>
bin/console app:clients:list
bin/console app:clients:change-secret <client_id>
bin/console app:clients:disable <client_id>
bin/console app:clients:enable <client_id>
```

| Commande | Sortie standard en cas de succès | Refus possibles (CON-04) |
|---|---|---|
| `app:clients:register`, méthode `client_secret` | `client_id <client_id>`, puis `client_secret <secret>` | `unsupported_authentication_method`, `invalid_client_name`, `invalid_usage` |
| `app:clients:register`, méthode `none` | `client_id <client_id>` | les mêmes |
| `app:clients:list` | Une ligne par client, dans l'ordre de l'INV-17 : `<client_id> <méthode> <état> <instant de création> <nom>`. Rien s'il n'y a aucun client | aucun |
| `app:clients:change-secret` | `client_id <client_id>`, puis `client_secret <secret>` | `client_not_found`, `client_not_confidential`, `invalid_usage` |
| `app:clients:disable` | `<client_id> disabled` | `client_not_found`, `client_already_disabled`, `invalid_usage` |
| `app:clients:enable` | `<client_id> active` | `client_not_found`, `client_already_active`, `invalid_usage` |

- Chaque ligne se termine par un saut de ligne, et ses champs sont séparés par une espace. Dans la liste, le nom
  est tout ce qui suit la quatrième espace.
- `<méthode>` vaut `client_secret` ou `none` ; `<état>` vaut `active` ou `disabled`.
- Un instant s'écrit en UTC, à la seconde, sous la forme `2026-12-18T09:30:00Z`, comme
  `src/UserInterface/Cli/ListKeysConsoleCommand.php:39`.
- Aucune commande ne reçoit un secret, et aucune ne montre un secret déjà créé (INV-18).
- Chaque argument est déclaré facultatif à Symfony Console, et c'est la commande qui contrôle sa présence, par
  `ConsoleProtocol::filledArgument` (`src/UserInterface/Cli/ConsoleProtocol.php:36`) : un argument manquant ou vide
  est un refus `invalid_usage`, écrit par `ConsoleProtocol::refuseUsage` (`ConsoleProtocol.php:24`) avant d'appeler
  le handler (INV-31). `unsupported_authentication_method` et `invalid_client_name` ne viennent donc que d'un
  argument non vide. Une option inconnue ou un argument en trop sont rejetés par Symfony Console, hors de ce
  contrat.
- Un nom qui commence par `-` serait lu par Symfony Console comme une option : l'opérateur le donne après `--`
  (`app:clients:register none -- -nom`). C'est le comportement de Symfony Console, hors de ce contrat.
- Un `<client_id>` qui n'a pas la forme d'un `client_id` est un client inconnu : `client_not_found` (INV-37).
- Succès : INV-30. Les autres refus : INV-31, écrits par `ConsoleProtocol::refuse`
  (`src/UserInterface/Cli/ConsoleProtocol.php:16`).
- En production, une ligne de log du même processus peut s'ajouter sur la sortie standard (DEC-23) : les lignes
  de ce contrat sont celles que la commande écrit elle-même.
- Une panne de la base pendant une commande est hors de ce contrat : l'exception n'est pas rattrapée, et Symfony
  Console rend un code différent de 0. Il en va de même pour un `client_id` déjà pris (DEC-20).
- Version : 1.

#### CON-02 — Cas d'usage de `Core/Application`

| Handler | Reçoit | Rend |
|---|---|---|
| `RegisterClientHandler` | `RegisterClientCommand` : `authenticationMethod` (`string`), `name` (`string`) | `clientId` (`string`) et `secret` (`?string` : le secret d'un client confidentiel, `null` pour un client public) |
| `ListClientsHandler` | `ListClientsQuery`, sans champ | Une liste, dans l'ordre de l'INV-17, d'éléments `clientId` (`string`), `name` (`string`), `authenticationMethod` (`string` : `client_secret`, `none`), `state` (`string` : `active`, `disabled`), `createdAt` (`int`) |
| `ChangeClientSecretHandler` | `ChangeClientSecretCommand` : `clientId` (`string`) | Le nouveau secret (`string`) |
| `DisableClientHandler` | `DisableClientCommand` : `clientId` (`string`) | Rien |
| `EnableClientHandler` | `EnableClientCommand` : `clientId` (`string`) | Rien |

- Pour un refus, chaque handler lève une `ClientRefusedException`, définie dans `Core/Application` sur le modèle de
  `src/Core/Application/Keys/KeyRefusedException.php:7-15` : le motif dans une propriété publique `reason`, une
  chaîne, et un message fixe en anglais, qui ne reprend aucune valeur reçue.
- Ordre des contrôles : CON-04.
- Aucun handler ne rend ni ne lève un type de `Core/Domain`. Aucun ne reçoit un secret.
- Un `clientId` se compare octet pour octet, sans rognage ni changement de casse.
- Les handlers lisent l'instant courant sur `Psr\Clock\ClockInterface`, comme
  `src/Core/Application/Keys/ActivateKeyHandler.php:28` : l'heure Unix en secondes entières.
- Version : 1.

#### CON-03 — Vérifier un secret

Opération de `Core/Domain`, sans entrée-sortie (DEC-08, DEC-17). Son appelant, `token-endpoint`, n'existe pas
encore.

| Entrée | Valeur |
|---|---|
| le client | Le client que l'appelant a lu dans le stockage par son `client_id`, ou son absence |
| le secret présenté | Une chaîne d'octets quelconque, de longueur quelconque, vide comprise. Elle n'est ni rognée ni décodée |

Sortie : un cas de l'énumération `SecretVerification`, nouvelle, dont les cinq valeurs sont les chaînes ci-dessous.
C'est celle du premier contrôle en échec, dans cet ordre.

| Ordre | Contrôle en échec | Valeur |
|---|---|---|
| 1 | Aucun client n'est donné | `unknown_client` |
| 2 | Le client est public | `public_client` |
| 3 | Le client est désactivé | `disabled_client` |
| 4 | `hash('sha256', <secret présenté>)` n'est pas égal, par `hash_equals`, à l'empreinte du secret du client | `wrong_secret` |
| — | Aucun | `valid` |

L'opération ne lève aucune exception et ne produit aucun log. Version : 1.

#### CON-04 — Motifs de refus

Complète `keys` CON-05, dont toutes les lignes restent vraies. La liste des motifs reste fermée et s'allonge de :

| Motif | Cause |
|---|---|
| `unsupported_authentication_method` | INV-03 |
| `invalid_client_name` | INV-04 |
| `client_not_found` | INV-11, INV-14 |
| `client_not_confidential` | INV-11 |
| `client_already_disabled` | INV-14 |
| `client_already_active` | INV-14 |

**Enregistrer un client**, dans cet ordre : `unsupported_authentication_method`, `invalid_client_name`.

**Changer le secret**, dans cet ordre : `client_not_found`, `client_not_confidential`.

**Désactiver**, dans cet ordre : `client_not_found`, `client_already_disabled`.

**Réactiver**, dans cet ordre : `client_not_found`, `client_already_active`.

Les cinq valeurs du CON-03 ne sont pas des motifs de refus : elles n'entrent pas dans cette liste. `invalid_usage`
n'y entre pas non plus : c'est le motif des commandes, écrit par `ConsoleProtocol`
(`src/UserInterface/Cli/ConsoleProtocol.php:14`), que `RefusalReason` ne contient pas. Version : 3.

### 5.2 Messages and events

N/A — la feature n'émet et ne consomme aucun message.

### 5.3 Persistence

#### CON-05 — Table `client`

| Colonne | Type | Contrainte |
|---|---|---|
| `client_id` | `text` | Clé primaire (INV-34) |
| `name` | `text` | Non nul |
| `authentication_method` | `text` | Non nul. `client_secret` ou `none`, par une contrainte `CHECK` |
| `secret_hash` | `text` | L'empreinte du secret. Nul pour un client public. `CHECK` : 64 chiffres hexadécimaux minuscules s'il n'est pas nul. `CHECK` : non nul si, et seulement si, `authentication_method` vaut `client_secret` |
| `created_at` | `timestamptz(0)` | Non nul. L'instant de création |
| `disabled_at` | `timestamptz(0)` | L'instant de désactivation. Nul tant que le client est actif |

- Aucun index hors de la clé primaire.
- État d'une ligne : DEC-15. Contraintes : INV-35.
- Les instants s'écrivent et se lisent comme dans `src/Infrastructure/Persistence/DbalKeyStore.php:25` et `:41`.
  L'ordre de l'INV-17 est `created_at`, puis `client_id COLLATE "C"`, comme `DbalKeyStore.php:61`.
- Migration nouvelle, écrite à la main, avec `COMMENT ON TABLE` et `COMMENT ON COLUMN` en anglais (INV-36), sur le
  modèle de `migrations/Version20261214000000.php:21-65`. Sa descente supprime la table : tous les clients sont
  perdus, et leurs secrets ne se retrouvent pas.
- Version : 1.

#### CON-06 — Logs

Sur le canal `app`, par `Psr\Log\LoggerInterface`. Le message est un texte fixe en anglais ; les valeurs sont dans le
contexte, qui ne contient rien d'autre que les clés données.

| Événement | Niveau | Contexte |
|---|---|---|
| Un client est enregistré | `info` | `client_id`, `authentication_method` |
| Le secret d'un client est changé | `warning` | `client_id` |
| Un client est désactivé | `warning` | `client_id` |
| Un client est réactivé | `info` | `client_id` |

Un refus et une liste ne produisent aucun log. Version : 1.

#### CON-07 — Longueurs documentées

Une section du `README.md`, en français comme le reste du fichier, qui dit pour chaque valeur que le serveur émet :

| Valeur | Longueur | Alphabet |
|---|---|---|
| `client_id` | 22 caractères | `A-Z`, `a-z`, `0-9`, `-`, `_` (base64url, RFC 4648 §5, sans remplissage) |
| `client_secret` | 43 caractères | le même |

Elle dit aussi que ces longueurs peuvent grandir, et qu'un client ne doit donc pas les supposer fixes (brouillon
§1.7.1 : « Implementations MUST NOT assume that a value they receive fits within a particular length »). Ce texte se
vérifie à la relecture, pas par un test. Version : 1.

#### CON-08 — Stockage des clients

Le port `ClientStoreInterface`, dans `Core/Domain`. Il garde des clients, objets immuables de ces champs :

| Champ | Type | Valeur |
|---|---|---|
| `clientId` | `string` | INV-02 |
| `name` | `string` | INV-04 |
| `authenticationMethod` | `AuthenticationMethod`, énumération nouvelle | `ClientSecret` (`client_secret`) ou `None` (`none`) |
| `secretHash` | `?string` | L'empreinte du secret. `null` si, et seulement si, la méthode est `None` |
| `createdAt` | `int` | L'instant de création |
| `disabledAt` | `?int` | L'instant de désactivation. `null` tant que le client est actif |

| Opération | Rend |
|---|---|
| `add(Client $client): void` | Rien. Le `clientId` n'est pas déjà enregistré (DEC-20) |
| `find(string $clientId): ?Client` | Le client, ou `null` |
| `all(): list<Client>` | Tous les clients, dans l'ordre de l'INV-17 |
| `replaceSecretHash(string $clientId, string $secretHash): ClientChange` | `Applied` ; `ClientNotFound` ; `NotApplicable` si le client est public |
| `disable(string $clientId, int $now): ClientChange` | `Applied` ; `ClientNotFound` ; `NotApplicable` si le client est déjà désactivé |
| `enable(string $clientId): ClientChange` | `Applied` ; `ClientNotFound` ; `NotApplicable` si le client est déjà actif |

- `ClientChange` est une énumération nouvelle, à trois cas. Une opération qui ne rend pas `Applied` ne change rien.
  Une opération qui rend `Applied` ne change que ce qu'elle nomme (DEC-22).
- `find` et les trois changements acceptent toute chaîne d'octets pour `$clientId` (INV-37) : `token-endpoint` leur
  passera des valeurs reçues d'inconnus. Le double et l'adaptateur contrôlent d'abord sa forme (INV-02) : si elle
  n'est pas celle d'un `client_id`, ils rendent `null` ou `ClientNotFound`, et l'adaptateur n'envoie rien à la
  base, qui refuserait par une erreur de l'UTF-8 invalide (section 4.1, constats d'essai).
- Le port ne reçoit jamais un secret, seulement son empreinte.
- Les handlers traduisent `ClientNotFound` en `client_not_found`, et `NotApplicable` en `client_not_confidential`,
  `client_already_disabled` ou `client_already_active` selon l'opération.
- Version : 1.

### 5.4 Impact on other services

Aucun autre service n'appelle celui-ci, et aucun contrat livré ne change : la liste des motifs de `keys` CON-05
s'allonge sans qu'une ligne existante bouge. La feature `token-endpoint`, à venir, consommera le CON-03 et le
stockage des clients. Aucun déploiement à coordonner.

## 6. Design

**`Core/Domain`** (nouveau, dans `src/Core/Domain/Clients/`, à côté de `src/Core/Domain/Keys/`).

- *Client* : les six champs du glossaire, dans un objet immuable sur le modèle de
  `src/Core/Domain/Keys/ServerKey.php:7-19`. Il dit son état (DEC-15). Il garde la méthode choisie à
  l'enregistrement, sans la déduire de l'empreinte, et porte les trois changements : remplacer l'empreinte du secret, désactiver à
  un instant, réactiver. Le double en mémoire applique ces changements par lui, comme il le fait pour `ServerKey::activate`
  (`tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php:69`).
- *Méthode d'authentification* : la liste fermée `client_secret`, `none` (INV-03). Elle dit si un client qui s'en sert a un
  secret : seule `client_secret` en demande un.
- *Tirages* : le `client_id` (INV-02) et le secret (INV-07), écrits par `Base64Url::encode`
  (`src/Core/Domain/Jwt/Base64Url.php:9`) ; l'empreinte du secret (INV-09) ; la règle du nom (INV-04). Le domaine lève une `RefusalException` pour l'INV-03
  et pour l'INV-04, que le handler traduit comme `src/Core/Application/Keys/GenerateKeyHandler.php:27-32`. La
  classe qui porte chaque tirage et chaque règle est un choix du plan.
- *Vérifier un secret* : l'opération du CON-03.
- *Stockage des clients*, le port : CON-08.
- *Motifs* (`src/Core/Domain/Jwt/RefusalReason.php:7`) : la liste unique reçoit les six motifs du CON-04 (DEC-19).

**`Core/Application`** (nouveau, dans `src/Core/Application/Clients/`) porte les cinq cas d'usage du CON-02, sur le
modèle de `src/Core/Application/Keys/GenerateKeyHandler.php:25-46` pour la création et de
`src/Core/Application/Keys/ListKeysHandler.php:23-41` pour la liste. Chacun applique les règles du domaine, appelle
une opération du port, traduit son résultat ou un refus du domaine en `ClientRefusedException`, et journalise les
seuls événements du CON-06 (INV-32). `ChangeClientSecretHandler`, `DisableClientHandler` et `EnableClientHandler` ne
lisent pas le client avant d'appeler le port : le résultat de l'opération leur suffit.

**`Infrastructure`** porte l'adaptateur PostgreSQL du port, sur Doctrine DBAL, à côté de
`src/Infrastructure/Persistence/DbalKeyStore.php:21` et dans sa forme : SQL écrit à la main, une ligne lue vers un
client. Chaque changement y est une seule écriture conditionnelle (DEC-22). La migration du CON-05 s'ajoute dans
`migrations/`.

**`UserInterface`** porte les cinq commandes du CON-01, sur le modèle de
`src/UserInterface/Cli/GenerateKeyConsoleCommand.php:16-46` et de
`src/UserInterface/Cli/ListKeysConsoleCommand.php:15-46`, avec les aides de
`src/UserInterface/Cli/ConsoleProtocol.php:16-41`.

**Tests existants.** Un seul couvre déjà cette feature : `tests/Infrastructure/Persistence/SigningKeyTableTest.php:21`
échoue si une table ou une colonne n'a pas de commentaire, donc pour la table `client` dès que sa migration existe
(SC-16). Les autres sont des modèles pour des tests nouveaux, sans être modifiés :
`tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php:17` pour la suite de contrat du port,
`tests/UserInterface/Cli/KeyConsoleCommandsTest.php:16` pour les commandes, et
`tests/UserInterface/KeySecretsTest.php:55` pour la preuve qu'aucun secret ne sort.

### 6.1 Diagrams

#### Components

```mermaid
flowchart LR
    subgraph UI[UserInterface]
        CLI[Commandes app:clients:* — nouveau]
    end
    subgraph APP[Core/Application]
        CH[Handlers des clients — nouveau]
    end
    subgraph DOM[Core/Domain]
        CLIENT[Client, méthode d'authentification, tirages — nouveau]
        VERIFY[Vérifier un secret, CON-03 — nouveau]
        PORT[Stockage des clients, port — nouveau]
        REASON[RefusalReason — modifié]
    end
    subgraph INF[Infrastructure]
        DBAL[Adaptateur PostgreSQL — nouveau]
    end
    PG[(PostgreSQL, table client — nouveau)]
    TE[token-endpoint — feature à venir]
    CLI --> CH
    CH --> CLIENT
    CH --> PORT
    CH --> REASON
    VERIFY --> CLIENT
    DBAL -. implémente .-> PORT
    DBAL --> PG
    TE -. appellera .-> VERIFY
    TE -. appellera .-> PORT
```

#### Nominal flow

Un client confidentiel est enregistré, puis désactivé.

```mermaid
sequenceDiagram
    participant O as Opérateur
    participant C as Commande app:clients:*
    participant H as Handler
    participant D as Core/Domain
    participant S as Stockage des clients
    O->>C: app:clients:register client_secret "Billing API" (CON-01)
    C->>H: RegisterClientCommand (CON-02)
    H->>D: demande un client_id, un secret et l'empreinte du secret
    H->>S: ajoute le client, avec l'empreinte du secret seule (CON-05)
    H-->>C: clientId, secret
    C-->>O: client_id <client_id>, puis client_secret <secret>
    Note over O,C: le secret n'est montré que cette fois (INV-18)
    O->>C: app:clients:disable <client_id> (CON-01)
    C->>H: DisableClientCommand (CON-02)
    H->>S: désactive le client à l'instant courant
    S-->>H: Applied (CON-08)
    C-->>O: <client_id> disabled
```

#### States

```mermaid
stateDiagram-v2
    state "actif" as active
    state "désactivé" as disabled
    [*] --> active: enregistrer
    active --> disabled: désactiver
    disabled --> active: réactiver
    active --> active: changer le secret
    disabled --> disabled: changer le secret
```

## 7. Scenarios

**Conventions.**

- « Le serveur » désigne les handlers du CON-02 avec un stockage des clients vide au départ, une horloge que le
  scénario règle, et tous les logs capturés.
- `T0` est un instant quelconque. `T0 + n` est `n` secondes plus tard.
- « J'enregistre », « je change le secret », « je désactive », « je réactive », « je liste » appellent le handler du
  même nom. « Le client enregistré » est celui que le stockage rend pour le `clientId` rendu par le handler.
- « Je vérifie `<secret présenté>` pour `<client>` » lit le client dans le stockage par son `client_id`, puis
  appelle l'opération du CON-03 avec ce qu'il a rendu.
- « L'alphabet » désigne `A-Z`, `a-z`, `0-9`, `-` et `_`.

### SC-01 — Enregistrer un client confidentiel
Verifies: INV-01, INV-02, INV-04, INV-07, INV-09
```gherkin
Scenario: ce que l'enregistrement rend et garde
  Given le serveur, à T0
  When j'enregistre un client de méthode "client_secret" et de nom "Facturation é€ – API"
  Then le clientId rendu fait 22 caractères de l'alphabet
  And le secret rendu fait 43 caractères de l'alphabet, et se décode du base64url en 32 octets
  And le client enregistré a ce clientId, le nom "Facturation é€ – API" octet pour octet, la méthode "client_secret", T0 pour instant de création, et il est actif
  And son empreinte du secret est le SHA-256 des 43 caractères du secret rendu, en 64 chiffres hexadécimaux minuscules
```

### SC-02 — Enregistrer un client public
Verifies: INV-01, INV-08
```gherkin
Scenario: aucun secret n'est créé
  Given le serveur, à T0
  When j'enregistre un client de méthode "none" et de nom "Mobile app"
  Then le clientId rendu fait 22 caractères de l'alphabet
  And le secret rendu est null
  And le client enregistré a la méthode "none", T0 pour instant de création, il est actif, et il n'a pas d'empreinte du secret
```

### SC-03 — Deux enregistrements
Verifies: INV-02, INV-05, INV-07
```gherkin
Scenario: le même nom, deux clients
  Given le serveur
  When j'enregistre deux clients de méthode "client_secret" et de nom "Billing API"
  Then les deux enregistrements réussissent
  And les deux clientId rendus diffèrent
  And les deux secrets rendus diffèrent
  And le stockage contient deux clients
```

### SC-04 — Enregistrements refusés
Verifies: INV-03, INV-04
```gherkin
Scenario Outline: une méthode d'authentification qui n'existe pas
  Given le serveur
  When j'enregistre un client de méthode <méthode> et de nom "Billing API"
  Then le refus a le motif "unsupported_authentication_method"
  And le stockage ne contient aucun client

  Examples:
    | méthode               |
    | "client_secret_basic" |
    | "client_secret_post"  |
    | "private_key_jwt"     |
    | "None"                |
    | "client_secret "      |
    | ""                    |

Scenario Outline: un nom invalide
  Given le serveur
  When j'enregistre un client de méthode "none" et de nom <nom>
  Then le refus a le motif "invalid_client_name"
  And le stockage ne contient aucun client

  Examples:
    | nom                                       |
    | la chaîne vide                            |
    | 256 fois "é"                              |
    | "a" suivi de U+000A suivi de "b"          |
    | "a" suivi de U+000A                       |
    | "a" suivi de U+0000 suivi de "b"          |
    | "a" suivi de U+0009 suivi de "b"          |
    | "a" suivi de U+007F suivi de "b"          |
    | "a" suivi de U+0085 suivi de "b"          |
    | "a" suivi de U+2028 suivi de "b"          |
    | "a" suivi de U+2029 suivi de "b"          |
    | "a" suivi de l'octet 0xFF (UTF-8 invalide) |

Scenario Outline: un nom à la limite
  Given le serveur
  When j'enregistre un client de méthode "none" et de nom <nom>
  Then le client enregistré a ce nom, octet pour octet

  Examples:
    | nom                              |
    | "a"                              |
    | 255 fois "é"                     |
    | trois espaces                    |
    | " Billing API " (avec ses espaces) |

Scenario: la méthode est contrôlée avant le nom
  Given le serveur
  When j'enregistre un client de méthode "basic" et de nom vide
  Then le refus a le motif "unsupported_authentication_method"
```

### SC-05 — Vérifier un secret
Verifies: INV-15, INV-16
```gherkin
Scenario Outline: la valeur de la réponse
  Given le serveur, où j'ai enregistré deux clients confidentiels, C de secret S et C2 de secret S2, et un client public, P
  And <préparation>
  When je vérifie <secret présenté> pour <client>
  Then la réponse est <réponse>

  Examples:
    | préparation        | secret présenté                               | client                               | réponse         |
    | rien de plus       | S                                             | C                                    | valid           |
    | rien de plus       | S suivi de "x"                                | C                                    | wrong_secret    |
    | rien de plus       | S privé de son dernier caractère              | C                                    | wrong_secret    |
    | rien de plus       | S suivi d'un saut de ligne                    | C                                    | wrong_secret    |
    | rien de plus       | la chaîne vide                                | C                                    | wrong_secret    |
    | rien de plus       | l'empreinte du secret de C, ses 64 caractères | C                                    | wrong_secret    |
    | rien de plus       | S2                                            | C                                    | wrong_secret    |
    | rien de plus       | S                                             | un client_id que personne ne porte   | unknown_client  |
    | rien de plus       | S                                             | le client_id de C en majuscules      | unknown_client  |
    | rien de plus       | la chaîne vide                                | P                                    | public_client   |
    | rien de plus       | S                                             | P                                    | public_client   |
    | je désactive P     | la chaîne vide                                | P                                    | public_client   |
    | je désactive C     | S                                             | C                                    | disabled_client |
    | je désactive C     | S suivi de "x"                                | C                                    | disabled_client |
```

### SC-06 — Changer le secret
Verifies: INV-06, INV-07, INV-10, INV-15
```gherkin
Scenario: l'ancien secret cesse de valoir au même moment
  Given le serveur, où j'ai enregistré à T0 un client confidentiel C, de nom "Billing API" et de secret S1
  When à T0 + 60, je change le secret de C, et j'obtiens S2
  Then S2 fait 43 caractères de l'alphabet et diffère de S1
  And le client enregistré a pour empreinte du secret le SHA-256 de S2
  And son client_id, son nom, sa méthode "client_secret" et son instant de création T0 n'ont pas changé, et il est actif
  And je vérifie S2 pour C : valid
  And je vérifie S1 pour C : wrong_secret
```

### SC-07 — Changer le secret : client désactivé et refus
Verifies: INV-10, INV-11
```gherkin
Scenario: un client désactivé change de secret et reste désactivé
  Given le serveur, où j'ai enregistré un client confidentiel C de secret S1, et où je l'ai désactivé à T0
  When à T0 + 60, je change le secret de C, et j'obtiens S2
  Then le client enregistré est toujours désactivé, avec T0 pour instant de désactivation
  And je vérifie S2 pour C : disabled_client
  And après avoir réactivé C, je vérifie S2 pour C : valid, et S1 pour C : wrong_secret

Scenario Outline: un changement refusé
  Given le serveur, où j'ai enregistré un client confidentiel C et un client public P
  When je change le secret de <client>
  Then le refus a le motif <motif>
  And C a la même empreinte du secret qu'avant, et P n'en a toujours pas

  Examples:
    | client                             | motif                   |
    | un client_id que personne ne porte | client_not_found        |
    | le client_id de C en majuscules    | client_not_found        |
    | P                                  | client_not_confidential |
```

### SC-08 — Désactiver, puis réactiver
Verifies: INV-06, INV-12, INV-13, INV-15
```gherkin
Scenario: le secret d'avant vaut à nouveau
  Given le serveur, où j'ai enregistré à T0 un client confidentiel C, de secret S, et un autre client confidentiel C2, de secret S2
  When à T0 + 60, je désactive C
  Then le client enregistré C est désactivé, avec T0 + 60 pour instant de désactivation
  And son client_id, son nom, sa méthode, son instant de création et son empreinte du secret n'ont pas changé
  And je vérifie S pour C : disabled_client
  And C2 est toujours actif, et je vérifie S2 pour C2 : valid

  When à T0 + 120, je réactive C
  Then le client enregistré C est actif, sans instant de désactivation
  And son client_id, son nom, sa méthode, son instant de création et son empreinte du secret n'ont pas changé
  And je vérifie S pour C : valid

Scenario: un client public se désactive et se réactive
  Given le serveur, où j'ai enregistré un client public P
  When je désactive P, puis je le réactive
  Then le client enregistré P est actif, de méthode "none", sans empreinte du secret
```

### SC-09 — Désactivations et réactivations refusées
Verifies: INV-14
```gherkin
Scenario Outline: rien ne change
  Given le serveur, où j'ai enregistré deux clients confidentiels, A et D, et où j'ai désactivé D à T0
  When à T0 + 60, <opération>
  Then le refus a le motif <motif>
  And A est toujours actif, et D toujours désactivé avec T0 pour instant de désactivation

  Examples:
    | opération                                         | motif                   |
    | je désactive D                                    | client_already_disabled |
    | je réactive A                                     | client_already_active   |
    | je désactive un client_id que personne ne porte   | client_not_found        |
    | je réactive un client_id que personne ne porte    | client_not_found        |
    | je désactive le client_id de A en majuscules      | client_not_found        |
```

### SC-10 — Lister
Verifies: INV-17
```gherkin
Scenario: tous les clients, dans l'ordre
  Given le serveur
  And à T0, j'enregistre un client "client_secret" de nom "Billing API", B
  And à T0 + 10, j'enregistre un client "none" de nom "Mobile app", M
  And à T0 + 20, j'enregistre un client "client_secret" de nom "Billing API", B2, et je le désactive
  When je liste
  Then la liste a trois éléments, dans l'ordre B, M, B2
  And l'élément de B porte son clientId, le nom "Billing API", la méthode "client_secret", l'état "active" et createdAt T0
  And l'élément de M porte la méthode "none" et l'état "active"
  And l'élément de B2 porte l'état "disabled" et createdAt T0 + 20
  And aucun élément ne porte un secret, une empreinte du secret ni un instant de désactivation

Scenario: deux clients créés au même instant
  Given le serveur, où j'enregistre deux clients à T0
  When je liste
  Then les deux clients sont dans l'ordre croissant de leur clientId, comparé octet par octet

Scenario: aucun client
  Given le serveur
  When je liste
  Then la liste est vide
```

### SC-11 — Les logs
Verifies: INV-32
```gherkin
Scenario Outline: un événement, un log
  Given le serveur, où j'ai enregistré un client confidentiel C, puis vidé les logs capturés
  When <événement>
  Then exactement 1 log est écrit, de niveau <niveau>, dont le contexte a exactement les clés <clés>
  And la valeur de client_id est celle du client concerné

  Examples:
    | événement                                   | niveau  | clés                              |
    | j'enregistre un client "client_secret"      | info    | client_id, authentication_method  |
    | j'enregistre un client "none"               | info    | client_id, authentication_method  |
    | je change le secret de C                    | warning | client_id                         |
    | je désactive C                              | warning | client_id                         |

Scenario: une réactivation
  Given le serveur, où j'ai enregistré un client confidentiel C, puis désactivé C, puis vidé les logs capturés
  When je réactive C
  Then exactement 1 log est écrit, de niveau info, dont le contexte a exactement la clé client_id, qui vaut le client_id de C

Scenario Outline: aucun log
  Given le serveur, où j'ai enregistré un client confidentiel C et un client public P, puis vidé les logs capturés
  When <opération>
  Then aucun log n'est écrit

  Examples:
    | opération                                                  |
    | je liste                                                   |
    | j'enregistre un client de méthode "basic" (refus)          |
    | j'enregistre un client de nom vide (refus)                 |
    | je change le secret de P (refus)                           |
    | je change le secret d'un client_id inconnu (refus)         |
    | je réactive C, qui est actif (refus)                       |
    | je désactive un client_id inconnu (refus)                  |
```

Pour un enregistrement, la valeur de `authentication_method` est la méthode donnée.

### SC-12 — Le contrat du stockage des clients
Verifies: INV-33, INV-34, INV-35, INV-37
```gherkin
Scenario: la même suite pour le double et pour l'adaptateur
  Given un stockage des clients vide, en mémoire ou dans PostgreSQL
  Then un client ajouté se relit par son client_id, champ pour champ, qu'il soit confidentiel ou public, actif ou désactivé : nom octet pour octet, méthode, empreinte du secret ou son absence, instants à la seconde
  And un client_id inconnu rend l'absence de client
  And la chaîne vide, 10 000 fois "a", un client_id enregistré suivi de "=" et l'octet 0xFF rendent l'absence de client à la lecture, et ClientNotFound à chacun des trois changements, sans erreur
  And tous les clients se relisent dans l'ordre de l'instant de création, puis du client_id comparé octet par octet
  And remplacer l'empreinte du secret d'un client confidentiel, actif ou désactivé, rend Applied, et le client relu porte la nouvelle empreinte sans autre changement
  And remplacer celle d'un client_id inconnu rend ClientNotFound, et celle d'un client public rend NotApplicable ; dans les deux cas aucun client ne change
  And désactiver un client actif à un instant rend Applied, et le client relu porte cet instant sans autre changement
  And désactiver un client_id inconnu rend ClientNotFound, et un client désactivé rend NotApplicable, sans changer son instant de désactivation
  And réactiver un client désactivé rend Applied, et le client relu n'a plus d'instant de désactivation, sans autre changement
  And réactiver un client_id inconnu rend ClientNotFound, et un client actif rend NotApplicable
  And aucune de ces opérations ne change un autre client

Scenario: la base refuse un second client de même client_id (adaptateur PostgreSQL seulement)
  Given une ligne de la table client
  When une requête SQL insère une autre ligne de même client_id
  Then la base refuse la requête par une violation d'unicité, et la première ligne n'a pas changé

Scenario Outline: la base refuse une ligne incohérente (adaptateur PostgreSQL seulement)
  When une requête SQL insère dans la table client une ligne où <défaut>, le reste étant valide
  Then la base refuse la requête par une violation de contrainte CHECK

  Examples:
    | défaut                                                                              |
    | authentication_method vaut "client_secret_basic"                                    |
    | authentication_method vaut "none" et secret_hash vaut 64 fois "a"                   |
    | authentication_method vaut "client_secret" et secret_hash est nul                   |
    | authentication_method vaut "client_secret" et secret_hash est un secret de 43 caractères |
    | authentication_method vaut "client_secret" et secret_hash vaut 64 fois "A"          |
```

### SC-13 — Les sorties des commandes des clients
Verifies: INV-30
```gherkin
Scenario: enregistrer, lister, désactiver, réactiver, changer le secret
  Given l'application et sa base, sans client, et l'horloge au 18 décembre 2026 à 09:00:00 UTC
  When je lance app:clients:register client_secret "Billing API"
  Then le code est 0 et la sortie standard est exactement "client_id <id1>", un saut de ligne, "client_secret <s1>", un saut de ligne, où <id1> fait 22 caractères de l'alphabet et <s1> 43
  When à 09:00:10 UTC, je lance app:clients:register none "Mobile app"
  Then le code est 0 et la sortie standard est exactement "client_id <id2>" suivi d'un saut de ligne
  When je lance app:clients:disable <id2>
  Then le code est 0 et la sortie standard est "<id2> disabled" suivi d'un saut de ligne
  When je lance app:clients:list
  Then le code est 0 et la sortie standard est exactement, chaque ligne suivie d'un saut de ligne :
    """
    <id1> client_secret active 2026-12-18T09:00:00Z Billing API
    <id2> none disabled 2026-12-18T09:00:10Z Mobile app
    """
  When je lance app:clients:enable <id2>
  Then le code est 0 et la sortie standard est "<id2> active" suivi d'un saut de ligne
  When je lance app:clients:change-secret <id1>
  Then le code est 0 et la sortie standard est exactement "client_id <id1>", un saut de ligne, "client_secret <s2>", un saut de ligne, où <s2> fait 43 caractères de l'alphabet et diffère de <s1>

Scenario: aucun client
  Given l'application et sa base, sans client
  When je lance app:clients:list
  Then le code est 0 et la sortie standard est vide
```

### SC-14 — Les refus des commandes des clients
Verifies: INV-31, INV-37
```gherkin
Scenario Outline: un refus
  Given l'application et sa base, avec un client confidentiel actif de client_id <actif>, un client confidentiel désactivé de client_id <désactivé> et un client public de client_id <public>
  When je lance <commande>
  Then le code est 1, la sortie standard est vide, et la sortie d'erreur est une ligne qui commence par <motif> suivi de ":"

  Examples:
    | commande                                               | motif                             |
    | app:clients:register                                   | invalid_usage                     |
    | app:clients:register client_secret                     | invalid_usage                     |
    | app:clients:register client_secret ""                  | invalid_usage                     |
    | app:clients:register "" "Billing API"                  | invalid_usage                     |
    | app:clients:register none ""                           | invalid_usage                     |
    | app:clients:register client_secret_basic "Billing API" | unsupported_authentication_method |
    | app:clients:register none <"a", U+000A, "b">           | invalid_client_name               |
    | app:clients:change-secret                              | invalid_usage                     |
    | app:clients:change-secret inconnu                      | client_not_found                  |
    | app:clients:change-secret <l'octet 0xFF>               | client_not_found                  |
    | app:clients:change-secret <public>                     | client_not_confidential           |
    | app:clients:disable                                    | invalid_usage                     |
    | app:clients:disable inconnu                            | client_not_found                  |
    | app:clients:disable <10 000 fois "a">                  | client_not_found                  |
    | app:clients:disable <désactivé>                        | client_already_disabled           |
    | app:clients:enable                                     | invalid_usage                     |
    | app:clients:enable inconnu                             | client_not_found                  |
    | app:clients:enable <actif>                             | client_already_active             |
```

### SC-15 — Aucun secret ne sort
Verifies: INV-09, INV-18
```gherkin
Scenario: tout ce que le serveur écrit et garde pendant la vie d'un client
  Given l'application et sa base, sans client, et tous les logs capturés
  When je lance, dans cet ordre : app:clients:register client_secret "Billing API", qui montre le secret S1 ; app:clients:register none "Mobile app" ; app:clients:list ; app:clients:change-secret pour le premier client, qui montre le secret S2 ; app:clients:disable puis app:clients:enable pour le premier client ; app:clients:list ; app:clients:change-secret pour le client public (refus) ; app:clients:disable inconnu (refus)
  Then S1 apparaît une fois dans la sortie standard de la première commande, et S2 une fois dans celle du premier app:clients:change-secret
  And ni S1 ni S2, ni les 32 octets que chacun encode, n'apparaissent dans une autre sortie standard, dans une sortie d'erreur, ni dans le message ou le contexte d'un log
  And ni S1 ni S2, ni les 32 octets que chacun encode, n'apparaissent dans une colonne d'une ligne de la table client, chaque colonne lue comme un texte
  And la colonne secret_hash du premier client est le SHA-256 de S2, et celle du client public est nulle
```

### SC-16 — Les commentaires de la table
Verifies: INV-36
```gherkin
Scenario: aucune table ni colonne sans commentaire
  Given la base après les migrations, où la table client existe
  When je cherche, dans le schéma courant, chaque table sans commentaire et chaque colonne sans commentaire, hors de la table doctrine_migration_versions (la requête de doc/modules/postgresql.md, « Migrations : métadonnées obligatoires »)
  Then je n'en trouve aucune
```

## 8. Risks, observability and rollout

### 8.1 Risks

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| La base fuit | Faible | Les empreintes des secrets fuient | Un secret a 256 bits d'aléa : son SHA-256 ne permet pas de le retrouver (DEC-04). Aucun secret n'est en base (INV-18) |
| L'opérateur perd le secret, montré une seule fois | Moyenne | Le client ne peut plus s'authentifier | `app:clients:change-secret` en tire un nouveau |
| Changer un secret coupe le client jusqu'à sa mise à jour | Certaine | Le client est refusé pendant ce temps | Accepté (DEC-05). Le changement est journalisé en `warning` |
| L'opérateur enregistre une application native ou dans le navigateur avec `client_secret` | Moyenne | Le secret est livré à chaque utilisateur : il ne prouve plus rien | Le serveur ne peut pas vérifier le type déclaré (`OAUTH21-18-8.1.1-1`). La méthode est un argument obligatoire, sans valeur par défaut (DEC-13) |
| En production, la sortie d'une commande est collectée avec les logs du conteneur | Moyenne | Le secret montré par `register` ou `change-secret` se retrouve dans la collecte des logs | Lancer ces deux commandes dans une session que la collecte ne lit pas. L'exploitation est hors du périmètre du projet |
| En production, un script qui lit la sortie d'une commande y trouve aussi une ligne de log | Moyenne | Les lignes `client_id` et `client_secret` ne sont pas seules sur la sortie standard | Accepté (DEC-23). Les lignes de la commande se reconnaissent à leur étiquette (DEC-14) ; aucun log ne contient un secret |
| Deux changements lancés en même temps sur le même client | Faible | Un changement en efface un autre | Chaque changement est une seule écriture, qui ne touche que sa colonne (DEC-22). Non testé dans cette feature (Q-13) |
| La vérification d'un secret n'est appelée par aucun code de production | Certaine jusqu'à `token-endpoint` | Du code que seuls ses tests exercent | Voulu (DEC-08) : la feature suivante part de cette branche |
| Un nom trompeur imite celui d'un autre client, ou contient un caractère de format Unicode (catégorie `Cf` : sens d'écriture, largeur nulle) qui change son affichage | Faible | L'opérateur se trompe de client dans la liste | Le `client_id` identifie, et la liste le montre en premier, avant le nom. Les noms ne sont pas uniques, et la catégorie `Cf` reste permise : des écritures en ont besoin (DEC-12) |

### 8.2 Observability

- Logs : CON-06. Aucune donnée personnelle, aucun secret, aucune empreinte du secret (INV-18).
- Metrics : aucune métrique ajoutée. Les événements sont les logs du CON-06, et une commande d'opérateur est trop
  rare pour un compteur.
- Correlation : aucune. Une commande est une unité de travail à elle seule.

### 8.3 Rollout

- Feature flag : none. Aucun chemin existant ne change : la table est vide jusqu'au premier enregistrement.
- Deployment order :
  1. jouer la migration du CON-05 ;
  2. déployer l'application ;
  3. enregistrer les clients par `app:clients:register`.
- Rollback : revenir à la version précédente du code suffit, la table n'étant lue par rien d'autre. Descendre la
  migration supprime tous les clients (CON-05) : il faudrait les réenregistrer, sous d'autres `client_id` et avec
  d'autres secrets.

## 9. Open questions and assumptions

Q-01 à Q-12 sont les questions ouvertes du brief, dans son ordre.

| Id | Question or assumption | Status | Answer |
|---|---|---|---|
| Q-01 | Quelle longueur pour le `client_id` ? | resolved | 16 octets, 22 caractères (DEC-09). Confirmé par Nicolas le 18 décembre 2026 |
| Q-02 | Où documenter les longueurs (`OAUTH21-18-1.7.1-2`) ? | resolved | une section du `README.md` (DEC-10, CON-07). Confirmé par Nicolas le 18 décembre 2026 |
| Q-03 | Quels noms pour les deux valeurs de la méthode d'authentification ? | resolved | `client_secret` et `none`, partout ; une migration réécrit les lignes si `token-endpoint` divise la première (DEC-11). Confirmé par Nicolas le 18 décembre 2026 |
| Q-04 | Le nom d'un client : obligatoire, quels caractères, quelle longueur, unique ? | resolved | obligatoire, 1 à 255 caractères, sans caractère de contrôle, non unique (DEC-12, INV-04, INV-05). Confirmé par Nicolas le 18 décembre 2026 |
| Q-05 | Comment l'opérateur choisit-il le type, et quels noms pour les commandes ? | resolved | `app:clients:register <méthode> <nom>`, sans valeur par défaut, et quatre autres commandes `app:clients:*` (DEC-13). Confirmé par Nicolas le 18 décembre 2026 |
| Q-06 | Sous quelle forme la commande montre-t-elle le `client_id` et le secret, et que journalise le handler ? | resolved | deux lignes étiquetées (DEC-14) ; le log porte `client_id` et `authentication_method`, jamais le nom ni le secret (CON-06). Confirmé par Nicolas le 18 décembre 2026 |
| Q-07 | Comment l'état se garde-t-il ? | resolved | un instant de désactivation, que réactiver efface (DEC-15). Confirmé par Nicolas le 18 décembre 2026 |
| Q-08 | Que font les commandes dans les cas limites ? | resolved | DEC-16. Confirmé par Nicolas le 18 décembre 2026 |
| Q-09 | Que répond l'opération qui vérifie un secret, et qui cherche le client ? | resolved | cinq valeurs, le client lu par l'appelant (DEC-17, CON-03). Confirmé par Nicolas le 18 décembre 2026 |
| Q-10 | Que montre la liste ? | resolved | tous les clients, par instant de création puis `client_id`, le nom en dernier (DEC-18). Confirmé par Nicolas le 18 décembre 2026 |
| Q-11 | Où vivent les motifs de refus des clients ? | resolved | dans `RefusalReason`, avec une `ClientRefusedException` (DEC-19). Confirmé par Nicolas le 18 décembre 2026 |
| Q-12 | Que fait l'ajout d'un `client_id` déjà pris ? | resolved | hors du contrat du port ; la clé primaire le refuse (DEC-20, INV-34). Confirmé par Nicolas le 18 décembre 2026 |
| Q-13 | La concurrence de deux changements sur le même client n'a pas de scénario | non-blocking | Hypothèse : acceptée pour cette feature, comme `keys` Q-07 (DEC-22). Les trois résultats de chaque changement se testent en séquence (SC-12) |
| Q-14 | Le second SHOULD de la phrase de `OAUTH21-18-1.7.1-2` (tenir compte des limites des composants qui portent la valeur) n'a pas de ligne dans la liste des exigences visées | non-blocking | Hypothèse : tenu de fait, sans invariant : 22 et 43 caractères tiennent dans un en-tête HTTP et dans un formulaire |
