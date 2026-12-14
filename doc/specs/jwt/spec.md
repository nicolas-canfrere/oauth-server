---
feature: jwt
status: approved
state: done
created: 2026-12-13
completed: 2026-12-13
brief: doc/specs/jwt/brief.md
ticket: none
services: oauth-server
depends-on: none
---

# Spec — jwt

## 1. Intent

### 1.1 Problem

Le serveur d'autorisation devra émettre et vérifier des JWT à presque toutes les étapes suivantes (access tokens,
authentification des clients, ID tokens), et le dépôt interdit toute bibliothèque JWT, JWS, JWK ou JOSE
(`AGENTS.md:24`). `src/` ne contient aujourd'hui aucun code de domaine. Un JWT dit lui-même comment le vérifier
(paramètre d'en-tête `alg`) alors qu'il peut venir d'un attaquant : un vérificateur qui lui obéit accepte un jeton
sans signature (`alg: none`) ou un jeton `HS256` calculé avec une clé publique RSA (confusion d'algorithme).

### 1.2 Goal

Deux commandes console, `app:jwt:sign` et `app:jwt:verify`, signent et vérifient un JWT avec une clé lue dans un
fichier JWK, pour `HS256`, `RS256` et `ES256`. Les cinq vecteurs de `tests/Support/Jwt/rfc-vectors.json`, tirés des RFC 7515 et 7520, passent (SC-01, SC-02), et un jeton
`alg: none` ou forgé par confusion d'algorithme est refusé avec un motif nommé. Les étapes suivantes appellent les
mêmes cas d'usage depuis `Core/Application`.

### 1.3 Non-goals

- Créer, stocker, publier et remplacer des clés ; les ensembles de clés (JWKS, RFC 7517 §5).
- Écrire une clé privée ou secrète en JWK (DEC-18).
- Choisir les claims d'un access token ou d'un ID token ; exiger `exp` à la signature (DEC-21).
- L'algorithme `none` (DEC-02), tout autre algorithme que les trois retenus (DEC-01).
- Le chiffrement (JWE), les JWT imbriqués, la compression, la forme JSON de JWS, l'option `b64` (RFC 7797).
- Suivre ou utiliser les paramètres d'en-tête `jku`, `x5u`, `jwk`, `x5c`, `x5t`.
- Choisir une clé d'après `kid`, et écrire `kid` dans l'en-tête d'un jeton produit (DEC-16).
- Détecter le rejeu d'un JWT valide : aucun état, aucun suivi de `jti`.
- Toute route HTTP, toute persistance.

## 2. Glossary

| Term | Definition | Name in the code |
|---|---|---|
| base64url | Encodage de la RFC 4648 §5, sans remplissage `=`. « Strict » veut dire : seuls les 64 caractères de l'alphabet, aucun autre caractère, et une seule écriture possible pour une suite d'octets donnée | new |
| algorithme | L'un de `HS256`, `RS256`, `ES256`, sensible à la casse | new |
| JWK | Objet JSON qui décrit une clé (RFC 7517), contrat CON-05 | new |
| clé | Une JWK contrôlée, liée à exactement un algorithme. Elle est « privée » si sa JWK porte un membre secret (`k`, ou `d` pour `RSA` et `EC`), « publique » sinon. Ce qu'elle peut faire dépend aussi de `key_ops` (INV-13) | new |
| charger une clé | Construire une clé à partir du texte d'une JWK et, au besoin, d'un algorithme donné par l'appelant | new |
| JWS | Jeton de forme compacte `en-tête.contenu.signature`, trois parties en base64url (RFC 7515) | new |
| jeton | Le texte reçu à vérifier ou rendu par une signature. C'est un JWS s'il a la forme compacte, et un JWT si en plus son contenu est un objet JSON de claims | `token` (CON-03) |
| contenu | La deuxième partie d'un JWS, une fois décodée. Pour un JWT, c'est le texte des claims | new |
| entrée de signature | Les octets ASCII `en-tête.contenu`, tels que reçus ou produits, sur lesquels porte la signature | new |
| en-tête | L'objet JSON de la première partie d'un JWS. Ses membres sont des « paramètres » | new |
| JWT | Un JWS dont le contenu est un objet JSON de claims (RFC 7519) | new |
| claims | L'objet JSON du contenu d'un JWT. Les « claims enregistrés » sont `iss`, `sub`, `aud`, `exp`, `nbf`, `iat`, `jti` | new |
| type | La valeur du paramètre d'en-tête `typ` | new |
| attentes | Ce que l'appelant exige d'un JWT à la vérification : type, émetteur, audience, présence d'`exp`, tolérance | new |
| dispense | Renoncement explicite de l'appelant à un contrôle des attentes : émetteur, audience ou présence d'`exp` | new |
| tolérance | Nombre entier de secondes ajouté aux comparaisons d'heure, pour compenser le décalage des horloges | `leeway` (CON-02, CON-03) |
| instant courant | L'heure Unix, en secondes entières, lue sur l'horloge au moment de la vérification | new |
| refus | Échec d'un chargement de clé, d'une signature ou d'une vérification. Il porte un motif | new |
| motif | Code stable, en minuscules, qui nomme la cause d'un refus (contrat CON-04) | new |
| vecteur | Un exemple chiffré d'une RFC : une JWK et un JWS, dans `tests/Support/Jwt/rfc-vectors.json` | Fichier créé par cette feature, lu par les tests |

## 3. Invariants

Chaque règle cite entre crochets les exigences des standards qu'elle applique. Leur texte est en section 4.1.

### 3.1 Business invariants

**Clés**

| Id | Rule | Verified by |
|---|---|---|
| INV-01 | Une clé MUST être liée à exactement un algorithme, fixé au chargement : le membre `alg` de la JWK, ou à défaut l'algorithme donné par l'appelant. Sans l'un ni l'autre, le chargement MUST être refusé avec `algorithm_required` [RFC8725-3.1-1, RFC8725-3.1-3, RFC9864-7-1] | SC-09 |
| INV-02 | Le chargement MUST être refusé avec `key_algorithm_mismatch` si l'algorithme de la JWK et celui de l'appelant diffèrent, ou si l'algorithme ne correspond pas au `kty` (`oct` ↔ `HS256`, `RSA` ↔ `RS256`, `EC` ↔ `ES256`) [RFC8725-3.1-3] | SC-08, SC-09 |
| INV-03 | Le chargement MUST être refusé avec `unsupported_algorithm` si l'algorithme, venu de la JWK ou de l'appelant, est une chaîne autre que `HS256`, `RS256` ou `ES256`. `none` en fait partie [RFC8725-3.2-1, RFC8725-3.2-3, RFC7518-3.6-1, RFC7518-3.6-2] | SC-09 |
| INV-04 | Le chargement MUST être refusé avec `malformed_key` si le texte n'est pas un objet JSON, si `kty` manque, si un membre obligatoire du CON-05 manque, n'est pas une chaîne ou n'est pas du base64url strict, ou si `alg` ou `kid` est présent et n'est pas une chaîne [RFC7517-4.1-1, RFC7518-6.2.1-1, RFC7518-6.3.1-1, RFC7518-6.3.2-1] | SC-10 |
| INV-05 | Le chargement MUST être refusé avec `malformed_key` si un entier RSA (`n`, `e`, `d`, `p`, `q`, `dp`, `dq`, `qi`) commence par un octet nul [RFC7518-2-1] | SC-10 |
| INV-06 | Le chargement d'une JWK `oct` dont `k` fait moins de 32 octets MUST être refusé avec `weak_key` [RFC7518-3.2-1, RFC8725-3.5-1, RFC8725-3.5-2] | SC-11 |
| INV-07 | Le chargement d'une JWK `RSA` dont le module `n` fait moins de 2 048 bits MUST être refusé avec `weak_key` [RFC7518-3.3-1, RFC8725-3.5-1] | SC-11 |
| INV-08 | Le chargement d'une JWK `EC` MUST être refusé avec `unsupported_key` si `crv` est une chaîne autre que `P-256`, et avec `malformed_key` si `x`, `y` ou `d` ne fait pas exactement 32 octets [RFC7518-6.2.1-2, RFC7518-6.2.2-1] | SC-12 |
| INV-09 | Le chargement d'une JWK `EC` MUST être refusé avec `invalid_key` si le point (`x`, `y`) n'est pas sur la courbe P-256, ou si `d` ne correspond pas à ce point [RFC8725-3.4-1] | SC-12 |
| INV-10 | Le chargement d'une JWK `RSA` MUST être refusé avec `malformed_key` si une partie seulement de `p`, `q`, `dp`, `dq`, `qi` est présente, ou si l'un d'eux est présent sans `d` ; et avec `unsupported_key` si `oth` est présent [RFC7518-6.3.2-3, RFC7518-6.3.2.7-1] | SC-13 |
| INV-11 | Le chargement MUST être refusé avec `unsupported_key` si `kty` n'est pas `oct`, `RSA` ou `EC`, si `use` est présent et ne vaut pas `sig`, ou si `key_ops` contient une autre valeur que `sign` et `verify` ; et avec `malformed_key` si `key_ops` n'est pas un tableau de chaînes ou contient un doublon [RFC7517-4.3-1, RFC7517-4.3-2, RFC7517-4.3-4] | SC-14 |
| INV-12 | Au chargement, un membre inconnu de la JWK MUST être ignoré, et d'un membre écrit deux fois, seule la dernière valeur MUST compter [RFC7517-4-1, RFC7517-4-2] | SC-15 |
| INV-13 | Une clé publique, ou une clé dont `key_ops` est présent et ne contient pas `sign`, MUST NEVER signer : refus `key_cannot_sign`. Une clé dont `key_ops` est présent et ne contient pas `verify` MUST NEVER vérifier : refus `key_cannot_verify` [RFC7517-4.3-4] | SC-16 |
| INV-14 | La forme publique d'une clé `RSA` ou `EC` MUST être un objet JSON qui contient, dans cet ordre, `kty`, `alg`, `kid` s'il était présent, puis `n` et `e`, ou `crv`, `x` et `y`, et aucun autre membre. Pour une clé `oct`, la demande MUST être refusée avec `no_public_form` [RFC9864-7-2, RFC7517-4.3-3, RFC7517-9.2-1, RFC7518-2-1, RFC7518-6.2.1-2]. Remplacé par `doc/specs/keys/spec.md`, INV-05 | SC-17 |
| INV-15 | Le message d'un refus et la sortie d'une commande MUST NEVER contenir un membre `k`, `d`, `p`, `q`, `dp`, `dq` ou `qi` de la JWK, ni sous sa forme base64url, ni sous la forme de ses octets décodés [RFC7517-9.2-1] | SC-18 |

**Signer**

| Id | Rule | Verified by |
|---|---|---|
| INV-16 | Un JWT produit MUST avoir pour en-tête exactement les octets `{"alg":"<algorithme de la clé>","typ":"<type>"}`, sans autre paramètre ni espace, et trois parties en base64url strict [RFC7515-5.1-1, RFC7515-4.1.11-2, RFC7515-4.1.11-3, RFC7519-5.2-1, RFC7519-7.1-1, RFC8725-3.1-2]. Remplacé par `doc/specs/keys/spec.md`, INV-10 | SC-05 |
| INV-17 | La signature d'une entrée de signature avec une clé `HS256` MUST être son HMAC SHA-256, et avec une clé `RS256` sa signature RSASSA-PKCS1-v1_5 SHA-256 : pour les vecteurs `HS256` et `RS256`, elle MUST être égale, octet pour octet, à la signature publiée [RFC7519-8-1, RFC7519-8-3] | SC-02 |
| INV-18 | Une signature `ES256` produite MUST faire exactement 64 octets : R puis S, chacun sur 32 octets, complété à gauche par des octets nuls [RFC7518-3.4-1, RFC7518-3.4-2, RFC7519-8-3] | SC-03, SC-04 |
| INV-19 | La signature d'un JWT MUST être refusée avec `invalid_type` si le type donné est vide ou contient un autre caractère que les lettres `A` à `Z` et `a` à `z`, les chiffres, `+`, `-`, `.` et `_`. Un type préfixé par `application/` est donc refusé [RFC7515-4.1.9-1, RFC8725-3.11-1] | SC-19 |
| INV-20 | La signature d'un JWT MUST être refusée avec `invalid_claims` si le texte des claims n'est pas un objet JSON en UTF-8, ou si un claim enregistré présent n'a pas le type JSON du CON-06. Sinon, le contenu du JWT MUST être ce texte, octet pour octet [RFC8725-3.7-1] | SC-05, SC-20 |
| INV-21 | La signature d'un JWT MUST être refusée avec `invalid_claims` si une valeur de `iss`, de `sub` ou d'`aud` contient `:` sans commencer par un schéma d'URI suivi de `:` (`ALPHA *( ALPHA / DIGIT / "+" / "-" / "." ) ":"`). La vérification n'applique pas cette règle (DEC-25) [RFC7519-2-1] | SC-20 |
| INV-41 | Une signature `RS256` ou `ES256` MUST être vérifiée avec la partie publique de la clé avant d'être rendue. Si elle ne se vérifie pas, la signature MUST être refusée avec `invalid_key` [RFC8725-3.3-1] | SC-42 |

**Vérifier un JWS**

| Id | Rule | Verified by |
|---|---|---|
| INV-22 | Un jeton qui n'a pas exactement deux points MUST être refusé avec `malformed_token` [RFC7515-5.2-1] | SC-21 |
| INV-23 | Un jeton dont l'une des trois parties n'est pas du base64url strict MUST être refusé avec `malformed_token` [RFC7515-5.2-2] | SC-21 |
| INV-24 | Un jeton MUST être refusé avec `malformed_token` si son en-tête n'est pas un objet JSON en UTF-8, si `alg` manque ou n'est pas une chaîne, ou si `kid` est présent et n'est pas une chaîne [RFC7515-5.2-3, RFC7515-10.12-1, RFC7515-4.1.1-1, RFC7515-4.1.4-1, RFC8725-3.7-1] | SC-22 |
| INV-25 | Un jeton dont l'en-tête contient le paramètre `crit`, quelle que soit sa valeur, MUST être refusé avec `unsupported_critical_parameter` [RFC7515-4.1.11-1] | SC-23 |
| INV-26 | Un jeton dont le paramètre `alg` n'est pas, caractère pour caractère, l'algorithme de la clé MUST être refusé avec `algorithm_mismatch`, quelle que soit sa signature [RFC7515-5.2-6, RFC7515-5.3-1, RFC7519-7.2-2, RFC8725-3.1-1, RFC8725-3.1-2, RFC8725-3.2-3, RFC7518-3.6-1] | SC-07, SC-08, SC-24 |
| INV-27 | La signature MUST être vérifiée avec l'algorithme de la clé, sur l'entrée de signature telle que reçue. Si elle ne correspond pas, le jeton MUST être refusé avec `invalid_signature` [RFC7515-5.2-4, RFC7515-5.2-5, RFC7515-10.6-1, RFC8725-3.3-1] | SC-01, SC-25 |
| INV-28 | Un jeton `ES256` dont la signature ne fait pas exactement 64 octets MUST être refusé avec `invalid_signature` [RFC7518-3.4-2] | SC-25 |
| INV-29 | Un paramètre d'en-tête autre que `alg`, `typ`, `kid` et `crit` MUST être ignoré : `jku`, `x5u`, `jwk`, `x5c`, `x5t`, `cty` et tout paramètre inconnu ne changent ni la clé utilisée ni le résultat [RFC7515-4-2, RFC8725-3.10-1] | SC-26 |
| INV-30 | D'un nom écrit deux fois dans l'en-tête ou dans les claims, seule la dernière valeur MUST compter [RFC7515-4-1, RFC7519-4-1] | SC-27 |

**Vérifier un JWT**

| Id | Rule | Verified by |
|---|---|---|
| INV-31 | Un JWT MUST être refusé avec `unexpected_type` si `typ` manque, n'est pas une chaîne, ou diffère du type attendu. Les deux valeurs se comparent sans égard à la casse, après ajout du préfixe `application/` à celle qui ne contient pas `/` [RFC8725-2.8-1, RFC7515-4.1.9-2] | SC-28 |
| INV-32 | Un JWT MUST être refusé avec `malformed_claims` si son contenu n'est pas un objet JSON en UTF-8, ou si un claim enregistré présent n'a pas le type JSON du CON-06. Un claim inconnu MUST être ignoré [RFC7519-4-2, RFC7519-4.1.4-2, RFC7519-4.1.5-2, RFC7519-4.1.6-1, RFC7515-10.12-1, RFC8725-3.7-1] | SC-29 |
| INV-33 | Quand les attentes donnent un émetteur, un JWT dont `iss` manque ou n'est pas, caractère pour caractère, cet émetteur MUST être refusé avec `issuer_mismatch`. Avec la dispense d'émetteur, `iss` MUST NEVER causer un refus `issuer_mismatch` [RFC8725-3.8-1, RFC7519-7.3-1, RFC7515-10.13-1] |SC-06, SC-30 |
| INV-34 | Quand les attentes donnent une audience, un JWT dont `aud` manque, ou dont `aud` n'est pas cette audience ni un tableau qui la contient, caractère pour caractère, MUST être refusé avec `audience_mismatch` [RFC7519-4.1.3-1, RFC8725-3.9-2] | SC-31 |
| INV-35 | Avec la dispense d'audience, un JWT qui contient `aud` MUST être refusé avec `audience_mismatch`, et un JWT sans `aud` MUST NEVER l'être [RFC7519-4.1.3-1] | SC-31 |
| INV-36 | Un JWT sans `exp` MUST être refusé avec `missing_expiration`, sauf avec la dispense d'expiration | SC-33 |
| INV-37 | Un JWT qui contient `exp` MUST être refusé avec `expired` quand l'instant courant est supérieur ou égal à `exp` + tolérance, avec ou sans dispense d'expiration [RFC7519-4.1.4-1] |SC-06, SC-32 |
| INV-38 | Un JWT qui contient `nbf` MUST être refusé avec `not_yet_valid` quand l'instant courant est strictement inférieur à `nbf` − tolérance [RFC7519-4.1.5-1] | SC-34 |
| INV-39 | La tolérance MUST valoir 30 secondes quand l'appelant n'en donne pas. Des attentes dont la tolérance est hors de 0 à 300, ou dont le type attendu, l'émetteur attendu ou l'audience attendue est une chaîne vide, MUST être refusées avec `invalid_expectations` | SC-32, SC-35 |
| INV-40 | Au chargement d'une clé comme à la vérification, les contrôles MUST s'appliquer dans l'ordre du CON-04 : le motif d'un refus est celui du premier contrôle en échec. Un JWT refusé MUST NEVER livrer ni en-tête ni claims à l'appelant [RFC7519-7.2-1, RFC8725-3.3-1] | SC-12, SC-14, SC-36 |

### 3.2 Technical invariants

| Id | Rule | Verified by |
|---|---|---|
| INV-50 | `app:jwt:sign`, en cas de succès, MUST écrire sur la sortie standard le JWT suivi d'un saut de ligne, et rien d'autre, et rendre le code 0 | SC-38 |
| INV-51 | `app:jwt:verify`, en cas de succès, MUST écrire sur la sortie standard le texte de l'en-tête décodé, un saut de ligne, le texte des claims décodé, un saut de ligne, et rien d'autre, et rendre le code 0 | SC-38 |
| INV-52 | En cas de refus, une commande MUST rendre le code 1, ne rien écrire elle-même sur la sortie standard, et écrire sur la sortie d'erreur une ligne qui commence par le motif suivi de `:` |SC-38, SC-39 |
| INV-53 | Une commande appelée sans son argument, sans une option obligatoire, avec deux options qui s'excluent, avec une tolérance qui n'est pas un entier, ou avec un fichier de clé illisible MUST se comporter comme pour un refus, avec le motif `invalid_usage` | SC-40 |
| INV-54 | Convertir une signature ECDSA du format DER d'OpenSSL vers R‖S puis de R‖S vers DER MUST rendre les octets DER de départ | SC-04 |
| INV-55 | Un refus rendu par `VerifyJwtHandler` MUST produire exactement un log de niveau `info` sur le canal `app`, dont le contexte contient `reason` avec le motif. Un JWT accepté MUST NEVER produire de log | SC-41 |
| INV-56 | Le message et le contexte d'un log de `VerifyJwtHandler` MUST NEVER contenir le jeton, la JWK ou la valeur d'un claim | SC-41 |

## 4. Constraints

### 4.1 Stack and conventions

- **Couches** (`AGENTS.md:20`, `doc/architecture/single-domain.md`, `deptrac.yaml:63-66`) : le format (base64url,
  JWK, JWS, JWT, motifs) est dans `App\Core\Domain`, les deux cas d'usage dans `App\Core\Application`, les deux
  commandes console dans `App\UserInterface\Cli`. `UserInterface` n'atteint que `Core/Application` : ce que les
  commandes reçoivent et attrapent (résultat, refus) est défini dans `Core/Application`.
- **Nommage** (`AGENTS.md:44-45`) : `SignJwtCommand` + `SignJwtHandler`, `VerifyJwtQuery` + `VerifyJwtHandler`. Les
  classes console s'appellent `SignJwtConsoleCommand` et `VerifyJwtConsoleCommand` (DEC-20).
- **Tests** (`CONTRIBUTING.md:18-78`) : test d'abord ; un cas d'usage se teste par son handler ; une classe du
  domaine a ses propres tests pour une règle qui mérite d'être épinglée seule. Ici : les vecteurs (SC-01, SC-02) et
  la conversion DER (SC-04) se testent sur le domaine, le reste par les handlers et les commandes.
- **Aucun mock d'une classe de `src/`** (`AGENTS.md:27`). L'horloge des tests est `Symfony\Component\Clock\MockClock` :
  un test de handler la passe au constructeur, un test de commande la met à la place du service d'horloge du
  conteneur de test. Une commande n'a pas d'horloge : seul `VerifyJwtHandler` en lit une (DEC-13).
- **Logs** (`doc/logs.md:7`, `CONTRIBUTING.md:65-66`) : un refus de sécurité sort sur un canal applicatif, et se
  teste par son niveau et son contexte avec un `TestHandler` Monolog, jamais par son message (DEC-22).
- **Clés des tests** : uniquement les JWK des vecteurs, et des variantes fabriquées à partir d'elles. Aucun test ne
  génère de clé (`infection.json5` : `timeout` de 10 secondes, `maxTimeouts` à 0).
- **Jetons d'attaque des tests** : un test peut fabriquer un jeton avec `hash_hmac`, `openssl_sign` et les fonctions
  base64url de PHP, puisque ce ne sont pas des bibliothèques. Il ne passe pas par le code de signature de `src/` pour
  produire un en-tête que celui-ci refuse d'écrire.
- **Objet JSON** : `json_decode` en mode tableau rend le même tableau vide pour `{}` et `[]`. Constaté en PHP
  8.5.13 : sans le mode tableau, `{}` rend un `stdClass` et `[]` un tableau. « Est un objet JSON » se contrôle sur
  cette forme. En mode tableau, un nom de membre comme `"0"` devient une clé entière. Sans le mode tableau,
  `json_decode` rend `null` pour un objet dont un nom de membre commence par le caractère U+0000 (« The decoded
  property name is invalid ») : un tel texte ne compte pas comme un objet JSON, pour une JWK, un en-tête ou des
  claims (DEC-28).
- **Gates** (`AGENTS.md:30`) : 100 % de couverture des instructions, CRAP < 9 (indice qui croise la
  complexité d'une méthode et sa couverture), 100 % de MSI (part des mutants que les tests tuent), PHPStan `max`,
  sans exclusion.
- **Cryptographie** (`AGENTS.md:24`) : `hash_hmac`, `hash_equals`, `openssl_sign`, `openssl_verify`,
  `openssl_pkey_new`, `openssl_pkey_get_public`, `openssl_pkey_get_details`, `sodium_bin2base64`,
  `sodium_base642bin`. Le projet écrit seulement des formats : JSON, base64url (DEC-12), DER (DEC-19).
- **Comparaison en temps constant** [RFC7518-3.2-2] : le HMAC reçu se compare au HMAC calculé avec `hash_equals`,
  jamais avec `===`. Ce n'est pas un invariant, car aucun test de comportement ne voit la différence (DEC-24).
- **Agilité** [RFC8725-3.2-2] : l'algorithme est une donnée de la clé (INV-01), jamais une constante d'un cas
  d'usage ou d'une commande. Ajouter un algorithme allonge les listes de valeurs (INV-03, `--alg` des CON-01 et
  CON-02, CON-04), sans changer la forme des contrats ni les appelants.
- **Config** (`AGENTS.md`, « Conventions ») : PHP seulement. `config/services.php:8-15` enregistre déjà toute classe
  de `src/` : les commandes et les handlers n'ont besoin d'aucune configuration.

**Exigences citées.** MUST et SHOULD sont les mots du texte d'origine.

| Identifiant | Exigence | Niveau |
|---|---|---|
| RFC7515-4-1 | Les noms de l'en-tête sont uniques. Un doublon fait refuser le jeton, ou seul le dernier est gardé | MUST |
| RFC7515-4-2 | Un paramètre d'en-tête inconnu est ignoré, sauf s'il est cité dans `crit` | MUST |
| RFC7515-4.1.1-1 | `alg` est présent, compris et traité | MUST |
| RFC7515-4.1.4-1 | `kid` est une chaîne sensible à la casse | MUST |
| RFC7515-4.1.9-1 | L'émetteur omet le préfixe `application/` dans `typ` | SHOULD |
| RFC7515-4.1.9-2 | Le destinataire traite un `typ` sans `/` comme s'il avait le préfixe `application/` | MUST |
| RFC7515-4.1.11-1 | `crit` est compris et traité : un paramètre cité mais inconnu fait refuser le jeton | MUST |
| RFC7515-4.1.11-2 | L'émetteur ne cite dans `crit` ni nom défini par JWS ou JWA, ni doublon, ni nom absent de l'en-tête | MUST NOT |
| RFC7515-4.1.11-3 | `crit` n'est jamais une liste vide | MUST NOT |
| RFC7515-5.1-1 | `alg` désigne l'algorithme réellement utilisé pour signer | MUST |
| RFC7515-5.2-1 | La forme compacte a exactement deux points | MUST |
| RFC7515-5.2-2 | Le base64url ne contient ni espace, ni retour à la ligne, ni autre caractère en trop, dans les trois parties | MUST |
| RFC7515-5.2-3 | L'en-tête est un objet JSON valide, en UTF-8 | MUST |
| RFC7515-5.2-4 | La signature est vérifiée avec l'algorithme que désigne `alg` | MUST |
| RFC7515-5.2-5 | Un jeton dont la signature n'est pas vérifiée est invalide | MUST |
| RFC7515-5.2-6 | Un algorithme que l'application n'accepte pas rend le jeton invalide, même bien signé | SHOULD |
| RFC7515-5.3-1 | Les chaînes JSON se comparent caractère par caractère, sans normalisation, sauf `typ` et `cty` | MUST |
| RFC7515-10.6-1 | L'algorithme de hachage inscrit dans une signature RSA correspond à `alg` | MUST |
| RFC7515-10.12-1 | Un JSON mal formé est refusé en entier | MUST |
| RFC7515-10.13-1 | Les caractères hors du plan Unicode de base sont conservés et bien comparés | SHOULD |
| RFC7517-4-1 | Les noms d'une JWK sont uniques. Un doublon fait refuser la clé, ou seul le dernier est gardé | MUST |
| RFC7517-4-2 | Un membre inconnu d'une JWK est ignoré | MUST |
| RFC7517-4.1-1 | `kty` est présent | MUST |
| RFC7517-4.3-1 | `key_ops` ne contient pas de doublon | MUST NOT |
| RFC7517-4.3-2 | Une clé n'a pas plusieurs usages sans rapport | SHOULD NOT |
| RFC7517-4.3-3 | `use` et `key_ops` ne sont pas utilisés ensemble | SHOULD NOT |
| RFC7517-4.3-4 | Si `use` et `key_ops` sont utilisés ensemble, ils sont cohérents | MUST |
| RFC7517-9.2-1 | Les clés privées et symétriques ne sont jamais divulguées | MUST |
| RFC7518-2-1 | Un entier en base64url utilise le moins d'octets possible | MUST |
| RFC7518-3.2-1 | La clé `HS256` fait au moins 256 bits | MUST |
| RFC7518-3.2-2 | Le HMAC se compare en temps constant | MUST |
| RFC7518-3.3-1 | La clé `RS256` fait au moins 2 048 bits | MUST |
| RFC7518-3.4-1 | R et S gardent leurs zéros de tête | MUST |
| RFC7518-3.4-2 | Une signature `ES256` fait 64 octets. Toute autre longueur est un échec | MUST |
| RFC7518-3.6-1 | Un JWS `none` n'est pas accepté par défaut | MUST NOT |
| RFC7518-3.6-2 | L'acceptation de `none` n'est jamais un réglage global | MUST NOT |
| RFC7518-6.2.1-1 | Une clé publique EC a `crv`, `x` et `y` | MUST |
| RFC7518-6.2.1-2 | `x` et `y` ont la taille complète d'une coordonnée de la courbe | MUST |
| RFC7518-6.2.2-1 | Une clé privée EC a aussi `d`, de la taille de l'ordre de la courbe | MUST |
| RFC7518-6.3.1-1 | Une clé publique RSA a `n` et `e` | MUST |
| RFC7518-6.3.2-1 | Une clé privée RSA a `d` | MUST |
| RFC7518-6.3.2-3 | Si l'un de `p`, `q`, `dp`, `dq`, `qi` est présent, tous le sont | MUST |
| RFC7518-6.3.2.7-1 | Une clé RSA avec `oth` (plus de deux facteurs) n'est pas utilisée si on ne la gère pas | MUST NOT |
| RFC7519-2-1 | Une valeur `StringOrURI` qui contient `:` est une URI | MUST |
| RFC7519-4-1 | Les noms de claims sont uniques. Un doublon fait refuser le jeton, ou seul le dernier est gardé | MUST |
| RFC7519-4-2 | Un claim inconnu est ignoré | MUST |
| RFC7519-4.1.3-1 | Si `aud` est présent et ne désigne pas le destinataire, le jeton est refusé | MUST |
| RFC7519-4.1.4-1 | Un jeton n'est pas accepté à partir de l'instant `exp` | MUST NOT |
| RFC7519-4.1.4-2 | `exp` est un nombre | MUST |
| RFC7519-4.1.5-1 | Un jeton n'est pas accepté avant l'instant `nbf` | MUST NOT |
| RFC7519-4.1.5-2 | `nbf` est un nombre | MUST |
| RFC7519-4.1.6-1 | `iat` est un nombre | MUST |
| RFC7519-5.2-1 | `cty` n'est pas utilisé hors d'un JWT imbriqué | SHOULD NOT |
| RFC7519-7.1-1 | Un JWT signé suit toutes les étapes de création d'un JWS | MUST |
| RFC7519-7.2-1 | Une seule étape de validation en échec fait refuser le jeton | MUST |
| RFC7519-7.2-2 | Un algorithme que l'application n'accepte pas fait refuser le jeton | SHOULD |
| RFC7519-7.3-1 | Les chaînes JSON se comparent caractère par caractère, sans normalisation | MUST |
| RFC7519-8-1 | `HS256` est implémenté | MUST |
| RFC7519-8-3 | `RS256` et `ES256` sont implémentés | SHOULD |
| RFC8725-2.8-1 | Un JWT prévu pour un usage ne peut pas servir à un autre | MUST |
| RFC8725-3.1-1 | L'appelant donne les algorithmes admis, et aucun autre n'est utilisé | MUST |
| RFC8725-3.1-2 | L'algorithme de l'en-tête est celui de l'opération effectuée | MUST |
| RFC8725-3.1-3 | Une clé ne sert qu'à un algorithme, et c'est contrôlé à chaque opération | MUST |
| RFC8725-3.2-1 | Seuls des algorithmes sûrs à ce jour sont admis | MUST |
| RFC8725-3.2-2 | On peut changer d'algorithme sans refaire l'application | MUST |
| RFC8725-3.2-3 | `none` n'est ni produit ni accepté sans demande explicite | SHOULD NOT |
| RFC8725-3.3-1 | Toutes les opérations cryptographiques sont vérifiées. Un échec fait refuser le jeton entier | MUST |
| RFC8725-3.4-1 | Un point de P-256 est vérifié avant usage | MUST |
| RFC8725-3.5-1 | Les clés ont assez d'entropie | MUST |
| RFC8725-3.5-2 | Un mot de passe ne sert jamais de clé `HS256` | MUST NOT |
| RFC8725-3.7-1 | L'en-tête et les claims sont en UTF-8, et rien d'autre n'est admis | MUST |
| RFC8725-3.8-1 | La clé utilisée appartient bien à l'émetteur `iss`, sinon le jeton est refusé | MUST |
| RFC8725-3.9-2 | Le destinataire refuse un jeton sans `aud`, ou dont `aud` ne le désigne pas | MUST |
| RFC8725-3.10-1 | On ne suit pas une URL venue du jeton sans liste d'adresses autorisées | SHOULD |
| RFC8725-3.11-1 | Le préfixe `application/` est omis de `typ` | SHOULD |
| RFC9864-7-1 | Une clé ne sert qu'à un algorithme | MUST |
| RFC9864-7-2 | Une JWK porte `alg` | SHOULD |

### 4.2 Dependencies

- Allowed or to add:
  - `ext-openssl` et `ext-sodium`, à ajouter au `require` de `composer.json` avec `*`, comme `ext-ctype`
    (`composer.json:8`). Constaté le 13 décembre 2026 dans le conteneur `php` du dépôt, avec
    `extension_loaded()` : les deux sont chargées (PHP 8.5.13, OpenSSL 3.5.7), sans ligne à ajouter au `Dockerfile`.
  - `symfony/clock` `7.4.*`, à ajouter au `require` (DEC-13).
  - `composer.lock` est régénéré avec `composer.json` et commité dans le même changement : les images installent
    depuis le fichier de verrou.
  - `psr/clock` `^1.0` et `psr/log` `^3.0`, à ajouter au `require` : `Core/Application` les utilise directement, et
    ils ne sont aujourd'hui présents que par transitivité (`psr/log` 3.0.2 par `symfony/monolog-bundle`,
    `composer.json:15`).
- Forbidden: toute bibliothèque OAuth2, OpenID Connect, JWT, JWS, JWK ou JOSE, dans `src/` et dans les tests
  (`AGENTS.md:24`) ; les parties de Symfony Security qui traitent des jetons.

### 4.3 Decisions

#### DEC-01 — Trois algorithmes : `HS256`, `RS256`, `ES256`
- Choice: ces trois algorithmes, et aucun autre.
- Rejected alternatives: y ajouter `Ed25519`.
- Reason: `HS256` est obligatoire dans la RFC 7519 §8, les deux autres y sont recommandés, et `RS256` sera exigé par
  la RFC 9068. Les trois ont un exemple chiffré dans les RFC. Aucun standard prévu n'exige `Ed25519`, qui ajoute un
  type de clé (`OKP`).
- ADR: none
- Supersedes: none

#### DEC-02 — `none` n'est pas implémenté
- Choice: le code ne connaît pas d'algorithme `none`. Un jeton `alg: none` est refusé comme tout jeton dont `alg`
  n'est pas l'algorithme de la clé (INV-26), et aucune clé ne peut être liée à `none` (INV-03).
- Rejected alternatives: l'implémenter, refusé par défaut et autorisé appel par appel.
- Reason: aucune étape n'a besoin d'un jeton sans signature, et un chemin qui en accepte un est dangereux. La RFC
  7519 §8 dit qu'une implémentation conforme doit implémenter `none` : cette exigence est écartée, et le projet ne se
  dit pas entièrement conforme à la RFC 7519.
- ADR: none
- Supersedes: none

#### DEC-03 — D'un nom en double, la dernière valeur compte
- Choice: dans un en-tête, des claims ou une JWK, seule la dernière valeur d'un nom répété est lue.
- Rejected alternatives: refuser le jeton ou la clé.
- Reason: les RFC 7515 §4, 7517 §4 et 7519 §4 l'autorisent, et c'est ce que fait `json_decode`. Refuser demande un
  analyseur JSON écrit à la main. Un seul analyseur lit le jeton : deux lectures différentes du même jeton sont
  impossibles à l'intérieur du serveur.
- ADR: none
- Supersedes: none

#### DEC-04 — Le type attendu est toujours donné
- Choice: vérifier un JWT exige un type attendu. Un JWT sans `typ`, ou d'un autre type, est refusé (INV-31).
- Rejected alternatives: un contrôle du type facultatif, comme dans la RFC 7519.
- Reason: présenter un type de JWT à la place d'un autre devient impossible par construction, sans que chaque étape
  suivante ait à y penser (RFC 8725 §3.11).
- ADR: none
- Supersedes: none

#### DEC-05 — `exp` est exigé, sauf dispense
- Choice: un JWT sans `exp` est refusé, sauf si l'appelant donne la dispense d'expiration. Un `exp` présent est
  toujours contrôlé.
- Rejected alternatives: l'exiger sans dispense ; ne pas l'exiger, le claim étant facultatif dans la RFC 7519.
- Reason: un jeton signé sans expiration vaut pour toujours. La dispense sert à lire les exemples des RFC et les
  jetons d'étude.
- ADR: none
- Supersedes: none

#### DEC-06 — Tolérance de 30 secondes, réglable de 0 à 300
- Choice: 30 secondes par défaut, que l'appelant peut remplacer par un entier de 0 à 300.
- Rejected alternatives: zéro par défaut ; aucune tolérance.
- Reason: la RFC 7519 §4.1.4 admet « quelques minutes au plus ». Sans tolérance, un décalage d'une seconde entre
  deux machines refuse des jetons valides. Le plafond évite qu'une erreur de réglage rende `exp` inopérant.
- ADR: none
- Supersedes: none

#### DEC-07 — L'aléa d'`ES256` est celui d'OpenSSL
- Choice: `openssl_sign` tire lui-même le nombre aléatoire de chaque signature ECDSA.
- Rejected alternatives: dériver ce nombre du message (RFC 6979), comme le recommande la RFC 8725 §3.2 ; vérifier
  `ES256` sans le produire.
- Reason: `openssl_sign` n'expose pas la RFC 6979, et l'écrire serait écrire un algorithme cryptographique, ce que le
  dépôt interdit (`AGENTS.md:24`). C'est un SHOULD : l'exigence est écartée, avec cette raison.
- ADR: none
- Supersedes: none

#### DEC-08 — L'algorithme se fixe au chargement de la clé
- Choice: une clé porte un seul algorithme (INV-01). L'appelant ne donne un algorithme que pour charger la clé
  (`--alg`, champ `algorithm` du CON-03). Une fois la clé chargée, aucun paramètre ne choisit l'algorithme d'une
  signature ou d'une vérification.
- Rejected alternatives: exiger `alg` dans toute JWK ; passer une liste d'algorithmes admis à chaque vérification.
- Reason: la RFC 8725 §3.1 veut une clé pour un seul algorithme, contrôlé à chaque opération. Le membre `alg` d'une
  JWK est facultatif (RFC 7517 §4.4) et manque dans des clés réelles, dont celle du vecteur `rfc7515-a1`. Une liste
  par appel peut être fausse à chaque appel.
- ADR: none
- Supersedes: none

#### DEC-09 — Émetteur et audience attendus sont obligatoires, sauf dispense
- Choice: les attentes donnent un émetteur ou la dispense d'émetteur, et une audience ou la dispense d'audience.
  Aucun des deux n'a de valeur par défaut. Avec la dispense d'audience, un JWT qui porte `aud` reste refusé (INV-35).
- Rejected alternatives: les exiger sans dispense ; ne les contrôler que s'ils sont donnés.
- Reason: un contrôle facultatif s'oublie. La dispense garde lisibles les exemples des RFC, qui n'ont pas d'`aud`.
  La RFC 7519 §4.1.3 impose le refus dès que le destinataire ne se reconnaît pas dans un `aud` présent.
- ADR: none
- Supersedes: none

#### DEC-10 — Le format est dans `Core/Domain`, sans port pour la cryptographie
- Choice: le domaine appelle directement les fonctions de PHP listées en 4.1.
- Rejected alternatives: un port par algorithme et des adaptateurs OpenSSL dans `Infrastructure` ; une bibliothèque
  JOSE interne dans `Shared`.
- Reason: ces fonctions sont du calcul pur, sans entrée-sortie. Un port imposerait un double en mémoire et son test
  de contrat (`CONTRIBUTING.md:53`), donc une fausse signature. Pour un serveur d'autorisation, le JWT est le métier,
  pas un outil technique.
- ADR: none
- Supersedes: none

#### DEC-11 — Deux commandes console
- Choice: `app:jwt:sign` et `app:jwt:verify`, chacune sur un cas d'usage de `Core/Application`.
- Rejected alternatives: aucune commande ; `verify` seule.
- Reason: sans point d'entrée, la feature ne se constate que par ses tests ; avec `verify` seule, on ne peut pas
  produire soi-même un jeton valide.
- ADR: none
- Supersedes: none

#### DEC-12 — Le base64url passe par `ext-sodium`
- Choice: `sodium_bin2base64` et `sodium_base642bin` avec `SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING`.
- Rejected alternatives: `base64_decode($x, true)` suivi d'un réencodage et d'une comparaison.
- Reason: constaté en PHP 8.5.13 : `base64_decode` strict accepte les espaces, les retours à la ligne et plusieurs
  écritures du même octet (`QQ` et `QR`). `sodium_base642bin` refuse `"QQ\n"`, `"QQ "`, `"QQ=="`, `"Q+"`, `"Q"` et
  `"QR"`, et accepte la chaîne vide.
- ADR: none
- Supersedes: none

#### DEC-13 — L'heure vient de `Psr\Clock\ClockInterface`
- Choice: `VerifyJwtHandler` reçoit un `Psr\Clock\ClockInterface` et passe l'instant courant au domaine. Le service
  est celui de `symfony/clock`.
- Rejected alternatives: appeler `time()` ; passer l'instant courant dans `VerifyJwtQuery`.
- Reason: `exp` et `nbf` se testent à la seconde près avec `MockClock`. Deptrac autorise les PSR dans
  `Core/Application` (`deptrac.yaml:64`). Un instant donné par l'appelant pourrait être faux.
- ADR: none
- Supersedes: none

#### DEC-14 — Un refus porte un motif d'une liste fermée, dans un ordre de contrôle fixe
- Choice: les motifs et l'ordre du CON-04. Aucun motif tiré des claims n'est rendu avant que la signature soit
  vérifiée.
- Rejected alternatives: un seul refus sans cause ; un message libre.
- Reason: un motif stable se teste et s'explique. L'ordre fixe rend le motif prévisible et empêche qu'un jeton non
  authentifié renseigne sur ses claims. Une route HTTP future choisira ce qu'elle montre au client.
- ADR: none
- Supersedes: none

#### DEC-15 — `iat` : le type seulement
- Choice: un `iat` présent doit être un nombre. Sa valeur n'est pas contrôlée.
- Rejected alternatives: refuser un `iat` dans le futur.
- Reason: la RFC 7519 §4.1.6 n'exige que le type. `nbf` porte déjà la règle « pas avant ».
- ADR: none
- Supersedes: none

#### DEC-16 — `kid` est lu sans servir, `cty` est ignoré
Remplacé par `doc/specs/keys/spec.md`, DEC-09 et DEC-10
- Choice: à la vérification, `kid` doit être une chaîne s'il est présent (INV-24) et ne choisit aucune clé ; `cty` est
  ignoré (INV-29). À la signature, ni l'un ni l'autre n'est écrit (INV-16).
- Rejected alternatives: écrire le `kid` de la clé dans l'en-tête ; refuser un jeton qui porte `cty`.
- Reason: sans ensemble de clés, `kid` n'a rien à choisir : il arrive avec les ensembles de clés. La RFC 7515 §4
  demande d'ignorer un paramètre non compris, et les JWT imbriqués, seuls à utiliser `cty`, sont hors périmètre.
- ADR: none
- Supersedes: none

#### DEC-17 — Les claims passent en texte JSON, sans réécriture
- Choice: signer reçoit les claims comme un texte JSON, le contrôle, et en fait le contenu du JWT, octet pour octet
  (INV-20). Vérifier rend le texte reçu, et sa forme décodée.
- Rejected alternatives: recevoir un tableau PHP et l'encoder.
- Reason: JWS signe des octets. Un tableau PHP ne distingue pas `{}` de `[]` : un objet vide dans les claims
  changerait à la réécriture.
- ADR: none
- Supersedes: none

#### DEC-18 — Seule la forme publique d'une clé s'écrit
Remplacé par `doc/specs/keys/spec.md`, DEC-05
- Choice: une clé `RSA` ou `EC` rend sa forme publique en JWK, par une opération du domaine (CON-07). Rien n'écrit
  une clé privée ou secrète, et rien ne génère de clé.
- Rejected alternatives: écrire aussi la forme privée ; une troisième commande qui écrit la forme publique ; ne rien
  écrire avant la publication des clés.
- Reason: lire et écrire une clé fait partie du périmètre approuvé, et la publication des clés s'appuiera sur cette
  opération. Personne n'a besoin de la forme privée avant le stockage des clés : c'est une occasion de fuite en
  moins. Une commande de plus dépasserait le périmètre approuvé.
- ADR: none
- Supersedes: none

#### DEC-19 — Deux formats DER écrits à la main
- Choice: le domaine obtient la clé OpenSSL de chaque JWK ainsi, sans jamais générer de clé :
  - RSA privée : `openssl_pkey_new(['rsa' => […]])` avec `n`, `e`, `d`, et `p`, `q`, `dmp1`, `dmq1`, `iqmp` quand la
    JWK porte `p`, `q`, `dp`, `dq`, `qi` ;
  - EC publique : `openssl_pkey_new(['ec' => ['curve_name' => 'prime256v1', 'x' => …, 'y' => …]])` ;
  - EC privée : le même appel, avec `d` en plus ;
  - RSA publique : le domaine assemble le `SubjectPublicKeyInfo` DER à partir de `n` et `e`, l'enveloppe en PEM et le
    passe à `openssl_pkey_get_public`.
  Le domaine convertit aussi une signature ECDSA entre le DER d'OpenSSL et R‖S (INV-18, INV-54). Ce sont les deux
  seuls formats DER écrits à la main.
- Rejected alternatives: `openssl_pkey_new(['rsa' => ['n' => …, 'e' => …]])` pour la clé RSA publique.
- Reason: constaté en PHP 8.5.13 avec OpenSSL 3.5.7. Avec un tableau `rsa` ou `ec`, `openssl_pkey_new` construit la
  clé à partir de ses composants au lieu d'en générer une. Il refuse une clé RSA sans `d`. Il accepte une clé RSA
  privée avec `n`, `e`, `d` seuls, une clé EC publique et une clé EC privée ; il refuse un point hors de la courbe,
  mais accepte un `d` qui ne correspond pas au point : le domaine fait ce contrôle lui-même (INV-09), en comparant
  le PEM public qu'`openssl_pkey_get_details` rend pour une clé construite avec `d` seul à celui de la clé
  construite avec `x` et `y`. Il ne compare pas les octets `x` et `y` du tableau `ec` : OpenSSL y retire les
  octets nuls de tête, ce qui refuserait environ une clé valide sur 128. La clé privée gardée est celle construite
  avec `d` seul, une fois ce contrôle passé. Un
  `SubjectPublicKeyInfo` assemblé à la main est accepté par `openssl_pkey_get_public`. DER est un format, pas un
  algorithme.
- ADR: none
- Supersedes: none

#### DEC-20 — Les classes console s'appellent `<Action>ConsoleCommand`
- Choice: `SignJwtConsoleCommand` et `VerifyJwtConsoleCommand`, dans `App\UserInterface\Cli`.
- Rejected alternatives: `SignJwtCommand` dans `UserInterface`.
- Reason: `AGENTS.md:45` réserve `<Action>Command` au cas d'usage, et le dépôt n'a aucune commande console à imiter.
- ADR: none
- Supersedes: none

#### DEC-21 — Signer n'exige aucun claim
- Choice: signer contrôle le type des claims enregistrés présents (INV-20, INV-21) et n'en exige aucun.
- Rejected alternatives: exiger `exp` à la signature.
- Reason: le choix des claims appartient à chaque type de jeton, donc aux étapes suivantes. La vérification est la
  garde (DEC-05).
- ADR: none
- Supersedes: none

#### DEC-22 — `VerifyJwtHandler` journalise chaque refus
- Choice: tout refus rendu par `VerifyJwtHandler`, qu'il vienne de la clé, des attentes ou du jeton, produit un log
  de niveau `info` sur le canal `app`, avec le motif dans le contexte (INV-55, INV-56). Le domaine, `SignJwtHandler` et les
  commandes ne reçoivent aucun journal. Le message du log est un texte fixe, sans valeur (`doc/logs.md:30`).
- Rejected alternatives: aucun log tant qu'il n'y a pas de requête HTTP ; journaliser aussi les refus de signature.
- Reason: `doc/logs.md:7` veut qu'un refus de sécurité sorte toujours sur un canal applicatif, et `app` est le seul
  canal applicatif (`config/packages/monolog.php:10`). Un jeton refusé est un événement normal : jamais `error` (`doc/logs.md:25`), donc `info`
  (`doc/logs.md:16`). Un refus de signature est une erreur de l'appelant, pas un refus de sécurité. Le jeton et la
  clé restent hors du log : un jeton refusé peut être un vrai jeton, rejouable ailleurs. Conséquence acceptée : en
  production, où le canal `app` écrit sur la sortie standard, ce log se mêle à la sortie d'`app:jwt:verify`
  (section 8.1).
- ADR: none
- Supersedes: none

#### DEC-23 — Aucune extension de `crit` n'est comprise
- Choice: tout jeton qui porte `crit` est refusé, y compris quand `crit` est mal formé (INV-25).
- Rejected alternatives: analyser `crit` et distinguer un `crit` mal formé d'un paramètre non compris.
- Reason: le code ne comprend aucune extension, donc aucun `crit` valide ne peut être accepté. Un seul motif suffit.
  L'option `b64` de la RFC 7797, qui doit être citée dans `crit`, est refusée par la même règle.
- ADR: none
- Supersedes: none

#### DEC-24 — La comparaison en temps constant se contrôle à la relecture
- Choice: la règle « le HMAC se compare avec `hash_equals` » [RFC7518-3.2-2] n'est pas un invariant. Elle est
  contrôlée par une relecture du code avant la fusion, inscrite en section 8.3.
- Rejected alternatives: un invariant vérifié par un test ; une règle d'analyse statique écrite pour l'occasion.
- Reason: `hash_equals` et `===` rendent le même résultat : aucun test de comportement, ni aucun mutant, ne les
  distingue. Une règle PHPStan maison pour une seule ligne de code est disproportionnée. L'écart est accepté et écrit
  ici : la preuve de cette exigence est une relecture, pas un test.
- ADR: none
- Supersedes: none

#### DEC-25 — La règle des URI ne s'applique qu'à la signature
- Choice: la vérification ne contrôle pas qu'un `iss`, un `sub` ou un `aud` qui contient `:` est une URI.
- Rejected alternatives: refuser un tel JWT avec `malformed_claims`.
- Reason: la RFC 7519 §2 s'adresse à celui qui écrit la valeur. À la vérification, `iss` et `aud` se comparent aux
  valeurs attendues, caractère pour caractère : une valeur mal formée ne peut pas passer pour une valeur attendue
  bien formée. `sub` n'est comparé à rien ici.
- ADR: none
- Supersedes: none

#### DEC-26 — Le type écrit à la signature a un alphabet restreint
- Choice: les lettres ASCII, les chiffres, `+`, `-`, `.` et `_` (INV-19). Le type attendu à la vérification n'a pas
  cette restriction.
- Rejected alternatives: accepter toute chaîne et définir son échappement JSON.
- Reason: tous les types prévus (`JWT`, `at+jwt`) tiennent dans cet alphabet. Sans `/`, `"` ni `\`, l'en-tête
  s'écrit d'une seule façon, et un type préfixé par `application/` est refusé sans règle à part.
- ADR: none
- Supersedes: none

#### DEC-27 — Une signature asymétrique est vérifiée avant d'être rendue
- Choice: après `openssl_sign`, la clé vérifie la signature `RS256` ou `ES256` avec sa partie publique (INV-41). Un
  échec de l'un ou de l'autre est le même refus `invalid_key`. `HS256` n'a pas ce contrôle.
- Rejected alternatives: un refus pour le seul cas où `openssl_sign` rend `false` ; contrôler la cohérence de la clé
  au chargement.
- Reason: constaté en PHP 8.5.13 avec OpenSSL 3.5.7 : aucune clé qui passe le chargement ne fait échouer
  `openssl_sign`, même avec un `d`, un `p` ou un `qi` faux. Une branche pour ce seul cas n'aurait aucun test, ce que
  le gate de couverture interdit (`AGENTS.md:30`). La clé `rfc7515-a2` réduite à `n`, `e`, `d`, avec un `d` faux, se
  charge, signe, et sa signature ne se vérifie pas : le contrôle rend le refus atteignable et empêche de rendre un
  JWT que personne ne pourra vérifier. `hash_hmac` n'a pas de cas d'échec.
- ADR: none
- Supersedes: none

#### DEC-28 — Un nom de membre qui commence par U+0000 fait refuser tout le texte
- Choice: un texte JSON dont un nom de membre commence par U+0000 ne compte pas comme un objet JSON. Une JWK est
  refusée avec `malformed_key`, un en-tête avec `malformed_token`, des claims avec `invalid_claims` ou
  `malformed_claims`. La règle « un membre inconnu est ignoré » (INV-12, INV-29, INV-32) ne s'applique qu'à un
  texte que `json_decode` accepte.
- Rejected alternatives: décoder en mode tableau, qui accepte ce nom ; écrire un analyseur JSON.
- Reason: constaté au contrôle de dérive, en PHP 8.5.13. Le mode tableau confond un objet JSON et un tableau JSON
  (§4.1), ce qui a laissé passer `"key_ops":{"0":"sign"}` pendant le build. Refuser est le comportement le plus
  strict, et aucun émetteur légitime n'écrit un tel nom. Aucun scénario ne l'épingle : le comportement est celui de
  `json_decode`, pas un code de la feature.
- ADR: none
- Supersedes: none

#### DEC-29 — Une option donnée sans valeur compte comme absente
- Choice: les options à valeur des deux commandes sont déclarées `VALUE_OPTIONAL`. `--typ` seul, `--key` seul ou
  `--iss` seul valent l'option absente, donc `invalid_usage` quand l'option est obligatoire. `--alg` seul vaut
  `--alg` absent, et `--leeway` seul la tolérance par défaut.
- Rejected alternatives: `VALUE_REQUIRED`, avec lequel Symfony Console lève sa propre erreur avant la commande, sans
  motif en tête de la sortie d'erreur (INV-52).
- Reason: constaté au contrôle de dérive. La valeur séparée par une espace (`--key k.json`) reste lue dans les deux
  cas.
- ADR: none
- Supersedes: none

#### DEC-30 — La forme publique s'écrit avec `json_encode` sans option
- Choice: le texte de la forme publique (CON-07) est celui de `json_encode` sans option. Un `kid` qui contient `/`
  ou un caractère hors ASCII s'y écrit avec un échappement, pas tel que la JWK lue l'écrivait.
- Rejected alternatives: `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`, pour rendre le `kid` tel quel.
- Reason: constaté au contrôle de dérive. Les deux textes désignent la même chaîne pour tout lecteur JSON, et `n`,
  `e`, `x`, `y` sont du base64url, sans caractère à échapper. Un seul réglage à connaître : celui par défaut.
- ADR: none
- Supersedes: none

#### DEC-31 — `key_ops` donné comme un objet JSON est refusé
- Choice: SC-14 gagne deux lignes : `key_ops` qui vaut l'objet `{"a":"sign"}`, puis `{"0":"sign"}`, est refusé avec
  `malformed_key`. INV-11 ne change pas : il dit déjà « un tableau de chaînes ».
- Rejected alternatives: laisser ces cas aux seuls tests.
- Reason: constaté pendant le build. Une première écriture, sur le mode tableau de `json_decode`, acceptait ces
  deux formes et rendait une clé qui pouvait signer. La JWK se lit donc sans le mode tableau (§4.1).
- ADR: none
- Supersedes: none

#### DEC-32 — Les vecteurs sont un jeu de données des tests
- Choice: le fichier des vecteurs est `tests/Support/Jwt/rfc-vectors.json`, à côté de la classe de test qui le lit.
- Rejected alternatives: `doc/specs/jwt/vectors/`, son premier emplacement.
- Reason: décision de Nicolas après le build. Seuls les tests lisent ce fichier. Placé sous `doc/`, il manquait
  dans l'image de la CI, qui ne copie pas `doc/`, et demandait une ligne `COPY` de plus dans le `Dockerfile`.
- ADR: none
- Supersedes: none

## 5. Contracts

### 5.1 Synchronous APIs

#### CON-01 — Commande console `app:jwt:sign`
Remplacé par `doc/specs/keys/spec.md`, CON-02

```text
bin/console app:jwt:sign --key=<fichier> [--alg=<algorithme>] --typ=<type> <claims>
```

| Entrée | Obligatoire | Valeur |
|---|---|---|
| `--key` | oui | Chemin d'un fichier qui contient une JWK (CON-05) |
| `--alg` | non | `HS256`, `RS256` ou `ES256`. Sert quand la JWK n'a pas de membre `alg` |
| `--typ` | oui | Le type du JWT, par exemple `JWT` |
| `claims` | oui | Argument : le texte JSON des claims (CON-06) |

- L'argument et les options obligatoires sont déclarés facultatifs à Symfony Console, et c'est la commande qui
  contrôle leur présence (INV-53). Une option donnée avec une valeur vide (`--typ=`) compte comme donnée : sa
  valeur passe telle quelle au cas d'usage. Une option donnée sans valeur (`--typ` seul) compte comme absente
  (DEC-29). Une option inconnue ou un argument en trop sont rejetés par Symfony Console, hors de ce
  contrat.
- Succès : INV-50.
- Refus : INV-52, avec un motif de clé, de signature ou `invalid_usage` (CON-04).
- Version : 1.

#### CON-02 — Commande console `app:jwt:verify`
Remplacé par `doc/specs/keys/spec.md`, CON-03

```text
bin/console app:jwt:verify --key=<fichier> [--alg=<algorithme>] --typ=<type>
    (--iss=<émetteur> | --no-iss) (--aud=<audience> | --no-aud) [--no-exp] [--leeway=<secondes>] <jeton>
```

| Entrée | Obligatoire | Valeur |
|---|---|---|
| `--key`, `--alg` | comme CON-01 | Comme CON-01. La clé peut être publique |
| `--typ` | oui | Le type attendu |
| `--iss` / `--no-iss` | l'une des deux, jamais les deux | L'émetteur attendu, ou la dispense d'émetteur |
| `--aud` / `--no-aud` | l'une des deux, jamais les deux | L'audience attendue, ou la dispense d'audience |
| `--no-exp` | non | La dispense d'expiration |
| `--leeway` | non | La tolérance. Défaut : 30 |
| `jeton` | oui | Argument : le JWT |

- Argument, options obligatoires, valeurs vides et options inconnues : comme CON-01.
- Succès : INV-51.
- Refus : INV-52, avec un motif de clé, de vérification ou `invalid_usage` (CON-04).
- Version : 1.

#### CON-03 — Cas d'usage de `Core/Application`

`SignJwtHandler`, appelé avec un `SignJwtCommand`, rend le JWT (chaîne).

| Champ de `SignJwtCommand` | Type | Contrainte |
|---|---|---|
| `jwk` | `string` | Le texte d'une JWK (CON-05) |
| `algorithm` | `?string` | L'algorithme donné par l'appelant, ou `null` |
| `type` | `string` | Le type (INV-19) |
| `claims` | `string` | Le texte JSON des claims (CON-06) |

`VerifyJwtHandler`, appelé avec un `VerifyJwtQuery`, rend le JWT vérifié.

| Champ de `VerifyJwtQuery` | Type | Contrainte |
|---|---|---|
| `token` | `string` | Le jeton |
| `jwk` | `string` | Le texte d'une JWK (CON-05) |
| `algorithm` | `?string` | Comme `SignJwtCommand` |
| `type` | `string` | Le type attendu, non vide |
| `issuer` | `?string`, sans valeur par défaut | L'émetteur attendu, non vide ; `null` est la dispense d'émetteur |
| `audience` | `?string`, sans valeur par défaut | L'audience attendue, non vide ; `null` est la dispense d'audience |
| `expirationRequired` | `bool`, défaut `true` | `false` est la dispense d'expiration |
| `leeway` | `int`, défaut `30` | La tolérance, de 0 à 300 |

| Champ du JWT vérifié | Type | Valeur |
|---|---|---|
| `headerJson` | `string` | Le texte de l'en-tête, tel que décodé de la première partie |
| `claimsJson` | `string` | Le texte des claims, tel que décodé de la deuxième partie |
| `header` | `array<int\|string, mixed>` | L'en-tête décodé en mode tableau |
| `claims` | `array<int\|string, mixed>` | Les claims décodés en mode tableau |

Un refus est une `JwtRefusedException`, définie dans `Core/Application`. Elle porte le motif (CON-04) dans une
propriété publique `reason`, une chaîne, et un message en anglais.
Les handlers ne rendent et ne lèvent aucun type de `Core/Domain`. `VerifyJwtHandler` journalise ses refus (INV-55, INV-56).
Version : 1.

#### CON-04 — Motifs de refus et ordre des contrôles
Remplacé par `doc/specs/keys/spec.md`, CON-05

Le motif est une chaîne. La liste est fermée.

**Charger une clé.** Les contrôles s'appliquent dans cet ordre, et le premier en échec donne le motif.

| Ordre | Motif | Cause |
|---|---|---|
| 1 | `malformed_key` | Pas un objet JSON, ou `kty` manquant ou qui n'est pas une chaîne |
| 2 | `unsupported_key` | `kty` autre que `oct`, `RSA`, `EC` ; sur une clé `EC`, `crv` qui est une chaîne autre que `P-256` |
| 3 | `malformed_key` | Membre obligatoire manquant, qui n'est pas une chaîne ou pas du base64url strict ; entier RSA avec un octet nul en tête ; `x`, `y` ou `d` EC qui ne fait pas 32 octets ; sur une clé `RSA`, `p`, `q`, `dp`, `dq`, `qi` incomplets ou sans `d` ; `key_ops` qui n'est pas un tableau de chaînes ou qui a un doublon ; `alg` ou `kid` présent qui n'est pas une chaîne |
| 4 | `unsupported_key` | `use` présent et autre que `sig` ; `key_ops` avec une autre valeur que `sign`, `verify` ; sur une clé `RSA`, `oth` présent |
| 5 | `algorithm_required` | Ni `alg` dans la JWK, ni algorithme de l'appelant |
| 6 | `unsupported_algorithm` | Algorithme de la JWK ou de l'appelant hors de `HS256`, `RS256`, `ES256` |
| 7 | `key_algorithm_mismatch` | Les deux algorithmes diffèrent, ou l'algorithme ne correspond pas au `kty` |
| 8 | `weak_key` | `k` de moins de 32 octets ; `n` de moins de 2 048 bits |
| 9 | `invalid_key` | Point EC hors de la courbe ; `d` EC qui ne correspond pas au point ; clé qu'OpenSSL refuse de construire |

**Utiliser une clé.**

| Motif | Cause |
|---|---|
| `key_cannot_sign` | Clé publique, ou `key_ops` sans `sign` |
| `key_cannot_verify` | `key_ops` sans `verify` |
| `no_public_form` | Forme publique demandée pour une clé `oct` |

**Signer un JWT**, après le chargement de la clé, dans cet ordre : `key_cannot_sign`, `invalid_type` (INV-19),
`invalid_claims` (INV-20, INV-21), puis `invalid_key` si `openssl_sign` échoue ou si la signature produite ne se
vérifie pas avec la partie publique de la clé (INV-41).

**Vérifier un JWT**, après le chargement de la clé, dans cet ordre :

| Ordre | Motif | Cause |
|---|---|---|
| 1 | `invalid_expectations` | Type attendu, émetteur attendu ou audience attendue vide ; tolérance hors de 0 à 300 |
| 2 | `key_cannot_verify` | `key_ops` sans `verify` |
| 3 | `malformed_token` | Pas exactement deux points ; une partie qui n'est pas du base64url strict |
| 4 | `malformed_token` | En-tête qui n'est pas un objet JSON en UTF-8 ; `alg` manquant ou qui n'est pas une chaîne ; `kid` présent qui n'est pas une chaîne |
| 5 | `unsupported_critical_parameter` | `crit` présent |
| 6 | `algorithm_mismatch` | `alg` différent de l'algorithme de la clé |
| 7 | `invalid_signature` | Signature qui ne correspond pas ; signature `ES256` qui ne fait pas 64 octets ; erreur rendue par `openssl_verify` |
| 8 | `unexpected_type` | `typ` manquant, qui n'est pas une chaîne, ou différent du type attendu |
| 9 | `malformed_claims` | Contenu qui n'est pas un objet JSON en UTF-8 ; claim enregistré présent d'un autre type JSON que celui du CON-06 |
| 10 | `issuer_mismatch` | Émetteur attendu donné, et `iss` manquant ou différent |
| 11 | `audience_mismatch` | Audience attendue donnée, et `aud` manquant ou qui ne la contient pas ; dispense d'audience, et `aud` présent |
| 12 | `missing_expiration` | `exp` manquant, sans dispense d'expiration |
| 13 | `expired` | `exp` présent, et instant courant ≥ `exp` + tolérance |
| 14 | `not_yet_valid` | `nbf` présent, et instant courant < `nbf` − tolérance |

**Commandes** : `invalid_usage` (INV-53), contrôlé avant tout le reste.

Version : 1.

#### CON-07 — Forme publique d'une clé
Remplacé par `doc/specs/keys/spec.md`, CON-07

Opération du domaine, sur une clé chargée. Elle n'a ni handler ni commande.

- Entrée : aucune.
- Sortie : le texte JSON de l'INV-14, sans espace, les membres dans l'ordre de l'INV-14. C'est le texte que rend
  `json_encode` sans option : dans un `kid`, `/` s'écrit `\/` et un caractère hors ASCII s'écrit `\uXXXX`
  (DEC-30).
- Refus : `no_public_form` pour une clé `oct`.
- Version : 1.

### 5.2 Messages and events

N/A — la feature n'émet et ne consomme aucun message.

### 5.3 Persistence

N/A — la feature n'enregistre rien. Elle lit deux formats de fichier et en produit un, décrits ici.

#### CON-05 — JWK lue

Un objet JSON en UTF-8. « b64 » veut dire une chaîne en base64url strict.

| Membre | `oct` | `RSA` | `EC` | Contrainte |
|---|---|---|---|---|
| `kty` | obligatoire | obligatoire | obligatoire | `oct`, `RSA` ou `EC` |
| `alg` | facultatif | facultatif | facultatif | Chaîne (INV-01 à INV-03) |
| `kid` | facultatif | facultatif | facultatif | Chaîne. Recopiée dans la forme publique |
| `use` | facultatif | facultatif | facultatif | `sig` |
| `key_ops` | facultatif | facultatif | facultatif | Tableau sans doublon de `sign`, `verify` |
| `k` | obligatoire | — | — | b64, au moins 32 octets |
| `n` | — | obligatoire | — | b64, entier sans octet nul en tête, au moins 2 048 bits |
| `e` | — | obligatoire | — | b64, entier sans octet nul en tête |
| `d` | — | clé privée | — | b64, entier sans octet nul en tête |
| `p`, `q`, `dp`, `dq`, `qi` | — | tous ou aucun, avec `d` | — | b64, entiers sans octet nul en tête |
| `oth` | — | interdit | — | Sa présence fait refuser la clé |
| `crv` | — | — | obligatoire | `P-256` |
| `x`, `y` | — | — | obligatoires | b64, 32 octets exactement |
| `d` | — | — | clé privée | b64, 32 octets exactement |

Un membre marqué « — » pour un `kty`, ou absent de ce tableau, est ignoré : `oth` sur une clé `oct` ou `EC`, et `crv`
sur une clé `oct` ou `RSA`, ne causent aucun refus. La forme publique produite est celle de
l'INV-14 : `n`, `e`, `x` et `y` y gardent l'écriture décrite ici. Version : 1.

#### CON-06 — JWT produit et claims

Le JWT produit est `base64url(en-tête) "." base64url(claims) "." base64url(signature)`, où l'en-tête est celui de
l'INV-16 et les claims le texte reçu.

Types des claims enregistrés, à la signature comme à la vérification. Un claim absent est toujours admis ici.

| Claim | Type JSON exigé |
|---|---|
| `iss`, `sub`, `jti` | Chaîne |
| `aud` | Chaîne, ou tableau dont chaque élément est une chaîne |
| `exp`, `nbf`, `iat` | Nombre fini, entier ou décimal. Ni chaîne, ni booléen. Un nombre hors de portée, que PHP décode en `INF` ou `-INF` (`1e400`), n'est pas fini |

Version : 1.

### 5.4 Impact on other services

Aucun. La feature ne change aucun contrat existant, et aucun autre service ne l'appelle.

## 6. Design

`src/` ne contient que `src/Kernel.php` et `src/Shared/UserInterface/Http/ReadinessController.php:1` : rien n'est à
réutiliser, et tout ce qui suit est nouveau.

**`Core/Domain`** possède le format. Il n'a aucune dépendance hors de PHP.

- *Base64url* : encode et décode strictement (DEC-12).
- *Algorithme* : les trois noms, et pour chacun le `kty` qui lui correspond.
- *Clé* : se charge à partir d'un texte JWK et d'un algorithme facultatif (INV-01 à INV-12), sait dire si elle peut
  signer ou vérifier (INV-13), signe une entrée de signature, vérifie une signature, et rend sa forme publique
  (INV-14). C'est elle qui appelle `hash_hmac`, `hash_equals` et les fonctions `openssl_*`, et qui fait les
  conversions DER (DEC-19). Un échec d'OpenSSL est un refus, jamais un succès : `invalid_key` à la signature,
  `invalid_signature` à la vérification (CON-04). Après une signature `RS256` ou `ES256`, la clé vérifie ce
  qu'elle vient de produire (INV-41, DEC-27).
- *JWS* : produit un jeton à partir d'un en-tête, d'un contenu et d'une clé ; vérifie un jeton avec une clé (étapes 3
  à 7 du CON-04) et rend le texte de l'en-tête et du contenu. Il ne sait rien des claims.
- *JWT* : produit un JWT à partir d'un type, du texte des claims et d'une clé (INV-16, INV-19 à INV-21) ; contrôle que la
  clé peut vérifier (étape 2 du CON-04), fait vérifier le JWS (étapes 3 à 7), puis applique les attentes à l'instant
  courant qu'on lui donne (étapes 8 à 14). Il ne sait rien des
  signatures.
- *Attentes* : type attendu, émetteur ou dispense, audience ou dispense, exigence d'`exp`, tolérance (INV-39). Des attentes invalides ne se
  construisent pas (étape 1 du CON-04).
- *Refus* : une exception du domaine qui porte un motif. Le domaine possède la liste des motifs du CON-04, que
  `Core/Application` réutilise ; seul `invalid_usage` appartient aux commandes.

**`Core/Application`** possède les deux cas d'usage du CON-03. Chaque handler charge la clé, puis appelle le domaine ;
`VerifyJwtHandler` construit les attentes entre les deux (étape 1 du CON-04). Chaque handler traduit un refus du domaine en refus de `Core/Application`, avec le même motif. `VerifyJwtHandler` lit l'instant
courant sur `Psr\Clock\ClockInterface` (DEC-13) et journalise ses refus sur `Psr\Log\LoggerInterface` (DEC-22).

**`UserInterface/Cli`** possède les deux commandes du CON-01 et du CON-02. Une commande contrôle ses options
(INV-53), lit le fichier de clé, appelle son handler, et écrit le résultat ou le motif (INV-50 à INV-52).

### 6.1 Diagrams

#### Components

Tous les composants sont nouveaux.

```mermaid
flowchart LR
    subgraph UI["UserInterface/Cli"]
        SC[SignJwtConsoleCommand]
        VC[VerifyJwtConsoleCommand]
    end
    subgraph APP["Core/Application"]
        SH[SignJwtHandler]
        VH[VerifyJwtHandler]
    end
    subgraph DOM["Core/Domain"]
        JWT[JWT] --> JWS[JWS]
        JWT --> ATT[Attentes]
        JWS --> KEY[Clé]
        KEY --> B64[Base64url]
        JWS --> B64
        KEY --> ALG[Algorithme]
    end
    SC -->|SignJwtCommand| SH
    VC -->|VerifyJwtQuery| VH
    SH --> KEY
    SH --> JWT
    VH --> KEY
    VH --> JWT
    VH --> CLK[Psr ClockInterface]
    VH --> LOG[Psr LoggerInterface]
    KEY --> PHP[hash_hmac, openssl_*]
    B64 --> SOD[sodium_*]
```

#### Nominal flow

Vérification d'un JWT accepté.

```mermaid
sequenceDiagram
    participant U as Utilisateur
    participant C as VerifyJwtConsoleCommand
    participant H as VerifyJwtHandler
    participant K as Clé
    participant T as JWT
    participant S as JWS
    U->>C: app:jwt:verify (CON-02)
    C->>C: contrôle les options, lit le fichier JWK
    C->>H: VerifyJwtQuery (CON-03)
    H->>K: charge la clé (CON-05)
    K-->>H: clé liée à un algorithme
    H->>H: construit les attentes (étape 1 du CON-04)
    H->>H: lit l'instant courant sur l'horloge
    H->>T: vérifie le jeton avec la clé, les attentes, l'instant courant
    T->>K: la clé peut-elle vérifier ? (étape 2)
    K-->>T: oui
    T->>S: vérifie le JWS avec la clé
    S->>S: découpe, décode, contrôle crit et alg
    S->>K: vérifie la signature de l'entrée de signature
    K-->>S: signature valide
    S-->>T: texte de l'en-tête et du contenu
    T->>T: contrôle typ, claims, iss, aud, exp, nbf
    T-->>H: en-tête et claims
    H-->>C: JWT vérifié (CON-03)
    C-->>U: en-tête et claims sur la sortie standard, code 0
```

#### States

N/A — la feature ne crée aucun cycle de vie : une clé et un JWT ne changent pas d'état.

## 7. Scenarios

Conventions des scénarios :

- Les vecteurs sont ceux de `tests/Support/Jwt/rfc-vectors.json`. Chacun a une JWK (`jwk`) et un JWS (`token`).
- `K-HS` est la clé du vecteur `rfc7515-a1`, chargée avec l'algorithme `HS256` donné par l'appelant. `K-RS` est celle
  de `rfc7515-a2`, chargée avec `RS256`. `K-EC` est celle de `rfc7515-a3`, chargée avec `ES256`. `K-RS-pub` et
  `K-EC-pub` sont les mêmes JWK sans leurs membres privés.
- « Un JWT signé par `K` avec l'en-tête `H` et les claims `C` » est fabriqué par le test (section 4.1).
- « Vérifier le JWS » (SC-01) et « signer les deux premières parties » (SC-02) s'adressent au domaine, comme SC-04 et
  SC-17. Les scénarios de chargement de clé (SC-09 à SC-16) peuvent se tester sur le domaine ou par un handler. Tout
  autre « je signe » ou « je vérifie » passe par un handler du CON-03, et « je lance » par une commande.
- « Je demande sa forme publique » appelle l'opération du CON-07.
- Le numéro SC-37 n'est pas utilisé.
- Les scénarios de commande tournent dans l'environnement `test`, où les logs vont dans un fichier
  (`config/packages/monolog.php:46-63`).
- Sauf mention contraire, une vérification a pour attentes : type `JWT`, dispense d'émetteur, dispense d'audience,
  dispense d'expiration, tolérance par défaut.

### SC-01 — Les JWS des RFC sont acceptés
Verifies: INV-27
```gherkin
Scenario Outline: Vérifier le JWS d'un vecteur
  Given la clé du vecteur <vecteur>, sans ses membres privés si elle est RSA ou EC, chargée avec <algorithme>
  When je vérifie le JWS du vecteur avec cette clé
  Then le JWS est accepté
  And le contenu rendu est le décodage base64url de la deuxième partie du JWS

  Examples:
    | vecteur    | algorithme |
    | rfc7515-a1 | HS256      |
    | rfc7515-a2 | RS256      |
    | rfc7515-a3 | ES256      |
    | rfc7520-41 | RS256      |
    | rfc7520-44 | HS256      |
```

### SC-02 — Les signatures HS256 et RS256 des RFC sont reproduites
Verifies: INV-17
```gherkin
Scenario Outline: Reproduire la signature d'un vecteur
  Given la clé du vecteur <vecteur> chargée avec <algorithme>
  When je signe avec cette clé les deux premières parties du JWS du vecteur, point compris
  Then le base64url de la signature est la troisième partie du JWS du vecteur

  Examples:
    | vecteur    | algorithme |
    | rfc7515-a1 | HS256      |
    | rfc7515-a2 | RS256      |
    | rfc7520-41 | RS256      |
    | rfc7520-44 | HS256      |
```

### SC-03 — Une signature ES256 fait 64 octets et se vérifie
Verifies: INV-18
```gherkin
Scenario: Aller-retour ES256
  Given la clé K-EC
  When je signe 200 JWT de type "JWT" dont les claims sont {"jti":"<n>"}, n allant de 1 à 200
  Then la troisième partie de chaque JWT se décode en 64 octets exactement
  And chaque JWT est accepté à la vérification avec K-EC-pub
```

### SC-04 — La conversion entre DER et R‖S garde les zéros de tête
Verifies: INV-18, INV-54
```gherkin
Scenario Outline: Convertir une signature ECDSA
  Given une signature DER dont l'entier R est <R> et l'entier S est <S>
  When je la convertis en R‖S
  Then le résultat fait 64 octets : R sur 32 octets puis S sur 32 octets, complétés à gauche par des octets nuls
  And la conversion de ce résultat en DER rend la signature DER de départ

  Examples:
    | R                                                | S                                   |
    | 32 octets, le premier vaut 0x7f                  | 32 octets, le premier vaut 0x7f     |
    | 32 octets, le premier vaut 0x80 (DER : 33 octets) | 32 octets, le premier vaut 0xff     |
    | 31 octets, le premier vaut 0x01                  | 30 octets, le premier vaut 0x80     |
    | 1 octet, qui vaut 0x01                           | 32 octets, le premier vaut 0x01     |
```

### SC-05 — Signer un JWT HS256
Remplacé par `doc/specs/keys/spec.md`, SC-08
Verifies: INV-16, INV-20
```gherkin
Scenario: Signature nominale
  Given la clé K-HS
  When je signe un JWT de type "JWT" avec les claims {"iss":"joe","exp":1300819380}
  Then le JWT est eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJqb2UiLCJleHAiOjEzMDA4MTkzODB9.vtajAuiiED5N1IlkJw6biq1sZzHqaV69C97gFipZlqk

Scenario: Les claims ne sont pas réécrits
  Given la clé K-HS
  When je signe un JWT de type "JWT" avec les claims { "a" : {} ,"b":[] }
  Then la deuxième partie du JWT est le base64url du texte { "a" : {} ,"b":[] }, espaces compris
```

Le JWT attendu du premier scénario a été calculé le 13 décembre 2026 dans le conteneur `php` du dépôt, avec
`hash_hmac('sha256', …)` et la clé du vecteur `rfc7515-a1`. Il ne vient d'aucune RFC.

### SC-06 — Vérifier le JWT de l'exemple A.1
Verifies: INV-33, INV-37
```gherkin
Scenario: Vérification nominale
  Given la clé K-HS
  And l'instant courant 1300819379
  When je vérifie le JWS du vecteur rfc7515-a1 avec le type "JWT", l'émetteur "joe", la dispense d'audience et la tolérance 0
  Then le JWT est accepté
  And les claims rendus contiennent "iss" = "joe", "exp" = 1300819380 et "http://example.com/is_root" = true
```

### SC-07 — Un jeton `alg: none` est refusé
Verifies: INV-26
```gherkin
Scenario Outline: Attaque none
  Given un jeton dont l'en-tête est {"alg":"none","typ":"JWT"}, les claims {"iss":"joe"} et la signature vide
  When je vérifie ce jeton avec <clé>
  Then le jeton est refusé avec le motif algorithm_mismatch

  Examples:
    | clé      |
    | K-HS     |
    | K-RS-pub |
    | K-EC-pub |
```

### SC-08 — La confusion d'algorithme est refusée
Verifies: INV-02, INV-26
```gherkin
Scenario: Un HS256 calculé avec une clé publique RSA
  Given la forme publique de K-RS, en JWK et en PEM
  And un jeton d'en-tête {"alg":"HS256","typ":"JWT"} dont la signature est le HMAC SHA-256 de l'entrée de signature, avec le texte PEM pour secret
  When je vérifie ce jeton avec K-RS-pub
  Then le jeton est refusé avec le motif algorithm_mismatch

Scenario: Une clé RSA ne se lie pas à HS256
  Given la JWK du vecteur rfc7515-a2
  When je la charge avec l'algorithme HS256
  Then le chargement est refusé avec le motif key_algorithm_mismatch
```

### SC-09 — L'algorithme d'une clé se fixe au chargement
Verifies: INV-01, INV-02, INV-03
```gherkin
Scenario Outline: Résoudre l'algorithme
  Given la JWK du vecteur rfc7515-a1 dont le membre alg est <alg de la JWK>
  When je la charge avec l'algorithme <alg de l'appelant>
  Then <résultat>

  Examples:
    | alg de la JWK | alg de l'appelant | résultat                                    |
    | absent        | HS256             | la clé est liée à HS256                     |
    | HS256         | absent            | la clé est liée à HS256                     |
    | HS256         | HS256             | la clé est liée à HS256                     |
    | absent        | absent            | refus algorithm_required                    |
    | HS256         | RS256             | refus key_algorithm_mismatch                |
    | RS256         | absent            | refus key_algorithm_mismatch                |
    | none          | absent            | refus unsupported_algorithm                 |
    | absent        | HS512             | refus unsupported_algorithm                 |
    | absent        | hs256             | refus unsupported_algorithm                 |
```

### SC-10 — Une JWK mal formée est refusée
Verifies: INV-04, INV-05
```gherkin
Scenario Outline: JWK mal formée
  Given le texte <texte> à la place d'une JWK
  When je le charge avec l'algorithme <algorithme>
  Then le chargement est refusé avec le motif malformed_key

  Examples:
    | texte                                                              | algorithme |
    | []                                                                 | HS256      |
    | "abc"                                                              | HS256      |
    | {"k":"…"} (rfc7515-a1 sans kty)                                    | HS256      |
    | {"kty":1,"k":"…"}                                                  | HS256      |
    | rfc7515-a1 sans k                                                  | HS256      |
    | rfc7515-a1 dont k vaut 42                                          | HS256      |
    | rfc7515-a1 dont k est suivi d'un "="                               | HS256      |
    | rfc7515-a2 sans n                                                  | RS256      |
    | rfc7515-a2 sans e                                                  | RS256      |
    | rfc7515-a2 dont n est précédé d'un octet nul, puis réencodé        | RS256      |
    | rfc7515-a3 sans x                                                  | ES256      |
    | rfc7515-a3 sans crv                                                | ES256      |
    | rfc7515-a3 dont crv vaut 256                                       | ES256      |
    | rfc7515-a1 dont alg vaut 5                                         | HS256      |
```

### SC-11 — Une clé trop courte est refusée
Verifies: INV-06, INV-07
```gherkin
Scenario Outline: Taille de clé
  Given <clé>
  When je la charge avec l'algorithme <algorithme>
  Then <résultat>

  Examples:
    | clé                                                              | algorithme | résultat        |
    | une JWK oct dont k fait 31 octets                                | HS256      | refus weak_key  |
    | une JWK oct dont k fait 32 octets                                | HS256      | la clé est liée |
    | une JWK RSA publique dont n fait 2 047 bits, e valant "AQAB"     | RS256      | refus weak_key  |
    | la JWK publique de rfc7515-a2, dont n fait 2 048 bits            | RS256      | la clé est liée |
```

### SC-12 — Une clé EC invalide est refusée
Verifies: INV-08, INV-09, INV-40
```gherkin
Scenario Outline: Clé EC
  Given la JWK du vecteur rfc7515-a3, où <changement>
  When je la charge avec l'algorithme ES256
  Then le chargement est refusé avec le motif <motif>

  Examples:
    | changement                                              | motif           |
    | crv vaut "P-384"                                        | unsupported_key |
    | crv vaut "P-384" et x fait 48 octets                    | unsupported_key |
    | x fait 31 octets                                        | malformed_key   |
    | y fait 33 octets                                        | malformed_key   |
    | d fait 31 octets                                        | malformed_key   |
    | le dernier bit de y est inversé                         | invalid_key     |
    | d est remplacé par 32 octets qui valent tous 0x01       | invalid_key     |
```

### SC-13 — Les membres privés RSA sont complets ou absents
Verifies: INV-10
```gherkin
Scenario Outline: Clé privée RSA
  Given la JWK du vecteur rfc7515-a2, où <changement>
  When je la charge avec l'algorithme RS256
  Then <résultat>

  Examples:
    | changement                               | résultat                    |
    | p, q, dp, dq et qi sont retirés          | la clé est liée et privée   |
    | qi est retiré                            | refus malformed_key         |
    | d est retiré, p et q restent             | refus malformed_key         |
    | oth vaut []                              | refus unsupported_key       |
```

### SC-14 — `kty`, `use` et `key_ops` bornent l'usage d'une clé
Verifies: INV-11, INV-40
```gherkin
Scenario Outline: Usage déclaré
  Given la JWK du vecteur rfc7515-a1, où <changement>
  When je la charge avec l'algorithme HS256
  Then <résultat>

  Examples:
    | changement                          | résultat               |
    | kty vaut "OKP"                      | refus unsupported_key  |
    | use vaut "sig"                      | la clé est liée        |
    | use vaut "enc"                      | refus unsupported_key  |
    | key_ops vaut ["sign","verify"]      | la clé est liée        |
    | key_ops vaut ["sign","encrypt"]     | refus unsupported_key  |
    | key_ops vaut ["sign","sign"]        | refus malformed_key    |
    | key_ops vaut "sign"                 | refus malformed_key    |
    | key_ops vaut [1]                    | refus malformed_key    |
    | key_ops vaut {"a":"sign"}           | refus malformed_key    |
    | key_ops vaut {"0":"sign"}           | refus malformed_key    |
    | use vaut "enc" et key_ops vaut [1]  | refus malformed_key    |
    | oth vaut [] et crv vaut "P-384"     | la clé est liée        |
```

### SC-15 — Membres inconnus et doublons d'une JWK
Verifies: INV-12
```gherkin
Scenario: Un membre inconnu est ignoré
  Given la JWK du vecteur rfc7515-a1, avec en plus "x5u":"https://attacker.example/key" et "foo":{"bar":1}
  When je la charge avec l'algorithme HS256
  Then la clé est liée à HS256
  And elle reproduit la signature du vecteur rfc7515-a1

Scenario: La dernière valeur d'un doublon compte
  Given le texte {"kty":"oct","alg":"RS256","alg":"HS256","k":"<k de rfc7515-a1>"}
  When je le charge sans algorithme de l'appelant
  Then la clé est liée à HS256
```

### SC-16 — Une clé n'agit que selon ce qu'elle permet
Verifies: INV-13
```gherkin
Scenario Outline: Opération non permise
  Given <clé>
  When <action>
  Then l'action est refusée avec le motif <motif>

  Examples:
    | clé                                              | action                                          | motif             |
    | K-RS-pub                                         | je signe un JWT de type "JWT" et de claims {}    | key_cannot_sign   |
    | K-EC-pub                                         | je signe un JWT de type "JWT" et de claims {}    | key_cannot_sign   |
    | K-HS dont key_ops vaut ["verify"]                | je signe un JWT de type "JWT" et de claims {}    | key_cannot_sign   |
    | K-HS dont key_ops vaut ["sign"]                  | je vérifie le JWS du vecteur rfc7515-a1         | key_cannot_verify |
```

### SC-17 — La forme publique d'une clé
Remplacé par `doc/specs/keys/spec.md`, SC-05
Verifies: INV-14
```gherkin
Scenario: Clé RSA avec kid
  Given la clé du vecteur rfc7520-41 chargée avec RS256
  When je demande sa forme publique
  Then le résultat est le texte {"kty":"RSA","alg":"RS256","kid":"bilbo.baggins@hobbiton.example","n":"<n du vecteur>","e":"AQAB"}

Scenario: Clé EC sans kid
  Given la clé K-EC
  When je demande sa forme publique
  Then le résultat est le texte {"kty":"EC","alg":"ES256","crv":"P-256","x":"<x du vecteur>","y":"<y du vecteur>"}

Scenario: Clé symétrique
  Given la clé K-HS
  When je demande sa forme publique
  Then la demande est refusée avec le motif no_public_form
```

### SC-18 — Un refus ne montre aucune valeur secrète
Verifies: INV-15
```gherkin
Scenario Outline: Refus avec une clé privée ou secrète
  Given un fichier JWK qui contient <jwk>
  When je lance <commande>
  Then la commande rend le code 1
  And ni la sortie standard ni la sortie d'erreur ne contiennent un membre k, d, p, q, dp, dq ou qi du fichier, ni en base64url, ni en octets décodés

  Examples:
    | jwk                                         | commande                                                              |
    | rfc7515-a2, dont qi est retiré              | app:jwt:sign --key=<fichier> --alg=RS256 --typ=JWT '{}'               |
    | rfc7515-a1                                  | app:jwt:sign --key=<fichier> --alg=RS256 --typ=JWT '{}'               |
    | rfc7515-a3, dont d vaut 32 octets à 0x01    | app:jwt:verify --key=<fichier> --alg=ES256 --typ=JWT --no-iss --no-aud x.y.z |
    | rfc7515-a1                                  | app:jwt:sign --key=<fichier> --alg=HS256 --typ=JWT 'pas du JSON'      |
```

### SC-19 — Le type donné à la signature
Verifies: INV-19
```gherkin
Scenario Outline: Type refusé à la signature
  Given la clé K-HS
  When je signe un JWT de type <type> avec les claims {}
  Then la signature est refusée avec le motif invalid_type

  Examples:
    | type                 |
    | ""                   |
    | "application/jwt"    |
    | "text/jwt"           |
    | "at jwt"             |
    | "a\"b"               |
    | "jwté"               |

Scenario: Type accepté à la signature
  Given la clé K-HS
  When je signe un JWT de type "at+jwt-v1.0_x" avec les claims {}
  Then la première partie du JWT est le base64url de {"alg":"HS256","typ":"at+jwt-v1.0_x"}
```

### SC-20 — Les claims donnés à la signature
Verifies: INV-20, INV-21
```gherkin
Scenario Outline: Claims refusés à la signature
  Given la clé K-HS
  When je signe un JWT de type "JWT" avec les claims <claims>
  Then la signature est refusée avec le motif invalid_claims

  Examples:
    | claims                                   |
    | []                                       |
    | pas du JSON                              |
    | {"iss":"é"} encodé en ISO-8859-1         |
    | {"iss":42}                               |
    | {"sub":["a"]}                            |
    | {"aud":["a",1]}                          |
    | {"exp":"1300819380"}                     |
    | {"nbf":true}                             |
    | {"iat":null}                             |
    | {"jti":7}                                |
    | {"exp":1e400}                            |
    | {"iss":"1abc:def"}                       |
    | {"sub":"a b:c"}                          |
    | {"aud":["ok",":sans-schema"]}            |

Scenario Outline: Claims acceptés à la signature
  Given la clé K-HS
  When je signe un JWT de type "JWT" avec les claims <claims>
  Then un JWT est produit

  Examples:
    | claims                                              |
    | {}                                                  |
    | {"iss":"https://as.example","aud":["urn:a","b"]}    |
    | {"sub":"joe","exp":1300819380.5,"iat":1}            |
    | {"inconnu":{"x":[1,2]}}                             |
```

### SC-21 — Un jeton mal découpé ou mal encodé est refusé
Verifies: INV-22, INV-23
```gherkin
Scenario Outline: Forme compacte invalide
  Given le JWS du vecteur rfc7515-a1, où <changement>
  When je le vérifie avec K-HS
  Then le jeton est refusé avec le motif malformed_token

  Examples:
    | changement                                              |
    | la troisième partie et son point sont retirés           |
    | un point et une quatrième partie "AA" sont ajoutés      |
    | le jeton est la chaîne vide                             |
    | un espace est ajouté à la fin                           |
    | un retour à la ligne est inséré dans la deuxième partie |
    | "=" est ajouté à la fin de la première partie           |
    | un "-" de la troisième partie est remplacé par "+"      |
    | le dernier caractère de la troisième partie, "k", est remplacé par "l" |
```

Le dernier exemple est une autre écriture des mêmes octets : la signature fait 32 octets, donc les deux derniers bits
du dernier caractère ne servent pas. `k` et `l` ne diffèrent que par ces bits : un décodeur tolérant rend les mêmes
octets pour les deux.

### SC-22 — Un en-tête invalide est refusé
Verifies: INV-24
```gherkin
Scenario Outline: En-tête invalide
  Given un JWT signé par K-HS dont la première partie est le base64url de <texte> et les claims {}
  When je le vérifie avec K-HS
  Then le jeton est refusé avec le motif malformed_token

  Examples:
    | texte                                      |
    | []                                         |
    | "HS256"                                    |
    | {"alg":"HS256","typ":"JWT"                 |
    | {"alg":"HS256","typ":"JWT"} suivi de x     |
    | {"typ":"JWT"}                              |
    | {"alg":256,"typ":"JWT"}                    |
    | {"alg":"HS256","typ":"JWT","kid":7}        |
    | {"alg":"HS256","typ":"JWT","x":"<octet 0xff>"} |
    | la chaîne vide                             |
```

### SC-23 — Un jeton qui porte `crit` est refusé
Verifies: INV-25
```gherkin
Scenario Outline: Paramètre critique
  Given un JWT signé par K-HS avec l'en-tête <en-tête> et les claims {}
  When je le vérifie avec K-HS
  Then le jeton est refusé avec le motif unsupported_critical_parameter

  Examples:
    | en-tête                                                               |
    | {"alg":"HS256","typ":"JWT","crit":["exp"],"exp":1363284000}           |
    | {"alg":"HS256","typ":"JWT","crit":["b64"],"b64":false}                |
    | {"alg":"HS256","typ":"JWT","crit":["jku"],"jku":"https://a.example"}  |
    | {"alg":"HS256","typ":"JWT","crit":[]}                                 |
    | {"alg":"HS256","typ":"JWT","crit":"exp"}                              |

Scenario: Le même jeton sans crit est accepté
  Given un JWT signé par K-HS avec l'en-tête {"alg":"HS256","typ":"JWT","exp":1363284000} et les claims {}
  When je le vérifie avec K-HS
  Then le JWT est accepté
```

### SC-24 — L'`alg` du jeton doit être celui de la clé
Verifies: INV-26
```gherkin
Scenario Outline: Algorithme annoncé
  Given un JWT signé par K-HS dont l'en-tête est {"alg":"<alg>","typ":"JWT"} et les claims {}
  When je le vérifie avec K-HS
  Then <résultat>

  Examples:
    | alg    | résultat                    |
    | HS256  | le JWT est accepté          |
    | hs256  | refus algorithm_mismatch    |
    | HS512  | refus algorithm_mismatch    |
    | RS256  | refus algorithm_mismatch    |
    | NONE   | refus algorithm_mismatch    |
```

### SC-25 — Une signature qui ne correspond pas est refusée
Verifies: INV-27, INV-28
```gherkin
Scenario Outline: Signature invalide
  Given <jeton>
  When je le vérifie avec <clé>
  Then le jeton est refusé avec le motif invalid_signature

  Examples:
    | jeton                                                                                   | clé      |
    | le JWS de rfc7515-a1 dont la deuxième partie est le base64url de {"iss":"eve"}          | K-HS     |
    | le JWS de rfc7515-a1                                                                    | la clé de rfc7520-44 |
    | le JWS de rfc7515-a1 dont la troisième partie est vide                                  | K-HS     |
    | le JWS de rfc7515-a1 dont la signature est réduite à ses 31 premiers octets             | K-HS     |
    | le JWS de rfc7515-a2 dont la deuxième partie est le base64url de {"iss":"eve"}          | K-RS-pub |
    | le JWS de rfc7515-a2                                                                    | la clé publique de rfc7520-41 |
    | un jeton d'en-tête {"alg":"RS256"} signé par la clé de rfc7515-a2 en RSASSA-PKCS1-v1_5 SHA-512 | K-RS-pub |
    | le JWS de rfc7515-a3 dont la deuxième partie est le base64url de {"iss":"eve"}          | K-EC-pub |
    | le JWS de rfc7515-a3 dont la signature est réduite à ses 63 premiers octets             | K-EC-pub |
    | le JWS de rfc7515-a3 dont la signature est suivie d'un octet nul                        | K-EC-pub |
    | le JWS de rfc7515-a3 dont la signature est 64 octets nuls                               | K-EC-pub |
```

### SC-26 — Les paramètres d'en-tête sans effet
Verifies: INV-29
```gherkin
Scenario: La clé ne vient jamais du jeton
  Given un JWT signé par la clé de rfc7520-44 avec les claims {} et l'en-tête {"alg":"HS256","typ":"JWT","jwk":<JWK de rfc7520-44>,"jku":"https://attacker.example/keys","x5u":"https://attacker.example/cert","x5c":["AA"],"x5t":"AA"}
  When je le vérifie avec K-HS
  Then le jeton est refusé avec le motif invalid_signature

Scenario: Un paramètre inconnu est ignoré
  Given un JWT signé par K-HS avec les claims {} et l'en-tête {"alg":"HS256","typ":"JWT","kid":"k1","cty":"JWT","jwk":<JWK de rfc7520-44>,"jku":"https://attacker.example/keys","x5u":"https://attacker.example/cert","x5c":["AA"],"x5t":"AA","foo":{"bar":[1]}}
  When je le vérifie avec K-HS
  Then le JWT est accepté
```

### SC-27 — D'un nom en double, la dernière valeur compte
Verifies: INV-30
```gherkin
Scenario Outline: Doublon dans l'en-tête
  Given un JWT signé par K-HS dont la première partie est le base64url de <en-tête> et les claims {}
  When je le vérifie avec K-HS
  Then <résultat>

  Examples:
    | en-tête                                     | résultat                 |
    | {"alg":"none","alg":"HS256","typ":"JWT"}    | le JWT est accepté       |
    | {"alg":"HS256","alg":"none","typ":"JWT"}    | refus algorithm_mismatch |

Scenario: Doublon dans les claims
  Given un JWT signé par K-HS avec l'en-tête {"alg":"HS256","typ":"JWT"} et les claims {"iss":"eve","iss":"joe"}
  When je le vérifie avec K-HS, l'émetteur "joe", la dispense d'audience et la dispense d'expiration
  Then le JWT est accepté
```

### SC-28 — Le type du jeton
Verifies: INV-31
```gherkin
Scenario Outline: Type attendu et type reçu
  Given un JWT signé par K-HS avec les claims {} et l'en-tête <en-tête>
  When je le vérifie avec K-HS et le type attendu <attendu>
  Then <résultat>

  Examples:
    | en-tête                                    | attendu           | résultat              |
    | {"alg":"HS256","typ":"JWT"}                | JWT               | le JWT est accepté    |
    | {"alg":"HS256","typ":"jwt"}                | JWT               | le JWT est accepté    |
    | {"alg":"HS256","typ":"application/jwt"}    | JWT               | le JWT est accepté    |
    | {"alg":"HS256","typ":"at+jwt"}             | application/AT+JWT | le JWT est accepté   |
    | {"alg":"HS256","typ":"at+jwt"}             | JWT               | refus unexpected_type |
    | {"alg":"HS256","typ":"text/jwt"}           | JWT               | refus unexpected_type |
    | {"alg":"HS256"}                            | JWT               | refus unexpected_type |
    | {"alg":"HS256","typ":1}                    | JWT               | refus unexpected_type |
    | {"alg":"HS256","typ":""}                   | JWT               | refus unexpected_type |
```

### SC-29 — Des claims invalides sont refusés
Verifies: INV-32
```gherkin
Scenario Outline: Contenu d'un JWT
  Given un JWT signé par K-HS avec l'en-tête {"alg":"HS256","typ":"JWT"} dont la deuxième partie est le base64url de <contenu>
  When je le vérifie avec K-HS
  Then <résultat>

  Examples:
    | contenu                              | résultat                |
    | {"inconnu":[1,{"a":null}]}           | le JWT est accepté      |
    | {"iat":1300819380.5,"jti":"x"}       | le JWT est accepté      |
    | la chaîne vide                       | refus malformed_claims  |
    | []                                   | refus malformed_claims  |
    | It's a dangerous business            | refus malformed_claims  |
    | {"iss":"<octet 0xff>"}               | refus malformed_claims  |
    | {"iss":1}                            | refus malformed_claims  |
    | {"sub":{}}                           | refus malformed_claims  |
    | {"aud":[1]}                          | refus malformed_claims  |
    | {"aud":{"a":"b"}}                    | refus malformed_claims  |
    | {"exp":"1300819380"}                 | refus malformed_claims  |
    | {"nbf":false}                        | refus malformed_claims  |
    | {"iat":"hier"}                       | refus malformed_claims  |
    | {"jti":1}                            | refus malformed_claims  |
    | {"exp":1e400}                        | refus malformed_claims  |
    | {"nbf":-1e400}                       | refus malformed_claims  |
```

### SC-30 — L'émetteur
Verifies: INV-33
```gherkin
Scenario Outline: Émetteur attendu
  Given un JWT signé par K-HS avec l'en-tête {"alg":"HS256","typ":"JWT"} et les claims <claims>
  When je le vérifie avec K-HS et <attente>
  Then <résultat>

  Examples:
    | claims                                 | attente                              | résultat              |
    | {"iss":"https://as.example"}           | l'émetteur "https://as.example"      | le JWT est accepté    |
    | {"iss":"https://as.example/"}          | l'émetteur "https://as.example"      | refus issuer_mismatch |
    | {"iss":"https://AS.example"}           | l'émetteur "https://as.example"      | refus issuer_mismatch |
    | {}                                     | l'émetteur "https://as.example"      | refus issuer_mismatch |
    | {"iss":"é"} en forme NFD (e + U+0301)  | l'émetteur "é" en forme NFC (U+00E9) | refus issuer_mismatch |
    | {"iss":"😀"}                 | l'émetteur "😀" (U+1F600)            | le JWT est accepté    |
    | {"iss":"n'importe qui"}                | la dispense d'émetteur               | le JWT est accepté    |
    | {}                                     | la dispense d'émetteur               | le JWT est accepté    |
```

### SC-31 — L'audience
Verifies: INV-34, INV-35
```gherkin
Scenario Outline: Audience attendue
  Given un JWT signé par K-HS avec l'en-tête {"alg":"HS256","typ":"JWT"} et les claims <claims>
  When je le vérifie avec K-HS et <attente>
  Then <résultat>

  Examples:
    | claims                     | attente                  | résultat                |
    | {"aud":"api"}              | l'audience "api"         | le JWT est accepté      |
    | {"aud":["autre","api"]}    | l'audience "api"         | le JWT est accepté      |
    | {"aud":"API"}              | l'audience "api"         | refus audience_mismatch |
    | {"aud":["autre"]}          | l'audience "api"         | refus audience_mismatch |
    | {"aud":[]}                 | l'audience "api"         | refus audience_mismatch |
    | {}                         | l'audience "api"         | refus audience_mismatch |
    | {}                         | la dispense d'audience   | le JWT est accepté      |
    | {"aud":"api"}              | la dispense d'audience   | refus audience_mismatch |
    | {"aud":[]}                 | la dispense d'audience   | refus audience_mismatch |
```

### SC-32 — L'expiration et la tolérance
Verifies: INV-37, INV-39
```gherkin
Scenario Outline: Instant courant et exp
  Given un JWT signé par K-HS avec l'en-tête {"alg":"HS256","typ":"JWT"} et les claims {"exp":<exp>}
  And l'instant courant <instant>
  When je le vérifie avec K-HS, <tolérance> et <dispense>
  Then <résultat>

  Examples:
    | exp        | instant | tolérance               | dispense                        | résultat           |
    | 1000       | 1029    | la tolérance par défaut | sans dispense d'expiration      | le JWT est accepté |
    | 1000       | 1030    | la tolérance par défaut | sans dispense d'expiration      | refus expired      |
    | 1000       | 999     | la tolérance 0          | sans dispense d'expiration      | le JWT est accepté |
    | 1000       | 1000    | la tolérance 0          | sans dispense d'expiration      | refus expired      |
    | 1000       | 1299    | la tolérance 300        | sans dispense d'expiration      | le JWT est accepté |
    | 1000       | 1300    | la tolérance 300        | sans dispense d'expiration      | refus expired      |
    | 1000.5     | 1000    | la tolérance 0          | sans dispense d'expiration      | le JWT est accepté |
    | 1000.5     | 1001    | la tolérance 0          | sans dispense d'expiration      | refus expired      |
    | 1000       | 1000    | la tolérance 0          | la dispense d'expiration        | refus expired      |
```

### SC-33 — Un JWT sans `exp`
Verifies: INV-36
```gherkin
Scenario Outline: exp manquant
  Given un JWT signé par K-HS avec l'en-tête {"alg":"HS256","typ":"JWT"} et les claims {"iss":"joe"}
  When je le vérifie avec K-HS et <dispense>
  Then <résultat>

  Examples:
    | dispense                     | résultat                 |
    | sans dispense d'expiration   | refus missing_expiration |
    | la dispense d'expiration     | le JWT est accepté       |
```

### SC-34 — `nbf` et la tolérance
Verifies: INV-38
```gherkin
Scenario Outline: Instant courant et nbf
  Given un JWT signé par K-HS avec l'en-tête {"alg":"HS256","typ":"JWT"} et les claims {"nbf":<nbf>}
  And l'instant courant <instant>
  When je le vérifie avec K-HS et <tolérance>
  Then <résultat>

  Examples:
    | nbf  | instant | tolérance               | résultat            |
    | 1000 | 970     | la tolérance par défaut | le JWT est accepté  |
    | 1000 | 969     | la tolérance par défaut | refus not_yet_valid |
    | 1000 | 1000    | la tolérance 0          | le JWT est accepté  |
    | 1000 | 999     | la tolérance 0          | refus not_yet_valid |
```

### SC-35 — Des attentes invalides sont refusées
Verifies: INV-39
```gherkin
Scenario Outline: Attentes invalides
  Given le JWS du vecteur rfc7515-a1
  When je le vérifie avec K-HS et <attentes>
  Then la vérification est refusée avec le motif invalid_expectations

  Examples:
    | attentes                     |
    | le type attendu ""           |
    | la tolérance -1              |
    | la tolérance 301             |
    | l'émetteur attendu ""        |
    | l'audience attendue ""       |
```

### SC-36 — Le premier contrôle en échec donne le motif
Verifies: INV-40
```gherkin
Scenario Outline: Ordre des contrôles
  Given <jeton>
  And l'instant courant 2000
  When je le vérifie avec K-HS, le type attendu "JWT", l'émetteur "joe", l'audience "api", sans dispense d'expiration
  Then le jeton est refusé avec le motif <motif>
  And aucun en-tête ni aucun claim n'est rendu

  Examples:
    | jeton                                                                                                                          | motif                          |
    | un JWT signé par K-HS, en-tête {"alg":"RS256","crit":["x"]}, claims {}                                                        | unsupported_critical_parameter |
    | un JWT signé par la clé de rfc7520-44, en-tête {"alg":"RS256","typ":"at+jwt"}, claims {"exp":1}                               | algorithm_mismatch             |
    | un JWT signé par la clé de rfc7520-44, en-tête {"alg":"HS256","typ":"at+jwt"}, claims {"exp":1}                               | invalid_signature              |
    | un JWT signé par K-HS, en-tête {"alg":"HS256","typ":"at+jwt"}, deuxième partie : base64url de []                              | unexpected_type                |
    | un JWT signé par K-HS, en-tête {"alg":"HS256","typ":"JWT"}, claims {"iss":"eve","exp":"x"}                                    | malformed_claims               |
    | un JWT signé par K-HS, en-tête {"alg":"HS256","typ":"JWT"}, claims {"iss":"eve","aud":"autre","exp":1}                        | issuer_mismatch                |
    | un JWT signé par K-HS, en-tête {"alg":"HS256","typ":"JWT"}, claims {"iss":"joe","aud":"autre","exp":1}                        | audience_mismatch              |
    | un JWT signé par K-HS, en-tête {"alg":"HS256","typ":"JWT"}, claims {"iss":"joe","aud":"api","nbf":9000}                       | missing_expiration             |
    | un JWT signé par K-HS, en-tête {"alg":"HS256","typ":"JWT"}, claims {"iss":"joe","aud":"api","exp":1,"nbf":9000}               | expired                        |
    | un JWT signé par K-HS, en-tête {"alg":"HS256","typ":"JWT"}, claims {"iss":"joe","aud":"api","exp":9999,"nbf":9000}            | not_yet_valid                  |

Scenario Outline: La clé et les attentes passent avant le jeton
  Given le jeton "pas.un.jeton!"
  When je le vérifie avec <clé> et <attentes>
  Then le jeton est refusé avec le motif <motif>

  Examples:
    | clé                                        | attentes                | motif                  |
    | K-HS                                       | le type attendu ""      | invalid_expectations   |
    | K-HS dont key_ops vaut ["sign"]            | le type attendu "JWT"   | key_cannot_verify      |
    | la JWK de rfc7515-a1 chargée avec RS256    | le type attendu ""      | key_algorithm_mismatch |
```

### SC-38 — Signer puis vérifier en ligne de commande
Verifies: INV-50, INV-51, INV-52
```gherkin
Scenario Outline: Aller-retour par les commandes
  Given un fichier <privé> qui contient la JWK du vecteur <vecteur>
  And un fichier <public> qui contient <clé de vérification>
  And l'instant courant 1300000000
  When je lance app:jwt:sign --key=<privé> --alg=<algorithme> --typ=at+jwt '{"iss":"https://as.example","aud":"api","exp":1300000060}'
  Then la commande rend le code 0
  And sa sortie standard est un JWT suivi d'un saut de ligne, et rien d'autre
  When je lance app:jwt:verify --key=<public> --alg=<algorithme> --typ=at+jwt --iss=https://as.example --aud=api avec ce JWT
  Then la commande rend le code 0
  And sa sortie standard est {"alg":"<algorithme>","typ":"at+jwt"}, un saut de ligne, {"iss":"https://as.example","aud":"api","exp":1300000060}, un saut de ligne

  Examples:
    | vecteur    | algorithme | clé de vérification                          |
    | rfc7515-a1 | HS256      | la même JWK                                  |
    | rfc7515-a2 | RS256      | la forme publique de la clé (INV-14)         |
    | rfc7515-a3 | ES256      | la forme publique de la clé (INV-14)         |

Scenario: Un jeton signé par une clé est refusé avec une autre
  Given un fichier a.json qui contient la JWK du vecteur rfc7515-a1
  And un fichier b.json qui contient la JWK du vecteur rfc7520-44
  When je lance app:jwt:sign --key=a.json --alg=HS256 --typ=JWT '{"iss":"joe"}'
  And je lance app:jwt:verify --key=b.json --typ=JWT --iss=joe --no-aud --no-exp avec le JWT produit
  Then la seconde commande rend le code 1
  And sa sortie d'erreur commence par "invalid_signature:"
```

### SC-39 — Une commande refuse avec un motif
Verifies: INV-52
```gherkin
Scenario Outline: Refus en ligne de commande
  Given un fichier k.json qui contient la JWK du vecteur rfc7515-a1
  And l'instant courant 1300819379
  When je lance <commande>
  Then la commande rend le code 1
  And sa sortie standard est vide
  And sa sortie d'erreur commence par "<motif>:"

  Examples:
    | commande                                                                                                       | motif              |
    | app:jwt:verify --key=k.json --alg=HS256 --typ=JWT --iss=joe --no-aud eyJhbGciOiJub25lIn0.e30.                   | algorithm_mismatch |
    | app:jwt:verify --key=k.json --alg=HS256 --typ=JWT --iss=eve --no-aud <JWS du vecteur rfc7515-a1>                | issuer_mismatch    |
    | app:jwt:verify --key=k.json --alg=HS256 --typ=JWT --iss=joe --no-aud --leeway=301 <JWS du vecteur rfc7515-a1>   | invalid_expectations |
    | app:jwt:verify --key=k.json --alg=RS256 --typ=JWT --iss=joe --no-aud <JWS du vecteur rfc7515-a1>                | key_algorithm_mismatch |
    | app:jwt:sign --key=k.json --typ=JWT '{}'                                                                       | algorithm_required |
    | app:jwt:sign --key=k.json --alg=HS256 --typ=application/jwt '{}'                                               | invalid_type       |
    | app:jwt:sign --key=k.json --alg=HS256 --typ=JWT '[]'                                                           | invalid_claims     |
    | app:jwt:sign --key=k.json --alg=HS256 --typ= '{}'                                                              | invalid_type       |
    | app:jwt:verify --key=k.json --alg=HS256 --typ= --no-iss --no-aud <JWS du vecteur rfc7515-a1>                    | invalid_expectations |
    | app:jwt:verify --key=k.json --alg=HS256 --typ=JWT --iss= --no-aud <JWS du vecteur rfc7515-a1>                   | invalid_expectations |
```

### SC-40 — Une commande mal appelée
Verifies: INV-53
```gherkin
Scenario Outline: Usage invalide
  Given un fichier k.json qui contient la JWK du vecteur rfc7515-a1
  When je lance <commande>
  Then la commande rend le code 1
  And sa sortie standard est vide
  And sa sortie d'erreur commence par "invalid_usage:"

  Examples:
    | commande                                                                                             |
    | app:jwt:sign --alg=HS256 --typ=JWT '{}'                                                              |
    | app:jwt:sign --key=k.json --alg=HS256 --typ=JWT                                                      |
    | app:jwt:sign --key= --alg=HS256 --typ=JWT '{}'                                                       |
    | app:jwt:verify --key=k.json --alg=HS256 --typ=JWT --no-iss --no-aud                                  |
    | app:jwt:sign --key=k.json --alg=HS256 '{}'                                                           |
    | app:jwt:sign --key=absent.json --alg=HS256 --typ=JWT '{}'                                            |
    | app:jwt:verify --alg=HS256 --typ=JWT --no-iss --no-aud a.b.c                                         |
    | app:jwt:verify --key=k.json --alg=HS256 --no-iss --no-aud a.b.c                                      |
    | app:jwt:verify --key=k.json --alg=HS256 --typ=JWT --no-aud a.b.c                                     |
    | app:jwt:verify --key=k.json --alg=HS256 --typ=JWT --no-iss a.b.c                                     |
    | app:jwt:verify --key=k.json --alg=HS256 --typ=JWT --iss=joe --no-iss --no-aud a.b.c                  |
    | app:jwt:verify --key=k.json --alg=HS256 --typ=JWT --no-iss --aud=api --no-aud a.b.c                  |
    | app:jwt:verify --key=k.json --alg=HS256 --typ=JWT --no-iss --no-aud --leeway=abc a.b.c               |
    | app:jwt:verify --key=k.json --alg=HS256 --typ=JWT --no-iss --no-aud --leeway=1.5 a.b.c               |
    | app:jwt:verify --key=absent.json --alg=HS256 --typ=JWT --no-iss --no-aud a.b.c                       |
```

### SC-42 — Une clé RSA privée incohérente ne signe pas
Verifies: INV-41
```gherkin
Scenario: Signature qui ne se vérifie pas
  Given la JWK du vecteur rfc7515-a2 sans p, q, dp, dq ni qi, où le dernier octet de d est remplacé par sa valeur XOR 0x02
  When je la charge avec l'algorithme RS256
  Then la clé est liée et privée
  When je signe avec cette clé un JWT de type "JWT" et de claims {}
  Then la signature est refusée avec le motif invalid_key
```

### SC-41 — Un refus de vérification est journalisé
Verifies: INV-55, INV-56
```gherkin
Scenario Outline: Log d'un refus
  Given un journal de test branché sur VerifyJwtHandler
  When je vérifie <jeton> avec <clé>, la dispense d'émetteur, la dispense d'audience et la dispense d'expiration
  Then la vérification est refusée avec le motif <motif>
  And le journal contient exactement un enregistrement, de niveau info, dont le contexte "reason" vaut <motif>
  And ni son message ni son contexte ne contiennent le jeton, la valeur k de la JWK, ni la valeur "eve"

  Examples:
    | jeton                                                                              | clé                               | motif              |
    | le JWS de rfc7515-a1 dont la deuxième partie est le base64url de {"iss":"eve"}     | K-HS                              | invalid_signature  |
    | un JWT signé par K-HS, en-tête {"alg":"HS256","typ":"at+jwt"}, claims {"iss":"eve"} | K-HS                              | unexpected_type    |
    | le JWS de rfc7515-a1                                                               | la JWK de rfc7515-a1 chargée avec RS256 | key_algorithm_mismatch |

Scenario: Aucun log sans refus
  Given un journal de test branché sur VerifyJwtHandler
  And l'instant courant 1300819379
  When je vérifie le JWS du vecteur rfc7515-a1 avec K-HS, l'émetteur "joe" et la dispense d'audience
  Then le JWT est accepté
  And le journal ne contient aucun enregistrement
```

## 8. Risks, observability and rollout

### 8.1 Risks

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| La conversion DER ↔ R‖S oublie les zéros de tête : erreur intermittente, une signature sur 128 environ | Moyenne | Des jetons ES256 valides sont refusés | SC-04 épingle les cas limites ; SC-03 signe 200 jetons |
| Une exigence d'une RFC est mal lue, et le test reproduit l'erreur | Moyenne | Fausse conformité | Les vecteurs des RFC (SC-01, SC-02) sont une preuve externe, extraits du texte officiel et contrôlés avec OpenSSL avant la rédaction |
| Une branche d'erreur d'OpenSSL ne peut être atteinte par aucun test | Faible | Le gate de couverture ou de mutation échoue | Constaté : aucune clé chargée ne fait rendre `false` à `openssl_sign`. L'INV-41 réunit cet échec et l'échec du contrôle de la signature produite dans un seul refus `invalid_key`, que SC-42 atteint. À la vérification, tout résultat d'`openssl_verify` autre que 1 est un refus `invalid_signature`, que SC-25 atteint |
| Une clé RSA privée dont `d` ne correspond pas à `n` et `e` est chargée | Faible | Elle ne peut rien signer d'utile | Le chargement ne la détecte pas (Q-02), mais la signature la refuse avec `invalid_key` (INV-41, SC-42) |
| Un jeton très long ou un JSON très profond consomme du temps et de la mémoire | Faible | Aucun en ligne de commande | Hors périmètre : la borne se posera avec la première route HTTP qui reçoit un JWT (Q-03) |
| Une version d'OpenSSL ou de PHP change un comportement constaté (DEC-12, DEC-19) | Faible | Des tests échouent | L'image épingle FrankenPHP et PHP (`Dockerfile:8`) ; les scénarios SC-10, SC-12, SC-21 et SC-25 détectent le changement |
| En production, le canal `app` écrit sur `php://stdout` (`config/packages/monolog.php:19`) : le log d'un refus se mêle à la sortie d'`app:jwt:verify` | Faible | La sortie standard d'une commande refusée n'est plus vide | Accepté : les commandes servent à l'étude. En `test`, les logs vont dans un fichier. En `dev` aussi, et le handler `console` (`config/packages/monolog.php:38-42`) les affiche en plus à partir de `-v`. L'INV-52 porte sur ce que la commande écrit elle-même |

### 8.2 Observability

- Logs: un log `info` par refus de `VerifyJwtHandler`, canal `app`, contexte `reason` (INV-55, INV-56, DEC-22). Sans jeton,
  sans clé, sans claim, sans donnée personnelle.
- Metrics: aucune.
- Correlation: N/A — une commande console, sans requête ni message.

### 8.3 Rollout

- Feature flag: none
- Deployment order: N/A — le dépôt n'a aucune cible de déploiement (`README.md`, « Cadrage »). La feature arrive avec
  la fusion de sa branche.
- Before merge: relire dans le code que le HMAC reçu se compare au HMAC calculé avec `hash_equals` (DEC-24).
- Rollback: annuler le commit de fusion. Rien n'est enregistré, donc rien n'est à migrer.

## 9. Open questions and assumptions

| Id | Question or assumption | Status | Answer |
|---|---|---|---|
| Q-01 | Les quinze questions ouvertes du brief (`doc/specs/jwt/brief.md`, « Open questions »), citées ici par leur numéro dans le brief, qui n'est pas un identifiant de cette spec | resolved | Brief Q1 à Q7 : DEC-01 à DEC-07 ; brief Q8 : DEC-13 ; brief Q9 : CON-01 et CON-02 ; brief Q10 : DEC-14 ; brief Q11 : DEC-08 ; brief Q12 : DEC-15 ; brief Q13 : DEC-09 ; brief Q14 : DEC-16 ; brief Q15 : section 4.1, « Clés des tests » |
| Q-02 | Faut-il contrôler au chargement qu'une clé RSA privée est cohérente (`d`, `p`, `q` avec `n` et `e`) ? | resolved | Non. Constaté : `openssl_pkey_new` accepte une clé RSA privée dont `d`, `p`, `q`, `dp`, `dq` ou `qi` est faux. Le contrôle se fait à la signature (INV-41) : une clé dont `d` est faux ne rend aucun JWT |
| Q-03 | Faut-il borner la taille d'un jeton et la profondeur de son JSON ? | non-blocking | Hypothèse : non dans cette feature. `json_decode` garde sa profondeur par défaut de 512 |
| Q-04 | Quel message porte une `JwtRefusedException` ? | non-blocking | Hypothèse : une phrase courte en anglais, libre, sans valeur tirée de la clé ni du jeton. Seul le motif fait partie du contrat |
