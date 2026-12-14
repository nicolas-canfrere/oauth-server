## Decision

- F2 : écarté. `CONTRIBUTING.md:27` dit « Sans mise en place, pas de `GIVEN` » : le test n'a aucune mise en place,
  il suit la règle. `VerifyJwtHandlerTest.php:829-838`, son modèle, a la même forme.
- F1 et F3 : preuves vérifiées, exactes. Minor laissés ouverts.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Core/Domain/Jwt/JwkSet.php:47-50
- Problem: The docblock of `keptKey` is hard to follow. "so the empty text never replaces it" does not say what the `?: ''` fallback does, and the sentence about `json_decode` depth is garbled. A reader cannot tell why `JSON_PARTIAL_OUTPUT_ON_ERROR` is needed.
- Proposal: Rewrite the docblock in plain sentences. A number beyond the float range is written as `0` by partial output. If `json_encode` still returns `false`, the empty text is passed to `Key::fromJwk`, which refuses it and the element is ignored.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php:283
- Problem: `it_should_default_to_an_expiration_requirement_and_a_30_second_leeway` has `// WHEN` and `// THEN` but no `// GIVEN`. Every other test of the file has the three blocks, which the plan requires (plan.md:52-53).
- Proposal: Add a `// GIVEN` block, even if it only says that no setup is needed, or state the convention exception in the test's docblock.

### F3
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php:77
- Problem: The provider of `it_should_ignore_what_a_jwk_set_carries_besides_its_usable_keys` has seven rows. SC-11 "une clé gardée reste utilisable" has six (spec.md:1162-1167), and the plan names six lines (plan.md:392-393). The seventh row, the `1e999` member, tests the partial-output branch of `JwkSet::keptKey`, which the spec does not state. It does not contradict the spec.
- Proposal: Either keep the row and say in the plan or the test docblock which rule it checks (INV-15 for unknown members), or move it to its own test with a name that says so. Do not add it to the scenario table without going through the spec.

## Verdict
PASS
