---
feature: jwt
status: approved
branch: feat/jwt
date: 2026-12-13
---

# Brief — jwt

## Problem

Le serveur d'autorisation devra émettre et vérifier des JWT (JSON Web Token) à presque toutes les étapes suivantes :
access tokens, authentification des clients, ID tokens. Le dépôt interdit toute bibliothèque JWT, JWS, JWK ou JOSE
(`AGENTS.md:24`) : les formats s'écrivent ici.

Aujourd'hui, `src/` ne contient aucun code de domaine. Rien ne sait signer un contenu, vérifier une signature, lire
une clé ni contrôler les claims d'un jeton.

Le format est simple. Les failles connues viennent d'un fait : le jeton dit lui-même comment le vérifier (paramètre
d'en-tête `alg`), alors qu'il peut venir d'un attaquant. Deux attaques doivent échouer par construction :

- **`alg: none`** : l'attaquant modifie le contenu, écrit `"alg":"none"` et vide la signature.
- **La confusion d'algorithme** : le serveur signe en `RS256`. L'attaquant écrit `"alg":"HS256"` et calcule un HMAC
  avec la clé publique RSA comme secret.

## Users

- **Les étapes suivantes du projet**, qui appelleront cette brique depuis `Core` : émission des access tokens,
  authentification des clients par JWT, ID tokens.
- **Nicolas**, qui étudie les standards : il signe et vérifie des jetons en ligne de commande, et rejoue les attaques
  pour les voir échouer.

Aucun client externe n'appelle cette feature : elle n'ajoute aucune route HTTP.

## Success

- Les exemples chiffrés de signature publiés dans les RFC passent en test : au moins ceux de la RFC 7515 (annexe A)
  et de la RFC 7520 pour les algorithmes retenus.
  - Algorithme déterministe (`HS256`, `RS256`) : le test produit la signature publiée, octet pour octet, puis la
    vérifie.
  - `ES256` : deux signatures du même contenu diffèrent, donc le test ne reproduit pas la signature publiée. Il la
    vérifie, puis il signe un contenu et vérifie sa propre signature.
- Un jeton `alg: none` est refusé.
- Un jeton forgé par confusion d'algorithme (`HS256` calculé avec une clé publique RSA) est refusé.
- Les deux refus se constatent aussi à la main, avec la commande `verify`.
- Chaque règle de refus du périmètre a un test qui montre un jeton accepté et le même jeton refusé une fois la règle
  violée : paramètre inconnu cité dans `crit`, émetteur, audience, expiration, `nbf`, type du jeton, base64url ou
  JSON non strict.
- Un jeton bien signé qui porte `jku`, `x5u`, `jwk`, `x5c` ou `x5t` est vérifié avec la clé de l'appelant, sans
  aucun accès réseau : il est accepté avec la bonne clé, et refusé avec une autre même si `jwk` contient la clé qui
  l'a signé.
- Un jeton signé par la commande `sign` est accepté par la commande `verify` avec la clé correspondante, et refusé
  avec une autre clé.
- `make ci` est vert.

## Scope

### In scope

- **JWS, forme compacte** (RFC 7515) : produire et vérifier `en-tête.contenu.signature`, avec un décodage base64url
  et JSON strict, et le traitement de `crit` : un paramètre cité dans `crit` que le code ne comprend pas fait refuser
  le jeton (RFC 7515 §4.1.11).
- **Algorithmes de signature** (RFC 7518, RFC 9864) : la liste se décide dans la spec (question Q1).
- **JWK** (RFC 7517 §4, RFC 7518 §6) : lire et écrire une clé en JSON, et contrôler qu'elle convient à son
  algorithme : un seul algorithme par clé ; au moins 256 bits pour `HS256` et 2 048 bits pour `RS256` ; pour
  `ES256`, la courbe P-256 seulement, avec un point qui est bien sur la courbe (RFC 7518 §3.2 à §3.4, RFC 8725 §3.4).
