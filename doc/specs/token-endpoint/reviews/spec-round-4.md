# Review spec — round 4

Reviewers: naive-reader, design-critic, codebase-auditor, readiness
Verdicts: naive-reader: FAIL, design-critic: FAIL, codebase-auditor: FAIL, readiness: PASS

Aucun Blocker ni Major après fusion : les quatre Major rapportés sont des contradictions de texte que le reste du
document tranche. La revue a convergé.

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S4-F1 | Minor (was Major) | naive-reader, design-critic | 1.1, DEC-04, DEC-13, 8.1 | « Sans confirmer qu'un client existe » contredit la conséquence acceptée de DEC-06 pour un client public | applied : 1.1, DEC-04 et DEC-13 resserrés au client confidentiel ; risque ajouté en 8.1 |
| S4-F2 | Minor (was Major) | codebase-auditor | DEC-08 | « Quelle que soit leur cause » contredit « sauf `throttled` » du CON-03 et de l'INV-25 | applied |
| S4-F3 | Minor (was Major) | naive-reader | CON-01 cas 7, DEC-19 | La comparaison des deux `client_id` porte-t-elle sur les valeurs décodées ? | applied : valeurs décodées, octet par octet ; ligne au SC-19 |
| S4-F4 | Minor (was Major) | naive-reader | 5.4, DEC-22 | Le motif ajouté à `RefusalReason` a-t-il des consommateurs ? | applied : aucun code n'énumère la liste |
| S4-F5 | Minor | naive-reader | DEC-10, 8.1 | « Client bloqué » pour « couple bloqué » | applied |
| S4-F6 | Minor | naive-reader | 4.1 | CRAP, MSI, Deptrac et FrankenPHP ne sont pas définis | rejected: termes du dépôt, définis dans `AGENTS.md` et `CONTRIBUTING.md`, que la section 4.1 cite |
| S4-F7 | Minor | readiness, codebase-auditor | CON-04 | « Écrits une seule fois dans `src/` » ne se vérifie pas et ne tient pas pour deux instructions SQL | applied : phrase retirée, le plan place les constantes |
| S4-F8 | Minor | readiness | CON-05, DEC-28 | L'atomicité est-elle une exigence ou une note ? | rejected: DEC-28 dit déjà que c'est une règle de conception sans test |
| S4-F9 | Minor | readiness | DEC-27 | Aucun scénario pour une base indisponible | rejected: DEC-27 l'exclut ; le SC-35 vérifie l'écouteur |
| S4-F10 | Minor | readiness, design-critic, codebase-auditor | CON-04 | Les deux fichiers nouveaux n'ont pas de chemin complet | applied |
| S4-F11 | Minor | readiness | INV-22 | « Verified by » est une règle générale | rejected: la règle de la section 7 engage chaque test d'une erreur OAuth, et cinq scénarios sont nommés |
| S4-F12 | Minor | design-critic | 8.1 | Aucun risque pour le volume de logs d'un couple bloqué | applied : accepté |
| S4-F13 | Minor | design-critic | CON-05 | « Dans cet ordre » décide ce que le plan pourrait décider | rejected: le round 1 a demandé cet ordre pour lever une ambiguïté (S1-F11) |
| S4-F14 | Minor | design-critic | INV-45, INV-22 | Invariants qui regroupent plusieurs règles | rejected: INV-45 reprend `clients` INV-36 ; INV-22 décrit une seule réponse |
| S4-F15 | Minor | codebase-auditor | DEC-11 | Les proxys de confiance ont un mécanisme existant, `SYMFONY_TRUSTED_PROXIES` | applied |
| S4-F16 | Minor | codebase-auditor | Section 6 | Les classes du design n'ont pas de nom | rejected: le plan nomme les classes et les fichiers ; les contrats nommés le sont (CON-03, CON-04) |
| S4-F17 | Minor | codebase-auditor | DEC-17, SC-12 | Comment le type de média se coupe-t-il de l'en-tête ? | applied : avant le premier `;`, sans espaces ; ligne au SC-12 |
