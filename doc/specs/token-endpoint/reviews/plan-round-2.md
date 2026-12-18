# Review plan — round 2

Reviewers: plan-spec-auditor
Verdicts: plan-spec-auditor: FAIL

| Id | Severity | Reviewers | Location | Problem | Decision |
|---|---|---|---|---|---|
| P2-F1 | Blocker | plan-spec-auditor | T08 étape 3 ; T06 étapes 3.7 et 3.8 ; INV-06 | Le bloc Basic de T08 passe avant la règle du paramètre sans valeur : avec un en-tête Basic, `client_secret=` recevrait le cas 6 et `client_id=` le cas 7. Aucun test ne le voit | applied : la règle passe avant la garde dans T06, T08 le redit et gagne le test `it_should_treat_a_body_parameter_without_a_value_as_absent_with_a_basic_header` |
| P2-F2 | Minor (was Major) | plan-spec-auditor | Definition of Done, « Each SC-nn » | La boucle trouve absent le test de garde que T08 supprime | applied : la boucle l'exclut |
| P2-F3 | Minor (was Major) | plan-spec-auditor | Definition of Done, « Données uniques » | `unsupported_grant_type` fait 22 caractères et répond au `grep` des `client_id` littéraux | applied : le `grep` l'exclut |
| P2-F4 | Minor | plan-spec-auditor | T08 étape 3 ; INV-08 | Le texte ne dit pas clairement que le cas 9 vaut aussi avec un en-tête Basic, et aucun test ne le couvre | applied : phrase réécrite, test `it_should_require_a_grant_type_with_a_basic_header` |
| P2-F5 | Minor | plan-spec-auditor | Definition of Done, « Each INV-nn » | La ligne passe à vide si la matrice n'existe pas | applied : `test -f` ajouté |

Le relecteur signale deux constats non rapportés, aucun plus grave que P2-F5.
