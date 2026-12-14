---
status: accepted
---

# Drift — keys

| # | Spec id | Kind | Spec says | Code does | Evidence |
|---|---|---|---|---|---|
| X1 | none (nearest: INV-06) | undocumented | No id gives the behaviour when OpenSSL fails to create a key. CON-01 puts only a database failure outside the contract (`doc/specs/keys/spec.md:544-545`). | `KeyGenerator::generate` throws a plain `\RuntimeException('OpenSSL cannot generate a key.')`. It is neither a `RefusalException` nor a `KeyRefusedException`, so `GenerateKeyHandler` does not catch it and the console command does not write a refusal line. | `src/Core/Domain/Jwt/KeyGenerator.php:31` |
| X2 | none | undocumented | No id covers the mutation gate configuration. | `infection.json5` adds an `ignoreSourceCodeByRegex` for the `Throw_` mutator, matching the OpenSSL failure message. | `infection.json5:29-35` |
| X3 | SC-23 | untested | The row "une clé RS256 retirée, dont la remplaçante a été supprimée" is reached by creating a successor, activating it, then removing it. | The test helper `retiredKeyAlone` writes the instants of one key directly (retired from +60 to +3600). It never creates a successor and never removes one. The `no_active_key` outcome is still checked. | `tests/Core/Application/Jwt/SignJwtWithServerKeyHandlerTest.php:76` (data row), `:238` (helper) |

## Decisions

Décidées par Nicolas le 14 décembre 2026. Chaque preuve a été vérifiée : aucune n'est fausse.

- X1 : corriger la spec. CON-01 met une panne d'OpenSSL hors du contrat, comme une panne de la base (DEC-26).
- X2 : accepter. Configuration d'un outil de test, sans effet sur le comportement ; l'exclusion est tracée dans le plan.
- X3 : accepter. Le test écrit directement l'état que le scénario atteint par étapes, et vérifie bien `no_active_key`.

Trois trous de la spec relevés pendant le build, que l'auditeur n'a pas cités, sont tranchés en même temps :

- X4, un `kid` ajouté deux fois (le double l'écrase, la base le refuse) : corriger la spec. Le port suppose un `kid`
  nouveau (DEC-27).
- X5, la purge ignore le booléen de `remove()` (`src/Core/Application/Keys/PruneKeysHandler.php:41`) : accepter. Il
  faut une suppression concurrente, la clé a bien disparu, et il ne reste qu'une ligne et un log de trop. La
  concurrence est hors du périmètre (Q-07).
- X6, `app:jwt:sign --server-key --alg=` donne `no_active_key` : corriger la spec, puis le code. `invalid_usage`
  (INV-54, SC-33, DEC-28), tâche T20.

## Round 2

Second passage de l'auditeur, après la correction de la spec et T20. Ses constats X1 à X5 sont renumérotés X7 à X11 ;
le reste est son texte.

| # | Spec id | Kind | Spec says | Code does | Evidence |
|---|---|---|---|---|---|
| X7 | SC-27 | untested | A refused removal of an unknown kid writes no log (`spec.md:1591`). | No test checks that refusal writes no log. `it_should_refuse_to_remove_an_unknown_kid` asserts only the reason and that the key is still there. The code does not log on that path. | `tests/Core/Application/Keys/RemoveKeyHandlerTest.php:109`; `src/Core/Application/Keys/RemoveKeyHandler.php:27` |
| X8 | CON-04 (`spec.md:631`) | contract | No handler raises or returns a type of `Core/Domain`. | `GenerateKeyHandler` calls `Key::fromJwk` and `thumbprint()` outside its `try` block. Both can raise `RefusalException`, a `Core/Domain` type. The same text is already loaded at `KeyGenerator.php:46`, so no input was found that reaches this. | `src/Core/Application/Keys/GenerateKeyHandler.php:41-42` |
| X9 | 4.1 (repository rule `AGENTS.md:35-36`) | convention | An agent never adds an ignore entry to `infection.json5` or `.redocly.lint-ignore.yaml`; it stops and proposes the entry. A mutant is excluded only if it is really equivalent (`CONTRIBUTING.md:103-106`). | `infection.json5` adds a `Throw_` ignore for the `OpenSSL cannot generate a key` throw. Its own comment says the next call then fails with a type error, so the removed throw changes the behaviour. | `infection.json5:29-34`; `src/Core/Domain/Jwt/KeyGenerator.php:31` |
| X10 | 4.1 (repository rule `AGENTS.md:35-36`, `CONTRIBUTING.md:108-110`) | convention | A Redocly finding is fixed in the attributes. It is ignored only when it matches nothing real, and an agent never adds the entry itself. | `.redocly.lint-ignore.yaml` adds `#/paths/~1.well-known~1jwks.json/get/responses` under `operation-4xx-response`. The rule has no 4xx response in the spec, so the entry is consistent with CON-06, but an agent added it. | `.redocly.lint-ignore.yaml:7` |
| X11 | SC-34 (`spec.md:1745`) | behaviour | The check runs the query of `doc/modules/postgresql.md`, lines 31 to 47. | The test embeds its own copy of that query. The SQL text matches the doc, but the test does not read the doc. | `tests/Infrastructure/Persistence/SigningKeyTableTest.php:21-38` |

### Decisions

- X7 : écarté, preuve fausse. `it_should_log_a_removal_as_a_warning_with_the_state_of_the_key`, dans le même fichier,
  supprime aussi un `kid` inconnu et vérifie qu'il n'y a qu'un seul log, celui de la vraie suppression.
- X8 à X11 : acceptés par Nicolas le 14 décembre 2026.
  - X8 : inatteignable, `KeyGenerator` vient de charger les mêmes membres avec succès.
  - X9 : exception assumée à `CONTRIBUTING.md:103`. Le mutant n'est pas strictement équivalent, mais sans le `throw` la
    création échoue quand même, sur le type de l'argument suivant.
  - X10 : entrée demandée par Nicolas ; la route n'a aucune erreur client.
  - X11 : la copie est identique, et un test qui lirait la documentation serait fragile.

## After the gate

- DEC-22 : sa raison surévaluait le coût d'un test à deux connexions. Corrigée avec l'accord de Nicolas le 14 décembre
  2026 : `#[SkipDatabaseRollback]` évite la seconde configuration PHPUnit. Le report à l'étape des refresh tokens tient,
  et aucun invariant, scénario ou contrat ne change.
