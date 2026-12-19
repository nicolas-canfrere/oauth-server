# Review plan — round 3

Reviewers: plan-spec-auditor
Verdicts: plan-spec-auditor: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| P3-F1 | Major | plan-spec-auditor | T05 étape 3 ; « Tests HTTP », `assertOAuthError` | `JsonResponse` écrit `\/` pour `/` : le corps du cas 1 ne serait pas celui du CON-01, et les tests du SC-12 échoueraient en T06 sur un T05 vert | applied : T05 pose `setEncodingOptions(\JSON_UNESCAPED_SLASHES)`, et son fournisseur gagne la ligne du cas 1 |
| P3-F2 | Minor | plan-spec-auditor | T08, SC-14 | T08 renvoie à un test de T06 pour construire le client D | applied : la construction est recopiée dans T08 |
| P3-F3 | Minor | plan-spec-auditor | Definition of Done, « documents en français » | La ligne se vérifie à la lecture | rejected: le standard admet « une commande ou un diff », et le plan de `clients` a la même ligne |
| P3-F4 | Minor | plan-spec-auditor | Definition of Done, « No file outside » | La comparaison avec « Files to touch » est manuelle | rejected: même raison |

Troisième round sans convergence. Nicolas a choisi d'appliquer P3-F1 et P3-F2, puis de lancer un round 4.
