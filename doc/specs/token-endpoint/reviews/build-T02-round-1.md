## Decision
- F1 : exact, laissé ouvert. La tâche demande ces lectures intermédiaires dans un seul test, celui que le SC-31 nomme.
- F2 : exact, le code reste. Une suite de contrat dont une sous-classe lit `T0` la déclare `protected` ; la règle `private` du plan vaut pour les autres classes de test.

## Findings
### F1
- Severity: Minor
- Location: `tests/Core/Domain/Clients/AbstractAuthenticationFailureCounterTestCase.php:38`, `:92`, `:94`
- Problem: The GIVEN blocks call `isBlocked()` and keep the result for THEN. At `:38` the test `it_should_block_a_couple_at_the_tenth_failure` reads the state after nine failures. At `:92` and `:94`, `it_should_open_a_new_window_with_the_first_failure_after_the_end` reads the state twice. These reads are observations, not set-up, so they break the shape rule of `CONTRIBUTING.md:27` (GIVEN sets up, WHEN is one action). The WHEN block at `:40-42` also holds two calls, `recordFailure` then `isBlocked`.
- Proposal: Either state in a comment-free way that these reads are preconditions, or move them into the test's own check order. The plan asks for one test per scenario, so keep the test and accept the reads in GIVEN. If the shape rule must hold strictly, split the nine-failure check into its own test, and give that test a name in the plan.

### F2
- Severity: Minor
- Location: `tests/Core/Domain/Clients/AbstractAuthenticationFailureCounterTestCase.php:14`
- Problem: The constant is `protected const int T0`. The plan's rule says `private const int T0` (`doc/specs/token-endpoint/plan.md:77`), and the sibling `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php:18` uses `private`. The `protected` is needed: `tests/Infrastructure/Persistence/DbalAuthenticationFailureCounterTest.php:21` reads `self::T0` from a subclass, which fails on a private constant. The plan and the code disagree, and the plan is the source the implementer follows.
- Proposal: Keep `protected` in the code. Correct `doc/specs/token-endpoint/plan.md:77` to say that the shared suite declares `protected const int T0`, and keep `private` for a constant that no subclass reads.

## Verdict
PASS
