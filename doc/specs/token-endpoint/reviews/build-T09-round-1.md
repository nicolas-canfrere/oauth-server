## Decision
Round traité comme un échec par l'éléphant, malgré le PASS du relecteur.
- F1 : retenu, pour `it_should_block_a_couple_at_the_tenth_failure_with_the_common_answer` seulement. La tâche demande que chacune des dix requêtes reçoive la réponse commune. À corriger : garder les dix premières réponses dans le GIVEN, puis vérifier dans le THEN que chacune est la réponse commune (`assertOAuthErrorResponse`) et a les mêmes en-têtes, sans `date`, que la onzième. `it_should_refuse_the_right_secret_of_a_blocked_couple` ne change pas : la tâche n'y demande rien de tel.
- F2 : exact, laissé ouvert. La tâche impose cet enchaînement dans un seul test (SC-30).

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Http/IssueTokenControllerTest.php:803-807 (also :1097-1100 region for `it_should_refuse_the_right_secret_of_a_blocked_couple`, where the ten attempts are never checked)
- Problem: The plan asks for ten requests at `t`, "chacune la réponse commune" (plan.md:980-981). In `it_should_block_a_couple_at_the_tenth_failure_with_the_common_answer`, only the first response is kept, as headers. The nine loop responses (806) and their statuses and bodies are never asserted. A regression that makes one of the first ten attempts succeed or answer differently would go unnoticed until the eleventh request.
- Proposal: Inside the loop, keep each response and assert it with `assertOAuthErrorResponse(400, 'invalid_client', 'Client authentication failed.')`, or compare each one's headers to `$firstHeaders`. Apply the same check to the ten attempts of `it_should_refuse_the_right_secret_of_a_blocked_couple`.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Http/IssueTokenControllerTest.php:952-960
- Problem: The `// WHEN` block of `it_should_neither_log_nor_count_a_refusal_of_reading` holds two kinds of action: eleven refusals, then the read of logs and counters, then a successful request at line 960. The plan's convention is one action per WHEN (plan.md:71-72). The final request is also the check that the refusals did not affect a later authentication, and it is asserted only through `assertCase(12)` in THEN.
- Proposal: Keep the eleven refusals in WHEN and move the success request to its own `// GIVEN`/`// WHEN` pair in a separate test, or accept the two steps and document why in the test name. Either way, assert the success response with its own test, not only through `assertCase(12)`.

## Verdict
PASS
