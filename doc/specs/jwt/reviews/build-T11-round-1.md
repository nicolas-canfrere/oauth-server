## Findings
### F1
- Severity: Major
- Location: `src/Core/Domain/Jwt/Der.php:47-48` (reached from `rawToEcdsaSignature` at `Der.php:31-34`)
- Problem: `integer()` reads `$content[0]` after `ltrim`. When the 32-byte R or S is all zero bytes, `$content` is `""` and `\ord($content[0])` reads an out-of-range string offset, which emits a PHP warning. `rawToEcdsaSignature` is fed the attacker-controlled 64-byte signature of a token (plan T15, `plan.md:838`), so a forged `ES256` token with R or S = 0 turns into a warning. Under the Symfony error handler that warning becomes an exception, not the `invalid_signature` refusal that INV-27 and INV-28 require. The plan's note at `plan.md:839-840` says this case gives "sans avertissement PHP", which the current code does not guarantee. DerTest (`tests/Core/Domain/Jwt/DerTest.php:85-103`) has no case with an all-zero integer, so nothing catches it. I did not run this; the warning comes from reading the PHP source.
- Proposal: in `integer()`, read the first byte without a warning, for example `\ord($content[0] ?? "\x00") >= 0x80`, so the function stays branch-free and the coverage gate is not affected. Add a DerTest case for a 64-byte raw signature whose R is all zero bytes, asserting that the conversion does not warn and returns a DER that `openssl_verify` rejects. Keep the note in `plan.md:839-840` true for T15 by tying it to this test.

## Verdict
FAIL
