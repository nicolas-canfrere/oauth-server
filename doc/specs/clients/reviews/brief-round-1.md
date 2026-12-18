# Review brief — round 1

Reviewers: brief-challenger
Verdicts: brief-challenger: FAIL

Les trois Major sont reclassés en Minor par l'éléphant : aucun ne change ce qu'on construit. B1-F1 demande une
précision de source. B1-F2 et B1-F3 portent sur des questions que le brief laisse ouvertes exprès, pour la spec (Q9,
Q3).

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| B1-F1 | Minor (was Major) | brief-challenger | Constraints | Le tableau des exigences les résume, le brouillon n'est pas dans le dépôt, et rien ne dit lequel fait foi | applied : la spec recopie depuis l'adresse du brouillon, qui fait foi |
| B1-F2 | Minor (was Major) | brief-challenger | Success, Q9 | Les entrées et la sortie de l'opération « ce secret est-il celui de ce client ? » ne sont pas définies | applied : Q9 dit ce que le critère fixe et porte une supposition |
| B1-F3 | Minor (was Major) | brief-challenger | Q3 | Q3 n'a pas de supposition, alors que les deux valeurs sont stockées et affichées | applied : supposition ajoutée (`client_secret`, `none`) |
| B1-F4 | Minor | brief-challenger | D4 | La mesure de 118 ms n'a pas de source dans le dépôt | applied : provenance écrite, la décision s'appuie sur l'ordre de grandeur |
| B1-F5 | Minor | brief-challenger | Out of scope | « Tout champ ou réglage que cette feature ne lit pas » est vague | applied : renvoi à la liste de D2, déclarée complète |
