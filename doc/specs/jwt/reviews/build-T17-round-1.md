## Findings
### F1
- Severity: Major
- Location: `/home/nicolas/Documents/PHP/oauth-server/src/UserInterface/Cli/SignJwtConsoleCommand.php:37-39`
- Problem: `--key`, `--alg` and `--typ` are declared `InputOption::VALUE_REQUIRED`, as the plan's step 2 asks (`plan.md:952-953`). With `ArgvInput`, a bare `--typ` (or `--key`, `--alg`) with no value makes Symfony throw `RuntimeException` ("The "--typ" option requires a value.") before `execute()` runs. The command then writes that text to stderr with no `invalid_usage:` prefix. That breaks INV-53, which says an invocation without a mandatory option must refuse with `invalid_usage`, and INV-52, which says the stderr line must start with the reason. No test covers this input: the `invalidUsages` provider in `/home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/SignJwtConsoleCommandTest.php:186-193` only uses absent options or `--key=`. The `null` check at `SignJwtConsoleCommand.php:51-57` would already refuse the value if Symfony let it through.
- Proposal: declare `key`, `alg` and `typ` as `InputOption::VALUE_OPTIONAL`. A bare option then reads `null`, and the existing `invalid_usage` check refuses it (for `--alg`, the handler's `algorithm_required` applies, which keeps the prefix). Change plan step 2 to match, and add a case to `invalidUsages` that passes `'--typ' => null` to `execute()`, asserting code 1 and an `invalid_usage:` prefix.

## Verdict
FAIL
