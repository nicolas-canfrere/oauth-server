## Decision

- F1, F2 : les numéros de ligne cités (83, 69-73) sont faux dans le fichier ; le test est aux lignes 107 à 122 de
  `tests/Core/Application/Jwt/SignJwtHandlerTest.php`. Le fond des deux constats est vérifié et exact. Ils restent
  des Minor ouverts : rien à corriger dans cette tâche.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/SignJwtHandlerTest.php:83
- Problem: The new test decodes the header with an inline `base64_decode(strtr(...), true)`. The support class already has this helper, `RfcVectors::decode()` (`/home/nicolas/Documents/PHP/oauth-server/tests/Support/Jwt/RfcVectors.php:124-126`), which does the same conversion and throws on bad input. The inline copy duplicates it.
- Proposal: Replace the inline expression with `RfcVectors::decode(explode('.', $jwt)[0])`. The assertion is unchanged.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/SignJwtHandlerTest.php:69-73
- Problem: The parameter `array $kid` (and its `@param` line) holds the extra JWK members passed to `RfcVectors::jwkJson`, either `[]` or `['kid' => …]`. It is not a `kid`, so the name misleads the reader of the test.
- Proposal: Rename it to `$jwkMembers` in the method signature and the `@param` tag. Keep the data provider rows unchanged.

## Verdict
PASS
