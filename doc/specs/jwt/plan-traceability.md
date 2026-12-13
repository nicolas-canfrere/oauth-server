# Traceability — jwt

Spec: /home/nicolas/Documents/PHP/oauth-server/doc/specs/jwt/spec.md
Plan: /home/nicolas/Documents/PHP/oauth-server/doc/specs/jwt/plan.md

| Spec id | Kind | Short text | Tasks | Tests | Status |
|---|---|---|---|---|---|
| INV-01 | invariant | Clé liée à exactement un algorithme, fixé au chargement | T02 | via SC-09 | covered |
| INV-02 | invariant | Algorithme de la clé cohérent avec l'appelant et le `kty` | T02, T12, T13 | via SC-08, SC-09 | covered |
| INV-03 | invariant | Algorithme hors `HS256`, `RS256`, `ES256` refusé (`none` compris) | T02 | via SC-09 | covered |
| INV-04 | invariant | JWK mal formée refusée avec `malformed_key` | T02, T12, T13 | via SC-10 | covered |
| INV-05 | invariant | Entier RSA commençant par un octet nul refusé | T13 | via SC-10 | covered |
| INV-06 | invariant | Clé `oct` de moins de 32 octets refusée (`weak_key`) | T02 | via SC-11 | covered |
| INV-07 | invariant | Module RSA de moins de 2 048 bits refusé (`weak_key`) | T13 | via SC-11 | covered |
| INV-08 | invariant | `crv` autre que P-256 et tailles EC incorrectes refusés | T12 | via SC-12 | covered |
| INV-09 | invariant | Point EC hors de la courbe ou `d` incohérent refusés (`invalid_key`) | T12 | via SC-12 | covered |
| INV-10 | invariant | Membres CRT RSA partiels ou `oth` refusés | T13 | via SC-13 | covered |
| INV-11 | invariant | `kty`, `use`, `key_ops` hors des valeurs admises refusés | T02 | via SC-14 | covered |
| INV-12 | invariant | Membre inconnu ignoré, doublon : seule la dernière valeur compte | T02, T03 | via SC-15 | covered |
| INV-13 | invariant | Clé publique ou `key_ops` sans `sign`/`verify` ne signe ni ne vérifie | T02, T03, T04, T05, T12, T13 | via SC-16 | covered |
| INV-14 | invariant | Forme publique RSA/EC ordonnée, `oct` refusée (`no_public_form`) | T16 | via SC-17 | covered |
| INV-15 | invariant | Aucun membre secret dans un refus ni dans la sortie d'une commande | T17, T18 | via SC-18 | covered |
| INV-16 | invariant | En-tête du JWT produit exactement `{"alg":…,"typ":…}` | T04 | via SC-05 | covered |
| INV-17 | invariant | Signatures `HS256` et `RS256` égales aux signatures publiées | T03, T14 | via SC-02 | covered |
| INV-18 | invariant | Signature `ES256` de 64 octets R‖S, zéros de tête conservés | T11, T15 | via SC-03, SC-04 | covered |
| INV-19 | invariant | Type de signature hors alphabet autorisé refusé (`invalid_type`) | T04 | via SC-19 | covered |
| INV-20 | invariant | Claims de signature : objet JSON UTF-8, types CON-06, octets conservés | T04 | via SC-05, SC-20 | covered |
| INV-21 | invariant | Règle URI de `iss`, `sub`, `aud` à la signature | T04 | via SC-20 | covered |
| INV-22 | invariant | Jeton sans exactement deux points refusé (`malformed_token`) | T05 | via SC-21 | covered |
| INV-23 | invariant | Parties du jeton hors base64url strict refusées | T01, T05 | via SC-21 | covered |
| INV-24 | invariant | En-tête non objet JSON, `alg` absent ou non chaîne, `kid` non chaîne refusés | T05, T06 | via SC-22 | covered |
| INV-25 | invariant | En-tête avec `crit`, quelle que soit sa valeur, refusé | T06 | via SC-23 | covered |
| INV-26 | invariant | `alg` différent de celui de la clé refusé (`algorithm_mismatch`) | T06, T12, T13 | via SC-07, SC-08, SC-24 | covered |
| INV-27 | invariant | Signature vérifiée avec l'algorithme de la clé, sur l'entrée telle que reçue | T03, T05, T14, T15 | via SC-01, SC-25 | covered |
| INV-28 | invariant | Signature `ES256` de longueur autre que 64 octets refusée | T15 | via SC-25 | covered |
| INV-29 | invariant | Paramètres d'en-tête inconnus ou non retenus sans effet | T06 | via SC-26 | covered |
| INV-30 | invariant | Nom en double dans l'en-tête ou les claims : dernière valeur | T06, T08 | via SC-27 | covered |
| INV-31 | invariant | `typ` absent ou différent du type attendu (`unexpected_type`) | T07 | via SC-28 | covered |
| INV-32 | invariant | Contenu JWT non objet JSON ou claim mal typé (`malformed_claims`) | T05, T07 | via SC-29 | covered |
| INV-33 | invariant | `iss` absent ou différent de l'émetteur attendu (`issuer_mismatch`) | T08, T09 | via SC-06, SC-30 | covered |
| INV-34 | invariant | `aud` absent ou ne contenant pas l'audience attendue (`audience_mismatch`) | T08 | via SC-31 | covered |
| INV-35 | invariant | Dispense d'audience : tout `aud` présent refusé | T08 | via SC-31 | covered |
| INV-36 | invariant | `exp` absent refusé (`missing_expiration`) sans dispense | T09 | via SC-33 | covered |
| INV-37 | invariant | `exp` atteint, tolérance comprise, refusé (`expired`) | T09 | via SC-06, SC-32 | covered |
| INV-38 | invariant | `nbf` non atteint, tolérance comprise, refusé (`not_yet_valid`) | T09 | via SC-34 | covered |
| INV-39 | invariant | Tolérance 30 par défaut, bornes 0 à 300, attentes vides refusées | T05, T09 | via SC-32, SC-35 | covered |
| INV-40 | invariant | Ordre des contrôles : motif du premier échec, aucune donnée livrée | T02, T05, T09, T12, T13 | via SC-12, SC-14, SC-36 | covered |
| INV-41 | invariant | Signature `RS256`/`ES256` revérifiée avec la clé publique (`invalid_key`) | T14, T15 | via SC-42 | covered |
| INV-50 | invariant | `app:jwt:sign` : JWT et saut de ligne sur la sortie, code 0 | T17 | via SC-38 | covered |
| INV-51 | invariant | `app:jwt:verify` : en-tête, claims, saut de ligne, code 0 | T18 | via SC-38 | covered |
| INV-52 | invariant | Refus d'une commande : code 1, motif suivi de `:` sur la sortie d'erreur | T17, T18 | via SC-38, SC-39 | covered |
| INV-53 | invariant | Usage invalide d'une commande traité comme un refus (`invalid_usage`) | T17, T18 | via SC-40 | covered |
| INV-54 | invariant | Conversion DER vers R‖S puis retour rend les octets de départ | T11 | via SC-04 | covered |
| INV-55 | invariant | Un refus de `VerifyJwtHandler` produit un log `info` avec le motif | T10, T18 | via SC-41 | covered |
| INV-56 | invariant | Aucun jeton, JWK ni valeur de claim dans un log de `VerifyJwtHandler` | T10 | via SC-41 | covered |
| SC-01 | scenario | Les JWS des RFC sont acceptés | T05, T14, T15 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/JwsTest.php` (nom non fixé par le plan) | covered |
| SC-02 | scenario | Les signatures HS256 et RS256 des RFC sont reproduites | T03, T14 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/KeyTest.php` (nom non fixé par le plan) | covered |
| SC-03 | scenario | Une signature ES256 fait 64 octets et se vérifie | T15 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/SignJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-04 | scenario | La conversion DER et R‖S garde les zéros de tête | T11 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/DerTest.php` (nom non fixé par le plan) | covered |
| SC-05 | scenario | Signer un JWT HS256 | T04 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/SignJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-06 | scenario | Vérifier le JWT de l'exemple A.1 | T09 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-07 | scenario | Un jeton `alg: none` est refusé | T06, T12, T13 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-08 | scenario | La confusion d'algorithme est refusée | T13 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-09 | scenario | L'algorithme d'une clé se fixe au chargement | T02 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/KeyTest.php` (nom non fixé par le plan) | covered |
| SC-10 | scenario | Une JWK mal formée est refusée | T02, T12, T13 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/KeyTest.php` (nom non fixé par le plan) | covered |
| SC-11 | scenario | Une clé trop courte est refusée | T02, T13 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/KeyTest.php` (nom non fixé par le plan) | covered |
| SC-12 | scenario | Une clé EC invalide est refusée | T12 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/KeyTest.php` (nom non fixé par le plan) | covered |
| SC-13 | scenario | Les membres privés RSA sont complets ou absents | T13 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/KeyTest.php` (nom non fixé par le plan) | covered |
| SC-14 | scenario | `kty`, `use` et `key_ops` bornent l'usage d'une clé | T02 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/KeyTest.php` (nom non fixé par le plan) | covered |
| SC-15 | scenario | Membres inconnus et doublons d'une JWK | T02, T03 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/KeyTest.php` (nom non fixé par le plan) | covered |
| SC-16 | scenario | Une clé n'agit que selon ce qu'elle permet | T04, T05, T12, T13 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/SignJwtHandlerTest.php` et `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (noms non fixés par le plan) | covered |
| SC-17 | scenario | La forme publique d'une clé | T16 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/KeyTest.php` (nom non fixé par le plan) | covered |
| SC-18 | scenario | Un refus ne montre aucune valeur secrète | T17, T18 | `/home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/SignJwtConsoleCommandTest.php` et `/home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` (noms non fixés par le plan) | covered |
| SC-19 | scenario | Le type donné à la signature | T04 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/SignJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-20 | scenario | Les claims donnés à la signature | T04 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/SignJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-21 | scenario | Un jeton mal découpé ou mal encodé est refusé | T05 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-22 | scenario | Un en-tête invalide est refusé | T05, T06 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-23 | scenario | Un jeton qui porte `crit` est refusé | T06 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-24 | scenario | L'`alg` du jeton doit être celui de la clé | T06 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-25 | scenario | Une signature qui ne correspond pas est refusée | T05, T14, T15 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-26 | scenario | Les paramètres d'en-tête sans effet | T06 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-27 | scenario | D'un nom en double, la dernière valeur compte | T06, T08 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-28 | scenario | Le type du jeton | T07 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-29 | scenario | Des claims invalides sont refusés | T05, T07 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-30 | scenario | L'émetteur | T08 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-31 | scenario | L'audience | T08 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-32 | scenario | L'expiration et la tolérance | T09 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-33 | scenario | Un JWT sans `exp` | T09 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-34 | scenario | `nbf` et la tolérance | T09 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-35 | scenario | Des attentes invalides sont refusées | T05, T09 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-36 | scenario | Le premier contrôle en échec donne le motif | T05, T09 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` (nom non fixé par le plan) | covered |
| SC-38 | scenario | Signer puis vérifier en ligne de commande | T17, T18 | `/home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` (nom non fixé par le plan) | covered |
| SC-39 | scenario | Une commande refuse avec un motif | T17, T18 | `/home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/SignJwtConsoleCommandTest.php` et `/home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` (noms non fixés par le plan) | covered |
| SC-40 | scenario | Une commande mal appelée | T17, T18 | `/home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/SignJwtConsoleCommandTest.php` et `/home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` (noms non fixés par le plan) | covered |
| SC-41 | scenario | Un refus de vérification est journalisé | T10, T18 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php` et `/home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php` (noms non fixés par le plan) | covered |
| SC-42 | scenario | Une clé RSA privée incohérente ne signe pas | T14 | `/home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/SignJwtHandlerTest.php` (nom non fixé par le plan) | covered |

## Gaps

None.
