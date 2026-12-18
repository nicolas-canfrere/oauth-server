---
feature: keys
status: approved
state: done
created: 2026-12-14
completed: 2026-12-14
brief: doc/specs/keys/brief.md
ticket: none
services: oauth-server
depends-on: doc/specs/jwt/spec.md
---

# Spec — keys

Cette spec s'appuie sur celle de `jwt` (`doc/specs/jwt/spec.md`), déjà livrée. Un identifiant de cette autre spec
s'écrit toujours avec son préfixe : « `jwt` INV-14 ». Un identifiant sans préfixe est de cette spec.

## 1. Intent

### 1.1 Problem

Le serveur signe et vérifie un JWT avec une seule clé, donnée dans un fichier. Il ne sait ni créer une clé, ni la
garder, ni la publier, ni la remplacer. Or, au moment d'un remplacement, des jetons déjà signés et des copies de la
clé publique vivent hors du serveur : sortir l'ancienne clé trop tôt, ou signer avec la nouvelle trop tôt, fait
refuser des jetons valides. Ceux qui le subissent sont les API qui vérifient les jetons du serveur, et les étapes
suivantes du projet, qui émettront ces jetons.

### 1.2 Goal

Le serveur crée ses clés de signature, `RS256` et `ES256`, les garde chiffrées en base, publie leurs parties publiques dans un JWK Set
servi en HTTP, et les fait passer par trois états à la demande d'un opérateur. Un JWT signé avant une rotation se
vérifie encore avec le JWK Set publié après elle, et il est refusé une fois sa clé supprimée.

### 1.3 Non-goals

- Aller chercher un JWK Set par son URL, ou le garder en cache : un JWK Set lu vient d'un fichier donné.
- Les clés des clients, et les clés symétriques du serveur.
- Déclarer l'adresse du JWK Set (`jwks_uri`) dans des métadonnées.
- Le chiffrement JWE, dont les JWK chiffrées de la RFC 7517 §7.
- Les certificats (`x5c`, `x5t`, `x5u`) : ignorés, comme dans `jwt`.
- Révoquer un jeton : supprimer une clé refuse tous ses jetons.
- Une tâche planifiée : chaque changement d'état est demandé par une commande.
- Changer le secret de chiffrement des clés (rechiffrer les clés stockées).
- Vérifier un jeton directement contre les clés stockées : la vérification passe par un JWK Set donné.

## 2. Glossary

Les termes de `jwt` gardent leur sens : clé, charger une clé, JWK, jeton, en-tête, refus, motif, algorithme, type,
instant courant (`doc/specs/jwt/spec.md:44`).

| Term | Definition | Name in the code |
|---|---|---|
| empreinte | Le résultat du calcul de la RFC 7638 en SHA-256 sur une clé `RSA` ou `EC` : 43 caractères base64url (INV-01) | new |
| `kid` | L'identifiant d'une clé : membre `kid` d'une JWK, paramètre `kid` d'un en-tête | `kid`, déjà lu par `src/Core/Domain/Jwt/Key.php:274` |
| forme publique | Le texte JSON d'une clé `RSA` ou `EC` sans aucun membre privé (CON-07). Remplace celle de `jwt` | `Key::publicJwk()`, `src/Core/Domain/Jwt/Key.php:65` |
| JWK privée générée | Le texte JSON d'une clé que le serveur vient de créer, avec ses membres privés (CON-08) | new |
| JWK Set | Objet JSON dont le membre `keys` est un tableau de JWK (RFC 7517 §5, CON-09) | new |
| clé gardée | Une clé d'un JWK Set lu que le serveur a pu charger et qui n'est pas `oct` (INV-16). Seules les clés gardées servent à vérifier | new |
| clé du serveur | Une clé `RS256` ou `ES256` créée par le serveur et enregistrée dans la table du CON-10. Son `kid` est son empreinte | new |
| état | L'un de « annoncée », « active », « retirée ». Il se déduit des instants enregistrés (CON-10) | `announced`, `active`, `retired` ; new |
| annoncée | État d'une clé du serveur publiée qui n'a jamais signé | `announced` ; new |
| active | État de la clé du serveur qui signe pour son algorithme | `active` ; new |
| retirée | État d'une clé du serveur qui ne signe plus et reste publiée. « Retirée » ne veut jamais dire « sortie du JWK Set » | `retired` ; new |
| activer | Faire passer une clé annoncée à l'état active | new |
| forcer | Activer une clé avant la fin du délai d'annonce, à la demande explicite de l'opérateur | `--force` (CON-01) ; new |
| supprimer | Effacer une clé du serveur de la table : par son `kid` (`app:keys:remove`), ou en purgeant. Rien d'autre ne sort une clé du JWK Set publié. Une clé supprimée n'a plus d'état | new |
| purger | Supprimer toutes les clés retirées dont le délai de rétention est écoulé | `app:keys:prune` ; new |
| délai d'annonce | Nombre de secondes réglé par l'opérateur pour laisser aux lecteurs le temps de charger une clé créée | `KEY_ANNOUNCEMENT_DELAY` (CON-12) ; new |
| fin du délai d'annonce | Premier instant où une clé peut être activée sans forcer : son instant de création plus le plus grand de 3 600 secondes et du délai d'annonce (INV-23, DEC-29) | new |
| délai de rétention | Nombre de secondes entre le retrait d'une clé et le premier instant où elle peut être purgée | `KEY_RETENTION_DELAY` (CON-12) ; new |
| JWK Set publié | Le JWK Set écrit à partir de toutes les clés du serveur, servi par la route du CON-06 | new |
| secret de chiffrement | Les 32 octets sous lesquels les JWK privées générées sont scellées | `KEY_ENCRYPTION_SECRET` (CON-12) ; new |
| sceller, ouvrir | Chiffrer une JWK privée générée sous le secret de chiffrement ; la déchiffrer et la charger (CON-11) | new |
| opérateur | La personne qui lance les commandes du CON-01 | Aucun : un rôle humain, hors du code |

## 3. Invariants

Chaque règle cite entre crochets les exigences des standards qu'elle applique. Leur texte est en section 4.1.

### 3.1 Business invariants

**Empreinte et forme publique**

| Id | Rule | Verified by |
|---|---|---|
| INV-01 | L'empreinte d'une clé MUST être le base64url strict du SHA-256 des octets de ce texte, sans espace, sans retour à la ligne et sans échappement : `{"e":"<e>","kty":"RSA","n":"<n>"}` pour une clé `RSA`, `{"crv":"P-256","kty":"EC","x":"<x>","y":"<y>"}` pour une clé `EC`, où chaque valeur est celle de la JWK chargée [RFC7638-3-1, RFC7638-3-2, RFC7638-3-3, RFC7638-3.2-1, RFC7638-3.3-1, RFC7638-3.4-1] | SC-01, SC-02 |
| INV-02 | L'empreinte MUST NEVER dépendre d'un autre membre de la JWK : une clé privée et sa clé publique ont la même empreinte, avec ou sans `alg`, `kid`, `use`, `key_ops` ou membre inconnu [RFC7638-3-1, RFC7638-3.2.1-1] | SC-03 |
| INV-03 | L'empreinte d'une clé `oct` MUST être refusée avec `no_public_form` [RFC7638-7-1] | SC-04 |
| INV-04 | Une JWK dont un entier RSA commence par un octet nul, ou dont une coordonnée EC ne fait pas 32 octets, MUST NEVER avoir d'empreinte : son chargement est refusé (`jwt` INV-05, `jwt` INV-08) [RFC7638-7-2] | SC-04 |
| INV-05 | La forme publique d'une clé `RSA` ou `EC` MUST être un objet JSON qui contient, dans cet ordre, `kty`, `use` valant `sig`, `alg`, `kid` s'il était présent dans la JWK, puis `n` et `e`, ou `crv`, `x` et `y`, et aucun autre membre. Pour une clé `oct`, la demande MUST être refusée avec `no_public_form`. Cette règle remplace `jwt` INV-14 [RFC7517-4.3-3, RFC7517-9.2-1] | SC-05 |

**Créer une clé**

| Id | Rule | Verified by |
|---|---|---|
| INV-06 | Créer une clé pour `RS256` MUST produire une clé RSA dont le module fait 2 048 bits et dont `e` vaut `AQAB`, et pour `ES256` une clé sur la courbe P-256, toutes deux tirées par `openssl_pkey_new`. Tout autre algorithme, `HS256` compris, MUST être refusé avec `unsupported_algorithm` | SC-06 |
| INV-07 | La JWK privée générée MUST contenir exactement les membres du CON-08, dans son ordre, et son `kid` MUST être l'empreinte de la clé [RFC7518-6.3.2-2, RFC7517-4.5-1] | SC-06 |
| INV-08 | Dans une JWK privée générée `EC`, `x`, `y` et `d` MUST faire exactement 32 octets chacun : une valeur qu'OpenSSL rend plus courte MUST être complétée à gauche par des octets nuls [RFC7638-7-2] | SC-07 |
| INV-09 | Charger une JWK privée générée MUST rendre une clé qui peut signer et vérifier, liée à l'algorithme demandé, et dont l'empreinte est son `kid` | SC-06, SC-07 |

**Signer**

| Id | Rule | Verified by |
|---|---|---|
| INV-10 | Un JWT produit avec une clé qui a un `kid` MUST avoir pour en-tête exactement `{"alg":"<algorithme>","typ":"<type>","kid":<kid>}`, où `<kid>` est la chaîne JSON que rend `json_encode` sans option, échappements compris (`/` en `\/`, `é` en `\u00e9`). Avec une clé sans `kid`, l'en-tête MUST rester `{"alg":"<algorithme>","typ":"<type>"}`. Cette règle remplace `jwt` INV-16 [RFC7515-6-1] | SC-08 |
| INV-11 | Signer avec une clé du serveur MUST utiliser la clé active de l'algorithme demandé. Sans clé active pour cet algorithme, la signature MUST être refusée avec `no_active_key`. Une clé annoncée ou retirée MUST NEVER signer | SC-16, SC-23 |

**Écrire et lire un JWK Set**

| Id | Rule | Verified by |
|---|---|---|
| INV-12 | Un JWK Set écrit MUST être le texte `{"keys":[<k1>,<k2>,…]}`, sans espace, où chaque élément est une forme publique. Il MUST NEVER contenir un membre `d`, `p`, `q`, `dp`, `dq`, `qi` ou `k` [RFC7517-5-1, RFC7517-9.2-1] | SC-09 |
| INV-13 | Le JWK Set publié MUST contenir la forme publique de chaque clé du serveur, quel que soit son état, et rien d'autre, dans l'ordre de l'instant de création puis du `kid`. Sans clé du serveur, il MUST valoir `{"keys":[]}` | SC-09, SC-16 |
| INV-14 | La lecture d'un JWK Set MUST être refusée avec `malformed_key_set` si le texte n'est pas un objet JSON en UTF-8, ou si son membre `keys` manque ou n'est pas un tableau JSON. Un texte dont un nom de membre commence par U+0000 n'est pas un objet JSON (CON-09) [RFC7517-5-1] | SC-10 |
| INV-15 | À la lecture d'un JWK Set que l'INV-14 ne refuse pas, un membre autre que `keys` MUST être ignoré, et d'un membre écrit deux fois, seule la dernière valeur MUST compter [RFC7517-5-2, RFC7517-5-3] | SC-11 |
| INV-16 | Un élément de `keys` MUST être ignoré, sans refuser le JWK Set ni les autres éléments, s'il n'est pas un objet JSON, si son chargement sans algorithme de l'appelant est refusé quel qu'en soit le motif, ou si c'est une clé `oct`. Les autres éléments sont les clés gardées [RFC7517-5-4, RFC7638-7-1] | SC-11 |

**Vérifier avec un JWK Set**

| Id | Rule | Verified by |
|---|---|---|
| INV-17 | Avec un JWK Set, un jeton dont l'en-tête n'a pas de `kid` MUST être refusé avec `missing_key_id` [RFC7515-6-2] | SC-13 |
| INV-18 | Avec un JWK Set, un jeton dont le `kid` n'est, caractère pour caractère, celui d'aucune clé gardée MUST être refusé avec `unknown_key_id`. Le `kid` du jeton MUST NEVER servir à autre chose qu'à cette comparaison [RFC7515-6-2, RFC8725-3.10-2] | SC-13 |
| INV-19 | Avec un JWK Set, un jeton dont le `kid` est celui de plusieurs clés gardées MUST être refusé avec `ambiguous_key_id` [RFC7515-6-2, RFC7517-4.5-1] | SC-13 |
| INV-20 | La clé gardée que le `kid` désigne MUST être la seule clé essayée, et tous les contrôles de `jwt` s'appliquent avec elle : un jeton dont l'`alg` n'est pas l'algorithme de cette clé MUST être refusé avec `algorithm_mismatch`, quelle que soit sa signature | SC-12, SC-14 |
| INV-21 | Avec un JWK Set, les contrôles MUST s'appliquer dans l'ordre du CON-05 : le motif d'un refus est celui du premier contrôle en échec | SC-15 |

**Cycle de vie**

| Id | Rule | Verified by |
|---|---|---|
| INV-22 | Une clé créée MUST être enregistrée à l'état annoncée, avec l'instant courant pour instant de création | SC-16 |
| INV-23 | Activer une clé annoncée MUST être refusé avec `announcement_delay_not_elapsed` tant que l'instant courant est strictement inférieur à l'instant de création plus le plus grand de 3 600 secondes et du délai d'annonce, sauf si l'opérateur force. Le message du refus MUST donner ce premier instant permis, au format du CON-01 | SC-17, SC-18 |
| INV-24 | Activer une clé MUST la faire passer à l'état active avec l'instant courant pour instant d'activation, et faire passer la clé active du même algorithme, s'il y en a une, à l'état retirée avec le même instant pour instant de retrait. Les clés de l'autre algorithme MUST NEVER changer. L'opération du stockage qui fait ces deux changements MUST contrôler elle-même que la clé existe et qu'elle est annoncée, et ne rien changer sinon (DEC-22) | SC-16, SC-20, SC-28 |
| INV-25 | Il MUST NEVER y avoir plus d'une clé active par algorithme : l'opération d'activation du stockage, double en mémoire compris, retire toujours la clé active du même algorithme, et la table PostgreSQL le garantit en plus par un index unique (CON-10) | SC-20, SC-28 |
| INV-26 | Activer MUST être refusé avec `key_not_found` si aucune clé du serveur n'a ce `kid`, et avec `key_not_announced` si la clé est active ou retirée, forcé ou non. Aucune clé ne change alors d'état | SC-19 |
| INV-27 | Purger MUST supprimer chaque clé retirée dont l'instant de retrait plus le délai de rétention est inférieur ou égal à l'instant courant, et MUST NEVER supprimer une autre clé | SC-16, SC-21 |
| INV-28 | Supprimer une clé par son `kid` MUST l'effacer quel que soit son état, sans attendre aucun délai et sans changer l'état d'aucune autre clé. Si aucune clé du serveur n'a ce `kid`, la demande MUST être refusée avec `key_not_found` | SC-22 |
| INV-29 | Une clé supprimée ou purgée MUST NEVER figurer dans le JWK Set publié, et un jeton qu'elle a signé MUST être refusé avec `unknown_key_id` contre ce JWK Set | SC-16, SC-22 |

**Protéger les clés privées**

