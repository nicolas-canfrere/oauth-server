# Review brief — round 1

Reviewers: brief-challenger
Verdicts: brief-challenger: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| B1-F1 | Major | brief-challenger | Scope, commandes console | Le brief ne dit pas comment `verify` reçoit l'algorithme admis, ni quelle clé (privée ou publique) chaque commande accepte | applied (question Q11) |
| B1-F2 | Major | brief-challenger | Success | Le critère « les exemples des RFC passent » ne distingue pas produire et vérifier, alors qu'une signature ES256 n'est pas reproductible | applied |
| B1-F3 | Major | brief-challenger | Scope, JWT | Aucune source pour l'`iss` et l'`aud` attendus, aucune règle pour `iat` | applied (question Q12) |
| B1-F4 | Minor (was Major) | brief-challenger | Scope, JWK | « taille » sans seuil, courbe non nommée | applied |
| B1-F5 | Minor (was Major) | brief-challenger | Scope, `crit` | Dire `jku`, `x5u`… « ignorés » contredit le refus imposé quand `crit` les cite | applied |
