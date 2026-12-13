## Findings
### F1
- Severity: Major
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Core/Domain/Jwt/Key.php:71
- Problem: `operations()` checks `key_ops` with `is_array`, `array_filter` and `array_unique`, but it never checks that the array is a list. `json_decode($json, true)` turns a JSON object into a PHP array too, so `"key_ops": {"a":"sign"}` passes and gives `['a' => 'sign']`. `allows('sign')` then returns true, so `canSign()` is true. CON-05 (spec.md:712) and INV-11 (spec.md:89) require an array, and this input must be `malformed_key`. No test in KeyTest.php covers the object form.
- Proposal: add `|| !array_is_list($operations)` to the malformed condition at Key.php:71. Add a row for `key_ops` given as the object `{"a":"sign"}` to `refusedUsages` in KeyTest.php, with `RefusalReason::MalformedKey` and `#[Group('INV-11')]`.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Core/Domain/Jwt/Json.php:18-24
- Problem: after the guard at lines 18-20 (`instanceof \stdClass`), `json_decode($json, true)` is always an array. The `: null` branch of the ternary at line 24 is therefore unreachable. The plan forbids writing a branch that no test can reach (doc/specs/jwt/plan.md:77).
- Proposal: type the decoded value and return it directly, for example `/** @var array<mixed> $members */ $members = json_decode($json, true); return $members;`. Keep the stdClass guard.

### F3
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/Core/Domain/Jwt/KeyTest.php:143
- Problem: the data provider `permittedUsages` is named `it_should_bind_a_key_whose_declared_usage_is_signature`, but its third row (`oth` is `[]` and `crv` is `"P-384"`) is not a usage. The row comes from the SC-14 table (spec.md:1107), where the `oth` and `crv` members do not restrict an `oct` key. The name misleads a reader.
- Proposal: rename the test to name what it checks, for example `it_should_bind_a_key_whose_other_members_do_not_restrict_it`, and keep the `#[Group('SC-14')]` attribute.

## Verdict
FAIL
