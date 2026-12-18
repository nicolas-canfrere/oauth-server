## Decision
- F1 : exact, laissé ouvert. C'est le F2 du round 1.
- F2 : écarté. La proposition remet le défaut du round 1 : `{P}` encodé en base64 ne se remplace plus par `strtr`.
- F3 : écarté. L'attribut vient de la décision E1 du round 1 : le corps porte le `client_secret`, et dans le dépôt un paramètre qui reçoit un secret porte `#[\SensitiveParameter]`.
- F4 : exact, laissé ouvert. Le paramètre porte l'attribut depuis le round 1.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Http/IssueTokenControllerTest.php:463 and :485-489
- Problem: `it_should_refuse_a_double_or_incomplete_presentation` uses `0` as a sentinel for the row "the same client_id after decoding". The THEN block branches on `$case === 0` to pick a different assertion. One row of the provider therefore runs a different assertion path from the other three, and the sentinel is not a case number of the CON-01 table.
- Proposal: Move the expected response of that row out of the branch. Either give the row its own test with the common-answer assertion, as the plan's SC-19 table allows, or drop the `0` and have the provider carry the expected status, error and description. The THEN block then becomes a single assertion.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Http/IssueTokenControllerTest.php:430, :438-442
- Problem: `unreadableBasicHeaders` yields a `static fn(string $public)` closure for one row, so the test method takes `string|\Closure`. The other providers in the same diff (`doubleOrIncompletePresentations` at :461-464 and :482, `twoDefects`) use `{P}` and `{C}` placeholders resolved with `strtr` in GIVEN. The closure is the only place where the data depends on runtime state, and it breaks the file's pattern.
- Proposal: Write the row as `'Basic ' . base64_encode('{P}:')`, and resolve `{P}` in the test with `strtr`, as at :482. Make the parameter a plain `string`.

### F3
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/UserInterface/Http/TokenRequestResolver.php:98
- Problem: `readBody` gains `#[\SensitiveParameter]` on `$body`. No step of T08 asks for it, and the file's other body-reading code is unchanged. This is a change outside the task's steps, although it does not alter behaviour.
- Proposal: Remove the attribute from `readBody`, or record in the plan why the raw body must be marked. Keep it out of T08 otherwise.

### F4
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/UserInterface/Http/TokenRequestResolver.php:50, :58
- Problem: `readBasicCredentials` receives the body's `client_secret` (`?string $bodyClientSecret`) only to test whether it is present, at :58. Passing the secret value into a helper for a null check spreads a sensitive value further than needed.
- Proposal: Pass a `bool $bodyHasSecret` computed in `resolve` at :29-30, and test it at :58. The behaviour and the case order stay the same.

## Verdict
PASS