| Id | Rule | Verified by |
|---|---|---|
| INV-30 | La JWK privée générée MUST être enregistrée scellée, au format du CON-11. Le stockage MUST NEVER contenir en clair la valeur d'un membre `d`, `p`, `q`, `dp`, `dq` ou `qi` [RFC7517-7-1, RFC7517-9.2-1] | SC-24 |
| INV-31 | Ouvrir une clé scellée MUST être refusé avec `unreadable_key` si le déchiffrement échoue, si le texte déchiffré ne se charge pas, ou si l'empreinte de la clé chargée n'est pas le `kid` de l'enregistrement | SC-24 |
| INV-32 | Un secret de chiffrement qui n'est pas le base64 de la RFC 4648 §4 d'exactement 32 octets MUST faire refuser avec `invalid_configuration` la création d'une clé et la signature avec une clé du serveur. Les autres opérations MUST NEVER dépendre du secret de chiffrement : elles réussissent avec un secret invalide | SC-25 |
| INV-33 | Un délai d'annonce ou de rétention négatif MUST faire refuser avec `invalid_configuration` l'opération qui le lit (CON-12), `GetJwkSetHandler` compris | SC-25, SC-26 |
| INV-34 | Le message d'un refus, la sortie d'une commande, un log et une réponse HTTP MUST NEVER contenir le secret de chiffrement ni la valeur d'un membre `d`, `p`, `q`, `dp`, `dq` ou `qi`, ni sous sa forme base64url ni sous la forme de ses octets [RFC7517-9.2-1] | SC-32 |

### 3.2 Technical invariants

| Id | Rule | Verified by |
|---|---|---|
| INV-50 | Quand `GetJwkSetHandler` ne refuse pas, `GET /.well-known/jwks.json` MUST répondre 200 avec l'en-tête `Content-Type` valant exactement `application/jwk-set+json` et, pour corps, le JWK Set publié en UTF-8 [RFC7517-8.5.1-1] | SC-26 |
| INV-51 | Cette réponse 200 MUST porter un `Cache-Control` avec `public` et `max-age=N`, où N est le plus petit de 3 600 et du délai d'annonce | SC-26 |
| INV-52 | En cas de succès, une commande du CON-01 MUST écrire elle-même sur la sortie standard les lignes de son contrat et rien d'autre, et rendre le code 0 | SC-29, SC-31 |
| INV-53 | En cas de refus, une commande du CON-01 MUST rendre le code 1, ne rien écrire elle-même sur la sortie standard, et écrire sur la sortie d'erreur une ligne qui commence par le motif suivi de `:`. Un argument manquant ou donné vide MUST se comporter comme un refus de motif `invalid_usage`. Ce que Symfony Console rejette lui-même avant d'appeler la commande (option inconnue, argument en trop) n'est pas un refus au sens de cette règle | SC-30 |
| INV-54 | `app:jwt:sign` MUST exiger exactement une de `--key` et `--server-key`, et `--alg` avec `--server-key`. `app:jwt:verify` MUST exiger exactement une de `--key` et `--jwks`, et refuser `--alg` avec `--jwks`. Avec `--server-key`, un `--alg` donné vide MUST compter comme absent (DEC-28). Un fichier `--jwks` illisible, ou une de ces règles violée, MUST se comporter comme un refus de motif `invalid_usage` | SC-33 |
| INV-55 | Chaque événement du CON-13 MUST produire exactement un log, au niveau et avec le contexte que le CON-13 lui donne, sur le canal `app`. Un handler du CON-04 MUST NEVER produire d'autre log. Le log que le framework écrit pour une exception non rattrapée (CON-06) n'est pas un log de handler | SC-27 |
| INV-56 | Le double en mémoire du stockage des clés et son adaptateur PostgreSQL MUST passer la même suite de contrat | SC-28 |
| INV-57 | La table du CON-10 et chacune de ses colonnes MUST porter un commentaire, posé par la migration qui les crée. Sa langue, l'anglais, et sa forme sont des règles de relecture (`doc/modules/postgresql.md:14-26`) | SC-34 |

## 4. Constraints

### 4.1 Stack and conventions

- **Couches** (`AGENTS.md:20`, `deptrac.yaml:62-69`) : `Core/Domain` porte les règles et le port du stockage ;
  `Core/Application` porte les cas d'usage ; `Infrastructure` porte l'adaptateur PostgreSQL ; `UserInterface` porte
  les commandes et le contrôleur, qui n'appellent que `Core/Application`.
- **Cryptographie** (`AGENTS.md:24`) : `openssl_pkey_new`, `hash('sha256', …)`, `random_bytes` et
  `sodium_crypto_secretbox` sont appelés depuis `Core/Domain`, comme `jwt` le fait pour `openssl_sign`
  (`src/Core/Domain/Jwt/OpenSslPrivateKey.php:24`). Aucun algorithme n'est écrit.
- **Tests** (`CONTRIBUTING.md:23`, `CONTRIBUTING.md:53`) : un cas d'usage se teste par son handler, avec le double en
  mémoire du port ; l'adaptateur se teste contre PostgreSQL ; les deux passent la même suite abstraite (INV-56).
- **Nommage** (`AGENTS.md:49`) : `<Action>Command` ou `<Action>Query` + `<Action>Handler`, `<Action>Controller`,
  `<Action>ConsoleCommand` comme `src/UserInterface/Cli/SignJwtConsoleCommand.php:23`.
- **Base de données** : `doc/modules/postgresql.md` décrit ce que le dépôt attend (paquets, configuration PHP,
  services compose, cibles du `Makefile`, isolation des tests par transaction annulée, commentaires de migration).
  Cette spec l'applique sans s'en écarter.
