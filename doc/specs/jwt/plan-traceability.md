# Traceability — jwt

Spec: /home/nicolas/Documents/PHP/oauth-server/doc/specs/jwt/spec.md
Plan: /home/nicolas/Documents/PHP/oauth-server/doc/specs/jwt/plan.md

| Spec id | Kind | Short text | Tasks | Tests | Status |
|---|---|---|---|---|---|
| INV-01 | invariant | Clé liée à un seul algorithme, fixé au chargement | T02 | via SC-09 | covered |
| INV-02 | invariant | Algorithme de la clé cohérent avec `kty` et l'appelant (`key_algorithm_mismatch`) | T02, T13 | via SC-08, SC-09 | covered |
| INV-03 | invariant | Algorithme admis : `HS256`, `RS256`, `ES256` seulement | T02 | via SC-09 | covered |
| INV-04 | invariant | JWK malformée (`malformed_key`) | T02, T12, T13 | via SC-10 | covered |
| INV-05 | invariant | Entier RSA sans octet nul de tête | T13 | via SC-10 | covered |
| INV-06 | invariant | Clé `oct` de moins de 32 octets refusée | T02 | via SC-11 | covered |
| INV-07 | invariant | Module RSA de moins de 2 048 bits refusé | T13 | via SC-11 | covered |
| INV-08 | invariant | Courbe EC autre que P-256, ou coordonnée de mauvaise taille | T12 | via SC-12 | covered |
| INV-09 | invariant | Point EC hors courbe, ou `d` ne correspondant pas au point | T12 | via SC-12 | covered |
| INV-10 | invariant | Membres privés RSA partiels, ou `oth` présent | T13 | via SC-13 | covered |
| INV-11 | invariant | `kty`, `use`, `key_ops` hors des valeurs admises | T02 | via SC-14 | covered |
| INV-12 | invariant | Membre inconnu ignoré, dernier doublon compte | T02, T03 | via SC-15 | covered |
| INV-13 | invariant | Clé publique ou `key_ops` ne permettant pas de signer ou de vérifier | T02, T03, T04, T05, T12, T13 | via SC-16; direct `#[Group('INV-13')]` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| INV-14 | invariant | Forme publique d'une clé `RSA` ou `EC` | T16 | via SC-17; direct `#[Group('INV-14')]` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| INV-15 | invariant | Aucune valeur secrète dans un refus ni dans une sortie de commande | T17, T18 | via SC-18 | covered |
| INV-16 | invariant | En-tête exact `{"alg","typ"}` du JWT produit | T04 | via SC-05 | covered |
| INV-17 | invariant | Signature `HS256` (HMAC) et `RS256` conformes aux vecteurs | T03, T14 | via SC-02 | covered |
| INV-18 | invariant | Signature `ES256` de 64 octets, R puis S | T11, T15 | via SC-03, SC-04 | covered |
| INV-19 | invariant | Type donné à la signature : alphabet restreint (`invalid_type`) | T04 | via SC-19 | covered |
| INV-20 | invariant | Claims à la signature : objet JSON, types enregistrés, octets conservés | T04 | via SC-05, SC-20 | covered |
| INV-21 | invariant | `iss`, `sub`, `aud` avec `:` doivent être des URI à la signature | T04 | via SC-20 | covered |
| INV-22 | invariant | Jeton sans exactement deux points (`malformed_token`) | T05 | via SC-21 | covered |
| INV-23 | invariant | Base64url strict des trois parties | T01, T05 | via SC-21 | covered |
| INV-24 | invariant | En-tête objet JSON en UTF-8, `alg` chaîne, `kid` chaîne | T05, T06 | via SC-22 | covered |
| INV-25 | invariant | `crit` refusé quelle que soit sa valeur | T06 | via SC-23 | covered |
| INV-26 | invariant | `alg` du jeton égal à celui de la clé (`algorithm_mismatch`) | T06, T12, T13 | via SC-07, SC-08, SC-24 | covered |
| INV-27 | invariant | Signature vérifiée avec la clé, sur l'entrée telle que reçue | T03, T05, T14, T15 | via SC-01, SC-25; direct `#[Group('INV-27')]` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| INV-28 | invariant | Signature `ES256` de 64 octets à la vérification | T15 | via SC-25 | covered |
| INV-29 | invariant | Paramètres d'en-tête inconnus ignorés | T06 | via SC-26 | covered |
| INV-30 | invariant | Nom en double dans l'en-tête ou les claims : dernière valeur compte | T06, T08 | via SC-27 | covered |
| INV-31 | invariant | `typ` du JWT égal au type attendu, sans casse (`unexpected_type`) | T07 | via SC-28 | covered |
| INV-32 | invariant | Contenu objet JSON et types des claims enregistrés (`malformed_claims`) | T05, T07 | via SC-29 | covered |
| INV-33 | invariant | `iss` égal à l'émetteur attendu (`issuer_mismatch`) | T08, T09 | via SC-06, SC-30 | covered |
| INV-34 | invariant | `aud` présent et égal à l'audience attendue (`audience_mismatch`) | T08 | via SC-31 | covered |
| INV-35 | invariant | Dispense d'audience : `aud` présent est refusé | T08 | via SC-31 | covered |
| INV-36 | invariant | `exp` manquant refusé sauf dispense (`missing_expiration`) | T09 | via SC-33 | covered |
| INV-37 | invariant | `exp` atteint, tolérance comprise, refusé (`expired`) | T09 | via SC-06, SC-32 | covered |
| INV-38 | invariant | `nbf` non atteint, tolérance comprise, refusé (`not_yet_valid`) | T09 | via SC-34 | covered |
| INV-39 | invariant | Tolérance 30 s par défaut, bornes 0 à 300, attentes vides refusées | T05, T09 | via SC-32, SC-35 | covered |
| INV-40 | invariant | Ordre des contrôles, premier échec donne le motif, rien livré si refus | T02, T04, T05, T06, T07, T08, T09, T12, T13 | via SC-12, SC-14, SC-36; direct `#[Group('INV-40')]` in `tests/Core/Domain/Jwt/KeyTest.php`, `tests/Core/Application/Jwt/SignJwtHandlerTest.php`, `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| INV-41 | invariant | Signature `RS256` ou `ES256` vérifiée avec la partie publique (`invalid_key`) | T14, T15 | via SC-42 | covered |
| INV-50 | invariant | `app:jwt:sign` succès : JWT suivi d'un saut de ligne, code 0 | T17 | via SC-38 | covered |
| INV-51 | invariant | `app:jwt:verify` succès : en-tête, claims, code 0 | T18 | via SC-38 | covered |
| INV-52 | invariant | Refus d'une commande : code 1, motif suivi de `:` sur la sortie d'erreur | T17, T18 | via SC-38, SC-39 | covered |
| INV-53 | invariant | Usage invalide d'une commande : motif `invalid_usage` | T17, T18 | via SC-40 | covered |
| INV-54 | invariant | Conversion DER ↔ R‖S, aller-retour | T11 | via SC-04 | covered |
| INV-55 | invariant | Refus de `VerifyJwtHandler` : un log `info` avec `reason` | T10, T18 | via SC-41 | covered |
| INV-56 | invariant | Log de `VerifyJwtHandler` sans jeton, JWK ni valeur de claim | T10 | via SC-41 | covered |
| SC-01 | scenario | Les JWS des RFC sont acceptés | T05, T14, T15 | `#[Group('SC-01')]` in `tests/Core/Domain/Jwt/JwsTest.php`; `#[Group('SC-01')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-02 | scenario | Les signatures HS256 et RS256 des RFC sont reproduites | T03, T14 | `#[Group('SC-02')]` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-03 | scenario | Une signature ES256 fait 64 octets et se vérifie | T15 | `#[Group('SC-03')]` in `tests/Core/Application/Jwt/SignJwtHandlerTest.php` | covered |
| SC-04 | scenario | La conversion DER ↔ R‖S garde les zéros de tête | T11 | `#[Group('SC-04')]` in `tests/Core/Domain/Jwt/DerTest.php` | covered |
| SC-05 | scenario | Signer un JWT HS256 | T04 | `#[Group('SC-05')]` in `tests/Core/Application/Jwt/SignJwtHandlerTest.php` | covered |
| SC-06 | scenario | Vérifier le JWT de l'exemple A.1 | T09 | `#[Group('SC-06')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-07 | scenario | Un jeton `alg: none` est refusé | T06, T12, T13 | `#[Group('SC-07')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-08 | scenario | La confusion d'algorithme est refusée | T13 | `#[Group('SC-08')]` in `tests/Core/Domain/Jwt/KeyTest.php`; `#[Group('SC-08')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-09 | scenario | L'algorithme d'une clé se fixe au chargement | T02, T04, T12 | `#[Group('SC-09')]` in `tests/Core/Domain/Jwt/KeyTest.php`; `#[Group('SC-09')]` in `tests/Core/Application/Jwt/SignJwtHandlerTest.php` | covered |
| SC-10 | scenario | Une JWK mal formée est refusée | T02, T12, T13 | `#[Group('SC-10')]` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-11 | scenario | Une clé trop courte est refusée | T02, T13 | `#[Group('SC-11')]` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-12 | scenario | Une clé EC invalide est refusée | T12 | `#[Group('SC-12')]` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-13 | scenario | Les membres privés RSA sont complets ou absents | T13 | `#[Group('SC-13')]` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-14 | scenario | `kty`, `use` et `key_ops` bornent l'usage d'une clé | T02 | `#[Group('SC-14')]` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-15 | scenario | Membres inconnus et doublons d'une JWK | T02, T03 | `#[Group('SC-15')]` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-16 | scenario | Une clé n'agit que selon ce qu'elle permet | T04, T05, T12, T13 | `#[Group('SC-16')]` in `tests/Core/Application/Jwt/SignJwtHandlerTest.php`; `#[Group('SC-16')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-17 | scenario | La forme publique d'une clé | T16 | `#[Group('SC-17')]` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-18 | scenario | Un refus ne montre aucune valeur secrète | T17, T18 | `#[Group('SC-18')]` in `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`; `#[Group('SC-18')]` in `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` | covered |
| SC-19 | scenario | Le type donné à la signature | T04 | `#[Group('SC-19')]` in `tests/Core/Application/Jwt/SignJwtHandlerTest.php` | covered |
| SC-20 | scenario | Les claims donnés à la signature | T04 | `#[Group('SC-20')]` in `tests/Core/Application/Jwt/SignJwtHandlerTest.php` | covered |
| SC-21 | scenario | Un jeton mal découpé ou mal encodé est refusé | T05 | `#[Group('SC-21')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-22 | scenario | Un en-tête invalide est refusé | T05, T06 | `#[Group('SC-22')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-23 | scenario | Un jeton qui porte `crit` est refusé | T06 | `#[Group('SC-23')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-24 | scenario | L'`alg` du jeton doit être celui de la clé | T06 | `#[Group('SC-24')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-25 | scenario | Une signature qui ne correspond pas est refusée | T05, T14, T15 | `#[Group('SC-25')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-26 | scenario | Les paramètres d'en-tête sans effet | T06 | `#[Group('SC-26')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-27 | scenario | D'un nom en double, la dernière valeur compte | T06, T08 | `#[Group('SC-27')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-28 | scenario | Le type du jeton | T07 | `#[Group('SC-28')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-29 | scenario | Des claims invalides sont refusés | T05, T07 | `#[Group('SC-29')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-30 | scenario | L'émetteur | T08 | `#[Group('SC-30')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-31 | scenario | L'audience | T08 | `#[Group('SC-31')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-32 | scenario | L'expiration et la tolérance | T09 | `#[Group('SC-32')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-33 | scenario | Un JWT sans `exp` | T09 | `#[Group('SC-33')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-34 | scenario | `nbf` et la tolérance | T09 | `#[Group('SC-34')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-35 | scenario | Des attentes invalides sont refusées | T05 | `#[Group('SC-35')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-36 | scenario | Le premier contrôle en échec donne le motif | T05, T09 | `#[Group('SC-36')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` | covered |
| SC-38 | scenario | Signer puis vérifier en ligne de commande | T17, T18 | `#[Group('SC-38')]` in `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`; `#[Group('SC-38')]` in `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` | covered |
| SC-39 | scenario | Une commande refuse avec un motif | T17, T18 | `#[Group('SC-39')]` in `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`; `#[Group('SC-39')]` in `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` | covered |
| SC-40 | scenario | Une commande mal appelée | T17, T18 | `#[Group('SC-40')]` in `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`; `#[Group('SC-40')]` in `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` | covered |
| SC-41 | scenario | Un refus de vérification est journalisé | T10, T18 | `#[Group('SC-41')]` in `tests/Core/Application/Jwt/VerifyJwtHandlerTest.php`; `#[Group('SC-41')]` in `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` | covered |
| SC-42 | scenario | Une clé RSA privée incohérente ne signe pas | T14 | `#[Group('SC-42')]` in `tests/Core/Application/Jwt/SignJwtHandlerTest.php` | covered |

## Gaps

None.
