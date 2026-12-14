## Decision

- F1 : écarté, le verdict devient PASS. Le constat lit INV-54 sans CON-03. `spec.md:581-582` dit : « `--jwks` et
  `--server-key` suivent `jwt` DEC-29 : `--jwks` est déclarée avec une valeur facultative, et donnée sans valeur elle
  compte comme absente. » `jwt` DEC-29 (`doc/specs/jwt/spec.md:568`) pose la même règle pour toute option. Donc
  `--key=<fichier> --jwks` est l'usage « `--key` seule », valide, et `--jwks=<fichier> --alg` est l'usage « `--jwks`
  sans `--alg` », valide. Le code fait ce que la spec décide. Rien à corriger.

## Findings
### F1
- Severity: Major
- Location: `src/UserInterface/Cli/VerifyJwtConsoleCommand.php:101-105` and `:137`
- Problem: `option()` (`:155-160`) maps a bare option (`--jwks`, `--key`, `--alg` given without a value) to `null`, so the command treats it as absent. The command then accepts usages that INV-54 and CON-03 refuse. `app:jwt:verify --key=<file> --jwks` (bare `--jwks`) takes the `keyQuery` branch and succeeds, ignoring `--jwks`. `app:jwt:verify --jwks=<file> --key` (bare `--key`) passes the `option('key') !== null` check at `:137` and succeeds. `app:jwt:verify --jwks=<file> --alg` (bare `--alg`) passes the `option('alg') !== null` check at `:137` and succeeds. INV-54 requires exactly one of `--key` and `--jwks`, and a refusal for `--alg` with `--jwks`. The test at `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php:265-268` (`key set without a value`) only passes because no `--key` is given, so it does not catch this.
- Proposal: test presence with `$input->getOption($name) !== null` (or `!== false` for these options) instead of `option()`. Use it for `--jwks` at `:101`, and for `--key` and `--alg` at `:137`. Add invalid-usage rows to `invalidUsages`: `['--key' => self::KEY_FILE, '--jwks' => null, '--typ' => 'JWT', '--no-iss' => true, '--no-aud' => true, 'token' => 'a.b.c']`, the same with `'--key' => null` and `'--jwks' => self::KEY_SET_FILE`, and `--jwks` with `'--alg' => null`.

## Verdict
FAIL
