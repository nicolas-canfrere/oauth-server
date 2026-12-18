## Decision
- F1 : exact sur le fond, laissé ouvert. Le second appel garde `logContext()` sans paramètre de plus, et le contrôle ne lit que la forme du `client_id`.
- F2 : exact sur le fond, laissé ouvert. Le port n'expose pas la suppression des compteurs expirés : elle est propre à l'adaptateur, que T02 teste à part. Le double suit l'étape 3 de T02, et aucun test ne compte après une expiration.

## Findings
### F1
- Severity: Minor
- Location: src/Core/Application/Clients/AuthenticateClientHandler.php:30 and :61
- Problem: `ClientId::isWellFormed($command->clientId)` is computed once into `$wellFormed` (line 30), then computed again inside `logContext()` (line 61). The refactor step of T04 was asked to remove duplication in the listed files, and this one remains.
- Proposal: pass `$wellFormed` to `logContext()` as a parameter, or build the context once per branch, and keep the behaviour unchanged.

### F2
- Severity: Minor
- Location: tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounter.php:36-39
- Problem: `count()` counts every key in `$counters`, including counters whose window has expired. `recordFailure` (lines 25-33) replaces an expired counter only for its own key and never removes the others. The adapter, per DEC-08 and the T02 DELETE, removes all expired counters when a failure is recorded. So the double and the adapter disagree on what "couples qui ont un compteur" means after an expiry. The current tests only assert `count` equal to 0, so they do not catch it, but a later assertion on the double could mislead.
- Proposal: in `recordFailure`, drop every counter whose window is over (`$now >= windowStartedAt + WINDOW`) before writing, as the adapter does, so that `count()` matches the stored rows. Or state in the test that `count()` includes expired counters.

## Verdict
PASS
