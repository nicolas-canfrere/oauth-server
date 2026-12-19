# Review plan — round 1

Reviewers: plan-spec-auditor
Verdicts: plan-spec-auditor: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| P1-F1 | Major | plan-spec-auditor | T06, « Gardes » ; T07 | Entre T06 et T07, une requête que le cas 1 ou le cas 3 doit refuser atteint le cas d'usage, écrit un log d'échec et incrémente un compteur, contre INV-33. Aucune garde | applied : T07 est fusionné dans T06 (cas 1 et 3, SC-12, SC-13). T07 est retiré, son numéro reste libre |
| P1-F2 | Major | plan-spec-auditor | T09, tableau du SC-29 | Le tableau omet SC-08, SC-10, SC-14, SC-20 et SC-23, qui présentent un secret. Le sort de SC-15 et SC-16 n'est pas dit | applied : cinq lignes ajoutées ; SC-11, SC-15 et SC-16 sont dits hors du tableau, avec la raison |
| P1-F3 | Minor | plan-spec-auditor | Definition of Done | Aucune ligne pour la règle « un log se teste par son niveau et son contexte, jamais par son texte » | applied |
| P1-F4 | Minor | plan-spec-auditor | Definition of Done | Trois lignes se vérifient à la lecture, sans commande | applied en partie : un `grep` pour les `client_id` littéraux. Les deux autres restent des lectures de diff, comme dans le plan de `clients` |
| P1-F5 | Minor | plan-spec-auditor | T06, étapes 7 et 8 ; E10 | L'entrée `operation-2xx-response` de `.redocly.lint-ignore.yaml` fait taire un avertissement qui ne casse pas le gate | applied : décision de Nicolas, option O1. L'entrée est retirée, l'avertissement est accepté, `.redocly.lint-ignore.yaml` passe dans « Files not to touch » |
