# Review brief — round 2

Reviewers: brief-challenger
Verdicts: brief-challenger: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| B2-F1 | Minor (was Blocker) | brief-challenger | Scope, bonnes pratiques ; Q11 | Le périmètre dit « l'appelant donne les algorithmes admis », la proposition de Q11 dit que l'`alg` de la JWK les fixe | applied |
| B2-F2 | Minor (was Major) | brief-challenger | Scope, JWT | Rien ne dit ce qui se passe quand `iss` ou `aud` attendus ne sont pas donnés, ni quels claims sont obligatoires | applied (question Q13) |
| B2-F3 | Minor (was Major) | brief-challenger | Success | Aucun critère pour `crit`, les claims, le type, ni les paramètres `jku`… ignorés | applied |
| B2-F4 | Minor (was Major) | brief-challenger | Scope, JWT | `typ` cité comme validé alors que Q4 est ouverte ; rien sur `kid`, `cty` et les paramètres inconnus | applied (question Q14) |
| B2-F5 | Minor | brief-challenger | Existing code | Clés fixes ou générées pendant les tests | applied (question Q15) |

Reclassements : les constats F1 à F4 portent sur des règles que le brief renvoie à la spec par ses questions
ouvertes. Les appliquer ajoute une question ou un critère, sans changer ce que la feature construit.
