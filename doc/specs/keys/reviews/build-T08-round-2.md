## Decision

- F1 : écarté. `CONTRIBUTING.md:27` dit « Sans mise en place, pas de `GIVEN` » : le test n'a aucune mise en place.
  La phrase du plan que le constat cite omettait cette exception ; elle la porte maintenant.
- F2 et F3 : preuves vérifiées, exactes. Minor laissés ouverts. F2 (un `kid` ajouté deux fois : le double écrase,
  la base refuse, la spec ne dit rien) est à montrer à l'utilisateur au contrôle de dérive.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Keys/KeySealTest.php:102-104
- Problem: The test `it_should_refuse_an_encryption_secret_that_is_not_the_base64_of_32_bytes` opens directly on `// WHEN` and has no `// GIVEN` block. The repository convention (plan lines 53-54, `CONTRIBUTING.md:23-27`) is `// GIVEN`, `// WHEN`, `// THEN` in each test. The DoD count check only compares `// WHEN` and `// THEN`, so it does not catch this.
- Proposal: Add a `// GIVEN` block that holds the secret under test, then keep `// WHEN` and `// THEN` as they are.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/TestDoubles/Core/Domain/Keys/InMemoryKeyStore.php:19-21
- Problem: `add()` silently overwrites a key that has the same `kid`. The PostgreSQL adapter refuses the same write through the primary key on `kid` (/home/nicolas/Documents/PHP/oauth-server/migrations/Version20261214000000.php:30). `AbstractKeyStoreTestCase` has no case for a duplicate `kid`, so INV-56 (the double and the adapter behave alike under the same suite) is not checked on this path. The spec does not say what a duplicate add does.
- Proposal: Ask for a decision in the spec on a duplicate `kid`. Once the spec states it, add the matching case to `AbstractKeyStoreTestCase` and align the double on it. Until then, do not add behaviour the spec does not state.

### F3
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Infrastructure/Persistence/DbalKeyStore.php:32-34
- Problem: The sealed key is bound to the positional index `3` through a magic number, `[3 => ParameterType::LARGE_OBJECT]`, with no link to the column list of the same statement. A reordering of the columns or of the parameters would bind the wrong value without a clear signal.
- Proposal: In the refactor step of T08, name the index, for example with a local constant or a comment that ties it to `sealed_private_jwk`, or bind the sealed key by a named placeholder. The behaviour stays the same.

## Verdict
PASS