- **JWT** (RFC 7519) : produire un jeton à partir de claims, et valider les claims enregistrés à la lecture (`iss`,
  `aud`, `exp`, `nbf`, `iat`, type du jeton, sous réserve des questions Q4, Q5, Q12 et Q13). L'appelant fournit
  l'émetteur (`iss`) et l'audience (`aud`) attendus ; les commandes les reçoivent en options.
- **Bonnes pratiques** (RFC 8725) : l'algorithme admis et la clé viennent de l'appelant, jamais du jeton. L'en-tête
  `alg` du jeton sert seulement à refuser un jeton qui annonce un autre algorithme. La forme que prend ce choix de
  l'appelant (membre `alg` de la clé, ou argument à part) est la question Q11.
- **Deux commandes console**, `sign` et `verify`, qui lisent la clé dans un fichier JWK. Chacune s'appuie sur un cas
  d'usage de `Core/Application`.
- `ext-openssl` ajoutée au `require` de `composer.json`.

### Out of scope

- Créer, stocker, publier et remplacer des clés, et les ensembles de clés (JWKS, RFC 7517 §5) : étape suivante. Ici,
  une clé est toujours donnée par l'appelant.
- Choisir les claims d'un access token ou d'un ID token.
- Le chiffrement (JWE), les JWT imbriqués et la compression.
- La forme JSON de JWS, à plusieurs signatures.
- Les paramètres d'en-tête `jku`, `x5u`, `jwk`, `x5c`, `x5t` : ils sont ignorés, jamais suivis. Cités dans
  `crit`, ils font refuser le jeton, comme tout paramètre non compris.
- Toute route HTTP. `openapi.yaml` ne change pas.
- Toute persistance. Aucune base de données n'est ajoutée.

## Constraints

- **Aucune bibliothèque JWT, JWS, JWK, JOSE ou OAuth2**, dans `src/` comme dans les tests (`AGENTS.md:24`). Les
  preuves externes sont les exemples chiffrés des RFC, pas la sortie d'une autre implémentation.
- **Aucun algorithme cryptographique écrit à la main** : signatures, hachage et aléa viennent de PHP, d'`ext-openssl`
  et d'`ext-sodium` (`AGENTS.md:24`). Le projet écrit les formats, dont la conversion entre la signature ECDSA
  d'OpenSSL (DER) et celle de JWS (R et S collés).
- **Test d'abord, comportement seulement**, sans mock d'une classe de `src/` (`AGENTS.md:27`).
- **Gates jamais abaissés** : 100 % de couverture des instructions, CRAP < 9, 100 % de MSI, PHPStan `max`
  (`AGENTS.md:30`).
- **Architecture hexagonale contrôlée par Deptrac** (`AGENTS.md:20`) : `Core/Domain` ne dépend que de `Shared`, des
  PSR et de `symfony/uid` (`deptrac.yaml:63`).
- **Une clé privée ou secrète n'apparaît jamais** dans un log, un message d'exception ou la sortie d'une commande,
  sauf la sortie qui la demande explicitement.
- Les invariants de la spec citent les exigences des RFC par un identifiant de la forme `RFC7515-5.2-2` (standard,
  section, numéro). La spec recopie le texte de chaque exigence qu'elle cite.

## Approach

**Retenue : tout le format dans `Core/Domain`, qui appelle directement `hash_hmac`, `hash_equals` et les fonctions
`openssl_*`.** JWS, JWK et JWT y sont des objets du domaine, séparés : JWS signe des octets sans connaître le contenu,
JWT donne un sens au contenu sans connaître la signature. Aucun port pour la cryptographie : ces fonctions sont du
calcul pur, sans entrée-sortie, et `AGENTS.md:24` les range dans PHP. Les tests passent par la vraie cryptographie et
par les vecteurs des RFC. Deux cas d'usage dans `Core/Application` (signer, vérifier) servent les deux commandes de
`UserInterface`.

Écartées :

