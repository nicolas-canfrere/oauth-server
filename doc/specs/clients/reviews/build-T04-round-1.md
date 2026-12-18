## Decision
- F1 : à corriger. Garder une seule fois le commentaire sur PostgreSQL, sur la garde de `find`, et supprimer sa copie dans `change`. La garde de `change` reste. Aucun nouveau helper, aucun nouveau commentaire.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/src/Infrastructure/Persistence/DbalClientStore.php:81
- Problem: The comment "PostgreSQL rejects a text parameter that is not valid UTF-8..." is repeated verbatim from `find` (line 45), and the same `ClientId::isWellFormed` guard is repeated with it. The comment is allowed by AGENTS.md:59 (behaviour forced by the platform), but the duplicate is the "duplication" that the refactor step of T04 must remove, and it is what the plan's comment check (`git diff origin/main -- src migrations`) would count twice.
- Proposal: Keep one statement of the reason, on the guard in `find` (line 45), and delete the comment on line 81. Or extract the guard into one private helper that both methods call. Behaviour stays the same and the tests of the abstract suite still cover both paths.

## Verdict
PASS
