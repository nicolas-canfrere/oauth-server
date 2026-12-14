# Review brief — round 1

Reviewers: brief-challenger
Verdicts: brief-challenger: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| B1-F1 | Minor (was Major) | brief-challenger | Success | « sortie du JWKS » ne dit pas quel état sort une clé du JWKS : le tableau du problème dit « retirer » pour la sortie, alors que l'état « retirée » reste publié | applied : tableau des quatre états provisoires et définition des deux délais ajoutés à « Problem », critère reformulé. Reclassé : le critère observable (clé absente du JWKS) ne changeait pas, seul le vocabulaire était ambigu |
| B1-F2 | Minor (was Major) | brief-challenger | Exigences visées | Aucun comportement donné pour une clé invalide ou un `kid` en double dans un JWKS lu | applied : question Q9 ajoutée. Reclassé : le brief n'a pas à trancher, il lui manquait une question ouverte. Le mot « incomplète » est bien dans la RFC 7517 §5 (« missing required members ») |
| B1-F3 | Minor | brief-challenger | Constraints | `composer.json:8-9` cite `ext-ctype` et `ext-iconv` | applied : `composer.json:10-11` |
| B1-F4 | Minor | brief-challenger | Repository tooling | `composer.json:28` ne porte pas la version de PHP | applied : `composer.json:33` |
| B1-F5 | Minor | brief-challenger | Open questions | Les deux délais ont deux jeux de noms (C8, C11 et Q1) | applied : « délai d'annonce » et « délai de rétention » partout, définis dans « Problem » |
