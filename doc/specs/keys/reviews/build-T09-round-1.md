## Decision

- Les cinq constats citent des lignes du fichier de diff, pas du code. Vérifiés dans
  `src/Core/Application/Keys/ActivateKeyHandler.php` et `tests/Core/Application/Keys/ActivateKeyHandlerTest.php` :
  exacts sur le fond. Minor laissés ouverts.
- F4 : la proposition est incomplète. Sans `$key === null ||`, PHPStan refuse `$key->activableAt()` sur une clé
  peut-être nulle ; l'opérande est là pour le type.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/keys-T09.diff:717
- Problem: The scenario SC-27 "une activation qui retire une clé" says K2 is announced "depuis plus que le délai d'annonce". The test `it_should_log_the_activated_key_and_the_retired_key` sleeps exactly `self::DAY`, so K2 is at the boundary, not past it. The row `'not forced, after the delay'` (diff:680) has the same boundary gap, where the scenario says "après le délai". The test still passes, but its precondition does not match the scenario.
- Proposal: Sleep `self::DAY + 1` before activating K2 in `it_should_log_the_activated_key_and_the_retired_key`, and use `self::DAY + 1` for the `'not forced, after the delay'` row of `activationsOfAFirstKey`.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/keys-T09.diff:70
- Problem: The docblock says "The announcement delay is checked first, before any read." The code reads the key with `find()` (diff:87) before the delay refusal (diff:88). Only the configuration check (`announcement()`, diff:85) comes before any read.
- Proposal: Reword to "The announcement delay setting is checked first, before any read."

### F3
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/keys-T09.diff:91 and :101
- Problem: `$key->activableAt($announcement)` is computed twice, once in the refusal message and once for the log level. The same value is also used in `isTooEarly` (diff:126). This is needless duplication in the listed file.
- Proposal: Compute `$activableAt` once after `find()` and reuse it in the refusal message and the log level.

### F4
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/keys-T09.diff:96 and :129-134
- Problem: The condition `$key === null || $result->outcome !== Activated` is redundant. When the key is absent, both stores return `NotFound`, so the outcome check alone gives `key_not_found`. The `$key === null` operand adds a path that the stores never produce. In `refusal()`, every outcome other than `NotFound` maps to `key_not_announced`, including `Activated`, which would be misreported if the operand were ever true.
- Proposal: Drop `$key === null ||` from the condition at diff:96 and keep the outcome-based mapping in `refusal()`, which then reads `NotFound` and `NotAnnounced` explicitly.

### F5
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/keys-T09.diff:543
- Problem: The data provider `keysThatAreNotAnnounced` yields the same `active` and `retired` rows as the provider `keysThatAreAbsentOrNotAnnounced` (diff:650-656), which adds `unknown`. Two near-identical providers duplicate test data within the same file, and the refactor step of the task can remove one.
- Proposal: Keep a single provider for the state-before-delay test, or derive the `active` and `retired` rows from the other provider, and keep the test names of the plan.

## Verdict
PASS
