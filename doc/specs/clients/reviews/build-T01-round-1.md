## Findings
### F1
- Severity: Minor
- Location: tests/Infrastructure/Persistence/ClientTableTest.php:28-35
- Problem: The `// WHEN` block runs two `INSERT`s in one array literal, one for the confidential client and one for the public client. CONTRIBUTING.md:27 requires `// WHEN` to hold one action. The plan's test name covers both rows, so the conflict comes from the plan's wording, and the diff follows that wording.
- Proposal: Keep the test name `it_should_accept_a_confidential_client_with_a_secret_hash_and_a_public_client_without_one`, but make it a `#[DataProvider]` with two rows (a `client_secret` row with `hash('sha256', 'x')`, a `none` row with `null`). Each case then runs one insert in `// WHEN` and asserts `assertSame(1, $inserted)` in `// THEN`.

## Verdict
PASS
