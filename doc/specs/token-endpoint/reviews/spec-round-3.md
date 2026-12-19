# Review spec — round 3

Reviewers: naive-reader, design-critic, codebase-auditor, readiness
Verdicts: naive-reader: FAIL, design-critic: FAIL, codebase-auditor: FAIL, readiness: FAIL

Troisième round sans convergence : Nicolas a choisi d'appliquer ce round et d'en lancer un quatrième.

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S3-F1 | Major | naive-reader | INV-16, SC-01, SC-03 | Aucun scénario ne vérifie le champ `authenticated` du client identifié | applied : SC-01 et SC-03 vérifient le résultat du cas d'usage |
| S3-F2 | Major | readiness | DEC-27 | Rien n'interdit un écouteur qui rendrait toute exception au format d'OAuth | applied : INV-46, SC-35 |
| S3-F3 | Major | readiness | INV-22 | `Cache-Control: no-store` n'est vérifié que dans SC-01 | applied : règle en tête de la section 7 |
| S3-F4 | Major | codebase-auditor | 4.1, section 6 | Un écouteur n'est enregistré sans configuration que par `#[AsEventListener]` ou `EventSubscriberInterface` | applied : `#[AsEventListener]` |
| S3-F5 | Minor (was Major) | design-critic | CON-02 | Deux en-têtes `Authorization` dans une requête | applied : mesuré sous FrankenPHP, ils arrivent joints, donc illisibles ; ligne au SC-18 |
| S3-F6 | Minor (was Major) | naive-reader | INV-09 | L'invariant ne dit pas que la casse et les paramètres du type de média sont ignorés | applied |
| S3-F7 | Minor (was Major) | naive-reader | 4.3 | La spec ne dit pas si le dépôt tient des ADR | applied : il n'en tient pas |
| S3-F8 | Minor | naive-reader | CON-02 | Espaces de fin et tabulation dans l'en-tête Basic | applied : mesuré ; ligne au SC-17 |
| S3-F9 | Minor | naive-reader | Glossaire | « Sa cause » pour un refus de lecture, alors que « cause » est défini pour les logs | applied |
| S3-F10 | Minor | readiness | CON-03, SC-04 | Aucun scénario pour un client public désactivé qui présente un secret | applied |
| S3-F11 | Minor | readiness | CON-04 | Le double et l'adaptateur n'ont pas de nom | applied |
| S3-F12 | Minor | readiness | INV-23 | Vérifié par « un test » sans nom | applied : SC-36 |
| S3-F13 | Minor | codebase-auditor | DEC-25 | Se dit seule exception à `doc/modules/http-api.md`, DEC-24 en est une autre | applied |
| S3-F14 | Minor | codebase-auditor | CON-02 | Pas de version | applied |
| S3-F15 | Minor | codebase-auditor | DEC-24 | Le repli sur `getContent()` de la ligne citée n'est pas dit | applied |
| S3-F16 | Minor | codebase-auditor | 4.1 | `getContentTypeFormat()` cité à la ligne de la table des formats | applied |
| S3-F17 | Minor | design-critic | DEC-14 | Design jugé lourd pour une route ; le chemin nominal lève-t-il une exception ? | applied : une phrase ; le choix reste celui de Nicolas (Q12 du brief) |
| S3-F18 | Minor | design-critic | 1.2, DEC-09 | Fenêtre fixe : dix-huit échecs possibles autour de sa fin sans blocage | applied : limite acceptée écrite, but reformulé |
| S3-F19 | Minor | design-critic | 8.1 | Le risque du proxy vaut pour toute adresse partagée | applied |
| S3-F20 | Minor | design-critic | SC-34, SC-04 | Scénarios jugés redondants | rejected: un identifiant ne se retire pas pour une redondance ; l'ancien secret est un critère nommé du brief |
