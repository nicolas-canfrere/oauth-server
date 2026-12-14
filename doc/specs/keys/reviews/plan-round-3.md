# Review plan — round 3

Reviewers: plan-spec-auditor
Verdicts: plan-spec-auditor: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| P3-F1 | Minor (was Major) | plan-spec-auditor | T09, SC-17 | Un seul test, nommé « refuse », pour cinq lignes dont trois attendent une activation | applied : deux tests nommés, un par issue. Reclassé : les cinq lignes étaient déjà à tester, seul le nom trompait |
| P3-F2 | Minor | plan-spec-auditor | T09, SC-19 | Le nom du test ne disait que `key_not_announced` | applied : renommé |
| P3-F3 | Minor | plan-spec-auditor | Definition of Done | Pas de ligne pour « un cas d'usage se teste par son handler » ni « l'adaptateur contre le vrai service » | applied |
| P3-F4 | Minor | plan-spec-auditor | Definition of Done | Le contrôle des commentaires de migration était une lecture | applied : une commande, la langue reste une relecture |
| P3-F5 | Minor | plan-spec-auditor | T17 | Pas de contrôle à lancer d'abord, ni `make ci` dans « Done when » | applied |

Ce round n'a appliqué ni Blocker ni Major : la revue a convergé.
