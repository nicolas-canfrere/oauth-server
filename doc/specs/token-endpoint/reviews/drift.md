---
status: accepted
---

# Drift — token-endpoint

| # | Spec id | Kind | Spec says | Code does | Evidence |
|---|---|---|---|---|---|
| X1 | §4.1 (AGENTS.md › Comments) | convention | Tests carry only `// GIVEN`, `// WHEN` and `// THEN` comments. No prose comment justifies a choice | A prose comment justifies the transaction handling: `// The nested transaction keeps the transaction of the test usable after the refusal.` The same line already exists in `ClientTableTest.php`, outside this diff | tests/Infrastructure/Persistence/ClientAuthenticationFailureTableTest.php:46 |
| X2 | §4.1 (CONTRIBUTING › Tests) | convention | A WHEN block holds one action | `it_should_log_no_error_of_the_framework_for_an_oauth_error` sends two requests inside WHEN. `it_should_neither_log_nor_count_a_refusal_of_reading` runs a loop of refusals, reads the state, then sends one more request, all inside WHEN | tests/UserInterface/Http/IssueTokenControllerTest.php:755 and :947 |
| X3 | §4.2 | dependency | "Allowed or to add: none. La feature n'utilise que ce qui est installé", with the list of packages. No PHP extension is named | `mb_check_encoding` (ext-mbstring) is called in `src/`. `composer.json` does not require ext-mbstring | src/UserInterface/Http/TokenRequestResolver.php:79 and :117; composer.json:8-11; doc/specs/token-endpoint/spec.md:300-304 |
| X4 | SC-29 | untested | In each case of SC-01 to SC-24 where a secret is presented, no secret or encoding of it appears in a response, a log or an exception message | The test sends a selection of those cases. SC-19 row 2 (Basic header carrying client C's secret, with body `client_id=<P>`) and row 3 (Basic `a+b:<s>`, with body `client_id=a%20b`) are not sent | tests/UserInterface/PresentedSecretsTest.php:44; doc/specs/token-endpoint/spec.md:1397 |
| X5 | CON-05 (§6, design) | contract | §6 places the CON-05 migration under `Infrastructure/Persistence` (spec.md:884). §4.1 cites `migrations/` as the model for migrations (spec.md:196) | The migration is `migrations/Version20261218100000.php`, outside `Infrastructure/Persistence` | migrations/Version20261218100000.php:10; doc/specs/token-endpoint/spec.md:884 |

## Decisions

Décidées par Nicolas le 19 décembre 2026. Chaque preuve a été vérifiée : aucune n'est fausse.

- X1 : accepter. Le commentaire décrit un comportement de PostgreSQL, ce qu'`AGENTS.md` permet : une instruction refusée
  rend la transaction inutilisable. La relecture de T01 l'avait déjà gardé.
- X2 : accepter. La règle « une seule action » de `CONTRIBUTING.md:27` est enfreinte, sans effet sur ce que les tests
  prouvent. Même décision que pour X3 de `clients`.
- X3 : accepter. `symfony/polyfill-mbstring`, déjà installé, fournit `mb_check_encoding` sans l'extension, que l'image
  contient. Aucune dépendance n'a été ajoutée.
- X4 : corriger le code, tâche T10. Deux lignes du SC-19 étaient citées. La vérification de la preuve, puis la première
  relecture de T10, en ont montré d'autres : T10 joue toutes les lignes des SC-01 à SC-24 qui présentent un secret.
- X5 : corriger la spec. La section 6 place maintenant la migration dans `migrations/`, comme la section 4.1. Aucun
  invariant, scénario ni contrat ne change, donc pas de `DEC`. Nicolas a approuvé à nouveau la spec.

# Second contrôle, après T10

Fait le 19 décembre 2026 sur le commit `25bd1de`, par un nouvel auditeur qui n'a pas lu le premier rapport. Ses
divergences sont numérotées de X6 à X8 (X1 à X3 dans son rapport).

| # | Spec id | Kind | Spec says | Code does | Evidence |
|---|---|---|---|---|---|
| X6 | SC-31 (adapter part) | untested | After a failure noted at `t` for one couple and a failure noted at `t + 300` for another couple, the table keeps only the row of the second couple. | The test runs three couples, at `T0`, `T0 + 299` and `T0 + 300`, and expects two rows to remain. The two-couple sequence written in the spec is not run. | tests/Infrastructure/Persistence/DbalAuthenticationFailureCounterTest.php:16 |
| X7 | SC-29 | untested | For each case of SC-01 to SC-24 where a secret is presented, no secret or base64 form of it appears in a response, a log or an exception message. | The test sends a hand-picked list of requests. Some cases are not sent, for example the SC-16 header `Authorization: Basic base64(a%3Ab:p+q)`. | tests/UserInterface/PresentedSecretsTest.php:44 |
| X8 | §4.1, repository rule (AGENTS.md, "Comments") | convention | Code comments are limited to the `// GIVEN`, `// WHEN`, `// THEN` blocks, plus behaviour forced by an external dependency or platform. | The new test has a comment explaining a transaction behaviour: "The nested transaction keeps the transaction of the test usable after the refusal." Whether it falls under the external-dependency exception is a judgement. The same comment exists in the unchanged file tests/Infrastructure/Persistence/ClientTableTest.php:46. | tests/Infrastructure/Persistence/ClientAuthenticationFailureTableTest.php:46 |

## Decisions du second contrôle

Décidées par Nicolas le 19 décembre 2026. Chaque preuve a été vérifiée : aucune n'est fausse. X4 est corrigée par T10, et
X5 dans la spec.

- X6 : accepter. Le test contient le cas de la spec, et prouve en plus qu'un compteur encore valable est gardé.
- X7 : accepter. SC-16 se vérifie sur la requête lue, qui ne produit ni réponse ni log. Un secret encodé comme un
  formulaire et présenté par Basic est contrôlé avec le cas de l'annexe B (SC-14).
- X8 : accepter, même décision que pour X1.
