# Review spec — round 2

Reviewers: naive-reader, design-critic, codebase-auditor, readiness
Verdicts: naive-reader: FAIL, design-critic: FAIL, codebase-auditor: FAIL, readiness: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S2-F1 | Major | design-critic, readiness | DEC-22, INV-24, 8.1 | La raison de DEC-22 est fausse : `doc/modules/postgresql.md:82-88` donne une voie pour tester à deux connexions. Ni le verrou ni l'atomicité n'ont de scénario | decision written (DEC-22, Q-07) : pas de test de concurrence dans cette feature, reporté à l'étape des refresh tokens ; « atomique » retiré du MUST d'INV-24 |
| S2-F2 | Minor (was Blocker) | naive-reader, readiness, design-critic | DEC-22, CON-05, INV-26 | DEC-22 faisait contrôler le délai avant l'état | applied : DEC-22 suit l'ordre du CON-05 ; deux lignes ajoutées à SC-19. CON-05 et INV-26 tranchaient déjà |
| S2-F3 | Minor (was Blocker) | readiness, design-critic | INV-55, CON-06 | INV-55 interdit le log du framework pour la 500 de la route | applied : INV-55 ne vise que les handlers |
| S2-F4 | Minor (was Blocker) | naive-reader, design-critic, readiness | INV-15, CON-09, INV-14 | Ignorer un membre inconnu, ou refuser un nom en U+0000 | applied : cas écrit dans INV-14, INV-15 borné, renvoi à `jwt` DEC-28 |
| S2-F5 | Minor (was Blocker) | codebase-auditor | INV-57, SC-34 | « en anglais » n'est vérifié par aucun test | applied : retiré du MUST, règle de relecture. Preuve vérifiée (`doc/modules/postgresql.md:26`) |
| S2-F6 | Minor (was Major) | codebase-auditor | CON-12, 8.3 | `DATABASE_URL` manque | applied. Preuve vérifiée (`doc/modules/postgresql.md:9`) |
| S2-F7 | Minor (was Major) | design-critic | CON-01, INV-27 | Purge partielle affirmée sans invariant ni scénario ; panne de base sans sortie définie | applied : phrase retirée, panne de base hors contrat |
| S2-F8 | Minor (was Major) | readiness | INV-53, CON-01 | Option inconnue rejetée par Symfony Console | applied : exclue d'INV-53 |
| S2-F9 | Minor (was Major) | naive-reader | CON-12 | Délai non numérique | applied : exception de Symfony, hors contrat |
| S2-F10 | Minor | naive-reader | SC-24 | Seul `d` était contrôlé | applied |
| S2-F11 | Minor | codebase-auditor | 8.2 | « pas de système de métriques » contredit par `Dockerfile:44` | applied. Preuve vérifiée |
| S2-F12 | Minor | codebase-auditor | Glossaire | Marqueur `new` absent | applied |
| S2-F13 | Minor | codebase-auditor | 6 | `Base64Url` et `Algorithm` non nommés | applied. Preuves vérifiées |
