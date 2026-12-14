## Findings
### F1
- Severity: Minor
- Location: tests/Core/Domain/Jwt/KeyTest.php:619
- Problem: The WHEN block of `it_should_compute_the_same_thumbprint_whatever_the_other_members_of_the_jwk` runs two actions, one per key, which breaks the repository rule of a single action per WHEN block (CONTRIBUTING.md:27). The assertion then compares two values held in an array.
- Proposal: Keep one action per block. For example, put `$key->thumbprint()` in the WHEN block as `$thumbprint`, and compare it in THEN with `$sameKey->thumbprint()`, or move the second call into the THEN assertion. Keep the test name and the data provider.

### F2
- Severity: Minor
- Location: src/Core/Domain/Jwt/Key.php:89
- Problem: The refusal for a key without public form is written twice. `publicJwk()` refuses an empty `publicMembers` at Key.php:67-68 with `NoPublicForm`, and `thumbprint()` refuses the `oct` type in its `default` arm with a different message. This is duplicated logic that the refactor step of T02 can remove in the listed file.
- Proposal: In `thumbprint()`, refuse first with the same check as `publicJwk()`, for example a private helper that throws `NoPublicForm` when `$this->publicMembers === []`, and keep the `match` for the hashed text only. Use one message for both refusals. The behaviour and the tests of SC-04 do not change.

## Verdict
PASS
