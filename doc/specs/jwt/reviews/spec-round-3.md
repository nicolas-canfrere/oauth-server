# Review spec — round 3

Reviewers: naive-reader, design-critic, codebase-auditor, readiness
Verdicts: naive-reader: FAIL ; design-critic: FAIL ; codebase-auditor: FAIL ; readiness: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S3-F1 | Major | design-critic | CON-06 | Un nombre hors de portée (`1e400`) est décodé en `INF` : un `exp` infini n'expire jamais | applied |
| S3-F2 | Major | design-critic | DEC-18, CON-07 | La forme publique d'une clé serait hors périmètre | rejected: choix délibéré de l'utilisateur (S1-F3), écrit dans DEC-18 ; même constat que S2-F3 |
| S3-F3 | Minor (was Major) | naive-reader, readiness | §6, §6.1, CON-04 | §6 fait vérifier le JWS avant les attentes, CON-04 contrôle d'abord les attentes et la clé | applied |
| S3-F4 | Minor (was Major) | codebase-auditor | §4.2 | `composer.lock` à régénérer avec `composer.json` | applied |
| S3-F5 | Minor | naive-reader | INV-15, SC-18 | « la valeur » d'un membre secret, sous quelle forme | applied |
| S3-F6 | Minor | naive-reader | DEC-24 | Liste de contrôle citée mais absente de la spec | applied (§8.3) |
| S3-F7 | Minor | readiness, naive-reader | §2, INV-20, INV-32, CON-06, §4.1 | « type » a deux sens ; « contenu », CRAP et MSI non définis | applied |
| S3-F8 | Minor | readiness | SC-05 | Le jeton attendu n'a pas de source | applied |
| S3-F9 | Minor | readiness | CON-03 | L'exception de refus de `Core/Application` n'a pas de nom | applied (`JwtRefusedException`) |
| S3-F10 | Minor | codebase-auditor | Q-04, INV-55 | Message du log laissé libre, contre `doc/logs.md:30` | applied (DEC-22) |
| S3-F11 | Minor | design-critic | §6 | Propriétaire de la liste des motifs | applied (le domaine) |
| S3-F12 | Minor | codebase-auditor | §1.3 | La détection du rejeu n'est pas dans les non-objectifs | applied |
| S3-F13 | Minor | codebase-auditor | CON-03 | `token` décrit comme « le JWT » | applied |
| S3-F14 | Minor | codebase-auditor, design-critic | SC-39, INV-52, DEC-22 | Sortie standard vide sans environnement nommé | applied |
| S3-F15 | Minor | naive-reader, readiness | §8.1, §4.1 | Flux du handler `console` en `dev` ; identifiant du service d'horloge à remplacer en test | rejected: câblage des tests, que le plan fixe |
| S3-F16 | Minor | design-critic | DEC-19, §4.1 | Noms de paramètres d'`openssl_pkey_new` et règles de test dans la spec | rejected: demandés par le `readiness` du round 1 (S1-F9) pour pouvoir démarrer |

Reclassements : S3-F3 est une contradiction de texte que l'INV-40 tranchait (l'ordre du CON-04 fait foi). S3-F4
ajoute une ligne sans changer ce qu'on construit.

Arrêt de la boucle après le troisième round, sur décision de l'utilisateur : S3-F1 est appliqué sans round 4.
Écarts acceptés : S2-F3 et S3-F2 (CON-07 contesté), S2-F16 (invariants à plusieurs règles), S3-F15, S3-F16.
