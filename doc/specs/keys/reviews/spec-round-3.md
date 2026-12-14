# Review spec — round 3

Reviewers: naive-reader, design-critic, codebase-auditor, readiness
Verdicts: naive-reader: FAIL, design-critic: FAIL, codebase-auditor: FAIL, readiness: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S3-F1 | Major | design-critic | CON-06, DEC-11, INV-33 | Un réglage invalide fait échouer la route publique, sans décision écrite ni risque listé | decision written (DEC-23), risque ajouté en 8.1. Le choix avait été pris par Nicolas au round 1 (S1-F1) |
| S3-F2 | Major | readiness | INV-52, CON-13 | En production le canal `app` écrit sur la sortie standard : les logs des handlers se mêlent à la sortie des commandes | decision written (DEC-25) : précédent de `jwt` DEC-22, risque ajouté en 8.1. Preuve vérifiée (`config/packages/monolog.php:69-77`). À confirmer par Nicolas à G2 |
| S3-F3 | Minor (was Blocker) | readiness, design-critic, codebase-auditor | INV-50, SC-26 | INV-50 exige 200 sans condition, SC-26 attend 500 pour un délai négatif | applied : INV-50 et INV-51 bornés au cas où `GetJwkSetHandler` ne refuse pas |
| S3-F4 | Minor (was Blocker) | naive-reader, design-critic | INV-24, DEC-22 | « en une seule opération du stockage » n'est vérifié par aucun scénario | applied : clause retirée du MUST. Pas de scénario d'atomicité : décidé par Nicolas (S2-F1) |
| S3-F5 | Minor (was Major) | readiness | SC-34 | « la doc ne contient aucune requête de contrôle » | rejected: faux, la requête est à `doc/modules/postgresql.md:31-47`. Le scénario cite désormais les lignes |
| S3-F6 | Minor (was Major) | readiness | INV-25, SC-28 | « le stockage le garantit » : le double aussi ? | applied : INV-25 distingue l'opération du port et l'index |
| S3-F7 | Minor (was Major) | codebase-auditor | CON-10, CON-04 | Type et précision d'un instant non dits ; `timestamptz(0)` arrondit | applied : entier de secondes Unix, sans arrondi, de bout en bout |
| S3-F8 | Minor (was Major) | naive-reader | 6, `Core/Application` | « chacun journalise » contredit INV-55 | applied |
| S3-F9 | Minor | design-critic, codebase-auditor | CON-04 | La phrase prêtait à `VerifyJwtWithKeySetHandler` des motifs qu'il n'a pas | applied |
| S3-F10 | Minor | design-critic | CON-03, SC-33 | `--jwks` sans valeur | applied : renvoi à `jwt` DEC-29 |
| S3-F11 | Minor | codebase-auditor | CON-13 | L'exception `error` n'a pas de raison écrite | applied : `doc/logs.md:19`, vérifié |
| S3-F12 | Minor | codebase-auditor | CON-04 | Une seconde exception sans décision | decision written (DEC-24) |
| S3-F13 | Minor | codebase-auditor, naive-reader | Glossaire | Marqueurs `new`, ligne « opérateur » | applied |
| S3-F14 | Minor | naive-reader | CON-04 | « heure Unix » et « instant » | applied |
| S3-F15 | Minor | readiness | SC-21 | Given sans étapes | applied |

La revue n'a pas convergé après trois rounds : ce round a écrit deux décisions pour des Major.
