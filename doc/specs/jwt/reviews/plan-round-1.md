# Review plan — round 1

Reviewers: plan-spec-auditor
Verdicts: plan-spec-auditor: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| P1-F1 | Minor (was Major) | plan-spec-auditor | Definition of Done | `plan-traceability.md` n'est écrit par aucune tâche | applied : la ligne dit que `spec-flow` produit la matrice avant l'approbation du plan. Reclassé : ne change pas ce qu'on construit |
| P1-F2 | Minor | plan-spec-auditor | Definition of Done, Files | Pas de ligne pour l'emplacement des documents ni pour le miroir `tests/` ; `tests/Support/` hors miroir | applied |
| P1-F3 | Minor | plan-spec-auditor | T01 | `^3.0.2` écrit par Composer au lieu de `^3.0` (spec §4.2) | rejected: `bump-after-update` (`composer.json:26`) réécrit la contrainte à chaque mise à jour ; même paquet, même majeure. Écart montré à l'utilisateur à la gate G3 |
| P1-F4 | Minor | plan-spec-auditor | T13 | Test DER étiqueté `INV-27` | applied : `#[Group('DEC-19')]` |
| P1-F5 | Minor | plan-spec-auditor | T12 | Aucun mécanisme pour l'avertissement d'`openssl_pkey_new` | applied : opérateur `@` sur cet appel seul |

Not reported by the reviewer: 4 findings, none more severe than Minor.
