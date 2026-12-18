## Decision
- F1 : exact, laissé ouvert. La méthode tient en une trentaine de lignes et suit l'ordre des étapes 3.2 à 3.7 de la tâche.
- F2 : exact, laissé ouvert, sauf les numéros : les deux lignes reçoivent les cas 11 et 9, pas 9 et 10. Le SC-23 ne demande que `error`, et le corps entier de ces deux cas est vérifié par les tests du SC-04 et du SC-06.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/UserInterface/Http/TokenRequestResolver.php:59-83
- Problem: `readBody` parses the pairs, refuses repeated known names, refuses invalid UTF-8 values, and drops empty values, all in one method whose name says only "read body". The CON-02 order (repetition, then UTF-8, then empty values as absent) is encoded only by the statement order inside it. The behaviour is correct, but a reader cannot see the steps of the plan (T06 step 3.5 to 3.7) in the names.
- Proposal: During the refactor step, split the method into a parser that returns the known pairs with repetitions refused, and a separate private check for UTF-8 values. Keep the order and the behaviour, and name each part after its step.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Http/IssueTokenControllerTest.php:431
- Problem: `it_should_never_tell_an_unidentified_client_that_the_grant_is_unsupported` checks only that the body contains `"error":"<code>"`. It does not check the full body or `error_description`, unlike the other tests of the task (`assertCase`). A wrong description for these two refusals would pass.
- Proposal: Assert the status and the full body of both rows with `assertOAuthErrorResponse`, using the descriptions of the CON-01 cases 9 and 10. SC-23 asks only for `error`, so this strengthens the test without changing the scope.

## Verdict
PASS
