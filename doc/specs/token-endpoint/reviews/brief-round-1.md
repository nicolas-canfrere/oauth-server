# Review brief — round 1

Reviewers: brief-challenger
Verdicts: brief-challenger: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| B1-F1 | Blocker | brief-challenger | Success, Q3 | Le critère de succès sur la force brute n'est pas testable : seuil, fenêtre, clé comptée, réponse et stockage sont ouverts | decision written (D4) : Q1 à Q13 se tranchent dans la spec ; le critère dit ce qui doit être vrai |
| B1-F2 | Major | brief-challenger | Scope « Le sort d'un client public », Q5 | Le client public est dans le périmètre sans critère de succès ni réponse fixée pour ses trois cas | decision written (D4) ; un critère de succès nomme les trois cas que la spec fixe |
| B1-F3 | Minor (was Blocker) | brief-challenger | Exigences visées, ligne `OAUTH21-18-1.5-2` ; Q8 | La ligne dit l'écart décidé, Q8 le dit ouvert | applied : la règle est décidée, son application par la route est ouverte |
| B1-F4 | Minor (was Major) | brief-challenger | Existing code, `RefusalReason.php:43-48` | « Aucun ne parle d'authentification » alors que `unsupported_authentication_method` existe | applied : le motif existant refuse un nom de méthode à l'enregistrement, aucun ne décrit un échec d'authentification |
| B1-F5 | Minor | brief-challenger | Constraints, Deptrac | La règle de `Core/Application` omet `Symfony\Component\Uid` | applied |

B1-F3 et B1-F4 sont reclassés : ce sont des précisions de rédaction, qui ne changent pas ce qu'on construit.
