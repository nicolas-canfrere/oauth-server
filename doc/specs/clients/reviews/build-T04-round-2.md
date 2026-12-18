## Decision
- F1 : écarté, la preuve est mal lue. Le fichier portait deux copies du commentaire : le diff retire celle de `change`, et la ligne 45 garde celle de `find`. Le diff et l'arbre de travail concordent.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/.git/spec-flow/clients-T04.diff:8 (the removed line), and /home/nicolas/Documents/PHP/oauth-server/src/Infrastructure/Persistence/DbalClientStore.php:45, which still holds the comment
- Problem: The diff deletes the comment `// PostgreSQL rejects a text parameter that is not valid UTF-8 with an error instead of matching no row.`. T04 does not ask for this. The comment states platform behaviour, which `AGENTS.md:59` permits, and the spec relies on the same fact (spec.md:181, :668). The plan's Definition of Done line 172 was just changed in commit 785765d to allow such comments, so removing this one goes against that change. The removal also takes away the only stated reason for the `isWellFormed` guard at `DbalClientStore.php:46`. The diff and the file on disk also disagree: the diff shows the line removed, but line 45 of the working tree still has it, so it is unclear which state is under review.
- Proposal: Restore the comment above `if (!ClientId::isWellFormed($clientId))` in `find`, or drop the removal from the change set. Then confirm that the diff and the working tree match.

## Verdict
PASS
