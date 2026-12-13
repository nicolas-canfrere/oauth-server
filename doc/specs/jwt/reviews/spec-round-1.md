# Review spec — round 1

Reviewers: naive-reader ×3, design-critic ×3, codebase-auditor, readiness
Verdicts: naive-reader: FAIL, FAIL, FAIL ; design-critic: FAIL, FAIL, FAIL ; codebase-auditor: FAIL ; readiness: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S1-F1 | Blocker | design-critic ×2, readiness | CON-04, §6 | Aucun motif pour un échec d'`openssl_sign` ou une erreur d'`openssl_verify`, alors que la liste est fermée | applied |
| S1-F2 | Major | naive-reader, design-critic ×3 | §4.1 | `hash_equals` [RFC7518-3.2-2] est un MUST hors des invariants, vérifié par une relecture | decision written (DEC-24) |
| S1-F3 | Major | naive-reader, design-critic, codebase-auditor | INV-14, DEC-18, SC-17, SC-38 | La forme publique d'une clé n'a ni contrat ni utilisateur hors des tests | applied (CON-07, DEC-18) |
| S1-F4 | Major | codebase-auditor | DEC-22 | La citation de `doc/logs.md` est fausse : le dépôt veut qu'un refus de sécurité soit journalisé | applied (DEC-22 réécrite, INV-55, SC-41) |
| S1-F5 | Major | naive-reader ×2, design-critic | INV-21 | La règle des URI ne dit rien de la vérification | decision written (DEC-25) |
| S1-F6 | Major | naive-reader ×2 | CON-04, charger une clé | `unsupported_key` et `malformed_key` au même rang, à l'ordre libre | applied |
| S1-F7 | Major | naive-reader ×2, readiness | INV-16, INV-19 | L'écriture JSON du type dans l'en-tête n'est pas définie | applied (DEC-26) |
| S1-F8 | Major | design-critic | §1.2, SC-26, SC-38 | Deux critères de réussite du brief sans scénario | applied |
| S1-F9 | Major | readiness | DEC-19 | La spec ne dit pas comment obtenir une clé OpenSSL pour RSA privée, EC publique et EC privée | applied |
| S1-F10 | Major | readiness | INV-53, CON-01, CON-02 | Argument manquant et option inconnue non couverts | applied |
| S1-F11 | Major | naive-reader | CON-01, CON-02, INV-39 | Motif indéfini pour une option donnée avec une valeur vide | applied |
| S1-F12 | Minor (was Blocker) | design-critic, naive-reader ×2 | INV-03, INV-04, SC-10 | Motif d'un `alg` de JWK qui n'est pas une chaîne | applied |
| S1-F13 | Minor (was Blocker) | naive-reader ×2, codebase-auditor | DEC-08 | « aucun paramètre d'algorithme » contredit `--alg` et `algorithm` | applied |
| S1-F14 | Minor (was Blocker) | readiness | CON-04, CON-05 | `crv` et `oth` sur un autre `kty` : refusés ou ignorés | applied |
| S1-F15 | Minor (was Major) | naive-reader, readiness | SC-38, §4.1 | Rien ne dit comment une commande reçoit l'horloge de test | applied |
| S1-F16 | Minor (was Major) | design-critic ×2 | INV-54 | « pour toute signature P-256 » n'est pas testable | applied |
| S1-F17 | Minor | design-critic ×2, naive-reader | §2, « clé » | « privée si elle peut signer » contredit `key_ops` | applied |
| S1-F18 | Minor | codebase-auditor | §4.1, agilité | Ajouter un algorithme change bien des listes de valeurs | applied |
| S1-F19 | Minor | codebase-auditor | §4.2 | « déjà chargées dans l'image » sans preuve | applied |
| S1-F20 | Minor | readiness | §4.1, DEC-20 | `AGENTS.md:44` cité pour une règle de la ligne 45 | applied |
| S1-F21 | Minor | design-critic ×2 | SC-03, SC-07, SC-08, SC-24, SC-27 | Scénarios jugés redondants | rejected: chacun couvre une cause distincte du même motif, et SC-03 passe par le vrai OpenSSL alors que SC-04 part de DER fabriqués |

Reclassements : S1-F12 à S1-F14 sont des contradictions de texte que CON-04, INV-08 et INV-10 tranchaient déjà.
S1-F15 et S1-F16 précisent une phrase sans changer ce qu'on construit.
