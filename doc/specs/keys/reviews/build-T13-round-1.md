## Decision

- Les trois constats citent des lignes du fichier de diff. F1 est vérifié dans
  `src/Core/Application/Keys/PruneKeysHandler.php` : le booléen de `remove()` n'est pas lu. Minor laissés ouverts.
- F1 est à montrer à l'utilisateur au contrôle de dérive : une purge qui croise une suppression journalise et rend
  un `kid` qu'elle n'a pas retiré. La proposition demande un double qui rend `false`, donc un double qui ment : la
  correction, si elle est retenue, passe par la spec.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/keys-T13.diff:62-64
- Problem: `PruneKeysHandler::__invoke` ignores the bool that `KeyStoreInterface::remove()` returns. A kid that another process removed first is still logged as `Signing key pruned` and returned in the list. `RemoveKeyHandler` checks the same return value (diff line 125), so the two handlers disagree. No test covers this path.
- Proposal: Write `if (!$this->keys->remove($key->kid)) { continue; }` before the log and the `$pruned[]` append, and add a test whose double returns `false` for a due key.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/keys-T13.diff:233-234 and :558
- Problem: `->publicJwk ?? ''` reads a property of the result of `find()`, which may be `null`. The `?? ''` hides that null behind an empty string. The assertions still fail on a wrong value, so no scenario is lost, but the test reads as if a missing key were a legal case.
- Proposal: Assert the key exists first (`self::assertNotNull(...)`), or read `?->publicJwk` into a variable that the expected text uses directly.

### F3
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/keys-T13.diff:699
- Problem: `private static function handler(InMemoryKeyStore $keys, TestHandler $logs = new TestHandler())` gives every caller a default log handler that most tests never read. Three of the four tests only need a silent logger. The default parameter adds a hidden argument that the test does not need.
- Proposal: Pass a `NullLogger` when no records are checked, or make the log handler a required argument in the one test that reads it.

## Verdict
PASS
