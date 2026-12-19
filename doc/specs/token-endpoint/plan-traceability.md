# Traceability — token-endpoint

Spec: /home/nicolas/Documents/PHP/oauth-server/doc/specs/token-endpoint/spec.md
Plan: /home/nicolas/Documents/PHP/oauth-server/doc/specs/token-endpoint/plan.md

| Spec id | Kind | Short text | Tasks | Tests | Status |
|---|---|---|---|---|---|
| INV-01 | invariant | Méthode autre que POST : 405 avec `Allow: POST` | T06 | via SC-22 | covered |
| INV-02 | invariant | Paramètres lus dans le corps brut | T06 | via SC-01, SC-14 | covered |
| INV-03 | invariant | Jamais de paramètre lu dans l'URL | T06 | via SC-11 | covered |
| INV-04 | invariant | Paramètre inconnu ignoré | T06 | via SC-08, SC-13 | covered |
| INV-05 | invariant | Noms de paramètres comparés octet par octet | T06 | via SC-08, SC-10 | covered |
| INV-06 | invariant | Paramètre connu sans valeur traité comme absent | T06, T08 | via SC-06, SC-09 | covered |
| INV-07 | invariant | Paramètre connu répété : `invalid_request` | T06 | via SC-07 | covered |
| INV-08 | invariant | Sans `grant_type` : `invalid_request` | T06, T08 | via SC-06, SC-10 | covered |
| INV-09 | invariant | Mauvais `Content-Type` ou UTF-8 invalide : `invalid_request` | T06 | via SC-12, SC-13 | covered |
| INV-10 | invariant | Basic coupé au premier `:`, chaque partie décodée | T08 | via SC-02, SC-14, SC-15, SC-16 | covered |
| INV-11 | invariant | Double présentation : `invalid_request` | T06, T08 | via SC-19 | covered |
| INV-12 | invariant | En-tête `Authorization` non Basic, illisible, ou sans identifiant : `invalid_client` | T06, T08 | via SC-17, SC-18, SC-21, SC-33 | covered |
| INV-13 | invariant | Client confidentiel jamais identifié sans son secret | T03 | via SC-04, SC-05 | covered |
| INV-14 | invariant | Client public présentant un secret jamais identifié | T03 | via SC-04, SC-05 | covered |
| INV-15 | invariant | Client désactivé jamais identifié | T03 | via SC-04, SC-05 | covered |
| INV-16 | invariant | Client actif identifié si son couple n'est pas bloqué | T03, T04, T08 | via SC-01, SC-02, SC-03 | covered |
| INV-17 | invariant | Échec d'authentification : `invalid_client` | T06 | via SC-04, SC-05 | covered |
| INV-18 | invariant | Échecs d'authentification à réponses identiques | T06, T08, T09 | via SC-04, SC-05, SC-24 | covered |
| INV-19 | invariant | `invalid_client` en `401` avec défi si en-tête `Authorization`, sinon `400` | T05, T06, T08 | via SC-04, SC-05, SC-17, SC-21 | covered |
| INV-20 | invariant | Client identifié reçoit `unsupported_grant_type` | T06 | via SC-01, SC-02, SC-03 | covered |
| INV-21 | invariant | Client non identifié ne reçoit jamais `unsupported_grant_type` | T06 | via SC-23 | covered |
| INV-22 | invariant | Erreur OAuth en JSON, `no-store`, membres `error` et `error_description` | T05, T06 | via SC-01, SC-04, SC-05, SC-06, SC-17; direct: `it_should_render_an_oauth_error_as_a_json_object_that_is_never_stored` in tests/UserInterface/Http/OAuthErrorListenerTest.php | covered |
| INV-23 | invariant | Textes d'erreur en caractères permis, sans valeur reçue | T09 | via SC-29, SC-36 | covered |
| INV-24 | invariant | Couple bloqué : échec même avec le bon secret | T04, T09 | via SC-24 | covered |
| INV-25 | invariant | Échec compté pour son couple, sauf `throttled` | T04, T09 | via SC-24 | covered |
| INV-26 | invariant | `client_id` mal formé jamais compté | T04, T09 | via SC-27 | covered |
| INV-27 | invariant | Succès ne crée ni ne change de compteur | T04 | via SC-28 | covered |
| INV-28 | invariant | Couple débloqué à 300 s, nouvelle fenêtre à l'échec suivant | T04 | via SC-25 | covered |
| INV-29 | invariant | Échecs d'un couple ne bloquent pas un autre couple | T04 | via SC-26 | covered |
| INV-30 | invariant | Un log par échec, `notice` ou `warning` pour `throttled`, avec le contexte | T03, T04, T06, T09 | via SC-04, SC-24, SC-27 | covered |
| INV-31 | invariant | Secret présenté absent des logs, exceptions et réponses | T03, T09 | via SC-29 | covered |
| INV-32 | invariant | Aucun refus pour la longueur d'une valeur | T09 | via SC-27 | covered |
| INV-33 | invariant | Refus de lecture et succès n'écrivent pas de log d'échec ; refus de lecture ne compte pas | T03, T06, T09 | via SC-30, SC-01 | covered |
| INV-40 | invariant | Double en mémoire et adaptateur passent la même suite de contrat | T02 | via SC-31 | covered |
| INV-42 | invariant | Adaptateur supprime les compteurs expirés à chaque échec noté | T02 | via SC-31 | covered |
| INV-43 | invariant | Classe `UserInterface` ne dépend pas de `Core/Domain` | T06 | outil `make deptrac` (section Test strategy, « Outils ») | covered |
| INV-44 | invariant | `openapi.yaml` généré et valide | T06 | outils `make openapi-check`, `make openapi-lint` (section Test strategy, « Outils ») | covered |
| INV-45 | invariant | Table et colonnes de CON-05 commentées | T01 | via SC-34 | covered |
| INV-46 | invariant | Exception non OAuth jamais rendue au format OAuth | T05 | via SC-35 | covered |
| SC-01 | scenario | Client confidentiel présente son secret dans le corps | T03, T06 | `it_should_identify_a_confidential_client_that_presents_its_secret` in tests/Core/Application/Clients/AuthenticateClientHandlerTest.php; `it_should_refuse_the_grant_of_a_confidential_client_that_presents_its_secret_in_the_body` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-02 | scenario | Client confidentiel présente son secret par Basic | T08 | `it_should_refuse_the_grant_of_a_confidential_client_that_presents_its_secret_by_basic` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-03 | scenario | Client public reconnu par son `client_id` | T03, T06 | `it_should_identify_a_public_client_that_presents_no_secret` in tests/Core/Application/Clients/AuthenticateClientHandlerTest.php; `it_should_refuse_the_grant_of_a_public_client_that_presents_its_client_id` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-04 | scenario | Échecs d'authentification par le corps ont la même réponse | T03, T06 | `it_should_refuse_an_authentication_and_log_its_cause` in tests/Core/Application/Clients/AuthenticateClientHandlerTest.php; `it_should_answer_every_failed_authentication_by_the_body_alike_and_log_its_cause` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-05 | scenario | Échecs d'authentification par Basic, en 401 | T08 | `it_should_answer_every_failed_authentication_by_basic_alike_with_a_challenge` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-06 | scenario | `grant_type` absent ou sans valeur | T06 | `it_should_refuse_a_request_without_a_grant_type` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-07 | scenario | Paramètre connu répété refusé | T06 | `it_should_refuse_a_request_that_repeats_a_known_parameter` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-08 | scenario | Paramètre inconnu ignoré | T06 | `it_should_ignore_an_unknown_parameter` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-09 | scenario | `client_secret` sans valeur absent | T06 | `it_should_treat_a_client_secret_without_a_value_as_absent` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-10 | scenario | Noms de paramètres sensibles à la casse | T06 | `it_should_compare_parameter_names_case_sensitively` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-11 | scenario | Identifiants dans l'URL jamais lus | T06 | `it_should_never_read_credentials_in_the_url` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-12 | scenario | Type de contenu doit être celui des formulaires | T06 | `it_should_require_the_form_content_type` in tests/UserInterface/Http/IssueTokenControllerTest.php; `it_should_refuse_a_request_without_a_content_type` in tests/UserInterface/Http/TokenRequestResolverTest.php | covered |
| SC-13 | scenario | Valeur non UTF-8 refusée pour un paramètre connu seulement | T06 | `it_should_refuse_a_known_parameter_value_that_is_not_utf_8` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-14 | scenario | Exemple d'encodage de l'annexe B décodé | T06, T08 | `it_should_decode_the_form_encoding_example_of_the_draft_in_the_body` in tests/UserInterface/Http/IssueTokenControllerTest.php; `it_should_decode_the_form_encoding_example_of_the_draft_in_the_basic_header` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-15 | scenario | Exemple Basic du brouillon lu | T08 | `it_should_read_the_basic_example_of_the_draft` in tests/UserInterface/Http/TokenRequestResolverTest.php | covered |
| SC-16 | scenario | Schéma Basic en minuscules, secret contenant `:` | T08 | `it_should_read_the_variants_of_the_basic_header` in tests/UserInterface/Http/TokenRequestResolverTest.php | covered |
| SC-17 | scenario | Autre schéma que Basic refusé | T06 | `it_should_refuse_an_authentication_scheme_other_than_basic` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-18 | scenario | En-tête Basic illisible refusé | T08 | `it_should_refuse_a_basic_header_that_it_cannot_read` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-19 | scenario | Deux présentations, ou présentation incomplète, refusées | T06, T08 | `it_should_refuse_a_client_secret_without_a_client_id` in tests/UserInterface/Http/IssueTokenControllerTest.php; `it_should_refuse_a_double_or_incomplete_presentation` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-20 | scenario | Même `client_id` dans l'en-tête et le corps accepté | T08 | `it_should_accept_the_same_client_id_in_the_basic_header_and_in_the_body` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-21 | scenario | Requête sans `client_id` refusée | T06 | `it_should_refuse_a_request_that_presents_no_client_id` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-22 | scenario | Autre méthode que POST refusée | T06 | `it_should_refuse_another_method_than_post` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-23 | scenario | Client inconnu n'apprend pas que le grant n'est pas géré | T06 | `it_should_never_tell_an_unidentified_client_that_the_grant_is_unsupported` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-24 | scenario | Au dixième échec, le couple est bloqué | T04, T09 | `it_should_block_a_couple_at_the_tenth_failure_whatever_the_cause` and `it_should_refuse_the_right_secret_while_the_couple_is_blocked` in tests/Core/Application/Clients/AuthenticateClientHandlerTest.php; `it_should_block_a_couple_at_the_tenth_failure_with_the_common_answer`, `it_should_block_a_couple_at_the_tenth_failure_by_basic` and `it_should_refuse_the_right_secret_of_a_blocked_couple` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-25 | scenario | Fin de fenêtre : le couple n'est plus bloqué | T04 | `it_should_identify_the_client_again_once_the_window_is_over` in tests/Core/Application/Clients/AuthenticateClientHandlerTest.php | covered |
| SC-26 | scenario | Couple bloqué ne bloque pas les autres | T04 | `it_should_not_block_another_couple` in tests/Core/Application/Clients/AuthenticateClientHandlerTest.php | covered |
| SC-27 | scenario | `client_id` mal formé ou très long jamais compté | T04, T09 | `it_should_never_count_a_client_id_that_is_not_well_formed` in tests/Core/Application/Clients/AuthenticateClientHandlerTest.php and in tests/UserInterface/Http/IssueTokenControllerTest.php; `it_should_answer_a_long_value_by_the_answer_of_its_value` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-28 | scenario | Succès ne change pas le compteur | T04 | `it_should_not_change_the_counter_on_a_success` in tests/Core/Application/Clients/AuthenticateClientHandlerTest.php | covered |
| SC-29 | scenario | Secret présenté ne sort jamais | T09 | `it_should_never_let_a_presented_secret_out` in tests/UserInterface/PresentedSecretsTest.php | covered |
| SC-30 | scenario | Refus de lecture n'écrit ni log d'échec ni compteur | T09 | `it_should_neither_log_nor_count_a_refusal_of_reading` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-31 | scenario | Double et adaptateur des compteurs tiennent le même contrat | T02 | `it_should_not_block_a_couple_without_a_failure`, `it_should_block_a_couple_at_the_tenth_failure`, `it_should_block_a_couple_until_the_end_of_its_window`, `it_should_not_move_the_end_of_the_window_with_a_later_failure`, `it_should_open_a_new_window_with_the_first_failure_after_the_end`, `it_should_not_block_another_couple` in tests/Core/Domain/Clients/AbstractAuthenticationFailureCounterTestCase.php (suite héritée par tests/TestDoubles/Core/Domain/Clients/InMemoryAuthenticationFailureCounterTest.php et tests/Infrastructure/Persistence/DbalAuthenticationFailureCounterTest.php); `it_should_remove_the_expired_counters_of_every_couple_when_it_records_a_failure` and `it_should_restart_the_expired_counter_of_a_couple_at_one_failure` in tests/Infrastructure/Persistence/DbalAuthenticationFailureCounterTest.php | covered |
| SC-33 | scenario | Entre deux défauts, l'ordre des cas décide | T08 | `it_should_answer_by_the_first_case_that_applies` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |
| SC-34 | scenario | Table des compteurs et ses colonnes commentées | T01 | `it_should_leave_no_table_and_no_column_without_a_comment` in tests/Infrastructure/Persistence/SigningKeyTableTest.php | covered |
| SC-35 | scenario | Écouteur ne rend que l'exception d'erreur OAuth | T05 | `it_should_leave_any_other_exception_without_a_response` in tests/UserInterface/Http/OAuthErrorListenerTest.php | covered |
| SC-36 | scenario | Textes d'erreur n'utilisent que les caractères permis | T09 | `it_should_only_use_the_characters_allowed_in_an_error` in tests/UserInterface/Http/IssueTokenControllerTest.php | covered |

## Gaps

None.
