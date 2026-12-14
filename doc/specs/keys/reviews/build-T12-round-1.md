## Decision

- F1 et F2 : preuves vérifiées. Minor laissés ouverts.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Core/Domain/Keys/ServerKey.php:47-49
- Problem: `removableAt()` adds the retention to `?int $retiredAt` without a guard. Called on a key that is not retired, it returns the retention seconds as an instant, with no error. The docblock states the precondition, but the code does not enforce it. The handler only calls it in the `Retired` arm, so nothing reaches this path today.
- Proposal: Leave the behaviour and the signature as the plan gives them. Optionally, make the precondition visible at the call site, for example by reading `$key->retiredAt` in the `Retired` arm of `ListKeysHandler` and passing it in. Do not add a guard that no test reads.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Core/Application/Keys/ListKeysHandler.php:71-78
- Problem: `$key->state()` is computed twice per key, once as the `match` subject and once for `ListedKey`'s `->value`. The mapping is a dense arrow function, which makes it harder to read than needed.
- Proposal: In the refactor step, compute the state once per key, for example with a private method `listed(ServerKey $key, Delay $announcement, Delay $retention): ListedKey` that stores `$state = $key->state()` and matches on `$state`. The behaviour stays the same and the tests still cover every arm.

## Verdict
PASS
