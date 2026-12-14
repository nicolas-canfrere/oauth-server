## Decision

- F1 : vérifié dans `src/UserInterface/Cli/SignJwtConsoleCommand.php` (`serverKeyCommand`). Minor laissé ouvert :
  la spec ne tranche pas `--server-key --alg=` donné vide. À montrer à l'utilisateur au contrôle de dérive.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/keys-T15.diff:120 (`serverKeyCommand`, `is_string($algorithm)`), and /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/SignJwtConsoleCommandTest.php:150 (the `empty key` row, which has no equivalent for `--alg`)
- Problem: `--server-key --alg=` (empty value) passes `''` to `SignJwtWithServerKeyHandler`, which returns `no_active_key` instead of `invalid_usage`. The repository convention for an empty required option is `invalid_usage` (`empty key` row, line 150). The spec does not decide this case: INV-53 covers empty arguments only for CON-01 commands, and CON-02 says only that `--alg` is "alors obligatoire". No test covers it, so the behaviour is not pinned.
- Proposal: decide the case in the spec first if the behaviour matters. If `invalid_usage` is intended, treat an empty `--alg` as absent in `serverKeyCommand`, and add a `--server-key --alg= --typ=JWT claims` row to `invalidUsages`.

## Verdict
PASS
