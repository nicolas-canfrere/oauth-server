# Review plan — round 4

Reviewers: plan-spec-auditor
Verdicts: plan-spec-auditor: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| P4-F1 | Minor (was Major) | plan-spec-auditor | Definition of Done, « No file outside » | `config/reference.php`, suivi par git et réécrit par `make`, fait échouer la comparaison avec « Files to touch » | applied : la commande l'exclut, et une seconde vérifie qu'il n'est pas commité. Reclassé : ça ne change pas ce qu'on construit |
| P4-F2 | Minor | plan-spec-auditor | T06 et T08, SC-14 ; T06 étape 5 | `$connection` et la classe `Response` des attributs `OA\` ne sont pas nommés | applied |
| P4-F3 | Minor | plan-spec-auditor | Definition of Done, « commentaires », « nommage » | Le résultat attendu se juge à la lecture | rejected: le standard admet « une commande ou un diff » ; même décision que P3-F3 |
| P4-F4 | Minor | plan-spec-auditor | Definition of Done, « Each INV-nn » | La matrice n'existe pas encore, et rien ne la compare aux noms des tests | rejected: la matrice s'écrit juste après cette revue, avant la gate G3, et la ligne « Each SC-nn » vérifie déjà chaque nom de test du plan |

Aucun Blocker ni Major appliqué dans ce round : la revue a convergé.