- **Logs** (`AGENTS.md:59`) : un refus est un événement normal, jamais un `error`, sauf `unreadable_key` (CON-13).
- **OpenAPI** (`AGENTS.md:43`) : la route du CON-06 porte des attributs `OA\`, sur le modèle de
  `src/Shared/UserInterface/Http/ReadinessController.php:13-20`, et `openapi.yaml` est régénéré.
- **Aucun identifiant de cette spec dans le code**, tests et commentaires compris.

**Constats d'essai.** PHP 8.5.13, OpenSSL 3.5.7, libsodium 1.0.18, dans le conteneur `php` du dépôt, le 14 décembre
2026.

| Constat | Code exécuté | Étendue |
|---|---|---|
| Les détails d'une clé RSA générée portent `n`, `e`, `d`, `p`, `q`, `dmp1`, `dmq1`, `iqmp`, sans octet nul en tête, et `e` vaut `AQAB` | `openssl_pkey_get_details(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]))['rsa']` | 20 clés |
| La JWK privée écrite à partir de ces détails se charge par `Key::fromJwk`, signe et se vérifie | le même appel, puis `Key::fromJwk`, `sign`, `verify` | 20 clés RSA |
| Générer une clé RSA de 2 048 bits prend 8 à 45 ms | le même appel, chronométré | 20 clés |
| Les détails d'une clé EC générée rendent `x`, `y` ou `d` sur 31 octets au lieu de 32 | `openssl_pkey_get_details(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']))['ec']` | 4 000 clés : `x` 22 fois, `y` 20 fois, `d` 19 fois |
| Complétées à gauche à 32 octets, ces valeurs donnent une JWK que `Key::fromJwk` charge et qui signe | le même appel, `str_pad($v, 32, "\x00", STR_PAD_LEFT)`, puis `Key::fromJwk` | 200 clés EC |
| `sodium_crypto_secretbox_open` rend `false` pour un chiffré dont un octet a changé, et pour un autre secret | `sodium_crypto_secretbox` puis `sodium_crypto_secretbox_open` | 1 message |
| `json_encode` sans option écrit `/` en `\/` | `json_encode(['n' => 'a/b'])` | 1 cas |

**Exigences des standards.** Extraites du texte des RFC le 14 décembre 2026. « définition » : phrase sans mot-clé
RFC 2119, dont on ne s'écarte pas sans calculer autre chose ; elle se traite comme un MUST. « conseil » : mise en
garde sans mot-clé.

| Identifiant | Exigence | Niveau | Appliquée par |
|---|---|---|---|
| `RFC7638-3-1` | L'empreinte se calcule sur un objet JSON qui ne contient que les membres obligatoires de la clé | définition | INV-01, INV-02 |
| `RFC7638-3-2` | Cet objet n'a ni espace ni retour à la ligne, et ses membres sont triés par nom, dans l'ordre des points de code Unicode | définition | INV-01 |
| `RFC7638-3-3` | L'empreinte est le hachage des octets UTF-8 de cet objet | définition | INV-01 |
| `RFC7638-3.2-1` | Les membres hachés sont `crv`, `kty`, `x`, `y` pour une clé EC, `e`, `kty`, `n` pour une clé RSA, `k`, `kty` pour une clé symétrique | définition | INV-01 pour `RSA` et `EC`. L'empreinte d'une clé `oct` n'est pas construite (INV-03, DEC-15) |
| `RFC7638-3.2.1-1` | L'empreinte d'une clé privée est celle de sa clé publique | définition | INV-02 |
| `RFC7638-3.3-1` | Les caractères des noms et des valeurs sont écrits sans échappement | MUST | INV-01 |
| `RFC7638-3.4-1` | L'application choisit la fonction de hachage. Ceux qui recalculent l'empreinte utilisent la même | définition | INV-01 : SHA-256, la seule |
| `RFC7638-7-1` | L'empreinte d'une clé symétrique n'est pas montrée à qui n'a pas la clé | conseil | INV-03, INV-16 |
| `RFC7638-7-2` | Une clé n'est acceptée que dans son écriture correcte : sinon la même clé aurait plusieurs empreintes | conseil | INV-04, INV-08 |
| `RFC7517-4.5-1` | Dans un ensemble, des clés différentes ont des `kid` différents | SHOULD | INV-07, INV-19 |
| `RFC7517-5-1` | Un ensemble de clés a un membre `keys`, qui est un tableau | MUST | INV-12, INV-14 |
| `RFC7517-5-2` | Les noms d'un ensemble sont uniques : un doublon fait refuser l'ensemble, ou seul le dernier est gardé | MUST | INV-15 |
| `RFC7517-5-3` | Un membre inconnu de l'ensemble est ignoré | MUST | INV-15 |
| `RFC7517-5-4` | Une clé dont le `kty` est inconnu, à laquelle il manque un membre obligatoire ou dont une valeur est hors de ce qui est géré, est ignorée sans refuser tout l'ensemble | SHOULD | INV-16 |
| `RFC7517-7-1` | Une clé privée ou secrète n'est accessible qu'à ceux qui y ont droit | MUST | INV-30 |
| `RFC7517-8.5.1-1` | Un ensemble de clés servi sous le type `application/jwk-set+json` est encodé en UTF-8 | SHOULD | INV-50 |
| `RFC7517-9.2-1` | Les clés privées et symétriques ne sont jamais divulguées | MUST | INV-05, INV-12, INV-30, INV-34 |
| `RFC7517-4.3-3` | `use` et `key_ops` ne sont pas utilisés ensemble | SHOULD NOT | INV-05 : la forme publique écrit `use` et jamais `key_ops` |
| `RFC7515-6-1` | L'émetteur donne de quoi identifier la clé (`kid`) | SHOULD | INV-10 |
| `RFC7515-6-2` | Si la clé qui a signé ne peut pas être déterminée, la vérification échoue | définition | INV-17, INV-18, INV-19 |
| `RFC7518-6.3.2-2` | L'émetteur d'une clé privée RSA ajoute `p`, `q`, `dp`, `dq` et `qi` | SHOULD | INV-07 |
| `RFC7518-6.4-1` | Une clé symétrique porte `alg`, sauf autre moyen de connaître l'algorithme | SHOULD | Aucune règle : le serveur n'écrit aucune clé symétrique (Q-03) |
| `RFC8725-3.10-2` | Le `kid` reçu sert à chercher une clé : il est validé ou assaini pour ne créer aucune injection, SQL ou LDAP | conseil | INV-18 : le `kid` n'est jamais que comparé |

**Ce que cette spec remplace dans `jwt`.** Le fichier `doc/specs/jwt/spec.md` reçoit, à côté de chaque identifiant
ci-dessous, la mention « Remplacé par `doc/specs/keys/spec.md`, <identifiant> », et rien d'autre n'y change (DEC-17).

| Dans `jwt` | Remplacé par | Ce qui change |
|---|---|---|
| `jwt` INV-14, `jwt` CON-07, `jwt` SC-17 | INV-05, CON-07, SC-05 | La forme publique porte `use` |
| `jwt` INV-16, `jwt` SC-05 | INV-10, SC-08 | L'en-tête porte le `kid` de la clé qui en a un |
| `jwt` DEC-16 | DEC-09, DEC-10 | `kid` s'écrit à la signature et choisit la clé dans un JWK Set |
| `jwt` DEC-18 | DEC-05 | Le domaine écrit la JWK privée d'une clé qu'il vient de créer |
| `jwt` CON-01, `jwt` CON-02 | CON-02, CON-03 | `--server-key` et `--jwks` |
| `jwt` CON-04 | CON-05 | Motifs nouveaux, ordre des contrôles avec un JWK Set |

Tout le reste de `jwt` est inchangé, dont la vérification avec une seule clé (`--key`), où le `kid` du jeton ne
sert toujours à rien.

### 4.2 Dependencies

- Allowed or to add, à la version stable la plus récente que la période d'attente de 7 jours de `composer.json:36-40`
  permet, avec un caret explicite (`AGENTS.md:51`). Versions stables constatées par `composer show -a` le 14 décembre
  2026 :
  - `doctrine/dbal` `^4.6`
  - `doctrine/doctrine-bundle` `^3.4`, que `doctrine/doctrine-migrations-bundle` demande
  - `doctrine/doctrine-migrations-bundle` `^4.0`
  - `dama/doctrine-test-bundle` `^8.8`, en `require-dev`
  - un service PostgreSQL dans les fichiers compose (Q-01)
- Déjà présentes : `ext-openssl` et `ext-sodium` (`composer.json:10-11`).
- Forbidden : `doctrine/orm` ; toute bibliothèque JWT, JWS, JWK, JOSE ou OAuth2 (`AGENTS.md:24`) ; `symfony/scheduler`
  et `symfony/messenger`.

### 4.3 Decisions

Les décisions DEC-01 à DEC-14 ont été prises par Nicolas le 14 décembre 2026, une par une.

#### DEC-01 — Le `kid` d'une clé du serveur est son empreinte RFC 7638
- Choice: SHA-256, 43 caractères base64url.
- Rejected alternatives: un identifiant aléatoire ; une date de création.
- Reason: unique par construction, jamais réutilisable pour une autre clé, recalculable par un tiers, sans compteur
  ni registre. Les deux autres demandent de garantir l'unicité soi-même.
- ADR: none
- Supersedes: none

#### DEC-02 — Une clé active par algorithme, `RS256` et `ES256`
- Choice: au plus une clé active par algorithme. Celui qui signe dit quel algorithme il veut. Plusieurs clés
  annoncées ou retirées du même algorithme sont permises.
- Rejected alternatives: une seule clé active, en `RS256` ; une seule clé active, d'un algorithme réglable.
- Reason: `RS256` est le plus largement accepté, `ES256` donne des jetons plus courts. Un JWK Set à deux types de
  clés exerce le choix par `kid` même hors rotation.
- ADR: none
- Supersedes: none

#### DEC-03 — Les clés sont gardées dans PostgreSQL
- Choice: une table (CON-10), lue par un adaptateur DBAL derrière un port de `Core/Domain`. La base entre dans le
  projet avec cette feature, selon `doc/modules/postgresql.md`.
- Rejected alternatives: un fichier par clé sous `var/` ; installer la base dans une étape à part, avant.
- Reason: les instants d'une clé sont des données, « une seule clé active par algorithme » devient une contrainte
  que la base garantit, et plusieurs instances du serveur voient les mêmes clés.
- ADR: none
- Supersedes: none

#### DEC-04 — Une clé privée stockée est scellée par `ext-sodium`
- Choice: `sodium_crypto_secretbox`, un nonce aléatoire par clé, sous un secret de 32 octets donné par une variable
  d'environnement (CON-11, CON-12). Ce n'est pas le JWE que la RFC 7517 §7 recommande. Le secret ne se change pas
  dans cette feature.
- Rejected alternatives: stocker en clair et s'en remettre aux droits de la base ; écrire JWE.
- Reason: une copie de la base ne suffit plus à signer, et un chiffré altéré est détecté. JWE ferait entrer un
  standard entier pour un besoin interne.
- ADR: none
- Supersedes: none

#### DEC-05 — La clé stockée est une JWK privée générée, écrite une seule fois
- Choice: le domaine écrit la JWK privée d'une clé au moment où il la crée (CON-08), et à aucun autre moment : une
  clé chargée ne sait toujours pas rendre ses membres privés. La clé se relit par `Key::fromJwk`. Remplace `jwt`
  DEC-18.
- Rejected alternatives: un PEM PKCS#8, qui demande un second chargeur avec ses propres contrôles ; une opération
  « forme privée » sur toute clé chargée, qui ouvre une sortie de plus pour un secret.
- Reason: un seul chemin de chargement, déjà contrôlé. `RFC7518-6.3.2-2` est tenue.
- ADR: none
- Supersedes: none

#### DEC-06 — Une clé est annoncée avant de signer
- Choice: l'état annoncée et le délai d'annonce.
- Rejected alternatives: la clé signe dès sa création, en comptant sur les lecteurs pour recharger le JWK Set
  devant un `kid` inconnu.
- Reason: c'est la seule parade à « signer trop tôt » que le serveur maîtrise seul.
- ADR: none
- Supersedes: none

#### DEC-07 — Un opérateur déclenche chaque transition, par une commande
- Choice: créer, activer, purger et supprimer sont quatre commandes (CON-01). Rien ne change d'état seul.
- Rejected alternatives: une seule commande qui applique tout ce que les dates permettent ; un planificateur.
- Reason: chaque geste est délibéré et se montre seul. Une tâche planifiée est de l'exploitation, hors du projet.
- ADR: none
- Supersedes: none

#### DEC-08 — Deux délais réglables, 24 heures par défaut
- Choice: délai d'annonce et délai de rétention, en secondes, 86 400 chacun par défaut (CON-12). Ils sont lus au
  moment de l'opération et appliqués aux instants enregistrés : changer un réglage vaut pour les clés déjà créées,
  dans la limite du plancher de 3 600 secondes pour l'annonce (DEC-29).
- Rejected alternatives: des défauts d'une heure ; déduire la rétention d'une durée de vie maximale des jetons, qui
  n'existe pas encore ; deux constantes dans le code, qui obligeraient à attendre 24 heures pour constater une
  rotation en développement.
- Reason: 24 heures couvrent les caches de JWK Set courants et des jetons d'une journée. L'étape qui émettra des
  jetons devra vérifier que leur durée de vie, plus la tolérance, reste sous le délai de rétention. Elle devra aussi
  couvrir une baisse de ce délai : il s'applique aux clés déjà retirées, dont des jetons émis avant la baisse peuvent
  être encore valides.
- ADR: none
- Supersedes: none

#### DEC-09 — Avec un JWK Set, le `kid` du jeton est obligatoire et choisit seul la clé
- Choice: `missing_key_id` sans `kid`, `unknown_key_id` si aucune clé gardée ne le porte. Une seule clé est essayée.
  Avec une clé donnée seule (`--key`), le `kid` du jeton reste sans effet. Remplace `jwt` DEC-16 pour la
  vérification.
- Rejected alternatives: sans `kid`, essayer chaque clé du bon algorithme (RFC 7515, annexe D).
- Reason: un jeton forgé coûte au plus une vérification de signature, et l'`alg` du jeton ne trie jamais les clés.
- ADR: none
- Supersedes: none

#### DEC-10 — La forme publique porte `use: sig`, et l'en-tête porte le `kid`
- Choice: une seule forme publique, `kty`, `use`, `alg`, `kid`, puis les membres de la clé (INV-05). Toute clé qui a
  un `kid`, du serveur ou donnée dans un fichier, l'écrit dans l'en-tête des JWT qu'elle signe (INV-10), à la suite
  de `alg` et `typ`. Remplace `jwt` INV-14, `jwt` INV-16 et `jwt` DEC-16 pour la signature.
- Rejected alternatives: ajouter `use` dans le JWK Set seulement, ce qui fait deux formes publiques ; garder la forme
  de `jwt` ; n'écrire le `kid` que pour les clés du serveur, ce qui fait deux chemins de signature.
- Reason: toute clé chargée est une clé de signature (`jwt` INV-11), donc `use: sig` est toujours vrai, et beaucoup
  de lecteurs filtrent dessus. Une seule règle d'en-tête vaut pour toutes les clés. Le texte du `kid` suit `jwt`
  DEC-30 (`json_encode` sans option).
- ADR: none
- Supersedes: none

#### DEC-11 — Le JWK Set est servi sous `/.well-known/jwks.json`
- Choice: `GET /.well-known/jwks.json`, `Content-Type: application/jwk-set+json`, `Cache-Control` public avec un
  `max-age` égal au plus petit de 3 600 et du délai d'annonce.
- Rejected alternatives: `GET /jwks` ; le type `application/json` ; un `max-age` égal au délai d'annonce.
- Reason: c'est le chemin que les outils essaient par usage, bien qu'aucun registre ne l'enregistre. Le type est
  celui de la RFC 7517 §8.5. `max-age` ne dépasse pas le délai d'annonce, ni une heure, car il borne aussi le temps
  pendant lequel un lecteur accepte encore une clé supprimée. Ce plafond d'une heure est aussi le plancher de
  l'attente avant une activation (DEC-29).
- ADR: none
- Supersedes: none

#### DEC-12 — Une clé compromise se supprime par son `kid`, sans promotion
- Choice: `app:keys:remove <kid>` efface la clé quel que soit son état. Si elle était active, l'algorithme n'a plus
  de clé qui signe jusqu'à une activation.
- Rejected alternatives: promouvoir d'office une clé annoncée ; laisser la suppression à plus tard.
- Reason: c'est le cas où l'on n'a pas le temps d'écrire le code. Une promotion d'office serait une exception
  cachée au calendrier.
- ADR: none
- Supersedes: none

#### DEC-13 — L'activation peut être forcée, par une option explicite
- Choice: `--force` passe outre le délai d'annonce, et seulement lui. Sans l'option, le délai vaut pour toute clé,
  la première comprise. Une activation forcée avant la fin du délai d'annonce est journalisée en `warning` (CON-13).
- Rejected alternatives: baisser le réglage le temps de l'urgence, ce qui ne laisse aucune trace ; une exception
  automatique pour la première clé, qui ne couvre pas la suite d'une compromission.
- Reason: une seule règle, une seule exception, délibérée et visible.
- ADR: none
- Supersedes: none

#### DEC-14 — `app:jwt:verify` lit un JWK Set depuis un fichier
- Choice: `--jwks <fichier>` à la place de `--key`. Aucun accès réseau.
- Rejected alternatives: produire le JWK Set sans le lire, et prouver le critère en extrayant une clé à la main.
- Reason: le critère de l'étape se constate de bout en bout, et les règles de lecture de la RFC 7517 §5 ont un
  lecteur à qui s'appliquer.
- ADR: none
- Supersedes: none

Les décisions suivantes ont été prises pendant la rédaction.

#### DEC-15 — L'empreinte d'une clé `oct` ne se calcule pas
- Choice: refus `no_public_form`, le motif de la forme publique.
- Rejected alternatives: calculer `{"k":…,"kty":"oct"}`, comme la RFC 7638 §3.2 le définit.
- Reason: rien ici n'a besoin de cette empreinte, et la RFC 7638 §7 avertit qu'elle renseigne sur le secret. Ne pas
  la calculer tient le conseil par construction.
- ADR: none
- Supersedes: none

#### DEC-16 — Dans un JWK Set lu, une clé `oct` ou sans `alg` est ignorée, et deux clés de même `kid` sont ambiguës
- Choice: un élément `oct` n'est jamais une clé gardée. Un élément sans `alg` ne se charge pas (`algorithm_required`)
  et est donc ignoré : `--alg` est interdit avec `--jwks`. Un `kid` porté par deux clés gardées fait refuser le
  jeton qui le cite (`ambiguous_key_id`), pas le JWK Set.
- Rejected alternatives: garder une clé `oct` ; déduire l'algorithme du `kty` ; refuser tout JWK Set qui a un `kid`
  en double ; prendre la première ou la dernière des deux clés.
- Reason: un secret lu dans un document public permet à quiconque de forger un jeton `HS256`. Une clé liée à un
  seul algorithme au chargement est une règle de `jwt` (`jwt` DEC-08) ; les JWK Set des clients la rediscuteront.
  L'ordre des clés n'a pas de sens (RFC 7517 §5.1), donc en choisir une par sa position serait arbitraire, et la
  RFC admet deux clés de même `kid` dans un ensemble (§4.5).
- ADR: none
- Supersedes: none

#### DEC-17 — La spec de `jwt` n'est pas réécrite
- Choice: chaque identifiant remplacé y reçoit une mention qui renvoie à cette spec. Les tests de `jwt` qui
  épinglent la forme publique et l'en-tête changent avec le code.
- Rejected alternatives: réécrire les passages dans la spec de `jwt` ; ne rien y toucher.
- Reason: `jwt` est approuvée et livrée. Sans mention, elle contredirait le code en silence.
- ADR: none
- Supersedes: none

#### DEC-18 — L'état se déduit de deux instants, sans colonne d'état
- Choice: la table garde l'instant de création, l'instant d'activation et l'instant de retrait. Annoncée : pas
  d'instant d'activation. Active : un instant d'activation, pas d'instant de retrait. Retirée : les deux.
- Rejected alternatives: une colonne d'état à côté des instants.
- Reason: un état et des instants peuvent se contredire ; les instants seuls ne le peuvent pas.
- ADR: none
- Supersedes: none

#### DEC-19 — Le chiffrement est dans le domaine, la forme publique est stockée en clair à côté
- Choice: le domaine scelle et ouvre (CON-11) ; le port du stockage reçoit et rend le scellé comme des octets
  opaques. La forme publique de chaque clé est stockée en clair dans sa propre colonne, et le JWK Set publié se
  construit à partir d'elle seule.
- Rejected alternatives: chiffrer dans l'adaptateur PostgreSQL ; ne stocker que le scellé et ouvrir chaque clé pour
  publier.
- Reason: le double en mémoire et l'adaptateur gardent la même chose, et les handlers se testent avec le vrai
  chiffrement. La route publique ne touche jamais au secret de chiffrement ni à une clé privée.
- ADR: none
- Supersedes: none

#### DEC-20 — Écrire la JWK privée d'une clé OpenSSL est une opération que les tests appellent
- Choice: créer une clé se fait en deux temps dans le domaine : tirer une clé par `openssl_pkey_new`, puis écrire la
  JWK privée de cette clé OpenSSL (CON-08). Le second temps accepte une clé OpenSSL donnée.
- Rejected alternatives: une seule opération qui ne prend aucune entrée.
- Reason: une coordonnée EC courte n'arrive qu'une fois sur 128 environ. Sans entrée donnée, INV-08 ne se teste que
  par hasard.
- ADR: none
- Supersedes: none

#### DEC-22 — Les activations d'un même algorithme passent l'une après l'autre
- Choice: l'opération d'activation du port (section 6) verrouille d'abord toutes les lignes de l'algorithme
  (`SELECT … FOR UPDATE`), puis contrôle que la clé existe et qu'elle est annoncée, puis écrit. Deux activations
  lancées en même temps pour le même algorithme réussissent donc toutes les deux, l'une après l'autre : la seconde
  retire la clé que la première vient d'activer. Une clé supprimée entre la lecture du handler et l'opération donne
  `key_not_found` ; une clé activée entre-temps donne `key_not_announced`. `ActivateKeyHandler` suit l'ordre du
  CON-05 sur la clé qu'il a lue : absente, `key_not_found` ; active ou retirée, `key_not_announced`, forcé ou non ;
  annoncée et non forcée, le délai d'annonce. Il appelle ensuite l'opération et traduit son résultat. Décidé par Nicolas le 14 décembre 2026.
  Dans l'adaptateur PostgreSQL, l'opération est une transaction : c'est une règle de conception, qu'aucun scénario
  ne vérifie.
- Rejected alternatives: un motif `activation_conflict` levé quand l'index unique refuse l'écriture ; un scénario à
  deux connexions dans un groupe `database-commit`, lancé par une configuration PHPUnit sans annulation de
  transaction, comme `doc/modules/postgresql.md:82-88` le décrit.
- Reason: ni la concurrence réelle ni l'atomicité sous panne ne sont testées dans cette feature, et la spec le dit.
  Les tester ne demande pas forcément la seconde configuration PHPUnit que le dépôt décrit :
  `dama/doctrine-test-bundle` 8.8 a un attribut `#[SkipDatabaseRollback]`, qui retire l'annulation d'un seul test. Il
  reste à écrire un test à deux connexions, qui nettoie lui-même ses données : il est reporté à l'étape des refresh
  tokens, où la détection d'un rejeu concurrent le rend nécessaire. D'ici là, deux opérateurs sur une
  commande rare sont le seul cas, et l'index unique du CON-10, testé (SC-28), empêche tout état à deux clés actives.
  Sans ce test, la branche d'un motif `activation_conflict` resterait sans test, ce que le gate de couverture
  refuse. Les trois résultats de l'opération se testent en séquence (SC-28).
- ADR: none
- Supersedes: none

#### DEC-23 — Un délai d'annonce négatif fait échouer la route publique
- Choice: `GetJwkSetHandler` refuse avec `invalid_configuration`, et la route répond 500 (CON-06). Décidé par
  Nicolas le 14 décembre 2026.
- Rejected alternatives: servir le JWK Set avec `max-age=0` malgré le réglage invalide ; contrôler les réglages au
  démarrage de l'application.
- Reason: une configuration invalide doit se voir tout de suite, et une réponse 500 journalisée par le framework se
  voit. Servir quand même cacherait l'erreur. Un contrôle au démarrage n'a pas de place dans une application sans
  mode worker, qui démarre à chaque requête.
- ADR: none
- Supersedes: none

#### DEC-24 — Deux exceptions de refus dans `Core/Application`
- Choice: les six handlers des clés lèvent une `KeyRefusedException` nouvelle ; les deux handlers qui signent ou
  vérifient un JWT lèvent la `JwtRefusedException` existante.
- Rejected alternatives: réutiliser `JwtRefusedException` partout ; la renommer d'un nom neutre.
- Reason: créer ou supprimer une clé ne refuse aucun JWT. Renommer l'exception de `jwt` changerait un contrat
  livré (`jwt` CON-03) sans rien apporter. Chaque commande n'appelle qu'un handler, donc ne rattrape qu'un type.
- ADR: none
- Supersedes: none

#### DEC-25 — Les logs des handlers se mêlent à la sortie des commandes en production
- Choice: comme `jwt` DEC-22 l'a accepté pour `app:jwt:verify`. En production, le canal `app` écrit sur la sortie
  standard (`config/packages/monolog.php:69-77`) : la ligne de log d'une création, d'une activation, d'une purge ou
  d'une suppression s'y ajoute à la ligne `<kid> <état>` de la commande. Confirmé par Nicolas le 14 décembre 2026. INV-52 et INV-53 ne portent que sur ce que
  la commande écrit elle-même, et les scénarios SC-29 à SC-31 tournent dans l'environnement de test, où le canal
  `app` n'écrit pas sur la sortie standard.
- Rejected alternatives: envoyer les logs des commandes sur la sortie d'erreur, ce qui change la configuration des
  logs de tout le dépôt ; ne rien journaliser depuis les handlers des clés.
- Reason: le précédent de `jwt`. Les changements d'état des clés de signature sont les événements qu'on veut
  retrouver dans les logs.
- ADR: none
- Supersedes: none

#### DEC-21 — Une commande de plus, qui liste les clés
- Choice: `app:keys:list` montre chaque clé du serveur, son état et le prochain instant permis (CON-01).
- Rejected alternatives: lire la table à la main.
- Reason: activer et supprimer demandent un `kid`, et un refus `announcement_delay_not_elapsed` se comprend mieux
  avec l'instant permis sous les yeux.
- ADR: none
- Supersedes: none

Les décisions suivantes ont été prises par Nicolas au contrôle de dérive, le 14 décembre 2026.

#### DEC-26 — Une panne d'OpenSSL à la création d'une clé n'est pas un refus
- Choice: si `openssl_pkey_new` ne rend pas de clé, la création lève une exception qui n'est pas un refus, et qu'aucun
  handler ni aucune commande ne rattrape (CON-01). Aucun scénario ne la vérifie.
- Rejected alternatives: un motif de refus de plus dans le CON-05.
- Reason: un refus répond à une demande de l'appelant. Ici la machine est en panne, comme quand la base ne répond pas.
  La panne ne se provoque pas dans le processus des tests : PHP lit la configuration d'OpenSSL à son démarrage.
- ADR: none
- Supersedes: none

#### DEC-27 — Le port du stockage suppose un `kid` nouveau à l'ajout
- Choice: ajouter une clé dont le `kid` est déjà enregistré est hors du contrat du port. Le double en mémoire remplace
  la clé, PostgreSQL refuse l'écriture par sa clé primaire, et la suite de contrat (INV-56) ne couvre pas ce cas.
- Rejected alternatives: un résultat « déjà présente » rendu par l'ajout ; un double qui lève une exception.
- Reason: le `kid` est l'empreinte d'une clé qui vient d'être tirée au hasard (DEC-01) : le cas ne se produit pas, et
  la base empêcherait de toute façon d'écraser une clé.
- ADR: none
- Supersedes: none

#### DEC-28 — Avec `--server-key`, un `--alg` vide compte comme absent
- Choice: `app:jwt:sign --server-key --alg=` est refusé avec `invalid_usage` (INV-54).
- Rejected alternatives: chercher une clé active pour un algorithme au nom vide, ce qui donne `no_active_key`.
- Reason: `no_active_key` envoie l'opérateur chercher une clé, alors qu'il a oublié une valeur. Les arguments des
  commandes des clés suivent déjà cette règle (INV-53). Les options reprises de `jwt` ne changent pas.
- ADR: none
- Supersedes: none

Cette décision a été prise par Nicolas le 18 décembre 2026, après la livraison (issue #7).

#### DEC-29 — Une activation sans forcer attend au moins une heure
- Choice: la fin du délai d'annonce est l'instant de création plus le plus grand de 3 600 secondes et du délai
  d'annonce lu à l'activation. Ces 3 600 secondes sont le plafond de `max-age` (INV-51).
- Rejected alternatives: enregistrer le délai d'annonce sur la clé à sa création, ce qui ne couvre pas un délai baissé
  juste avant la création : un lecteur a pu recevoir un `max-age` calculé avec l'ancien délai ; documenter que baisser
  le délai est risqué, ce qui laisse des jetons valides refusés sans log `warning` ; refuser un délai inférieur à une
  heure, ce qui ferait échouer la route publique (DEC-23).
- Reason: le `max-age` qu'un lecteur a reçu dépend du délai en vigueur à ce moment, que le serveur ne connaît plus. Il
  n'a jamais dépassé 3 600 secondes : les attendre suffit, quel que soit l'historique du réglage. En développement, une
  rotation plus rapide demande `--force`.
- ADR: none
- Supersedes: none

## 5. Contracts

### 5.1 Synchronous APIs

#### CON-01 — Commandes console des clés

```text
bin/console app:keys:generate <algorithme>
bin/console app:keys:activate [--force] <kid>
bin/console app:keys:prune
bin/console app:keys:remove <kid>
bin/console app:keys:list
```

| Commande | Sortie standard en cas de succès | Refus possibles (CON-05) |
|---|---|---|
| `app:keys:generate` | `<kid> announced` | `unsupported_algorithm`, `invalid_configuration`, `invalid_usage` |
| `app:keys:activate` | `<kid> active`, puis `<kid de l'ancienne clé active> retired` s'il y en avait une | `key_not_found`, `key_not_announced`, `announcement_delay_not_elapsed`, `invalid_configuration`, `invalid_usage` |
| `app:keys:prune` | `<kid> removed` pour chaque clé purgée, dans l'ordre de l'INV-13. Rien s'il n'y en a aucune | `invalid_configuration` |
| `app:keys:remove` | `<kid> removed` | `key_not_found`, `invalid_usage` |
| `app:keys:list` | Une ligne par clé du serveur, dans l'ordre de l'INV-13 : `<kid> <algorithme> <état> <prochain instant>` | `invalid_configuration` |

- Chaque ligne se termine par un saut de ligne, et ses champs sont séparés par une espace.
- `<état>` vaut `announced`, `active` ou `retired`.
- `<prochain instant>` vaut, pour une clé annoncée, la fin du délai d'annonce ; pour une clé
  retirée, l'instant de retrait plus le délai de rétention ; pour une clé active, `-`.
- Un instant s'écrit en UTC, à la seconde, sous la forme `2026-12-15T09:30:00Z`.
- L'argument est déclaré facultatif à Symfony Console, et c'est la commande qui contrôle sa présence, comme dans
  `src/UserInterface/Cli/SignJwtConsoleCommand.php:36-40` (INV-53). Une option inconnue ou un argument en trop sont
  rejetés par Symfony Console, hors de ce contrat.
- Succès : INV-52. Refus : INV-53.
- Une panne de la base pendant une commande est hors de ce contrat : l'exception n'est pas rattrapée, et Symfony
  Console rend un code différent de 0. Il en va de même quand OpenSSL échoue à tirer une clé (DEC-26).
- Version : 1.

#### CON-02 — Commande console `app:jwt:sign`

Remplace `jwt` CON-01.

```text
bin/console app:jwt:sign (--key=<fichier> [--alg=<algorithme>] | --server-key --alg=<algorithme>) --typ=<type> <claims>
```

| Entrée | Valeur |
|---|---|
| `--key`, `--alg`, `--typ`, `claims` | Comme `jwt` CON-01 |
| `--server-key` | Sans valeur. Signer avec la clé active du serveur pour l'algorithme de `--alg`, alors obligatoire et non vide |

- Exactement une de `--key` et `--server-key` (INV-54).
- Avec `--server-key`, les refus possibles sont `no_active_key`, `unreadable_key`, `invalid_configuration`,
  `invalid_type`, `invalid_claims`, `invalid_key` et `invalid_usage`.
- Le reste est celui de `jwt` CON-01. Version : 2.

#### CON-03 — Commande console `app:jwt:verify`

Remplace `jwt` CON-02.

```text
bin/console app:jwt:verify (--key=<fichier> [--alg=<algorithme>] | --jwks=<fichier>) --typ=<type>
    (--iss=<émetteur> | --no-iss) (--aud=<audience> | --no-aud) [--no-exp] [--leeway=<secondes>] <jeton>
```

| Entrée | Valeur |
|---|---|
| `--jwks` | Chemin d'un fichier qui contient un JWK Set (CON-09) |
| Les autres | Comme `jwt` CON-02 |

- Exactement une de `--key` et `--jwks`. `--alg` avec `--jwks` est un usage incorrect (INV-54).
- `--jwks` et `--server-key` suivent `jwt` DEC-29 : `--jwks` est déclarée avec une valeur facultative, et donnée sans
  valeur elle compte comme absente.
- Le reste est celui de `jwt` CON-02. Version : 2.

#### CON-04 — Cas d'usage de `Core/Application`

| Handler | Reçoit | Rend |
|---|---|---|
| `GenerateKeyHandler` | `GenerateKeyCommand` : `algorithm` (`string`) | Le `kid` de la clé créée (`string`) |
| `ActivateKeyHandler` | `ActivateKeyCommand` : `kid` (`string`), `force` (`bool`) | Le `kid` de la clé qui vient d'être retirée (`?string`) |
| `PruneKeysHandler` | `PruneKeysCommand`, sans champ | Les `kid` des clés purgées (`list<string>`), dans l'ordre de l'INV-13 |
| `RemoveKeyHandler` | `RemoveKeyCommand` : `kid` (`string`) | Rien |
| `ListKeysHandler` | `ListKeysQuery`, sans champ | Une liste, dans l'ordre de l'INV-13, d'éléments `kid` (`string`), `algorithm` (`string`), `state` (`string` : `announced`, `active`, `retired`), `nextTransitionAt` (`?int`, l'instant que le CON-01 écrit en UTC ; `null` pour une clé active) |
| `GetJwkSetHandler` | `GetJwkSetQuery`, sans champ | `json` (`string`, le JWK Set publié) et `maxAge` (`int`, INV-51) |
| `SignJwtWithServerKeyHandler` | `SignJwtWithServerKeyCommand` : `algorithm`, `type`, `claims` (`string`) | Le JWT (`string`) |
| `VerifyJwtWithKeySetHandler` | `VerifyJwtWithKeySetQuery` : les champs de `VerifyJwtQuery` (`src/Core/Application/Jwt/VerifyJwtQuery.php:11-20`), où `jwkSet` (`string`, le texte d'un JWK Set) remplace `jwk` et `algorithm` | Le même JWT vérifié que `VerifyJwtHandler` (`src/Core/Application/Jwt/VerifiedJwt.php`) |

- Les six premiers handlers lèvent, pour un refus, une `KeyRefusedException` définie dans `Core/Application`.
  `SignJwtWithServerKeyHandler` et `VerifyJwtWithKeySetHandler` lèvent la `JwtRefusedException` de `jwt`
  (`src/Core/Application/Jwt/JwtRefusedException.php`) pour tous leurs motifs du CON-05, dont `no_active_key`,
  `unreadable_key` et `invalid_configuration` pour le premier : chaque handler ne lève qu'un seul type (DEC-24). Les
  deux exceptions portent le motif dans une propriété publique `reason`, une chaîne, et un message en anglais.
- Aucun handler ne rend ni ne lève un type de `Core/Domain`.
- Les handlers lisent l'instant courant sur `Psr\Clock\ClockInterface`, comme
  `src/Core/Application/Jwt/VerifyJwtHandler.php:34` : `getTimestamp()`, l'heure Unix en secondes entières, sans
  arrondi. Tout instant de cette spec est un tel entier : le port du stockage le reçoit et le rend tel quel, et
  l'adaptateur l'écrit dans une colonne `timestamptz(0)` sans le changer.
- Version : 1.

#### CON-05 — Motifs de refus et ordre des contrôles

Remplace `jwt` CON-04, dont toutes les lignes restent vraies : les motifs que cette spec cite sans les définir
(`malformed_key`, `algorithm_required`, `unsupported_algorithm`, `no_public_form`, `key_cannot_verify`,
`algorithm_mismatch`, `invalid_signature`, `expired`…) en viennent. La liste des motifs reste fermée et s'allonge
de :

| Motif | Cause |
|---|---|
| `malformed_key_set` | INV-14 |
| `missing_key_id` | INV-17 |
| `unknown_key_id` | INV-18 |
| `ambiguous_key_id` | INV-19 |
| `no_active_key` | INV-11 |
| `key_not_found` | INV-26, INV-28 |
| `key_not_announced` | INV-26 |
| `announcement_delay_not_elapsed` | INV-23 |
| `unreadable_key` | INV-31 |
| `invalid_configuration` | INV-32, INV-33 |

`unsupported_algorithm` sert aussi à la création d'une clé (INV-06), et `no_public_form` à l'empreinte d'une clé
`oct` (INV-03).

**Vérifier un JWT avec un JWK Set**, dans cet ordre :

| Ordre | Motif | Cause |
|---|---|---|
| 1 | `malformed_key_set` | INV-14 |
| 2 | `invalid_expectations` | Comme l'étape 1 de `jwt` CON-04 |
| 3 | `malformed_token` | Comme les étapes 3 et 4 de `jwt` CON-04, dont un `kid` présent qui n'est pas une chaîne |
| 4 | `unsupported_critical_parameter` | `crit` présent |
| 5 | `missing_key_id` | `kid` absent |
| 6 | `unknown_key_id` | Aucune clé gardée n'a ce `kid` |
| 7 | `ambiguous_key_id` | Plusieurs clés gardées ont ce `kid` |
| 8 | `key_cannot_verify` | La clé choisie a un `key_ops` sans `verify` |
| 9 | `algorithm_mismatch` | `alg` différent de l'algorithme de la clé choisie |
| 10 | `invalid_signature` | Comme l'étape 7 de `jwt` CON-04 |
| 11 à 17 | de `unexpected_type` à `not_yet_valid` | Comme les étapes 8 à 14 de `jwt` CON-04 |

**Signer avec une clé du serveur**, dans cet ordre : `no_active_key`, `invalid_configuration`, `unreadable_key`, puis
les motifs de « Signer un JWT » de `jwt` CON-04.

**Créer une clé**, dans cet ordre : `unsupported_algorithm`, `invalid_configuration`.

**Activer une clé**, dans cet ordre : `invalid_configuration`, `key_not_found`, `key_not_announced`,
`announcement_delay_not_elapsed`.

Version : 2.

#### CON-06 — Route `GET /.well-known/jwks.json`

- Requête : aucun paramètre, aucun corps, aucune authentification.
- Réponse : 200 ; `Content-Type: application/jwk-set+json` ; `Cache-Control` avec `public` et `max-age=N` (INV-51) ;
  corps : le JWK Set publié (INV-13, CON-09).
- La route ne lit pas le secret de chiffrement (INV-32).
- Cas d'erreur : avec un délai d'annonce négatif, `GetJwkSetHandler` refuse avec `invalid_configuration` (INV-33) ;
  le contrôleur ne rattrape pas ce refus et la route répond 500. Le corps de cette réponse est celui du framework,
  hors de ce contrat, et c'est le framework qui journalise l'exception, hors du CON-13. Une base injoignable donne
  de même une réponse 500.
- Version : 1.

#### CON-07 — Forme publique d'une clé

Remplace `jwt` CON-07. Opération du domaine sur une clé chargée.

- Sortie : le texte JSON de l'INV-05, sans espace, rendu par `json_encode` sans option (`jwt` DEC-30).
  Exemple : `{"kty":"EC","use":"sig","alg":"ES256","kid":"oKIy…D-U","crv":"P-256","x":"f83O…VEU","y":"x_FE…5a0"}`.
- Refus : `no_public_form` pour une clé `oct`.
- Version : 2.

#### CON-08 — JWK privée générée

Opération du domaine. Entrée : une clé privée OpenSSL (`\OpenSSLAsymmetricKey`), RSA ou EC sur P-256, et son
algorithme (DEC-20). Sortie : un texte JSON sans espace, avec exactement ces membres, dans cet ordre.

| Algorithme | Membres |
|---|---|
| `RS256` | `kty` (`RSA`), `use` (`sig`), `alg`, `kid`, `n`, `e`, `d`, `p`, `q`, `dp`, `dq`, `qi` |
| `ES256` | `kty` (`EC`), `use` (`sig`), `alg`, `kid`, `crv` (`P-256`), `x`, `y`, `d` |

- `kid` est l'empreinte (INV-07). Les autres valeurs sont le base64url strict des octets que rend
  `openssl_pkey_get_details` : `dp`, `dq` et `qi` viennent de `dmp1`, `dmq1` et `iqmp` ; `x`, `y` et `d` d'une clé EC
  sont complétés à 32 octets (INV-08).
- Ce texte respecte `jwt` CON-05 : `Key::fromJwk` le charge sans algorithme de l'appelant (INV-09).
- Version : 1.

### 5.2 Messages and events

N/A — la feature n'émet et ne consomme aucun message.

### 5.3 Persistence

#### CON-09 — JWK Set

Format de fichier lu (`--jwks`) et de réponse écrite (CON-06). Un objet JSON en UTF-8.

| Membre | À l'écriture | À la lecture |
|---|---|---|
| `keys` | Toujours présent : un tableau de formes publiques (CON-07), vide s'il n'y a aucune clé | Obligatoire, un tableau JSON (INV-14). Chaque élément suit `jwt` CON-05 ou est ignoré (INV-16) |
| tout autre membre | Jamais écrit | Ignoré (INV-15) |

Un JWK Set dont un nom de membre commence par le caractère U+0000 n'est pas un objet JSON pour `json_decode` sans
mode tableau (`src/Core/Domain/Jwt/JsonObject.php:25-30`) : il est refusé avec `malformed_key_set` (INV-14). C'est la
règle de `jwt` DEC-28 (`doc/specs/jwt/spec.md:555`), étendue au JWK Set parce qu'il se lit par le même lecteur.
Version : 1.

#### CON-10 — Table `signing_key`

| Colonne | Type | Contrainte |
|---|---|---|
| `kid` | `text` | Clé primaire. L'empreinte de la clé |
| `algorithm` | `text` | Non nul. `RS256` ou `ES256`, par une contrainte `CHECK` |
| `public_jwk` | `text` | Non nul. La forme publique (CON-07), telle qu'écrite à la création |
| `sealed_private_jwk` | `bytea` | Non nul. La JWK privée générée, scellée (CON-11) |
| `created_at` | `timestamptz(0)` | Non nul. L'instant de création |
| `activated_at` | `timestamptz(0)` | Nul tant que la clé est annoncée |
| `retired_at` | `timestamptz(0)` | Nul tant que la clé n'est pas retirée. `CHECK` : nul si `activated_at` est nul |

- Index unique partiel sur `algorithm`, pour les lignes où `activated_at` n'est pas nul et `retired_at` est nul
  (INV-25).
- État d'une ligne : DEC-18.
- Migration écrite à la main, avec `COMMENT ON TABLE` et `COMMENT ON COLUMN` en anglais (INV-57,
  `doc/modules/postgresql.md`). Sa descente supprime la table : toutes les clés du serveur sont perdues, et tous
  leurs jetons deviennent invérifiables.
- Version : 1.

#### CON-11 — Clé scellée

`nonce ‖ chiffré`, en octets : un nonce de 24 octets tiré par `random_bytes` pour chaque clé, suivi du résultat de
`sodium_crypto_secretbox(<texte de la JWK privée générée>, nonce, <secret de chiffrement>)`. Version : 1.

#### CON-12 — Réglages

Trois variables d'environnement propres aux clés, lues par l'application à chaque opération qui en a besoin.

| Variable | Valeur | Défaut commité | Lue par |
|---|---|---|---|
| `KEY_ENCRYPTION_SECRET` | Base64 (RFC 4648 §4, avec remplissage) d'exactement 32 octets | Vide dans `.env` ; une valeur de développement, qui n'est pas un secret, dans `.env.dev` et `.env.test` | Créer une clé, signer avec une clé du serveur |
| `KEY_ANNOUNCEMENT_DELAY` | Entier de secondes, supérieur ou égal à 0 | `86400` | Activer, lister, la route du CON-06 |
| `KEY_RETENTION_DELAY` | Entier de secondes, supérieur ou égal à 0 | `86400` | Purger, lister |

Un secret qui n'est pas le base64 de 32 octets donne `invalid_configuration` (INV-32), un délai négatif aussi
(INV-33). Un délai d'annonce inférieur à 3 600 est accepté, mais n'avance pas l'activation sans forcer (DEC-29). Un
délai qui n'est pas un nombre n'atteint pas l'application : Symfony lève une exception en lisant la
variable comme un entier, hors de ce contrat.

`DATABASE_URL` s'ajoute, comme `doc/modules/postgresql.md:9` le demande : l'adresse de la base, avec une valeur
commitée dans `.env` qui désigne le service PostgreSQL des fichiers compose. Version : 1.

#### CON-13 — Logs

Sur le canal `app`, par `Psr\Log\LoggerInterface`. Le message est un texte fixe en anglais ; les valeurs sont dans le
contexte.

| Événement | Niveau | Contexte |
|---|---|---|
| Une clé est créée | `info` | `kid`, `algorithm` |
| Une clé est activée sans forcer | `info` | `kid`, `algorithm` |
| Une clé est activée en forçant avant la fin du délai d'annonce | `warning` | `kid`, `algorithm` |
| Une clé est retirée par une activation | `info` | `kid`, `algorithm` |
| Une clé est purgée | `info` | `kid` |
| Une clé est supprimée par `RemoveKeyHandler` | `warning` | `kid`, `state` (l'état qu'elle avait) |
| `SignJwtWithServerKeyHandler` refuse avec `unreadable_key` | `error` : une erreur bloquante, sans panne globale (`doc/logs.md:19`), que rien dans le fonctionnement normal ne produit | `kid` |
| `VerifyJwtWithKeySetHandler` refuse | `info` | `reason` (le motif), comme `jwt` INV-55 |

Une activation forcée après la fin du délai d'annonce est une activation sans forcer. Une activation qui retire une
clé produit deux logs, un par clé. Version : 1.

### 5.4 Impact on other services

Aucun autre service n'appelle celui-ci. Deux contrats existants changent pour qui utilise les commandes de `jwt` :

- un JWT signé avec une clé qui a un `kid` porte désormais ce `kid` dans son en-tête (INV-10) ;
- la forme publique d'une clé porte désormais `use` (INV-05).

Aucun déploiement à coordonner.

## 6. Design

**`Core/Domain`, format** (dans `src/Core/Domain/Jwt/`, à côté de l'existant).

- *Clé* (`src/Core/Domain/Jwt/Key.php`) : gagne l'empreinte (INV-01 à INV-04), encodée par
  `src/Core/Domain/Jwt/Base64Url.php:13`, et sa forme publique change (INV-05). Elle garde sa règle : elle écrit les membres publics, elle ne retire pas les privés (`Key.php:71-76`).
- *Création d'une clé* : tire une clé OpenSSL pour un algorithme (INV-06), et écrit la JWK privée d'une clé OpenSSL
  (CON-08, DEC-20). Nouveau. L'énumération `src/Core/Domain/Jwt/Algorithm.php:10-14` contient `HS256` : la création
  le refuse explicitement.
- *JWT* (`src/Core/Domain/Jwt/Jwt.php:32`) : l'en-tête produit porte le `kid` de la clé (INV-10).
- *JWK Set* : écrit un JWK Set à partir de formes publiques (INV-12) ; lit un texte, garde les clés gardées
  (INV-14 à INV-16) et rend celle qu'un `kid` désigne (INV-17 à INV-19). Il réutilise la lecture JSON de
  `src/Core/Domain/Jwt/JsonObject.php` et le chargement de `Key::fromJwk`. Nouveau.
- *JWS* (`src/Core/Domain/Jwt/Jws.php:25`) : vérifie un jeton avec une clé, comme aujourd'hui, ou avec un JWK Set ;
  la clé est alors choisie après les contrôles de l'en-tête et avant celui de l'algorithme (CON-05).
- *Motifs* (`src/Core/Domain/Jwt/RefusalReason.php`) : la liste unique reçoit les motifs du CON-05.

**`Core/Domain`, cycle de vie** (nouveau, dans `src/Core/Domain/Keys/`).

- *Clé du serveur* : `kid`, algorithme, forme publique, clé scellée, et les trois instants. Elle dit son état
  (DEC-18), si elle peut être activée à un instant donné pour un délai d'annonce donné (INV-23), et si elle peut être
  purgée à un instant donné pour un délai de rétention donné (INV-27).
- *Scellé* : scelle une JWK privée générée et ouvre une clé scellée (CON-11, INV-31), sous un secret de chiffrement
  qu'il contrôle (INV-32).
- *Stockage des clés*, le port : ajouter une clé du serveur dont le `kid` n'est pas déjà enregistré (DEC-27) ; rendre une clé par son `kid` ; rendre toutes les clés
  dans l'ordre de l'INV-13 ; rendre la clé active d'un algorithme ; activer une clé à un instant, en une opération
  qui rend l'un de trois résultats : la clé n'existe pas ; la clé n'est pas annoncée ; la clé est activée,
  avec la clé du même algorithme qu'elle vient de retirer s'il y en avait une (INV-24, DEC-22) ; supprimer une clé
  par son `kid`.
  Le port ne connaît ni les délais ni le secret de chiffrement.

**`Core/Application`** porte les huit cas d'usage du CON-04. Chacun lit l'instant courant et les réglages dont il a
besoin, applique les règles du domaine, appelle le port, journalise les seuls événements du CON-13 (INV-55) et
traduit un refus du domaine en refus de `Core/Application`. `GetJwkSetHandler` n'utilise que les formes publiques stockées (DEC-19).

**`Infrastructure`** (nouveau) porte l'adaptateur PostgreSQL du port, sur Doctrine DBAL, et la migration du CON-10.
L'activation y tient dans une transaction, qui commence par verrouiller les lignes de l'algorithme (DEC-22).

**`UserInterface`** porte les cinq commandes du CON-01, les deux commandes modifiées (CON-02, CON-03) et le
contrôleur du CON-06. Les commandes lisent les fichiers et contrôlent leur usage, comme
`src/UserInterface/Cli/VerifyJwtConsoleCommand.php:78-99`.

### 6.1 Diagrams

#### Components

```mermaid
flowchart LR
    subgraph UI[UserInterface]
        CLI[Commandes app:keys:* — nouveau]
        JCLI[app:jwt:sign, app:jwt:verify — modifié]
        HTTP[Contrôleur du JWK Set — nouveau]
    end
    subgraph APP[Core/Application]
        KH[Handlers des clés — nouveau]
        JH[SignJwtWithServerKey, VerifyJwtWithKeySet — nouveau]
    end
    subgraph DOM[Core/Domain]
        KEY[Clé, JWT, JWS — modifié]
        SET[JWK Set, création d'une clé — nouveau]
        LIFE[Clé du serveur, scellé — nouveau]
        PORT[Stockage des clés, port — nouveau]
    end
    subgraph INF[Infrastructure]
        DBAL[Adaptateur PostgreSQL — nouveau]
    end
    PG[(PostgreSQL, table signing_key)]
    CLI --> KH
    HTTP --> KH
    JCLI --> JH
    KH --> LIFE
    KH --> SET
    KH --> PORT
    JH --> KEY
    JH --> SET
    JH --> LIFE
    JH --> PORT
    DBAL -. implémente .-> PORT
    DBAL --> PG
```

#### Nominal flow

Une rotation de la clé `RS256`, vue par un lecteur du JWK Set. K1 est active au départ.

```mermaid
sequenceDiagram
    participant O as Opérateur
    participant S as Serveur
    participant L as Lecteur du JWK Set
    O->>S: app:jwt:sign --server-key --alg=RS256 (CON-02)
    S-->>O: jeton T1, kid = K1
    O->>S: app:keys:generate RS256 (CON-01)
    S-->>O: K2 announced
    L->>S: GET /.well-known/jwks.json (CON-06)
    S-->>L: JWK Set = [K1, K2]
    Note over O,S: le délai d'annonce s'écoule
    O->>S: app:keys:activate K2 (CON-01)
    S-->>O: K2 active, K1 retired
    L->>L: vérifie T1 avec le JWK Set (CON-03) : accepté
    Note over O,S: le délai de rétention s'écoule
    O->>S: app:keys:prune (CON-01)
    S-->>O: K1 removed
    L->>S: GET /.well-known/jwks.json (CON-06)
    S-->>L: JWK Set = [K2]
    L->>L: vérifie T1 : unknown_key_id
```

#### States

```mermaid
stateDiagram-v2
    state "annoncée" as announced
    state "active" as active
    state "retirée" as retired
    [*] --> announced: créer
    announced --> active: activer, après le délai d'annonce ou en forçant
    active --> retired: une autre clé du même algorithme est activée
    retired --> [*]: purger, après le délai de rétention
    announced --> [*]: supprimer
    active --> [*]: supprimer
    retired --> [*]: supprimer
```

## 7. Scenarios

**Données des scénarios.**

- **K-7638** : la clé publique RSA de la RFC 7638 §3.1, dont `e` vaut `AQAB` et `n` vaut
  `0vx7agoebGcQSuuPiLJXZptN9nndrQmbXEps2aiAFbWhM78LhWx4cbbfAAtVT86zwu1RK7aPFFxuhDR1L6tSoc_BJECPebWKRXjBZCiFV4n3oknjhMstn64tZ_2W-5JsGY4Hc5n9yBXArwl93lqt7_RN5w6Cf0h4QyQ5v-65YGjQR0_FDW2QvzqY368QQMicAtaSqzs8KJZgnYb9c7d0zgdAZHzu6qMQvRL5hajrn1n91CbOpbISD08qNLyrdkt-bFTWhAI4vMQFh6WeZu0fM4lFd2NcRwr3XPksINHaQ-G_xBniIqbw0Ls1jF44-csFCur-kEgU8awapJzKnqDKgw`.
  Son empreinte publiée est `NzbLsXh8uDCcd-6MNwXF4W_7noWXFZAfHkxZsRGC9Xs`. Recalculée hors du projet le 14 décembre
  2026, à partir du texte de la RFC, avec `hashlib.sha256` de Python : même valeur.
- **K-RS**, **K-ES**, **K-HS** : les clés des vecteurs `rfc7515-a2`, `rfc7515-a3` et `rfc7515-a1` de `jwt`
  (`tests/Support/Jwt/rfc-vectors.json`). L'empreinte de K-ES, calculée hors du projet le même jour avec
  `hashlib.sha256` sur
  `{"crv":"P-256","kty":"EC","x":"f83OJ3D2xF1Bg8vub9tLe1gHMzV76e8Tus9uPHvRVEU","y":"x_FEzRu9m36HLN_tue659LNpXW6pCyStikYjKIWI5a0"}`,
  vaut `oKIywvGUpTVTyxMQ3bwIIeQUudfr_CkLMjCE19ECD-U`. La RFC 7638 ne publie aucun exemple EC.
- **K-PAD-X**, **K-PAD-Y**, **K-PAD-D** : trois clés privées P-256 créées pour cette spec, qui ne protègent rien.
  OpenSSL rend 31 octets pour la valeur que leur nom désigne. Les valeurs attendues viennent de
  `openssl pkey -text -noout`, hors du projet.

  ```text
  K-PAD-X
  -----BEGIN PRIVATE KEY-----
  MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgtFh8X5yper/8V1OT
  xZF/34EzA36mrsR97OqFaHMX8L6hRANCAAQAnmKE93ck0eGVlq/f7r2+i3fYqbHx
  nV5kcbdSQvJvw16QWRKY8yJrVrUFVif19YKYCcBdNg3TdT/QTmWvUFiv
  -----END PRIVATE KEY-----
  x = AJ5ihPd3JNHhlZav3-69vot32Kmx8Z1eZHG3UkLyb8M
  y = XpBZEpjzImtWtQVWJ_X1gpgJwF02DdN1P9BOZa9QWK8
  d = tFh8X5yper_8V1OTxZF_34EzA36mrsR97OqFaHMX8L4

  K-PAD-Y
  -----BEGIN PRIVATE KEY-----
  MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQg0JIZ1hAiosxFrud4
  +nJZ6za/+gYFRx6CaXpXzHMoOy2hRANCAAQZcbTCkzezmpy/ZLYj5ADnwNBgK90G
  oI0V/WyloK/f7QCphAdsi80o2OTdcipqFtB9cGQEuKsYsDOzZo1EZ7is
  -----END PRIVATE KEY-----
  x = GXG0wpM3s5qcv2S2I-QA58DQYCvdBqCNFf1spaCv3-0
  y = AKmEB2yLzSjY5N1yKmoW0H1wZAS4qxiwM7NmjURnuKw
  d = 0JIZ1hAiosxFrud4-nJZ6za_-gYFRx6CaXpXzHMoOy0

  K-PAD-D
  -----BEGIN PRIVATE KEY-----
  MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgAP+fykRu92gwsW78
  83zRDy5gAqRDQDOewq6MgC70flWhRANCAAQPpQKKU6gZDpHwERLJDQykx8Zhb7PG
  yCpqANY2nG1QBa0bsau2eHsgXBRbirDnB2HEbT0kXk+or4hgZIAcyW3b
  -----END PRIVATE KEY-----
  x = D6UCilOoGQ6R8BESyQ0MpMfGYW-zxsgqagDWNpxtUAU
  y = rRuxq7Z4eyBcFFuKsOcHYcRtPSReT6iviGBkgBzJbds
  d = AP-fykRu92gwsW7883zRDy5gAqRDQDOewq6MgC70flU
  ```

**Conventions.**

- « Le serveur » désigne les handlers du CON-04 avec un stockage vide au départ, une horloge que le scénario règle,
  un secret de chiffrement valide, et les deux délais à 86 400 sauf mention contraire.
- `T0` est un instant quelconque. `T0 + n` est `n` secondes plus tard.
- « Je crée », « j'active », « je purge », « je supprime », « je liste » appellent le handler du même nom.
  « Je signe avec la clé du serveur » appelle `SignJwtWithServerKeyHandler`, avec le type `JWT` et les claims
  `{"iss":"https://as.example","exp":<T0 + 10 jours>}`. « Je vérifie avec le JWK Set publié » passe le `json` de
  `GetJwkSetHandler` à `VerifyJwtWithKeySetHandler`, avec le type `JWT`, l'émetteur `https://as.example` et la
  dispense d'audience.
- « Un jeton `<alg>` signé par `<clé>` avec le `kid` `<valeur>` » est construit par les tests, en dehors du code
  vérifié, comme le fait `tests/Support/Jwt/TokenForge.php`.

### SC-01 — L'empreinte de l'exemple de la RFC 7638
Verifies: INV-01
```gherkin
Scenario: la clé de la RFC 7638 §3.1
  Given K-7638, chargée avec les membres "alg":"RS256" et "kid":"2011-04-29" de la RFC
  When je demande son empreinte
  Then elle vaut "NzbLsXh8uDCcd-6MNwXF4W_7noWXFZAfHkxZsRGC9Xs"
```

### SC-02 — L'empreinte d'une clé EC
Verifies: INV-01
```gherkin
Scenario: la clé EC du vecteur rfc7515-a3
  Given K-ES
  When je demande son empreinte
  Then elle vaut "oKIywvGUpTVTyxMQ3bwIIeQUudfr_CkLMjCE19ECD-U"
```

### SC-03 — L'empreinte ne dépend que des membres obligatoires
Verifies: INV-02
```gherkin
Scenario Outline: la même clé, écrite autrement
  Given <clé> chargée une première fois telle quelle
  And la même clé chargée après <changement>
  When je demande l'empreinte des deux
  Then les deux empreintes sont égales

  Examples:
    | clé  | changement                                                     |
    | K-RS | retrait de d, p, q, dp, dq et qi (la clé publique)             |
    | K-ES | retrait de d (la clé publique)                                 |
    | K-RS | ajout de "kid":"a", "use":"sig" et "x-unknown":"/"             |
    | K-ES | ajout de "alg":"ES256" et "key_ops":["sign","verify"]          |
```

### SC-04 — Les clés sans empreinte
Verifies: INV-03, INV-04
```gherkin
Scenario: une clé oct
  Given K-HS, chargée avec l'algorithme HS256
  When je demande son empreinte
  Then le refus a le motif "no_public_form"

Scenario Outline: une écriture non minimale ne se charge pas
  Given <clé> où <changement>
  When je la charge
  Then le refus a le motif "malformed_key"

  Examples:
    | clé    | changement                                                    |
    | K-7638 | "e" vaut "AAEAAQ" (65537 avec un octet nul en tête)           |
    | K-ES   | "x" est le base64url de ses 32 octets précédés d'un octet nul |
```

### SC-05 — La forme publique d'une clé
Verifies: INV-05
```gherkin
Scenario Outline: les membres et leur ordre
  Given <clé>
  When je demande sa forme publique
  Then le texte est exactement <texte>

  Examples:
    | clé                                   | texte                                                                              |
    | K-RS, privée, avec "kid":"a/b"        | {"kty":"RSA","use":"sig","alg":"RS256","kid":"a\/b","n":"<n>","e":"AQAB"}          |
    | K-ES, privée, sans kid, alg donné     | {"kty":"EC","use":"sig","alg":"ES256","crv":"P-256","x":"<x>","y":"<y>"}           |
    | K-ES, publique, avec "key_ops":["verify"] | {"kty":"EC","use":"sig","alg":"ES256","crv":"P-256","x":"<x>","y":"<y>"}       |

Scenario: une clé oct n'a pas de forme publique
  Given K-HS, chargée avec l'algorithme HS256
  When je demande sa forme publique
  Then le refus a le motif "no_public_form"
```

### SC-06 — Créer une clé
Verifies: INV-06, INV-07, INV-09
```gherkin
Scenario Outline: une clé de chaque algorithme
  When le domaine crée une clé pour <alg> et rend sa JWK privée générée
  Then le texte n'a aucun espace et ses membres sont exactement, dans cet ordre, <membres>
  And "kty" vaut <kty>, "use" vaut "sig", "alg" vaut <alg>
  And <forme>
  And la JWK se charge sans algorithme de l'appelant en une clé qui peut signer et vérifier
  And l'empreinte de cette clé est son "kid"
  And une signature de "a.b" par cette clé se vérifie avec elle

  Examples:
    | alg   | kty | membres                                       | forme                                                       |
    | RS256 | RSA | kty, use, alg, kid, n, e, d, p, q, dp, dq, qi | "e" vaut "AQAB" et "n" décode en 256 octets dont le premier est ≥ 0x80 |
    | ES256 | EC  | kty, use, alg, kid, crv, x, y, d              | "crv" vaut "P-256"                                          |

Scenario Outline: un algorithme qui n'a pas de clé du serveur
  When je crée une clé pour <alg>
  Then le refus a le motif "unsupported_algorithm"
  And aucune clé n'est enregistrée

  Examples:
    | alg   |
    | HS256 |
    | none  |
    | rs256 |
    | PS256 |
```

### SC-07 — Une coordonnée EC courte est complétée
Verifies: INV-08, INV-09
```gherkin
Scenario Outline: les trois clés de test
  Given la clé OpenSSL lue dans le PEM de <clé>
  When le domaine écrit sa JWK privée générée pour ES256
  Then "x", "y" et "d" valent les valeurs données pour <clé>
  And la JWK se charge en une clé qui peut signer et vérifier

  Examples:
    | clé     |
    | K-PAD-X |
    | K-PAD-Y |
    | K-PAD-D |
```

### SC-08 — L'en-tête porte le `kid` de la clé
Verifies: INV-10
```gherkin
Scenario Outline: signer avec une clé donnée
  Given K-RS, privée, <kid>
  When je signe un JWT de type "JWT" avec elle (SignJwtHandler)
  Then la première partie du jeton, décodée du base64url, est exactement la suite d'octets <en-tête>

  Examples:
    | kid                   | en-tête                                        |
    | sans kid              | {"alg":"RS256","typ":"JWT"}                    |
    | avec "kid":"k1"       | {"alg":"RS256","typ":"JWT","kid":"k1"}         |
    | avec "kid":"a/b\"é"   | {"alg":"RS256","typ":"JWT","kid":"a\/b\"\u00e9"} |
```

### SC-09 — Le JWK Set publié ne contient que du public
Verifies: INV-12, INV-13
```gherkin
Scenario: aucune clé
  Given le serveur sans clé
  When je demande le JWK Set publié
  Then il vaut exactement {"keys":[]}

Scenario: des clés dans les trois états
  Given à T0, je crée une clé RS256 et je l'active en forçant
  And à T0 + 1, je crée une clé ES256
  And à T0 + 2, je crée une clé RS256 et je l'active en forçant
  When je demande le JWK Set publié
  Then il vaut exactement {"keys":[<k1>,<k2>,<k3>]}, sans espace, où chaque élément est la forme publique d'une clé, dans l'ordre de leur création
  And aucun élément n'a de membre "d", "p", "q", "dp", "dq", "qi" ou "k"

Scenario: deux clés créées au même instant
  Given à T0, je crée deux clés ES256
  When je demande le JWK Set publié
  Then les deux clés y sont dans l'ordre croissant de leur "kid", comparé octet par octet
```

### SC-10 — Un JWK Set mal formé
Verifies: INV-14
```gherkin
Scenario Outline: le document entier est refusé
  Given un jeton RS256 signé par K-RS avec le kid "a"
  When je le vérifie avec le JWK Set <texte>
  Then le refus a le motif "malformed_key_set"

  Examples:
    | texte                      |
    | (texte vide)               |
    | {"keys":[                  |
    | [{"kty":"RSA"}]            |
    | {}                         |
    | {"Keys":[]}                |
    | {"keys":{"0":{}}}          |
    | {"keys":"[]"}              |
    | {"keys":null}              |
    | un texte en ISO-8859-1 avec un caractère accentué |
    | {"\u0000a":1,"keys":[]} (un nom de membre qui commence par U+0000, CON-09) |
```

### SC-11 — Ce qu'un JWK Set lu ignore
Verifies: INV-15, INV-16
```gherkin
Scenario Outline: une clé gardée reste utilisable
  Given la forme publique de K-RS avec "kid":"a", notée <A>
  And un jeton RS256 signé par K-RS avec le kid "a"
  When je le vérifie avec le JWK Set <texte>
  Then le JWT est accepté

  Examples:
    | texte                                                                     |
    | {"keys":[<A>],"next":"x","count":1}                                       |
    | {"keys":"x","keys":[<A>]}                                                 |
    | {"keys":[{"kty":"OKP","crv":"Ed25519","x":"AA","kid":"a2"},<A>]}          |
    | {"keys":[{"kty":"RSA","alg":"RS256","kid":"a3","e":"AQAB"},<A>]}          |
    | {"keys":[{"kty":"EC","alg":"ES256","crv":"P-384","x":"AA","y":"AA"},<A>]} |
    | {"keys":["a",7,null,[<A>],<A>]}                                           |

Scenario Outline: une clé ignorée ne vérifie rien
  Given un jeton <alg> signé par <clé> avec le kid "a"
  When je le vérifie avec un JWK Set dont la seule clé est <élément>
  Then le refus a le motif "unknown_key_id"

  Examples:
    | alg   | clé  | élément                                                        |
    | HS256 | K-HS | K-HS avec "alg":"HS256" et "kid":"a" (une clé oct)             |
    | RS256 | K-RS | la forme publique de K-RS avec "kid":"a", sans son membre "alg" |
    | RS256 | K-RS | la forme publique de K-RS avec "kid":"a" et "use":"enc"        |
    | RS256 | K-RS | une clé RSA publique de 1 024 bits avec "alg":"RS256" et "kid":"a" |
```

### SC-12 — Le `kid` choisit la clé
Verifies: INV-20
```gherkin
Scenario Outline: un JWK Set à deux types de clés
  Given le JWK Set des formes publiques de K-RS avec "kid":"r" et de K-ES avec "kid":"e"
  And un jeton <alg> signé par <clé> avec le kid <kid>
  When je le vérifie avec ce JWK Set
  Then le JWT est accepté

  Examples:
    | alg   | clé  | kid |
    | RS256 | K-RS | r   |
    | ES256 | K-ES | e   |
```

### SC-13 — `kid` absent, inconnu ou ambigu
Verifies: INV-17, INV-18, INV-19
```gherkin
Scenario Outline: la clé ne peut pas être déterminée
  Given le JWK Set <ensemble>
  And un jeton RS256 bien signé par K-RS, dont l'en-tête <kid>
  When je le vérifie avec ce JWK Set
  Then le refus a le motif <motif>

  Examples:
    | ensemble                                                     | kid                              | motif            |
    | K-RS publique avec "kid":"Key-1"                             | n'a pas de kid                   | missing_key_id   |
    | K-RS publique sans kid                                       | n'a pas de kid                   | missing_key_id   |
    | K-RS publique avec "kid":"Key-1"                             | porte "kid":"key-1"              | unknown_key_id   |
    | K-RS publique avec "kid":"Key-1"                             | porte "kid":"Key-1 "             | unknown_key_id   |
    | K-RS publique avec "kid":"Key-1"                             | porte "kid":""                   | unknown_key_id   |
    | K-RS publique avec "kid":"Key-1"                             | porte "kid":"../../etc/passwd"   | unknown_key_id   |
    | K-RS publique sans kid                                       | porte "kid":"Key-1"              | unknown_key_id   |
    | {"keys":[]}                                                  | porte "kid":"Key-1"              | unknown_key_id   |
    | K-RS publique et K-ES publique, toutes deux avec "kid":"Key-1" | porte "kid":"Key-1"            | ambiguous_key_id |
    | K-RS publique deux fois, avec "kid":"Key-1"                  | porte "kid":"Key-1"              | ambiguous_key_id |
```

### SC-14 — Les attaques de `jwt` restent refusées avec un JWK Set
Verifies: INV-20
```gherkin
Scenario Outline: le kid ne choisit jamais l'algorithme
  Given le JWK Set des formes publiques de K-RS avec "kid":"r" et de K-ES avec "kid":"e"
  When je vérifie <jeton> avec ce JWK Set
  Then le refus a le motif "algorithm_mismatch"

  Examples:
    | jeton                                                                                  |
    | un jeton d'en-tête {"alg":"none","typ":"JWT","kid":"r"} et de signature vide           |
    | un jeton d'en-tête {"alg":"HS256","typ":"JWT","kid":"r"} dont la signature est le HMAC SHA-256 calculé avec la forme publique de K-RS, en JWK puis en PEM, comme secret |
    | un jeton RS256 bien signé par K-RS, avec le kid "e"                                    |
    | un jeton ES256 bien signé par K-ES, avec le kid "r"                                    |
```

### SC-15 — L'ordre des contrôles avec un JWK Set
Verifies: INV-21
```gherkin
Scenario Outline: le premier contrôle en échec donne le motif
  Given le JWK Set <ensemble>
  When je vérifie <jeton> avec <attentes>
  Then le refus a le motif <motif>

  Examples:
    | ensemble                                   | jeton                                                              | attentes                 | motif                          |
    | {"keys":7}                                 | le texte "a.b"                                                     | un type attendu vide     | malformed_key_set              |
    | K-RS publique avec "kid":"r"               | le texte "a.b"                                                     | un type attendu vide     | invalid_expectations           |
    | K-RS publique avec "kid":"r"               | un jeton dont l'en-tête est {"alg":"RS256","kid":7,"crit":["x"]}   | les attentes par défaut  | malformed_token                |
    | K-RS publique avec "kid":"r"               | un jeton dont l'en-tête est {"alg":"RS256","crit":["x"]}, sans kid | les attentes par défaut  | unsupported_critical_parameter |
    | K-RS publique avec "kid":"r"               | un jeton sans kid, d'alg "none", de signature vide                 | les attentes par défaut  | missing_key_id                 |
    | K-RS publique avec "kid":"r"               | un jeton de kid "z", d'alg "none"                                  | les attentes par défaut  | unknown_key_id                 |
    | K-RS publique avec "kid":"r" et "key_ops":["sign"] | un jeton de kid "r", d'alg "none"                          | les attentes par défaut  | key_cannot_verify              |
    | K-RS publique avec "kid":"r"               | un jeton RS256 de kid "r" dont la signature est altérée, sans typ  | les attentes par défaut  | invalid_signature              |
    | K-RS publique avec "kid":"r"               | un jeton RS256 de kid "r", bien signé, de type "JWT", expiré       | les attentes par défaut  | expired                        |
```

« Les attentes par défaut » : type `JWT`, dispense d'émetteur, dispense d'audience, expiration exigée, tolérance 30.

### SC-16 — Une rotation complète
Verifies: INV-11, INV-13, INV-22, INV-24, INV-27, INV-29
```gherkin
Scenario: un JWT signé avant la rotation se vérifie après elle, puis plus après la purge
  Given à T0, je crée une clé RS256, K1, et je l'active en forçant
  And à T0 + 10, je signe avec la clé du serveur pour RS256, et j'obtiens T1
  And à T0 + 20, je crée une clé RS256, K2
  Then la liste montre K1 active et K2 annoncée, avec pour prochain instant T0 + 20 + 86400
  And le JWK Set publié contient K1 puis K2
  And à T0 + 30, un JWT signé avec la clé du serveur pour RS256 porte le kid de K1

  When à T0 + 20 + 86400, j'active K2
  Then le handler rend le kid de K1
  And la liste montre K1 retirée, avec pour prochain instant T0 + 20 + 86400 + 86400, et K2 active
  And le JWK Set publié contient encore K1 puis K2
  And T1, vérifié avec le JWK Set publié, est accepté
  And un JWT signé à cet instant avec la clé du serveur pour RS256, T2, porte le kid de K2 et est accepté

  When à T0 + 20 + 86400 + 86400, je purge
  Then le handler rend le kid de K1
  And le JWK Set publié ne contient que K2
  And T1, vérifié avec le JWK Set publié, est refusé avec le motif "unknown_key_id"
  And T2, vérifié avec le JWK Set publié, est accepté
```

### SC-17 — Le délai d'annonce
Verifies: INV-23
```gherkin
Scenario Outline: la borne du délai
  Given un délai d'annonce de <délai> secondes
  And à T0, je crée une clé ES256, K
  When à T0 + <écart>, j'active K sans forcer
  Then <résultat>

  Examples:
    | délai | écart | résultat                                                                                     |
    | 86400 | 86399 | le refus a le motif "announcement_delay_not_elapsed", son message contient l'instant T0 + 86400 au format du CON-01, et K reste annoncée |
    | 86400 | 86400 | K est active                                                                                 |
    | 86400 | 90000 | K est active                                                                                 |
    | 3601  | 3600  | le refus a le motif "announcement_delay_not_elapsed"                                         |
    | 600   | 3599  | le refus a le motif "announcement_delay_not_elapsed", son message contient l'instant T0 + 3600 au format du CON-01 |
    | 600   | 3600  | K est active                                                                                 |
    | 0     | 3599  | le refus a le motif "announcement_delay_not_elapsed"                                         |
    | 0     | 3600  | K est active                                                                                 |

Scenario: le délai d'annonce baisse après la création
  Given un délai d'annonce de 86400 secondes
  And à T0, je demande le JWK Set publié, dont maxAge vaut 3600, puis je crée une clé ES256, K
  And le délai d'annonce passe à 600 secondes
  When à T0 + 601, j'active K sans forcer
  Then le refus a le motif "announcement_delay_not_elapsed", et K reste annoncée
```

### SC-18 — Forcer une activation
Verifies: INV-23
```gherkin
Scenario: avant la fin du délai
  Given à T0, je crée une clé ES256, K
  When à T0 + 1, j'active K en forçant
  Then K est active, avec T0 + 1 pour instant d'activation
```

### SC-19 — Activations refusées
Verifies: INV-26
```gherkin
Scenario Outline: la clé n'est pas annoncée
  Given à T0, je crée deux clés RS256, K1 et K2, et j'active K1 puis K2 en forçant
  When à T0 + 90000, j'active <kid> <mode>
  Then le refus a le motif <motif>
  And K1 est toujours retirée et K2 toujours active, avec les mêmes instants

  Examples:
    | kid                                | mode        | motif             |
    | le kid de K2 (active)              | sans forcer | key_not_announced |
    | le kid de K2 (active)              | en forçant  | key_not_announced |
    | le kid de K1 (retirée)             | en forçant  | key_not_announced |
    | "inconnu"                          | en forçant  | key_not_found     |
    | le kid de K1 en majuscules         | sans forcer | key_not_found     |

Scenario Outline: l'état passe avant le délai
  Given à T0, je crée deux clés RS256, K1 et K2, et j'active K1 puis K2 en forçant
  When à T0 + 1, avant la fin du délai d'annonce, j'active <kid> sans forcer
  Then le refus a le motif "key_not_announced"

  Examples:
    | kid                    |
    | le kid de K2 (active)  |
    | le kid de K1 (retirée) |
```

### SC-20 — Une clé active par algorithme
Verifies: INV-24, INV-25
```gherkin
Scenario: les deux algorithmes sont indépendants
  Given à T0, je crée une clé RS256, R1, et une clé ES256, E1, et je les active en forçant
  And à T0 + 1, je crée une clé ES256, E2
  When à T0 + 2, j'active E2 en forçant
  Then le handler rend le kid de E1
  And R1 est active, E1 est retirée avec T0 + 2 pour instant de retrait, E2 est active

Scenario: la première activation ne retire rien
  Given à T0, je crée une clé RS256, R1
  When j'active R1 en forçant
  Then le handler rend null

Scenario: plusieurs clés annoncées
  Given à T0, je crée trois clés RS256, A, B et C, et j'active A en forçant
  When j'active C en forçant
  Then A est retirée, B est annoncée, C est active
```

### SC-21 — Purger
Verifies: INV-27
```gherkin
Scenario Outline: la borne du délai de rétention
  Given un délai de rétention de <délai> secondes
  And à T0, je crée trois clés RS256, K1, K2 et K3, et j'active K1 puis K2 en forçant : K1 est retirée à T0, K2 est active, K3 est annoncée
  When à T0 + <écart>, je purge
  Then le handler rend <résultat>
  And K2 et K3 sont toujours là, dans le même état

  Examples:
    | délai | écart | résultat           |
    | 86400 | 86399 | une liste vide     |
    | 86400 | 86400 | le kid de K1       |
    | 0     | 0     | le kid de K1       |

Scenario: plusieurs clés à purger
  Given deux clés RS256 retirées à T0 et à T0 + 10, et une clé ES256 retirée à T0 + 86400
  When à T0 + 86410, je purge
  Then le handler rend les kid des deux clés RS256, dans l'ordre de leur création
  And la clé ES256 retirée est toujours là
```

### SC-22 — Supprimer une clé compromise
Verifies: INV-28, INV-29
```gherkin
Scenario: la clé active
  Given à T0, je crée une clé RS256, K1, je l'active en forçant, et je signe T1 avec la clé du serveur
  And je crée une clé RS256, K2
  When à T0 + 1, je supprime K1
  Then le JWK Set publié ne contient que K2
  And K2 est toujours annoncée
  And T1, vérifié avec le JWK Set publié, est refusé avec le motif "unknown_key_id"
  And signer avec la clé du serveur pour RS256 est refusé avec le motif "no_active_key"

Scenario Outline: les autres états
  Given une clé ES256 <état>, K
  When je supprime K
  Then la liste ne contient plus K

  Examples:
    | état     |
    | annoncée |
    | retirée  |

Scenario: un kid inconnu
  Given à T0, je crée une clé RS256, K1
  When je supprime "inconnu"
  Then le refus a le motif "key_not_found"
  And K1 est toujours là
```

### SC-23 — Signer sans clé active
Verifies: INV-11
```gherkin
Scenario Outline: aucune clé ne signe pour cet algorithme
  Given <clés>
  When je signe avec la clé du serveur pour <alg>
  Then le refus a le motif "no_active_key"

  Examples:
    | clés                                                         | alg   |
    | aucune clé                                                   | RS256 |
    | une clé RS256 annoncée                                       | RS256 |
    | une clé RS256 retirée, dont la remplaçante a été supprimée   | RS256 |
    | une clé ES256 active                                         | RS256 |
    | une clé RS256 active                                         | HS256 |
    | une clé RS256 active                                         | rs256 |
```

### SC-24 — La clé privée est scellée
Verifies: INV-30, INV-31
```gherkin
Scenario: ce que le stockage contient
  Given à T0, je crée une clé RS256, K
  Then la clé scellée de K fait 24 octets de plus que le résultat de sodium_crypto_secretbox sur sa JWK privée
  And ouverte avec le secret de chiffrement, elle rend une JWK dont l'empreinte est le kid de K
  And ni la clé scellée ni la forme publique stockée ne contiennent la valeur d'aucun des membres "d", "p", "q", "dp", "dq" ou "qi" de cette JWK, en base64url ou en octets

Scenario: deux clés n'ont pas le même nonce
  Given à T0, je crée deux clés ES256
  Then les 24 premiers octets de leurs clés scellées diffèrent

Scenario Outline: une clé scellée qui ne s'ouvre pas
  Given à T0, je crée une clé RS256, K, et je l'active en forçant
  And <altération>
  When je signe avec la clé du serveur pour RS256
  Then le refus a le motif "unreadable_key"

  Examples:
    | altération                                                                              |
    | le secret de chiffrement est remplacé par un autre secret valide                        |
    | le dernier octet de la clé scellée de K est changé dans le stockage                     |
    | la clé scellée de K est tronquée à 10 octets dans le stockage                           |
    | la clé scellée de K est remplacée par celle d'une autre clé RS256 créée par le serveur  |
    | la clé scellée de K est remplacée par le scellé, sous le même secret, du texte "{}"     |
```

### SC-25 — Réglages invalides
Verifies: INV-32, INV-33
```gherkin
Scenario Outline: un secret de chiffrement invalide
  Given le secret de chiffrement <secret>
  And une clé RS256 active et une clé RS256 retirée depuis plus de 86400 secondes, créées avec un secret valide
  Then créer une clé ES256 est refusé avec le motif "invalid_configuration", et aucune clé n'est enregistrée
  And signer avec la clé du serveur pour RS256 est refusé avec le motif "invalid_configuration"
  And lister, demander le JWK Set publié, purger, puis supprimer la clé active réussissent

  Examples:
    | secret                                             |
    | vide                                               |
    | le base64 de 31 octets                             |
    | le base64 de 33 octets                             |
    | le base64url, sans remplissage, de 32 octets dont l'encodage contient "-" |
    | 44 caractères "!"                                  |

Scenario Outline: un délai négatif
  Given <réglage> vaut -1
  When <opération>
  Then le refus a le motif "invalid_configuration"

  Examples:
    | réglage             | opération                         |
    | le délai d'annonce  | j'active une clé annoncée         |
    | le délai d'annonce  | je liste                          |
    | le délai d'annonce  | je demande le JWK Set publié      |
    | le délai de rétention | je purge                        |
    | le délai de rétention | je liste                        |
```

### SC-26 — La route du JWK Set
Verifies: INV-33, INV-50, INV-51
```gherkin
Scenario: la réponse
  Given l'application et sa base, avec une clé RS256 active et une clé ES256 annoncée
  When j'envoie GET /.well-known/jwks.json
  Then le statut est 200
  And l'en-tête Content-Type vaut exactement "application/jwk-set+json"
  And le corps est le JWK Set publié, et il se décode en UTF-8
  And vérifié avec ce corps, un JWT signé avec la clé du serveur pour RS256 est accepté

Scenario: aucune clé
  Given l'application et sa base, sans clé
  When j'envoie GET /.well-known/jwks.json
  Then le statut est 200 et le corps vaut {"keys":[]}

Scenario Outline: la durée de cache
  Given un délai d'annonce de <délai> secondes
  When je demande le JWK Set publié (GetJwkSetHandler)
  Then maxAge vaut <N>

  Examples:
    | délai | N    |
    | 86400 | 3600 |
    | 3601  | 3600 |
    | 3600  | 3600 |
    | 3599  | 3599 |
    | 0     | 0    |

Scenario: un délai d'annonce négatif
  Given l'application avec un délai d'annonce de -1 seconde
  When j'envoie GET /.well-known/jwks.json
  Then le statut est 500

Scenario: l'en-tête de cache
  Given l'application avec un délai d'annonce de 86400 secondes
  When j'envoie GET /.well-known/jwks.json
  Then l'en-tête Cache-Control contient les directives "public" et "max-age=3600"
```

### SC-27 — Les logs
Verifies: INV-55
```gherkin
Scenario Outline: un événement, un log
  When <événement>
  Then exactement <nombre> log est écrit, de niveau <niveau>, dont le contexte contient <contexte>

  Examples:
    | événement                                                              | nombre | niveau  | contexte                         |
    | je crée une clé RS256                                                  | 1      | info    | kid, algorithm                   |
    | j'active sans forcer, après le délai, la première clé d'un algorithme  | 1      | info    | kid, algorithm                   |
    | j'active en forçant, avant la fin du délai, la première clé            | 1      | warning | kid, algorithm                   |
    | j'active en forçant, après la fin du délai, la première clé            | 1      | info    | kid, algorithm                   |
    | avec un délai de 600, j'active en forçant à T0 + 3599 la première clé  | 1      | warning | kid, algorithm                   |
    | je purge une clé retirée                                               | 1      | info    | kid                              |
    | je supprime une clé active                                             | 1      | warning | kid, et state valant "active"    |
    | je signe avec une clé du serveur dont la clé scellée est altérée       | 1      | error   | kid                              |
    | je vérifie avec un JWK Set un jeton refusé avec "unknown_key_id"       | 1      | info    | reason valant "unknown_key_id"   |

Scenario: une activation qui retire une clé
  Given une clé RS256 active, K1, et une clé RS256 annoncée depuis plus que le délai d'annonce, K2
  When j'active K2 sans forcer
  Then exactement deux logs sont écrits, de niveau info : un dont le contexte porte le kid de K2, un dont le contexte porte le kid de K1

Scenario Outline: aucun log
  When <opération>
  Then aucun log n'est écrit

  Examples:
    | opération                                                        |
    | je liste                                                         |
    | je demande le JWK Set publié                                     |
    | je purge alors qu'aucune clé n'est à purger                      |
    | j'active une clé avant la fin du délai, sans forcer (refus)      |
    | je supprime un kid inconnu (refus)                               |
    | je signe avec la clé du serveur (succès)                         |
    | je signe sans clé active (refus)                                 |
    | je vérifie avec un JWK Set un jeton accepté                      |
```

### SC-28 — Le contrat du stockage des clés
Verifies: INV-24, INV-25, INV-56
```gherkin
Scenario: la même suite pour le double et pour l'adaptateur
  Given un stockage des clés vide, en mémoire ou dans PostgreSQL
  Then une clé ajoutée se relit par son kid, avec son algorithme, sa forme publique, sa clé scellée octet pour octet et ses trois instants à la seconde
  And un kid inconnu rend l'absence de clé
  And toutes les clés se relisent dans l'ordre de l'instant de création, puis du kid
  And la clé active d'un algorithme est rendue, ou l'absence de clé s'il n'y en a pas
  And activer une clé annoncée la rend active, rend retirée la clé active du même algorithme et la rend à l'appelant, et laisse intactes les clés de l'autre algorithme
  And activer un kid inconnu rend le résultat « la clé n'existe pas », et activer une clé active ou retirée rend le résultat « la clé n'est pas annoncée » ; dans les deux cas aucune clé ne change
  And supprimer une clé l'efface, et supprimer un kid inconnu rend l'information qu'il n'existait pas

Scenario: la base refuse une seconde clé active (adaptateur PostgreSQL seulement)
  Given une ligne de signing_key active pour RS256
  When une requête SQL donne un activated_at à une autre ligne RS256 dont retired_at est nul
  Then la base refuse la requête par une violation d'unicité

Scenario: une clé scellée qui contient tous les octets (adaptateur PostgreSQL seulement)
  Given une clé du serveur dont la clé scellée est la suite des 256 octets de 0x00 à 0xFF
  When je l'ajoute puis je la relis
  Then la clé scellée relue est la même suite d'octets
```

### SC-29 — Les sorties des commandes des clés
Verifies: INV-52
```gherkin
Scenario: une rotation en ligne de commande
  Given l'application et sa base, sans clé, les deux délais à 0, et une heure qui s'écoule avant chaque activation
  When je lance app:keys:generate RS256
  Then le code est 0 et la sortie standard est "<kid1> announced" suivi d'un saut de ligne
  When je lance app:keys:activate <kid1>
  Then le code est 0 et la sortie standard est "<kid1> active" suivi d'un saut de ligne
  When je lance app:keys:generate RS256, qui écrit "<kid2> announced", puis app:keys:activate <kid2>
  Then le code est 0 et la sortie standard est "<kid2> active", un saut de ligne, "<kid1> retired", un saut de ligne
  When je lance app:keys:prune
  Then le code est 0 et la sortie standard est "<kid1> removed" suivi d'un saut de ligne
  When je lance app:keys:prune une seconde fois
  Then le code est 0 et la sortie standard est vide
  When je lance app:keys:remove <kid2>
  Then le code est 0 et la sortie standard est "<kid2> removed" suivi d'un saut de ligne

Scenario: forcer
  Given l'application et sa base, le délai d'annonce à 86400, et une clé ES256 annoncée de kid <kid>
  When je lance app:keys:activate --force <kid>
  Then le code est 0 et la sortie standard est "<kid> active" suivi d'un saut de ligne
```

### SC-30 — Les refus des commandes des clés
Verifies: INV-53
```gherkin
Scenario Outline: un refus
  Given l'application et sa base, le délai d'annonce à 86400, et une clé RS256 annoncée de kid <kid>
  When je lance <commande>
  Then le code est 1, la sortie standard est vide, et la sortie d'erreur est une ligne qui commence par <motif> suivi de ":"

  Examples:
    | commande                        | motif                          |
    | app:keys:generate HS256         | unsupported_algorithm          |
    | app:keys:generate               | invalid_usage                  |
    | app:keys:generate ""            | invalid_usage                  |
    | app:keys:activate <kid>         | announcement_delay_not_elapsed |
    | app:keys:activate inconnu       | key_not_found                  |
    | app:keys:activate               | invalid_usage                  |
    | app:keys:activate --force       | invalid_usage                  |
    | app:keys:remove inconnu         | key_not_found                  |
    | app:keys:remove                 | invalid_usage                  |
```

### SC-31 — Lister les clés
Verifies: INV-52
```gherkin
Scenario: les trois états
  Given l'application et sa base, le délai d'annonce à 3600 et le délai de rétention à 7200
  And le 14 décembre 2026 à 09:00:00 UTC, je crée une clé RS256, K1 ; à 10:00:00 UTC, j'active K1 sans forcer
  And à 11:00:00 UTC, je crée une clé RS256, K2 ; à 12:00:00 UTC, j'active K2 sans forcer, ce qui retire K1
  And à 12:30:00 UTC, je crée une clé ES256, K3
  When je lance app:keys:list
  Then le code est 0 et la sortie standard est exactement, chaque ligne suivie d'un saut de ligne :
    """
    <kid de K1> RS256 retired 2026-12-14T14:00:00Z
    <kid de K2> RS256 active -
    <kid de K3> ES256 announced 2026-12-14T13:30:00Z
    """

Scenario: un délai d'annonce inférieur à une heure
  Given un délai d'annonce de 600 secondes, et une clé ES256 créée à T0
  When je liste
  Then le prochain instant de la clé est T0 + 3600

Scenario: aucune clé
  Given l'application et sa base, sans clé
  When je lance app:keys:list
  Then le code est 0 et la sortie standard est vide
```

### SC-32 — Aucun secret ne sort
Verifies: INV-34
```gherkin
Scenario: tout ce que le serveur écrit pendant une rotation
  Given l'application et sa base, le délai de rétention à 0, et tous les logs capturés
  When je lance app:keys:generate, app:keys:activate --force, app:keys:list, app:jwt:sign --server-key, GET /.well-known/jwks.json, app:keys:prune et app:keys:remove pour une clé RS256 et pour une clé ES256, puis app:keys:activate pour un kid inconnu
  Then aucune sortie standard, aucune sortie d'erreur, aucun corps de réponse, aucun message ni contexte de log ne contient le secret de chiffrement
  And aucun ne contient la valeur d'un membre "d", "p", "q", "dp", "dq" ou "qi" d'une clé créée, lue en ouvrant sa clé scellée, ni en base64url ni en octets

Scenario: le refus d'une clé illisible
  Given une clé RS256 active dont la clé scellée ne s'ouvre pas avec le secret de chiffrement courant
  When je lance app:jwt:sign --server-key --alg=RS256
  Then la sortie d'erreur ne contient ni le secret de chiffrement ni un octet de la clé scellée
```

### SC-33 — `--server-key` et `--jwks`
Verifies: INV-54
```gherkin
Scenario: signer avec la clé du serveur et vérifier avec le JWK Set publié
  Given l'application et sa base, avec une clé ES256 active
  When je lance app:jwt:sign --server-key --alg=ES256 --typ=JWT '{"iss":"https://as.example","exp":4102444800}'
  Then le code est 0 et la sortie standard est un JWT suivi d'un saut de ligne
  When j'enregistre dans un fichier le corps de GET /.well-known/jwks.json et je lance app:jwt:verify --jwks=<ce fichier> --typ=JWT --iss=https://as.example --no-aud <ce JWT>
  Then le code est 0 et la sortie standard est l'en-tête puis les claims, comme avec --key

Scenario Outline: un usage incorrect
  When je lance <commande>, avec les autres options et l'argument d'un appel correct
  Then le code est 1, la sortie standard est vide, et la sortie d'erreur commence par "invalid_usage:"

  Examples:
    | commande                                               |
    | app:jwt:sign sans --key ni --server-key                |
    | app:jwt:sign --key=<fichier JWK> --server-key          |
    | app:jwt:sign --server-key, sans --alg                  |
    | app:jwt:sign --server-key --alg=, valeur vide          |
    | app:jwt:verify sans --key ni --jwks                    |
    | app:jwt:verify --key=<fichier JWK> --jwks=<fichier JWK Set> |
    | app:jwt:verify --jwks=<fichier JWK Set> --alg=RS256    |
    | app:jwt:verify --jwks=<chemin qui n'existe pas>        |
    | app:jwt:verify --jwks, sans valeur                     |

Scenario: un refus du domaine passe par la commande
  Given un fichier qui contient {"keys":7}
  When je lance app:jwt:verify --jwks=<ce fichier>, avec les autres options et l'argument d'un appel correct
  Then le code est 1 et la sortie d'erreur commence par "malformed_key_set:"

Scenario: sans clé active
  Given l'application et sa base, sans clé
  When je lance app:jwt:sign --server-key --alg=RS256 --typ=JWT '{}'
  Then le code est 1 et la sortie d'erreur commence par "no_active_key:"
```

### SC-34 — Les commentaires de la table
Verifies: INV-57
```gherkin
Scenario: aucune table ni colonne sans commentaire
  Given la base après les migrations
  When j'exécute la requête de contrôle de doc/modules/postgresql.md, lignes 31 à 47
  Then elle ne rend aucune ligne
```

## 8. Risks, observability and rollout

### 8.1 Risks

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Le secret de chiffrement est perdu ou changé : aucune clé ne s'ouvre | Faible | Plus aucune signature. Les jetons déjà émis se vérifient encore | `unreadable_key` est journalisé en `error` ; le JWK Set publié ne dépend pas du secret. Remède : supprimer les clés, en créer et en activer de nouvelles en forçant |
| L'opérateur oublie d'activer ou de purger | Moyenne | Une clé signe plus longtemps que prévu ; le JWK Set grossit | `app:keys:list` montre l'état et le prochain instant. Une tâche planifiée est hors périmètre (DEC-07) |
| Une clé active est supprimée et aucune clé annoncée n'est prête | Faible | Plus de signature pour cet algorithme | Refus `no_active_key`, activation en forçant (DEC-13) |
| Une activation forcée fait signer une clé que des lecteurs n'ont pas encore | Moyenne en urgence | Des jetons valides sont refusés pendant au plus `max-age` | Log `warning` ; `max-age` plafonné à une heure (DEC-11) |
| Deux activations lancées en même temps pour le même algorithme | Faible | La seconde attend la première, puis retire la clé que celle-ci vient d'activer | Verrou des lignes de l'algorithme (DEC-22). Non testé dans cette feature, reporté à l'étape des refresh tokens ; l'index unique, testé, garantit INV-25 dans tous les cas |
| Un lecteur garde le JWK Set plus longtemps que le délai d'annonce | Moyenne | Il refuse les jetons d'une clé nouvelle | Le serveur borne `max-age` (INV-51) et attend au moins une heure, même si le délai baisse (DEC-29) ; le reste dépend du lecteur |
| La première base du projet ralentit ou fragilise les gates (mutation en parallèle) | Moyenne | `make ci` instable | Transaction annulée par test, données uniques par test, repli sur un seul fil d'Infection décrit dans `doc/modules/postgresql.md` |
| Un délai d'annonce négatif dans l'environnement | Faible | La route publique répond 500 : plus aucun lecteur ne peut charger le JWK Set | Voulu (DEC-23) : l'erreur est journalisée par le framework à la première requête |
| En production, un script qui lit la sortie d'une commande des clés y trouve aussi une ligne de log | Moyenne | Le `kid` n'est pas seul sur la sortie standard | Accepté (DEC-25) ; `app:keys:list` ne journalise rien |
| Le JWK Set est servi en HTTP en développement | Certaine en local | Un attaquant sur le chemin pourrait y glisser sa clé | Hors périmètre : l'étape des métadonnées imposera `https` pour cette adresse |

### 8.2 Observability

- Logs : CON-13. Aucune donnée personnelle, aucune clé privée, aucun jeton (INV-34).
- Metrics : aucune métrique ajoutée. L'image expose déjà celles de Caddy sur le port 2019 (`Dockerfile:44`), que
  cette feature ne change pas.
- Correlation : aucune. Une commande est une unité de travail à elle seule ; la route ne journalise rien.

### 8.3 Rollout

- Feature flag : none.
- Deployment order :
  1. définir `KEY_ENCRYPTION_SECRET` (par exemple `openssl rand -base64 32`), hors de la base et du dépôt ;
  2. démarrer PostgreSQL, définir `DATABASE_URL` et jouer la migration ;
  3. déployer l'application ;
  4. pour chaque algorithme : `app:keys:generate`, puis `app:keys:activate --force` pour la toute première clé,
     qu'aucun lecteur n'a pu manquer.
- Rollback : revenir à la version précédente du code suffit, la table n'étant lue par rien d'autre. Descendre la
  migration supprime toutes les clés du serveur (CON-10).

## 9. Open questions and assumptions

| Id | Question or assumption | Status | Answer |
|---|---|---|---|
| Q-01 | Quelle version de PostgreSQL ? `doc/modules/postgresql.md` demande celle de la production, et le projet n'en a pas | non-blocking | Hypothèse : l'image `postgres:18-alpine`, la même dans les trois fichiers compose |
| Q-02 | Les versions du 4.2 sont celles de `composer show -a`. La période d'attente de 7 jours de `composer.json` peut en imposer de plus anciennes | non-blocking | Hypothèse : le plan prend ce que Composer résout, sans descendre sous la version majeure indiquée |
| Q-03 | `RFC7518-6.4-1` vise l'écriture d'une clé symétrique, que cette feature ne fait pas | resolved | Aucune règle ici : l'exigence est reportée à l'étape qui enregistre les secrets des clients. Confirmé par Nicolas le 14 décembre 2026 |
| Q-04 | La partie `k`, `kty` de `RFC7638-3.2-1` (empreinte d'une clé symétrique) n'est pas construite | resolved | DEC-15 |
| Q-05 | Comment tester sans générer une clé RSA à chaque test (brief, Q2) ? | resolved | Sans objet : 8 à 45 ms par clé RSA sur 20 essais (section 4.1). Les tests créent de vraies clés |
| Q-07 | La concurrence de deux activations et l'atomicité de l'activation sous panne n'ont pas de scénario | non-blocking | Hypothèse : acceptée pour cette feature (DEC-22). Le groupe de tests à deux connexions est reporté à l'étape des refresh tokens |
| Q-06 | Que fait le serveur quand aucune clé n'existe (brief, Q7 et Q8) ? | resolved | JWK Set `{"keys":[]}` (INV-13), signature refusée avec `no_active_key` (INV-11), première clé activée en forçant (DEC-13) |
