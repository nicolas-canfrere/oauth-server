## Findings
### F1
- Severity: Major
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Core/Domain/Jwt/Key.php:111, :63-80, :216
- Problem: `fromEcJwk` builds an `ES256` key with `$secret` left at `''`. `sign()` and `verify()` still go through `hmac()`, which is `hash_hmac('sha256', …, '')`. So a public EC key (`canVerify()` true, no `key_ops`) accepts a token with `"alg":"ES256"` and signature `HMAC-SHA256('', signingInput)`. That token passes the `alg` check at `Jws` (the key's algorithm is ES256) and then `hash_equals` at Key.php:79. Anyone can forge it without any key material. `VerifyJwtHandler` already exists at T05, so this path is reachable from committed code. The plan (T12, "État transitoire accepté") allows this state and forbids a guard, so the implementer cannot fix it inside T12 as the plan is written.
- Proposal: make `sign()` and `verify()` refuse any non-`oct` key until T15 (for example with a `RefusalException` on `RefusalReason::KeyAlgorithmMismatch` or `InvalidKey`), and add a test that a forged `ES256` token with the empty-HMAC signature is refused. Because this changes what the plan says, the plan must be amended through the spec-first route first, or T12 must drop the "no guard" rule.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/Core/Application/Jwt/VerifyJwtHandlerTest.php:217 (new row) against :192-193 (existing row)
- Problem: the new data provider `keysFacingANoneToken` has an `'oct key'` row that uses the same token (`b64({"alg":"none","typ":"JWT"}).b64({"iss":"joe"}).`), the same key (`keyHs()`) and the same expected reason as the existing row `'alg none with an empty signature'`, which T06 already tests. The `oct` case runs twice.
- Proposal: remove the `'oct key'` row from `keysFacingANoneToken`, or drop the new provider and add only the EC row to the existing `tokensWithAnotherAlgorithm` provider.

### F3
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Core/Domain/Jwt/Key.php:117-124
- Problem: DEC-19 (spec.md:464-465) says the private scalar is checked by comparing `x` and `y` with those that `openssl_pkey_get_details` returns for the key built from `d` alone. The diff compares the PEM public keys instead. The PEM is a deterministic encoding of the same point, so the behaviour is the same. The plan (T12) asks for the PEM, but the spec text still names `x` and `y`, so the two documents disagree.
- Proposal: amend the wording of DEC-19 through the spec-first route to say "compare the public point (the PEM of the public key)", or keep the code and record the divergence in the spec.

Not reported: 0 findings, none more severe than the last one above.

## Verdict
FAIL
