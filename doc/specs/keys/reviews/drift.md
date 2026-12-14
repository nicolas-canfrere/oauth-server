---
status: open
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
