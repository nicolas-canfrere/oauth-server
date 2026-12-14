## Decision

- L'implémenteur a répondu `BLOCKED` : Redocly émet un avertissement `operation-4xx-response` sur
  `#/paths/~1.well-known~1jwks.json/get/responses`, que les attributs ne peuvent pas corriger sans décrire une
  réponse qui n'existe pas. Il propose l'entrée d'exclusion, sans l'écrire, comme la tâche le demande. `make
  openapi-lint` sort en 0 avec l'avertissement et `make ci` est vert : la tâche passe, et l'entrée est soumise à
  l'utilisateur. Elle n'est pas écrite.
- F1 : exact. C'est la phrase du plan qui ne pouvait pas être suivie ; elle est corrigée dans le plan. Rien à
  changer dans le code.
- F2 : Minor laissé ouvert.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/KeySecretsTest.php:599-623
- Problem: The plan asks that the secret values be read "en ouvrant chaque clé scellée avec `KeySeal`" (/home/nicolas/Documents/PHP/oauth-server/doc/specs/keys/plan.md:899-900). The test instead calls `sodium_crypto_secretbox_open` itself and splits the nonce from the ciphertext by hand. That copies the sealed-key layout of `KeySeal` into the test. `KeySeal::open` returns a `Key` (/home/nicolas/Documents/PHP/oauth-server/src/Core/Domain/Keys/KeySeal.php:45), which does not expose the private members, so the plan's wording cannot be followed literally. The scenario is still checked, but the test depends on the storage layout and not on the public port of `KeySeal`.
- Proposal: Keep the direct decryption, since `Key` cannot give the members. Report the deviation from the plan. Have the plan wording corrected through spec-flow, so that it names the decryption that the test really uses.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Http/GetJwkSetControllerTest.php:353-358
- Problem: `publishedJwkSet()` builds the expected body with its own `'{"keys":[' . implode(',', …) . ']}'`. This repeats the format of `JwkSet::write` (/home/nicolas/Documents/PHP/oauth-server/src/Core/Domain/Jwt/JwkSet.php:37) instead of checking it against a literal. The first test therefore checks the route against a copy of the production formatting logic. Only the empty-set test pins the literal text.
- Proposal: Write the expected JWK Set for the two keys of the test as a literal string, built from the stored `publicJwk` values, so that the format is checked once and in a fixed form.

## Verdict
PASS
