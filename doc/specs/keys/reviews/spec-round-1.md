# Review spec — round 1

Reviewers: naive-reader ×3, design-critic ×3, codebase-auditor, readiness
Verdicts: naive-reader: FAIL, FAIL, FAIL ; design-critic: FAIL, FAIL, FAIL ; codebase-auditor: FAIL ; readiness: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S1-F1 | Blocker | readiness, codebase-auditor, naive-reader ×3, design-critic ×3 | CON-06, INV-33, CON-12 | CON-06 donne une 500 du framework pour un délai d'annonce négatif, INV-33 exige `invalid_configuration` ; aucun scénario pour la route | applied : `GetJwkSetHandler` refuse, la route répond 500 ; ligne ajoutée à SC-25, scénario ajouté à SC-26 |
| S1-F2 | Major | readiness, design-critic ×3, naive-reader | 8.1, INV-24, INV-53, CON-05 | Deux activations concurrentes échouent « par une erreur non traduite en motif » ; rien sur une clé supprimée entre la lecture et l'écriture | decision written (DEC-22) : verrou des lignes de l'algorithme, trois résultats de l'opération du port, pas de motif nouveau |
| S1-F3 | Minor (was Blocker) | naive-reader ×3, design-critic ×3, codebase-auditor, readiness | SC-08 | L'en-tête attendu portait un `é` brut, contre INV-10 (`é`) | applied. L'échappement avait été décodé par l'outil d'écriture de l'éléphant ; INV-10 tranchait déjà |
| S1-F4 | Minor (was Blocker) | readiness, codebase-auditor | CON-04 | Quel type d'exception lève `SignJwtWithServerKeyHandler` pour les motifs de clé | applied : `JwtRefusedException` pour tout motif. Le texte le disait, sans nommer les motifs |
| S1-F5 | Minor (was Blocker) | codebase-auditor, naive-reader ×3 | SC-31 | Le Given activait K1 à sa création sans forcer, contre INV-23 | applied : étapes écrites une à une |
| S1-F6 | Minor (was Major) | naive-reader | DEC-13, CON-13 | Niveau de log d'une activation forcée après le délai | applied : DEC-13 alignée sur CON-13 |
| S1-F7 | Minor (was Major) | naive-reader | Glossaire, « supprimer » | « Seul moyen » alors que purger sort aussi une clé du JWK Set | applied |
| S1-F8 | Minor (was Major) | design-critic, naive-reader | CON-09, INV-14, SC-10 | Le cas U+0000 n'a ni invariant propre ni scénario | applied : ligne ajoutée à SC-10 ; INV-14 le couvre (« pas un objet JSON ») |
| S1-F9 | Minor (was Major) | design-critic | DEC-02 | `ES256` n'est demandé par aucun but | rejected: DEC-02 est une décision de Nicolas, avec ses alternatives. Le but 1.2 nomme désormais les deux algorithmes |
| S1-F10 | Minor | codebase-auditor, design-critic ×2 | 4.1 | `Key.php:154` n'appelle pas `openssl_sign` | applied : `OpenSslPrivateKey.php:24`, vérifié |
| S1-F11 | Minor | naive-reader | 4.2 | `ext-sodium` absente des dépendances | applied |
| S1-F12 | Minor | naive-reader | CON-05 | Les motifs hérités de `jwt` ne sont pas nommés | applied |
| S1-F13 | Minor | design-critic | DEC-08 | Aucune alternative ne discute le caractère réglable des délais | applied : « deux constantes » écartée, avec sa raison |
| S1-F14 | Minor | design-critic | CON-01, purge | Atomicité de la purge non dite | applied |
| S1-F15 | Minor | readiness | DEC-05, SC-03 | « JWK privée » pour « JWK privée générée » | applied dans DEC-05 ; « clé publique » reste, c'est un terme de `jwt` |
