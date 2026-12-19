## Decision

Échec décidé par l'éléphant, malgré le PASS du relecteur : la ligne 8 du SC-18 n'est pas jouée, donc le « Done when » de
la tâche n'est pas tenu.

- F1 : la preuve est exacte, mais pas la cause. La spec place `%FF` dans le mot de passe encodé (`base64(abc:%FF)`) ; le
  test l'ajoute après le base64. La requête est refusée parce que son base64 est invalide, pas parce que le mot de passe
  n'est pas de l'UTF-8. Le texte de T10 était ambigu. À faire : encoder `abc:<neuf>%FF`, par
  `self::basic('abc', self::fresh() . '%FF')`. `send` interdit alors `<neuf>%FF` et sa forme décodée, sans autre
  changement. Ne pas suivre la proposition, qui masquerait l'erreur.
- F2 : exact. À corriger en même temps : une aide pour les cinq boucles de onze requêtes.
- F3 : exact, sans effet. À corriger en même temps.

## Findings
### F1
- Severity: Minor
- Location: tests/UserInterface/PresentedSecretsTest.php:118 and :177-183
- Problem: The plan says each encoded Basic value's password is a secret. `send()` adds the password only when `base64_decode($encoded, true)` succeeds and contains `:` (lines 177-183). On the SC-18 line 8 row (line 118), the header is `base64(abc:<neuf>)` followed by `%FF`. Strict decoding fails on `%`, so `<neuf>` is never forbidden and only the encoded header value is checked. A plain-text leak of that secret on this row would pass the test.
- Proposal: Before decoding in `send()`, cut the encoded value at its first character outside the base64 alphabet, for example `$encoded = preg_replace('/[^A-Za-z0-9+\/=].*/', '', $encoded)`, and then apply the same decode and `:` split. The `%FF` row then yields `<neuf>` as a forbidden value.

### F2
- Severity: Minor
- Location: tests/UserInterface/PresentedSecretsTest.php:120-138
- Problem: Four consecutive `for ($attempt = 0; $attempt < 11; ++$attempt)` loops repeat the same shape, differing only in the request sent. This is the duplication the task's refactor step (step 4) asks to remove, and the diff still has it.
- Proposal: Add a private helper such as `sendTimes(int $times, string $body, array $server = []): void` that calls `$this->send()` in a loop, and use it for the four blocks. Behaviour stays the same.

### F3
- Severity: Minor
- Location: tests/UserInterface/PresentedSecretsTest.php:93
- Problem: The plan says the new requests are added "dans cet ordre", and it lists the SC-17 line 3 request (tab-separated Basic) first. In the file, that request comes after the SC-19 line 2 and line 3 requests (lines 91-92). The order differs from the plan but changes no assertion.
- Proposal: Move the line 93 request above the line 91 request, so the order follows the plan.

## Verdict
PASS
