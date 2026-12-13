---
status: accepted
---

# Drift — jwt

| # | Spec id | Kind | Spec says | Code does | Evidence |
|---|---|---|---|---|---|
| X1 | SC-01 to SC-36, SC-38 to SC-42 (41 scenarios; SC-37 is unused, spec line 865) | untested | Each scenario has a test that carries its id | No test carries any scenario id. The ids occur only in `doc/specs/jwt/spec.md`. The tests have no ids in their names or comments, so no scenario is traceable to a test. The "Verified by" columns of INV-01 to INV-56 point to the same ids. | /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php:337 (example test with no id); commit 2bd3cf5 |
| X2 | all ids (INV, CON, DEC, SC) | undocumented | Code that implements an id carries that id | No file under `src/` or `tests/` carries an id. Commit 2bd3cf5 removed them from the comments. Code such as the DER conversion that implements INV-54 is therefore untraced. | /home/nicolas/Documents/PHP/oauth-server/src/Core/Domain/Jwt/Der.php:1 |
| X3 | Glossary, term "vecteur" (spec section 2) | contract | The file `tests/Support/Jwt/rfc-vectors.json` is an "existing file, read by the tests" | The diff creates this file as a new file, so it does not exist before this change. | /home/nicolas/Documents/PHP/oauth-server/tests/Support/Jwt/rfc-vectors.json:1 |
| X4 | CON-01, CON-02 (the rule on empty option values) | behaviour | An option given with an empty value counts as given, and its value passes unchanged to the use case. `--leeway` that is not an integer gives `invalid_usage`. | With Symfony `VALUE_OPTIONAL`, an option given without `=value` (for example `--alg` alone, `--iss` alone, `--aud` alone or `--leeway` alone) reads as `null`. The code treats `null` as absent. So `--leeway` alone silently takes 30, and `--alg` alone is treated as not given. Only the `--opt=` form (empty string) follows the spec. | /home/nicolas/Documents/PHP/oauth-server/src/UserInterface/Cli/VerifyJwtConsoleCommand.php:106-109 and :122-124; /home/nicolas/Documents/PHP/oauth-server/src/UserInterface/Cli/SignJwtConsoleCommand.php:46 |
| X5 | INV-55, DEC-22 (log "sur le canal app") | behaviour | `VerifyJwtHandler` writes exactly one `info` log on the channel `app` | The handler receives an unnamed `Psr\Log\LoggerInterface` and names no channel. The integration test attaches its `TestHandler` to `monolog.logger`, not to a logger of channel `app`, so the channel is not checked there. Only the unit test uses `new Logger('app', ...)`. | /home/nicolas/Documents/PHP/oauth-server/src/Core/Application/Jwt/VerifyJwtHandler.php:26 and :36; /home/nicolas/Documents/PHP/oauth-server/tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php:337 |

## Decisions

Tranchées par Nicolas le 13 décembre 2026. X6 à X11 ne viennent pas de l'auditeur : l'éléphant les a ajoutées, à
partir de ce que le build a constaté.

| # | Décision | Traitement |
|---|---|---|
| X1 | Accepter | Voulu : aucun test ne porte d'identifiant de la spec. Le lien scénario ↔ test est tenu par `plan-traceability.md` |
| X2 | Accepter | Voulu : aucun commentaire du code ne cite un identifiant de la spec. La spec ne le demande pas |
| X3 | Corriger la spec | Glossaire, « vecteur » : « Fichier créé par cette feature, lu par les tests » |
| X4 | Corriger la spec | CON-01 (et CON-02, qui y renvoie) : une option donnée sans valeur compte comme absente. DEC-29 |
| X5 | Écartée | Preuve fausse : `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php:352-356` filtre `$record->channel === 'app'` et affirme exactement un enregistrement |
| X6 | Corriger la spec | §4.1 « Objet JSON » : un nom de membre qui commence par U+0000 fait refuser tout le texte. DEC-28. Aucun scénario ne l'épingle |
| X7 | Corriger la spec | DEC-19 : le contrôle de `d` compare les PEM publics, pas les octets `x` et `y` |
| X8 | Corriger la spec | CON-07 : la forme publique est le texte de `json_encode` sans option. DEC-30 |
| X9 | Corriger la spec | SC-14 : deux lignes pour `key_ops` donné comme un objet JSON. DEC-31. Une signature `ES256` nulle est déjà dans SC-25 (« 64 octets nuls ») : rien à ajouter |
| X10 | Accepter | INV-53, « fichier de clé illisible » : le code le traite (`@file_get_contents`), mais aucun test ne l'atteint. Le processus de test est `root` dans le conteneur `php`, et un `chmod` n'arrête pas `root` |
| X11 | Corriger la spec | Les vecteurs sont sous `tests/Support/Jwt/`. DEC-32 |

Aucune décision ne change le code.
