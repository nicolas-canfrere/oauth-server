# Review brief — round 2

Reviewers: brief-challenger
Verdicts: brief-challenger: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| B2-F1 | Minor (was Major) | brief-challenger | Success, « la même réponse » | Le brief ne dit pas si la durée de la réponse compte, alors que `ClientSecret::verify` ne hache pas dans tous les cas | applied : statut, en-têtes et corps seulement ; la durée n'est pas égalisée, décision DEC-17 de `clients` |
| B2-F2 | Minor (was Major) | brief-challenger | Success, « la même réponse » ; Q7 | Q7 suppose un statut différent selon la façon de présenter la preuve : la réponse n'est pas la même d'une façon à l'autre | applied : la même réponse pour une même façon de présenter la preuve |
| B2-F3 | Minor (was Major) | brief-challenger | Q3 | Le refus au-delà du seuil n'a ni statut ni corps fixés, et `429` n'a aucun code `error` dans la liste | rejected: Q3 nomme déjà ce point comme à régler, et la décision D4 renvoie Q3 à la spec |
| B2-F4 | Minor | brief-challenger | Constraints, `doc/modules/security.md:8-9` | Les lignes citées sont décalées d'une | applied : `:9-10` |
| B2-F5 | Minor | brief-challenger | Constraints, textes suivis | Le brief ne dit pas quelle copie du brouillon fait foi s'il change | applied : l'adresse est celle de l'archive de la révision 18, qui ne change pas |

B2-F1 et B2-F2 sont reclassés : une décision déjà écrite dans le dépôt tranche le premier, et le reste du brief (Q7)
tranche le second. B2-F3 est reclassé : il conteste un report déjà écrit (D4). Aucun Blocker ni Major appliqué :
la revue a convergé.
