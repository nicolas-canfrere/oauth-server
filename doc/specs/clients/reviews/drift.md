---
status: accepted
---

# Drift — clients

| # | Spec id | Kind | Spec says | Code does | Evidence |
|---|---|---|---|---|---|
| X1 | INV-15 (with CON-08 and CON-03) | invariant | A public client never answers `valid`. A public client is one whose method is `none`, and `secretHash` is null only if the method is `None` (CON-08). | `ClientSecret::verify` treats "public" as `secretHash === null`, not as method `none`. The `Client` constructor checks no pair between method and hash (DEC-25). So a `Client` built with method `None` and a hash answers `valid` for the right secret. The DB CHECK and the handler prevent this in practice, so it needs direct construction. | src/Core/Domain/Clients/ClientSecret.php:26 ; src/Core/Domain/Clients/Client.php:12-19 |
| X2 | CON-02 (`RegisterClientHandler`) | contract | Renders `clientId` (`string`) and `secret` (`?string`). | Renders a `RegisteredClient` object that carries both fields. | src/Core/Application/Clients/RegisterClientHandler.php:24, :46 ; src/Core/Application/Clients/RegisteredClient.php:7-11 |
| X3 | AGENTS.md, "Tests › Forme" | convention | Each test has `// GIVEN` (set-up only), `// WHEN` (one action), `// THEN` (assertions), in that order. | An action sits in THEN: `ChangeClientSecretHandlerTest.php:80`. Assertions sit in GIVEN: `DisableClientHandlerTest.php:68-77`. Several actions sit in one WHEN: `AbstractClientStoreTestCase.php:132-135`, and again at `AbstractClientStoreTestCase.php:248-252`. | tests/Core/Application/Clients/ChangeClientSecretHandlerTest.php:80 ; tests/Core/Application/Clients/DisableClientHandlerTest.php:68-77 ; tests/Core/Domain/Clients/AbstractClientStoreTestCase.php:132-135 |
| X4 | AGENTS.md, "Gates qualité › PHPStan" | convention | PHPStan `max` with precise types. | `captureRefusalOf` is typed to return `\Throwable`, yet the tests read `->reason` on the result. `captureClientRefusal` declares `ClientRefusedException` as its return type but returns the `\Throwable` value. Read from the types only: PHPStan was not run. | tests/Support/Jwt/RefusalCaptureTrait.php:34 ; tests/Core/Application/Clients/ChangeClientSecretHandlerTest.php:123-126 ; tests/Core/Application/Clients/DisableClientHandlerTest.php:126-129 ; tests/Core/Application/Clients/EnableClientHandlerTest.php:109-112 ; tests/Core/Application/Clients/RegisterClientHandlerTest.php:280-282 |

## Decisions

Décidées par Nicolas le 19 décembre 2026. Chaque preuve a été vérifiée : X2 et X4 sont écartées.

- X1 : accepter. Aucun chemin du serveur ne construit un client de méthode `none` avec une empreinte : le handler n'en
  tire pas, et la contrainte `client_secret_hash_presence_check` le refuse. DEC-25 laisse déjà cette paire sans contrôle
  dans `Client`. L'issue #24 prévoit une seule définition d'un client public.
- X2 : écartée. `RegisteredClient` porte exactement les deux champs que demande CON-02.
- X3 : accepter. La règle « une seule action » de `CONTRIBUTING.md:27` est enfreinte, mais chaque test vérifie ce que dit
  son scénario.
- X4 : écartée. Le `@template T` de `tests/Support/Jwt/RefusalCaptureTrait.php:28-32` donne le type précis, et PHPStan
  `max` ne signale rien.
