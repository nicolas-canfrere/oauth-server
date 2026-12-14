## Decision

- F1 et F2 : preuves vérifiées, exactes. Minor laissés ouverts. F1 laisse un trou réel dans la suite de contrat :
  rien ne distingue un adaptateur insensible à la casse de l'algorithme.

## Findings
### F1
- Severity: Minor
- Location: `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php:176`
- Problem: The contract test asserts `active('rs256')` is null, but the fixture holds no active `RS256` key (announced, retired and active `ES256` only). The assertion passes even if the adapter matched algorithms case-insensitively. The plan (T10, step 2) requires that `rs256` finds nothing, and the handler test covers it only with the in-memory double. The adapter suite, shared with the double, does not check it.
- Proposal: Add an active `RS256` key to this fixture, after the existing null check for `RS256`, and assert that `active('rs256')` is null while `active('RS256')` returns that key.

### F2
- Severity: Minor
- Location: `tests/Core/Application/Jwt/SignJwtWithServerKeyHandlerTest.php:141` and `:243`
- Problem: SC-25 (`doc/specs/keys/spec.md:1463`) sets up "une clé RS256 retirée depuis plus de 86400 secondes". `retiredKeyAlone()` retires the key at `createdAt + 3600`, while the mock clock stays at T0 (`createdAt`). The retirement is therefore one hour in the future, not more than 86400 seconds in the past, so the scenario's Given is not built. The signing result does not change, because `active()` ignores the retirement instant, but the test does not match the scenario it names.
- Proposal: In the invalid-secret test, build the retired key with instants at least 86400 seconds before the clock, for example `activatedAt = createdAt - 86400 - 60` and `retiredAt = createdAt - 86400 - 1`, through a helper parameter or a separate helper.

## Verdict
PASS
