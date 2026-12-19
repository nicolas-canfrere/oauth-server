## Decision

- F1 : exact, laissé ouvert. Un nom de variable de test, sans effet.
- F2 : exact, laissé ouvert. Une passe de trop dans une aide de test, même résultat.

## Findings
### F1
- Severity: Minor
- Location: tests/UserInterface/PresentedSecretsTest.php:56
- Problem: `['id' => $other] = $this->confidential();` names the fourth confidential client (C4 in the plan) `$other`. The other clients are named by role (`$disabled`, `$rotated`, `$disabledPublic`, `$public`). The same vagueness carries to `$otherSecret` (line 124) and to its use at line 128. A reader cannot tell from the name what the client is for.
- Proposal: Rename `$other` to a role name such as `$otherConfidential`, and keep `$otherSecret` for the secret that no client holds, or rename it to `$strangerSecret`. This is a naming change only, in the file the task lists.

### F2
- Severity: Minor
- Location: tests/UserInterface/PresentedSecretsTest.php:185-191
- Problem: The forbidden-value collection in `send` adds empty values and then removes them in a second pass (`array_values(array_filter(...))` at line 191). The step 4 refactor, which asks to remove duplication, can drop that pass by skipping empty forms when they are added. The result is the same and the helper is shorter.
- Proposal: In the loop at lines 185-190, add each of `$form` and `base64_encode($form)` only when it is not `''`, then delete the `array_filter` line. Keep the rule that no forbidden value is empty, and run `make test R=tests/UserInterface/PresentedSecretsTest.php` again.

## Verdict
PASS
