## Decision
Round traité comme un échec par l'éléphant, malgré le PASS du relecteur.
- F1 : retenu, reclassé en Major. Une ligne du SC-18 n'est pas testée. À corriger : remplacer `{P}` par le `client_id` du client public avant l'encodage en base64, sans changer les autres lignes ni le nom du test.
- F2 : exact, laissé ouvert. Ne pas toucher à ces deux tests.
- E1, constat de l'éléphant, à corriger dans `src/UserInterface/Http/TokenRequestResolver.php` : dans le dépôt, un paramètre qui reçoit un secret porte `#[\SensitiveParameter]` (`src/Core/Domain/Clients/ClientSecret.php:16` et `:21`, `src/Core/Application/Clients/AuthenticateClientHandler.php:71`). L'ajouter à `$header` et `$bodyClientSecret` de `readBasicCredentials`, à `$encoded` de `decodeBasicCredentials` et à `$body` de `readBody`. Aucun test nouveau, aucun commentaire.

## Findings

### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Http/IssueTokenControllerTest.php:430 and :446
- Problem: The row `'empty password of a public client'` is built as `'Basic ' . base64_encode('{P}:')`. The placeholder `{P}` is replaced by `strtr` at line 446 after the header is already base64-encoded, so the placeholder is never replaced. The header decodes to the literal identifier `{P}` with an empty password, and no public client is involved. The test passes, but it does not check the SC-18 row `Basic base64(<P>:)` or the DEC-19 claim that an empty password is unreadable even for a public client. A regression that accepted an empty password for a real public client would not be caught.
- Proposal: Substitute the public client's id before encoding. For example, the provider yields the raw credentials (`'{P}:'`) and the test builds `'Basic ' . base64_encode(strtr($credentials, ['{P}' => $public]))`. Keep the raw-header rows (`Basic %%%`, `Basic`, the two glued headers) as they are, with their own marker or flag.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Http/IssueTokenControllerTest.php:455-461, :471-475, :481-485 and :553-560, :570-574
- Problem: Two data-driven tests use sentinel values in place of their data. `doubleOrIncompletePresentations` uses the keywords `'basic'`, `'plus'` and `'none'` to pick the header, and `0` as the case number to mean "common 401 answer". `twoDefects` uses `'basic'` and `''` for the same purpose. A reader has to decode these to see which scenario runs, and the `$case === 0` branch is a second assertion path inside one test.
- Proposal: Yield the header value and the expected response directly, in the same way as `unreadableBasicHeaders`. Pass the expected status, error and description, or move the `'plus'` row (the common answer) into its own `#[Test]` method, so that every row asserts through `assertCase` or a single `assertOAuthErrorResponse` call.

## Verdict
PASS
