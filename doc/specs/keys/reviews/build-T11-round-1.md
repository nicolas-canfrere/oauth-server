## Decision

- F1, F2 et F3 : preuves vérifiées, exactes. Minor laissés ouverts. F2 décrit un test qui passe une fois sur deux
  sans le comportement qu'il nomme ; le départage par `kid` reste vérifié par la suite de contrat.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php:186
- Problem: The `// GIVEN` block of `it_should_return_all_keys_by_creation_instant_then_kid` calls `$store->all()`, which is the operation under test. The empty-store check is therefore an action in the arrange block, against the `// GIVEN` / `// WHEN` / `// THEN` convention of CONTRIBUTING.md. The plan (line 32 of the T11 section) asks for this check as part of the same test, so the fix is only about structure.
- Proposal: Move the `all()` call that checks the empty store into the `// WHEN` block, next to the call after the adds. Or keep the empty-store check as its own test, such as `it_should_return_an_empty_list_for_an_empty_store`.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Keys/GetJwkSetHandlerTest.php:81-90
- Problem: `it_should_order_the_keys_of_one_instant_by_kid` generates two random ES256 keys. Their insertion order equals their kid order about half the time. So the test passes whether or not the store orders by kid. The kid tie-break is checked deterministically only in the contract suite (`AbstractKeyStoreTestCase`). This is a test that passes without the production behaviour it names.
- Proposal: Generate keys until the first kid is greater than the second (the loop stops on a deterministic condition), so that the expected order always differs from the insertion order. Then assert the sorted order.

### F3
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Keys/GetJwkSetHandlerTest.php:66-67 and :89-90
- Problem: The expected JWK Set text, `'{"keys":[' . implode(',', $publicForms) . ']}'`, and the lookup `$keys->find($kid)->publicJwk ?? ''` are repeated in two tests. The `?? ''` also hides a missing kid as an empty string, which gives a less clear failure than a direct lookup.
- Proposal: In the refactor step, extract one private static helper that builds the expected text from the kids, and use a lookup that fails on a missing kid instead of `?? ''`.

## Verdict
PASS
