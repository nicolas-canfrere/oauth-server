# Review spec — round 1

Reviewers: naive-reader ×3, design-critic ×3, codebase-auditor, readiness
Verdicts: naive-reader: FAIL, FAIL, FAIL ; design-critic: FAIL, FAIL, FAIL ; codebase-auditor: FAIL ; readiness: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| S1-F1 | Blocker | naive-reader ×2, codebase-auditor | 1.3, DEC-02, section 6 | Le non-goal et DEC-02 interdisent toute modification de `Core/Domain/Clients`, où le CON-04 ajoute un port | applied : le non-goal et DEC-02 visent les classes existantes ; le port du CON-04 est le seul ajout |
| S1-F2 | Blocker | readiness, design-critic, naive-reader | INV-08, INV-11, INV-12, INV-20, CON-01 | Plusieurs invariants exigent deux réponses pour une même requête, l'ordre du CON-01 n'étant pas dans les invariants | applied : l'ordre du CON-01 arbitre (tête de la section 3), INV-12 resserré, SC-33 ajouté |
| S1-F3 | Major | design-critic ×2 | 1.2, DEC-04, DEC-10 | La durée de la réponse distingue un couple bloqué, un client inconnu et un secret faux ; la spec ne dit ni qu'elle l'égalise ni qu'elle l'accepte | decision written (DEC-10) : durée non égalisée, risque ajouté en 8.1 |
| S1-F4 | Major | design-critic | 1.2, DEC-04, DEC-13 | Un `client_id` seul révèle qu'un client public actif existe | decision written (DEC-06) : conséquence acceptée ; DEC-13 resserré |
| S1-F5 | Major | design-critic | DEC-06, `OAUTH21-18-2.2-2` | Un client public est dit authentifié par son `client_id` seul | decision written (DEC-06) : identifié, pas authentifié au sens du §2.2 |
| S1-F6 | Major | design-critic | CON-02, DEC-06 | Un client public qui envoie un en-tête Basic sans mot de passe : illisible, ou sans secret ? | decision written (DEC-19) : illisible ; ligne ajoutée au SC-18 |
| S1-F7 | Major | design-critic | DEC-18 | Un défi Basic répond à un en-tête `Bearer`, alors que l'exigence demande un défi du schéma utilisé | decision written (DEC-18) |
| S1-F8 | Major | naive-reader, design-critic | DEC-11 | « La règle reste » : la route doit-elle l'appliquer ? | applied : règle de déploiement, sans code ni test |
| S1-F9 | Major | naive-reader ×3, design-critic, readiness | CON-03, lignes 7 et 8 | Un client confidentiel désactivé sans secret est journalisé `missing_secret`, un client public désactivé `disabled_client` | applied : sans secret, l'état passe en premier ; ligne ajoutée au SC-04 |
| S1-F10 | Major | design-critic ×2, naive-reader ×2 | INV-14, CON-03 | La correspondance entre les réponses de `verify` et les causes n'est pas écrite ; l'INV-14 ne se teste pas en entier | applied : table de correspondance, INV-14 réduit |
| S1-F11 | Major | readiness, codebase-auditor | CON-05 | « Une seule instruction » puis une suppression ; la suppression peut-elle effacer la ligne rouverte ? | applied : deux instructions ordonnées ; cas ajouté au SC-31 |
| S1-F12 | Major | readiness | INV-25, SC-24 | Le compte n'est testé que pour `wrong_secret` | applied : SC-24 devient un plan de scénario sur les cinq causes |
| S1-F13 | Major | readiness | INV-44 | `make openapi-check` ne prouve pas que la route décrit le CON-01 | applied : INV-44 limité à « généré et valide » |
| S1-F14 | Minor (was Blocker) | naive-reader | CON-05 | Ni version ni cas d'erreur | applied |
| S1-F15 | Minor (was Major) | naive-reader ×2 | 8.1 | Une mitigation renvoie à « la seconde partie du chapitre », absente de la spec | applied : renvoi à la mesure de 4.1 et à Q-14 |
| S1-F16 | Minor (was Major) | naive-reader ×2 | CON-03 | L'opération de recherche du stockage n'est pas nommée, ni son comportement pour un `client_id` mal formé | applied |
| S1-F17 | Minor (was Major) | naive-reader, design-critic | INV-32, DEC-20 | Un corps de plus de `post_max_size` est refusé à cause de sa longueur | applied : INV-32 vise la valeur d'un paramètre |
| S1-F18 | Minor | design-critic, naive-reader | DEC-12, DEC-13, section 7 | « Refus d'authentification » pour « échec d'authentification » ; « réponse commune » hors glossaire | applied |
| S1-F19 | Minor | codebase-auditor | Préambule | `clients` dite « déjà livrée », sa spec est `in-progress` | applied |
| S1-F20 | Minor | codebase-auditor | Glossaire | Les lignes citées attribuent les termes à `keys` et `jwt` | applied |
| S1-F21 | Minor | codebase-auditor | DEC-25 | La spec ne dit pas si `doc/modules/http-api.md` change | applied : il ne change pas |
| S1-F22 | Minor | design-critic | SC-04 | La ligne « ancien secret » vérifie la même branche que « secret faux » | rejected: le brief en fait un critère de succès nommé |
| S1-F23 | Minor | design-critic | 4.1, comportements mesurés | Table et script jugés hors de proportion | rejected: un comportement constaté par un essai cite le code exécuté et l'étendue de l'essai |
