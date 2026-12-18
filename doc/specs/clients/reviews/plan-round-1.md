# Review plan — round 1

Reviewers: plan-spec-auditor
Verdicts: plan-spec-auditor: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| P1-F1 | Minor (was Major) | plan-spec-auditor | T03, test « CON-02, le message » | Le relecteur a lu que `captureRefusal`, qui ne capture qu'une `RefusalException`, devait capturer la `ClientRefusedException` du handler. Le plan l'appliquait au refus du domaine, comme `GenerateKeyHandlerTest.php:192`, mais la phrase ne nommait qu'une capture pour deux refus | applied : la phrase nomme les deux captures |
| P1-F2 | Minor | plan-spec-auditor | Definition of Done | Deux règles de contribution du brief sans ligne : données uniques par test, et tests propres d'une classe du domaine | applied : deux lignes ajoutées |
| P1-F3 | Minor | plan-spec-auditor | Definition of Done, ligne « Each INV-nn » | « La commande de la troisième ligne » ne nomme aucune commande | applied : les deux commandes sont écrites |
| P1-F4 | Minor | plan-spec-auditor | Definition of Done, ligne du miroir | Trois fichiers de test ne sont le miroir d'aucune classe de `src/` | applied : les trois exceptions sont nommées, avec leur modèle |

Aucun Blocker ni Major appliqué : la revue a convergé au round 1.
