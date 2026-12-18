## Findings
### F1
- Severity: Minor
- Location: tests/Core/Application/Clients/ChangeClientSecretHandlerTest.php:81
- Problem: The test `it_should_change_the_secret_of_a_disabled_client_and_leave_it_disabled` runs the action `EnableClientHandler` inside its `// THEN` block, after the `// WHEN` block. The repository convention is one action per `// WHEN`, with `// THEN` holding only assertions. The plan's SC-07 wording ("après réactivation") does not require this placement, so the reactivation belongs in `// GIVEN` (before the change) or in a separate test, and the `// WHEN` stays the only action. This does not change what gets built.
- Proposal: Move the `EnableClientHandler` call out of `// THEN`. Either run it before the `ChangeClientSecretCommand` in a `// GIVEN` block, which changes the order, or split the post-reactivation check into its own test whose `// GIVEN` registers, disables, changes and reactivates. Keep the `// WHEN` to the single `ChangeClientSecretCommand`.

## Verdict
PASS
