# Review spec — round 2

Reviewers: naive-reader, design-critic, codebase-auditor, readiness
Verdicts: naive-reader: FAIL, design-critic: FAIL, codebase-auditor: FAIL, readiness: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S2-F1 | Major | naive-reader, design-critic, readiness | DEC-20, CON-08, INV-33, INV-06 | Le double remplace un `client_id` déjà pris, PostgreSQL le refuse | rejected: même constat que S1-F5, écarté par Nicolas au round 1 (DEC-20). La raison de DEC-20 précise que ni INV-33 ni INV-06 ne portent sur ce cas |
| S2-F2 | Minor (was Blocker) | naive-reader, design-critic, readiness | INV-07 | « MUST différer de tout secret créé avant », ajouté au round 1, ne se teste pas | applied (retiré de INV-07 ; INV-10 dit que le nouveau secret diffère de celui qu'il remplace) |
| S2-F3 | Minor (was Major) | readiness, codebase-auditor | INV-37, CON-08 | Rien ne dit où se contrôle la forme du `client_id` ; PostgreSQL refuserait de l'UTF-8 invalide par une erreur | applied (contrôle avant toute requête, essai ajouté en 4.1) |
| S2-F4 | Minor (was Major) | codebase-auditor | SC-11 | La ligne « je réactive C » porte sa mise en place dans l'exemple, contre le Given | applied (scénario séparé) |
| S2-F5 | Minor | naive-reader | CON-02 | « caractère pour caractère » à côté de « octet par octet » | applied |
| S2-F6 | Minor | naive-reader | DEC-22 | « revue à froid » n'est pas défini | applied |
| S2-F7 | Minor | readiness | CON-07 | Rien ne dit comment le README se vérifie | applied (à la relecture) |
| S2-F8 | Minor | readiness | 8.2, 8.3 | Métriques et feature flag sans raison | applied |
| S2-F9 | Minor | design-critic | INV-04, 8.1 | La catégorie `Cf` (sens d'écriture, largeur nulle) reste permise dans un nom | applied (risque écrit en 8.1, règle inchangée) |
| S2-F10 | Minor | naive-reader | DEC-09 | `kid` hors du glossaire | rejected: déjà précisé « d'une clé de `keys` » (S1-F11) |
| S2-F11 | Minor | readiness | 1.2 Goal | La vérification d'un secret n'est pas observable de l'extérieur | rejected: même constat que S1-F23 |
| S2-F12 | Minor | design-critic | INV-36, SC-16, SC-04, SC-05 | SC-16 double un test existant ; exemples par classe de caractères | rejected: même constat que S1-F21 |
