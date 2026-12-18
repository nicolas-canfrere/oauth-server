## Decision
- F1 : exact, laissé ouvert, sans effet.
- F2 : exact, laissé ouvert. Les contrôles tournent pour chaque requête ; seule leur place dans le test change.
- F3 : exact, laissé ouvert. Une aide partagée demande un fichier hors de « Files to touch ».
- F4 : écarté. La tâche liste le SC-04 par le corps et le SC-05 par Basic, donc les deux formes, et le SC-06 et le SC-23 comme deux requêtes.

## Findings

### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Http/IssueTokenControllerTest.php:903
- Problem: `it_should_never_count_a_client_id_that_is_not_well_formed` clears the logs once in its GIVEN block (line 903), then clears them again at the start of each loop iteration (line 909). The clear on line 903 does nothing.
- Proposal: Delete the clear on line 903. The loop's clear already gives each request an empty log.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/PresentedSecretsTest.php:144-153
- Problem: The helper `send()` runs its assertions (`assertIsArray`, `assertIsString`, and the `assertStringNotContainsString` loop) during each request. Since `send()` is called in the WHEN block of `it_should_never_let_a_presented_secret_out` (lines 64-88), the response-shape checks run under WHEN, not THEN. This breaks the GIVEN/WHEN(one action)/THEN convention of the plan's Test strategy. The THEN block (line 90) then holds only the leak checks.
- Proposal: Have `send()` only perform the requests and store the responses and the values received. Move the error-shape and no-echo checks into the THEN block, looping over the stored responses.

### F3
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/PresentedSecretsTest.php:156-214, and /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Http/IssueTokenControllerTest.php:1025-1110
- Problem: Seven helpers (`start`, `confidential`, `publicClient`, `runCommand`, `valueOf`, `basic`, `fresh`) are copied between the two HTTP test classes. Removing the copy inside `PresentedSecretsTest.php` alone is not possible within the listed files. Moving them to a shared trait needs a new file, and the plan's "Files to touch" does not list one.
- Proposal: Keep the duplication and note it in the plan, or add a shared support file to "Files to touch" through a plan change before the refactor step.

### F4
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/PresentedSecretsTest.php:67-71 and :84
- Problem: The SC-04 and SC-05 rows of the plan's table name the body and the Basic header respectively. The loop at lines 67-70 sends both forms for each identity. Lines 71 and 84 send the same request twice (`client_id=<C>&client_secret=<neuf>` without `grant_type`, the SC-06 and SC-23 rows). These are extra requests with no added leak coverage.
- Proposal: Send only the form that each row names, or state in a comment-free way in the plan that both forms are intended. Keep one of the two identical requests, or keep both if the plan's rows are meant to be sent as separate requests.

## Verdict

PASS
