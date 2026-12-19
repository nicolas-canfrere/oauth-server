# Review spec — round 2

Reviewers: naive-reader, design-critic, codebase-auditor, readiness
Verdicts: naive-reader: FAIL, design-critic: FAIL, codebase-auditor: FAIL, readiness: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S2-F1 | Blocker | design-critic, readiness, naive-reader | 1.2, DEC-06, INV-16, INV-20, glossaire | « Authentifié » a deux sens : un client public est dit authentifié dans les invariants et seulement identifié dans DEC-06 ; le but dit que l'authentification se fait par le secret | applied : le résultat du CON-03 devient « client identifié » (`IdentifiedClient`, champ `authenticated`) ; invariants, but et scénarios alignés ; comportement inchangé |
| S2-F2 | Major | naive-reader | CON-02 | Un en-tête `Authorization` de valeur vide est-il présent ? | applied : présent, cas 4 du CON-01 ; ligne ajoutée au SC-17 |
| S2-F3 | Major | codebase-auditor | SC-32, INV-41 | Le scénario à deux connexions ne peut pas tourner sous la transaction annulée de chaque test | decision written (DEC-28) : INV-41 et SC-32 retirés, règle de conception non testée, comme dans `keys` |
| S2-F4 | Minor (was Major) | readiness | INV-07 à INV-12, SC-33 | Les invariants restent faux pris à la lettre ; le SC-33 dit vérifier l'INV-08 | applied : « sauf si un cas précédent du CON-01 s'applique » ; INV-08 sort du SC-33 |
| S2-F5 | Minor (was Major) | naive-reader | CON-03, lignes 3 et 4 | Un client public désactivé qui présente un secret relève de deux lignes | applied : ligne 3, actif ou désactivé |
| S2-F6 | Minor (was Major) | naive-reader | Section 6 | Les classes de la lecture, de l'exception et de l'écouteur n'ont pas de nom | rejected: la spec fixe les contrats, le plan nomme les classes et les fichiers |
| S2-F7 | Minor | design-critic | DEC-14 | L'option d'un lecteur et d'un rendu partagés n'est pas écartée | applied |
| S2-F8 | Minor | design-critic | SC-04, SC-06, SC-30 | Scénarios jugés redondants | rejected: l'ancien secret est un critère nommé du brief ; SC-30 seul vérifie qu'un refus de lecture ne compte pas ; `grant_type=` et `grant_type` sont deux branches de la lecture |
| S2-F9 | Minor | design-critic | DEC-08, CON-03 | Une adresse IP vide forme un seul couple | applied |
| S2-F10 | Minor | design-critic | DEC-07 | Les lignes citées de `symfony/rate-limiter` ne sont pas dans le dépôt | applied : adresse du fichier |
| S2-F11 | Minor | readiness | INV-19 | Un défi Basic répond à un en-tête `Bearer` | applied : renvoi à DEC-18 |
| S2-F12 | Minor | readiness | INV-25, INV-30, SC-24 | Aucun scénario ne compte ni ne journalise un échec présenté par Basic | applied |
| S2-F13 | Minor | readiness | DEC-27 | Aucun scénario pour une panne de la base | rejected: DEC-27 l'exclut, aucun comportement de la feature à vérifier |
| S2-F14 | Minor | codebase-auditor | DEC-22 | Le motif nouveau entre dans une liste que `clients` CON-04 dit fermée | applied |
| S2-F15 | Minor | codebase-auditor | CON-04 | « Vit avec `InMemoryClientStore.php` » peut se lire « dans ce fichier » | applied |
| S2-F16 | Minor | codebase-auditor | CON-05 | Aucun invariant n'exige les commentaires de la table | applied : INV-45, SC-34, vérifiés par un test existant |
| S2-F17 | Minor | codebase-auditor | 4.1 | Le texte de `OAUTH21-18-1.5-1`, `1.5-2` et `3.2-6` manque | applied |

Note : le `naive-reader` de ce round n'a pas lu le standard, que le prompt ne lui permettait pas de lire.
