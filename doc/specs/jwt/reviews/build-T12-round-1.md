## Findings
### F1
- Severity: Blocker
- Location: `src/Core/Domain/Jwt/Key.php:52` (canVerify and canSign now true for EC keys), `src/Core/Domain/Jwt/Key.php:63-69` (sign), `src/Core/Domain/Jwt/Key.php:72-79` (verify), `src/Core/Domain/Jwt/Jws.php:34`
- Problem: T12 makes `fromEcJwk` return a key with `ES256`, so `canVerify()` is true for every EC key, and `canSign()` is true for every EC private key. `sign()` and `verify()` were not changed, and they still call `hmac()`, which is `hash_hmac('sha256', …, $this->secret)` with `$this->secret === ''` for EC keys. Two consequences follow:
  - `Jws::verify` (Jws.php:34) runs `$key->verify()` on an EC public key. A token with `alg: "ES256"` and a signature equal to HMAC-SHA256 keyed with the empty string passes the `alg` check and then passes `hash_equals`. Anyone can forge that token, so every EC public key accepts forged tokens. This breaks INV-26 and INV-27 (a token must be verified with a real signature for the key's algorithm).
  - `Jws::sign` (Jws.php:16) with a private EC key returns an HMAC keyed with the empty string, so `SignJwtHandler` returns a JWT that no EC public key can verify. This breaks INV-41 and the "Signer un JWT" invariant.
  The plan says `sign` and `verify` for `ES256` come with T15, and the new tests in the diff (`keysFacingANoneToken`, `public EC key` in SignJwtHandlerTest) only cover refusals before the signature step. No test in the diff reaches `sign` or `verify` with an EC key.
- Proposal: until T15, make `sign()` and `verify()` refuse every non-`oct` key before `hmac()`. For example, add a guard `if ($this->secret === '')` or `if ($this->algorithm !== Algorithm::HS256)` that throws `RefusalException(RefusalReason::InvalidKey, …)` (or another motif from CON-04 that the spec allows). Add a test in `tests/Core/Domain/Jwt/KeyTest.php`: the `rfc7515-a3` JWK loaded with `ES256` (private and public), then `verify()` on the HMAC-empty-key signature of a JWS and `sign()`, must not return a valid HMAC. The guard is a refusal, not an ES256 implementation, so it does not conflict with the plan's "no ES256 branch" rule at line 713 of the plan.

## Verdict
FAIL
