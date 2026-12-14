# Review plan — round 2

Reviewers: plan-spec-auditor
Verdicts: plan-spec-auditor: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| P2-F1 | Major | plan-spec-auditor | T08 étape 8, T10, T11, T13 | La liaison des réglages n'était pas dite « par nom » : les handlers des tâches suivantes ne compilaient pas sans toucher `config/services.php` | applied : `_defaults.bind` par nom, et chaque tâche suivante dit que le fichier ne change pas |
| P2-F2 | Minor (was Major) | plan-spec-auditor | Definition of Done | La ligne des invariants cite `plan-traceability.md`, qu'aucune tâche ne crée | applied : la ligne dit que `spec-flow` écrit la matrice ; `doc/specs/keys/` est exclu du contrôle des fichiers. Reclassé : la matrice est une étape du skill, pas une tâche |
| P2-F3 | Minor (was Major) | plan-spec-auditor | Definition of Done | La ligne de nommage ne pouvait pas passer sur les fichiers du plan lui-même | applied : contrôle réécrit. Reclassé : une ligne de contrôle fausse, rien de construit ne change |
| P2-F4 | Minor | plan-spec-auditor | T11, T12 ; SC-27 | Deux lignes « aucun log » sans test | applied : deux tests fonctionnels, en T14 et T16, avec un `TestHandler` sur le logger `app` |
| P2-F5 | Minor | plan-spec-auditor | Definition of Done | Pas de ligne pour la branche, la langue des documents, les blocs `GIVEN` / `WHEN` / `THEN` | applied |
| P2-F6 | Minor | plan-spec-auditor | T08 ; T01, T08 | Traduction du refus du domaine non dite ; le workflow absent des listes de fichiers des tâches | applied |