- **Un port par algorithme dans `Core/Domain`, des adaptateurs OpenSSL dans `Infrastructure`.** `CONTRIBUTING.md:53`
  impose alors un double en mémoire et un test de contrat partagé : il faudrait écrire une fausse signature, et les
  handlers seraient testés contre elle plutôt que contre OpenSSL. La conversion DER ↔ R‖S, le point le plus fragile,
  sortirait du domaine.
- **Une bibliothèque JOSE interne dans `Shared`.** `Shared` est un noyau technique (`doc/architecture/single-domain.md`).
  Pour un serveur d'autorisation, le JWT est le cœur du métier : la frontière serait à redéfendre à chaque étape.
- **Aucune commande console**, ou `verify` seule. Sans point d'entrée, la feature ne se constate que par ses tests ;
  avec `verify` seule, on ne peut pas produire soi-même un jeton valide.

## Repository tooling

- Rules: `AGENTS.md`, `CONTRIBUTING.md`, `README.md`, `doc/architecture/single-domain.md`, `doc/logs.md`
- Stack: PHP 8.5.13 (`composer.json:28`), Symfony 7.4 (`composer.json`), FrankenPHP 1.13.6 sans worker mode
  (`Dockerfile:8`), PHPUnit 13, Infection 0.35, PHPStan 2, Deptrac 4. OpenSSL 3.5.7 et `ext-sodium` sont chargées
  dans l'image (constaté par `php -r` dans le conteneur `php`). PHP et Composer ne tournent qu'en conteneur, par
  `make` (`AGENTS.md`).
- Run one test file: `make test R=tests/<chemin>/<Fichier>Test.php` (`Makefile:106-110`)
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
  et mutation.
- Contribution rules:
  - branches : aucune convention écrite ; les branches existantes suivent `<type>/<sujet>` (`chore/bootstrap-app`,
    `chore/composer-audit`), d'où `feat/jwt`
  - commits : Conventional Commits, en anglais (`CONTRIBUTING.md:106`)
  - PR : titre du commit principal, corps en anglais en quatre sections `Why`, `What`, `Deployment`, `Tests`
    (`CONTRIBUTING.md:111`)
  - tests : attribut `#[Test]`, nom `it_should_…`, blocs `GIVEN` / `WHEN` / `THEN` (`CONTRIBUTING.md:26`) ; un cas
    d'usage se teste par son handler ; `tests/` est le miroir de `src/`
  - nommage : `<Action>Command` / `<Action>Query` + `<Action>Handler`, suffixes `Interface`, `Exception`
    (`AGENTS.md:44`)
  - documents de la feature dans `doc/specs/<feature>/`, en français (`AGENTS.md:7`)
  - changelog : none found
- ADR: none found. Les choix d'architecture sont dans `doc/architecture/`.

## Existing code

- `src/Kernel.php` et `src/Shared/UserInterface/Http/ReadinessController.php` — le seul code de `src/`. Ni
  `src/Core/`, ni `src/Infrastructure/`, ni `src/UserInterface/` n'existent : cette feature pose le premier code de
  domaine, le premier handler et la première commande console. Aucun pattern à copier dans le dépôt pour ces trois
  éléments ; les règles sont celles d'`AGENTS.md` et de `CONTRIBUTING.md`.
- `tests/Shared/UserInterface/Http/ReadinessControllerTest.php` — le seul test, modèle de forme.
- `config/services.php` — autowiring et autoconfiguration de tout `src/` : une commande console est enregistrée sans
  configuration supplémentaire.
- `deptrac.yaml:63` — `Domain: [Shared, Psr, DomainVendor]`. Deptrac ne contrôle que les classes : les appels aux
  fonctions `openssl_*` et `hash_hmac` depuis `Core/Domain` ne le font pas échouer.
- `composer.json:7-9` — le `require` ne cite ni `ext-openssl` ni `ext-sodium`.
- `infection.json5` — `timeout: 10` et `maxTimeouts: 0` : un test lent (génération de clé RSA) peut faire échouer le
  gate de mutation.
