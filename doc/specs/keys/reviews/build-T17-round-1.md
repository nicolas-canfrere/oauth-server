## Decision

- F1 : porte sur le plan, pas sur le diff. Laissé ouvert : T17 n'implémente aucun invariant, elle pose des renvois,
  et DEC-17 est la décision qui les demande.
- F2 : la phrase « ne retire aucun mot » était une correction de l'éléphant, écrite pendant cette relecture et
  fausse. Le « Done when » dit maintenant que seules les deux lignes de tableau d'INV-14 et d'INV-16 sont réécrites,
  avec leur texte d'origine entier. Vérifié : `git diff origin/main -- doc/specs/jwt/spec.md` retire 2 lignes.

## Findings
### F1
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/doc/specs/keys/plan.md:927
- Problem: T17 lists `Implements: DEC-17` only. DEC-17 is `ADR: none` (/home/nicolas/Documents/PHP/oauth-server/doc/specs/keys/spec.md:418), so the task traces to no INV, SC or CON, which the plan standard's "No extra scope" and "Traceability" requirements need. The diff does implement the ten `jwt` mentions, which map to INV-05, INV-10, DEC-05, DEC-09, DEC-10, CON-02, CON-03, CON-05, CON-07, SC-05 and SC-08 (keys spec lines 233-238).
- Proposal: Add those keys-spec ids to `Implements` next to DEC-17, for example `INV-05, INV-10, CON-02, CON-03, CON-05, CON-07, SC-05, SC-08, DEC-05, DEC-09, DEC-10, DEC-17`.

### F2
- Severity: Minor
- Location: /home/nicolas/Documents/PHP/oauth-server/doc/specs/jwt/spec.md:92 (INV-14 row), and likewise :99 (INV-16 row)
- Problem: In the table rows the mention is glued to the last token of the cell (`RFC7518-6.2.1-2]. Remplacé par …`). The `]` token becomes `]."`, so `git diff --word-diff` shows a removed word, which contradicts the Done-when line "ne retire aucun mot" (plan.md:944).
- Proposal: Put the mention after a space with no period, so the bracketed token stays intact, or reword the Done-when line to allow the changed cell.

## Verdict
PASS
