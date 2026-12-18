# Review spec — round 1

Reviewers: naive-reader ×3, design-critic ×3, codebase-auditor, readiness
Verdicts: naive-reader 1: PASS, naive-reader 2: FAIL, naive-reader 3: FAIL, design-critic 1: FAIL, design-critic 2: FAIL, design-critic 3: FAIL, codebase-auditor: FAIL, readiness: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S1-F1 | Major | readiness, naive-reader 2, naive-reader 3 | Section 6, port ; CON-03 | Le port n'a ni nom, ni signatures, ni noms de résultats ; les champs du client et le résultat du CON-03 n'ont pas de type | applied (CON-08, `SecretVerification`) |
| S1-F2 | Major | design-critic 2 | INV-04, DEC-12 | La règle du nom laisse passer U+2028 et U+2029, que des outils coupent comme un saut de ligne | applied (catégories `Zl` et `Zp` exclues, essai refait) |
| S1-F3 | Major | design-critic 1 | CON-01 | Un `<client_id>` en UTF-8 invalide irait jusqu'à PostgreSQL au lieu de donner `client_not_found` | applied (INV-37) |
| S1-F4 | Major | design-critic 1, 2, 3 | DEC-22 | Le verrou de ligne est une règle qu'aucun invariant ni scénario ne vérifie | applied (DEC-22 : une écriture conditionnelle par changement, sans verrou) |
| S1-F5 | Major | design-critic 1 | DEC-20 | Le double remplace un `client_id` déjà pris, PostgreSQL le refuse | rejected: choix délibéré de DEC-20, repris de `keys` DEC-27 ; le cas est hors du contrat du port |
| S1-F6 | Minor (was Blocker) | design-critic 3, readiness, codebase-auditor | INV-03, INV-04, INV-31, SC-14 | Pour un argument vide, INV-03 et INV-04 semblent contredire INV-31 | applied |
| S1-F7 | Minor (was Blocker) | naive-reader 2 | DEC-02, DEC-15 | DEC-02 liste « état » comme champ | applied |
| S1-F8 | Minor (was Blocker) | design-critic 1, naive-reader 3 | INV-02, INV-07 | « tirés par `random_bytes` » ne se teste pas | applied (forme observable dans l'invariant, source en 4.1) |
| S1-F9 | Minor (was Major) | naive-reader 3 | CON-01 | Un nom qui commence par `-` | applied |
| S1-F10 | Minor | naive-reader 1, codebase-auditor | CON-04, CON-01 | `invalid_usage` n'est pas défini ; `refuseUsage` n'est pas cité | applied |
| S1-F11 | Minor | naive-reader 1, 2 | DEC-09 | `kid` n'est pas défini | applied |
| S1-F12 | Minor | naive-reader 1, 2 | DEC-17, SC-05 | « raison » à côté de « motif » | applied |
| S1-F13 | Minor | naive-reader 2 | DEC-21, section 6 | « empreinte » seul | applied |
| S1-F14 | Minor | design-critic 3 | Glossaire | La citation `keys/spec.md:46` ne porte pas les termes | applied |
| S1-F15 | Minor | design-critic 2 | CON-01, DEC-23 | La ligne de log sur la sortie standard en production n'est pas dans le contrat | applied |
| S1-F16 | Minor | readiness | 6.1 Nominal flow | Le schéma fait tirer le secret par le client | applied |
| S1-F17 | Minor | codebase-auditor | Section 6 | « Tests existants à étendre » mêle un test étendu et des modèles | applied |
| S1-F18 | Minor | codebase-auditor | Glossaire, « secret » | `$secret` a d'autres sens dans `src/` | applied |
| S1-F19 | Minor | naive-reader 1, design-critic 2, 3 | SC-16, SC-05, SC-12 | SC-16 dépend de numéros de ligne ; exemples redondants | applied (SC-16 reformulé, deux exemples retirés) |
| S1-F20 | Minor (was Major) | readiness, codebase-auditor | INV-31, INV-18 | Plusieurs règles sous un identifiant | rejected: même forme que `keys` INV-53 ; rien à construire n'en dépend |
| S1-F21 | Minor | design-critic 1, 2 | SC-16, SC-04 | Supprimer SC-16 et les exemples de caractères de contrôle | rejected: INV-36 a besoin d'un scénario ; chaque exemple épingle une plage différente |
| S1-F22 | Minor | design-critic 2 | DEC-05 | Pas de raison technique | rejected: la raison est le choix de Nicolas au cadrage |
| S1-F23 | Minor | naive-reader 3 | 1.2 Goal | La vérification d'un secret n'est pas observable de l'extérieur | rejected: critère de succès du brief (DEC-08) |
| S1-F24 | Minor | naive-reader 3 | CON-07 | Aucun invariant ne vérifie le README | rejected: un texte de documentation ne se teste pas ; INV-02 et INV-07 fixent les longueurs |
| S1-F25 | Minor | naive-reader 1 | Glossaire | « identifiant » a deux sens | rejected: le contexte suffit |
