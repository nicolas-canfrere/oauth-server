# Review spec — round 2

Reviewers: naive-reader, design-critic, codebase-auditor, readiness
Verdicts: naive-reader: FAIL ; design-critic: FAIL ; codebase-auditor: PASS ; readiness: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S2-F1 | Major | design-critic, readiness | CON-04 « Signer un JWT », §8.1 | Le refus `invalid_key` sur échec d'`openssl_sign` n'a aucun test possible | applied (INV-41, DEC-27, SC-42) |
| S2-F2 | Major | design-critic, readiness | INV-55 | La clause sur `SignJwtHandler` n'est vérifiée par rien, et l'invariant porte trois règles | applied (INV-55 réduit, INV-56) |
| S2-F3 | Major | design-critic | CON-07, DEC-18, INV-14 | La forme publique d'une clé serait hors périmètre | rejected: choix délibéré de l'utilisateur au round 1 (S1-F3), écrit dans DEC-18 avec ses alternatives et sa raison |
| S2-F4 | Minor (was Blocker) | naive-reader, readiness | INV-39, INV-53 | Motif d'une tolérance qui n'est pas un entier | applied |
| S2-F5 | Minor (was Blocker) | readiness | INV-08, CON-04, SC-10 | Motif d'un `crv` absent ou qui n'est pas une chaîne | applied |
| S2-F6 | Minor (was Major) | readiness | INV-32, CON-03 | Distinguer `{}` de `[]` ; clés numériques des tableaux rendus | applied |
| S2-F7 | Minor | design-critic | §1.2 | « Les exemples chiffrés des RFC » ne borne pas la liste | applied |
| S2-F8 | Minor | design-critic, codebase-auditor | §4.2 | `psr/log` et `psr/clock` absents de la liste des dépendances | applied |
| S2-F9 | Minor | naive-reader | §2 | « jeton » non défini ; « tolérance » sans son nom de code | applied |
| S2-F10 | Minor | naive-reader | Q-01 | Numéros du brief cités sans leur origine | applied |
| S2-F11 | Minor | naive-reader | DEC-24 | « le plan » et « Definition of Done » non définis dans la spec | applied |
| S2-F12 | Minor | codebase-auditor | DEC-22 | `doc/logs.md:25` cité pour le niveau `info`, qui est ligne 16 | applied |
| S2-F13 | Minor | codebase-auditor | §2, « vecteur » | Fichier existant marqué « new » | applied |
| S2-F14 | Minor | codebase-auditor | §8.1 | En `dev`, le handler `console` affiche le canal `app` à partir de `-v` | applied |
| S2-F15 | Minor | naive-reader | INV-51 | Pas de « et rien d'autre », contrairement à INV-50 | applied |
| S2-F16 | Minor | design-critic, codebase-auditor | INV-04, INV-08, INV-10, INV-11 | Plusieurs règles par invariant | rejected: scinder renumérote huit invariants sans changer ce qu'on construit ; CON-04 porte une cause par ligne |

Reclassements : S2-F4 et S2-F5 sont des contradictions de texte que CON-03 (`leeway` typé `int`), CON-04 et SC-10
tranchaient déjà. S2-F6 précise une contrainte et un type sans changer le comportement.
