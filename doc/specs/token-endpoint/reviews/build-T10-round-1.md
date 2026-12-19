## Decision

- F1 : retenu, et élargi. Les preuves sont exactes. La tâche est corrigée dans le plan : elle liste toutes les lignes des
  SC-01 à SC-24 qui présentent un secret et que le test ne joue pas, et pas seulement celles que le constat cite. Suivre le
  tableau de la tâche T10 du plan, pas la proposition.
- F2 : retenu. L'étape d'essai dit maintenant que la modification de `src/` est temporaire.
- F3 : retenu. La tâche a une étape de refactor.

## Findings
### F1
- Severity: Major
- Location: doc/specs/token-endpoint/plan.md:1082-1092 (T10 table), with tests/UserInterface/PresentedSecretsTest.php:79 and :82-87
- Problem: T10 claims that SC-29 is complete after its three requests, but SC-29 still applies to rows that present a secret and are not played. Spec SC-17 (`spec.md:1218-1228`) sends `client_secret=<s>` in the body for all four rows. The header `Basicxyz` (row 2) and the empty `Authorization` value (row 4) are not in the test. Only Bearer (row 1, PresentedSecretsTest.php:79) and tab-Basic (row 3, added by T10) are. SC-12 (`spec.md:1142-1152`) also sends `client_id=<C>&client_secret=<s>` in every row, and only the `application/json` row is played (PresentedSecretsTest.php:75). The five other content types are missing. An implementer who follows T10 builds an SC-29 check that passes while these scenario rows never reach the leak check.
- Proposal: Add to T10 the missing rows: `Authorization: Basicxyz` and `Authorization: ` (empty) with a body that carries a fresh secret; SC-12 rows 2 to 6 with `CONTENT_TYPE` set as in the spec and a body with a fresh secret. Alternatively, record in the table of "Implements" and in the plan that SC-29 is only partly played and why. Cite SC-12 and SC-17 in "Implements".

### F2
- Severity: Minor
- Location: doc/specs/token-endpoint/plan.md:1083 and :1100-1101
- Problem: The task says "Cette tâche n'écrit aucun code de `src/`" and its Done-when says `git diff --stat -- src` shows nothing. Step 2 nevertheless asks the implementer to edit `src/` (the `The authentication scheme is not supported.` message) for a mutation check. The text reverts it, but the instructions contradict each other.
- Proposal: Say in step 2 that this is a temporary edit allowed for the check, reverted before the commit, and keep the Done-when line as "no change left in `src/`".

### F3
- Severity: Minor
- Location: doc/specs/token-endpoint/plan.md:1096-1103 (Steps of T10)
- Problem: The steps end with `make ci`. The plan standard (Self-contained tasks) requires that the last step be a refactor in the listed files, with the tests run again. Every other task (T01 to T09) has one; T10 does not.
- Proposal: Add a last step "Refactor the code of this task in the listed files: remove duplication, clarify names. Keep the behaviour. Run `make ci`. Expected: pass."

## Verdict
FAIL