- Aucun helper base64url, JSON strict ou horloge n'existe dans `src/` ni dans `vendor/` au titre d'une dépendance
  directe (`symfony/clock` n'est pas dans `composer.json`).

## Open questions

Chacune se décide dans la spec. L'option citée en premier est la proposition de départ.

- **Q1. Quels algorithmes ?** `HS256`, `RS256` et `ES256` (le premier est obligatoire dans la RFC 7519 §8, les deux
  autres recommandés) ; ou y ajouter `Ed25519`.
- **Q2. Que faire de `none` ?** Ne pas l'implémenter, et renoncer à la conformité complète à la RFC 7519 §8 qui
  l'impose ; ou l'implémenter, refusé par défaut et autorisé appel par appel (RFC 7518 §3.6).
- **Q3. Un nom en double dans un objet JSON ?** Garder le dernier, comme `json_decode` et comme la RFC 7515 §4
  l'autorise ; ou refuser le jeton, ce qui demande un analyseur JSON.
- **Q4. Le paramètre `typ` ?** L'appelant donne toujours le type attendu et un autre est refusé ; ou le laisser
  facultatif.
- **Q5. Un JWT sans `exp` ?** Refusé sauf demande explicite ; ou accepté, le claim étant facultatif.
- **Q6. La tolérance sur l'heure ?** 30 secondes, réglables ; ou aucune.
- **Q7. Le nombre aléatoire d'ECDSA ?** La RFC 8725 §3.2 recommande de le dériver du message (RFC 6979), ce
  qu'`openssl_sign` ne propose pas. S'en remettre à OpenSSL et noter l'écart ; ou renoncer à `ES256`.
- **Q8. D'où vient l'heure ?** Le code qui valide `exp` et `nbf` a besoin d'une horloge remplaçable en test.
  Supposition : `Psr\Clock\ClockInterface`, que Deptrac autorise dans `Core/Domain`, avec `symfony/clock` à ajouter.
- **Q9. Le nom et les arguments exacts des deux commandes**, et la forme de leur sortie.
- **Q10. Comment un refus est-il rapporté ?** Supposition : une exception du domaine par cause de refus, sans
  détail qui aiderait un attaquant ni donnée de clé.
- **Q11. Comment une clé connaît-elle son algorithme, et quelle clé chaque commande accepte-t-elle ?** Le membre
  `alg` d'une JWK est facultatif dans la RFC 7517 §4.4. Proposition de départ : la JWK doit porter `alg`, et c'est lui
  qui fixe l'algorithme admis, jamais l'en-tête du jeton ; une JWK sans `alg` est refusée ; `verify` accepte une clé
  publique, une clé privée ou un secret ; `sign` exige une clé privée ou un secret. Autre option : l'algorithme admis
  est un argument de l'appelant, à côté de la clé.
- **Q12. Que contrôler sur `iat` ?** La RFC 7519 §4.1.6 exige seulement un nombre. Ne contrôler que le type ; ou
  refuser aussi un `iat` dans le futur, au-delà de la tolérance de Q6.
- **Q13. Que se passe-t-il quand l'appelant ne donne pas de valeur attendue ?** Pour `iss`, `aud` et le type : la
  valeur attendue est obligatoire et son absence est une erreur de l'appelant ; ou le contrôle est sauté. La réponse
  fixe aussi les options obligatoires de `verify`. Elle se décide avec Q4 et Q5.
- **Q14. Les paramètres d'en-tête `kid` et `cty`, et un paramètre inconnu non cité dans `crit` ?** Supposition : un
  paramètre inconnu est ignoré, comme la RFC 7515 §4 l'exige ; `kid` est lu mais ne sert pas à choisir une clé, faute
  d'ensemble de clés dans cette feature ; `cty` n'est pas produit.
- **Q15. D'où viennent les clés des tests ?** Supposition : des clés fixes, celles des exemples des RFC, sans
  génération de clé pendant les tests, pour rester sous le `timeout` de 10 secondes d'`infection.json5`.
