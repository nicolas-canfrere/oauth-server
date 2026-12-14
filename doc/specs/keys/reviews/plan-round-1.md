# Review plan — round 1

Reviewers: plan-spec-auditor
Verdicts: plan-spec-auditor: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| P1-F1 | Blocker | plan-spec-auditor | T09, étape 5 ; CON-05 | Le handler lisait la clé avant de contrôler le délai : un délai négatif avec un `kid` inconnu donnait `key_not_found` au lieu d'`invalid_configuration` | applied : le `Delay` se construit d'abord ; un test d'ordre ajouté à T09 |
| P1-F2 | Major | plan-spec-auditor | T03 et T04, étape 3 | Les tâches laissaient modifier des tests hors de « Files to touch » | applied : recherche faite à la rédaction, résultat écrit dans les tâches ; un test hors liste qui échoue arrête la tâche |
| P1-F3 | Major | plan-spec-auditor | Definition of Done | Deux lignes sans commande ni diff | applied : une commande pour les noms de tests, la matrice pour les invariants |
| P1-F4 | Minor | plan-spec-auditor | Definition of Done | Pas de ligne pour la forme des tests, le nommage, l'emplacement des doubles | applied : trois lignes |
| P1-F5 | Minor | plan-spec-auditor | T07, T15 | Le test existant n'était pas nommé | applied |
