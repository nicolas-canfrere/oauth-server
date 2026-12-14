# Traceability — keys

Spec: /home/nicolas/Documents/PHP/oauth-server/doc/specs/keys/spec.md
Plan: /home/nicolas/Documents/PHP/oauth-server/doc/specs/keys/plan.md

| Spec id | Kind | Short text | Tasks | Tests | Status |
|---|---|---|---|---|---|
| INV-01 | invariant | Empreinte = SHA-256 base64url de la forme minimale | T02 | via SC-01, SC-02 | covered |
| INV-02 | invariant | Empreinte indépendante des autres membres de la JWK | T02 | via SC-03 | covered |
| INV-03 | invariant | Empreinte d'une clé `oct` refusée | T02 | via SC-04 | covered |
| INV-04 | invariant | Clé sans empreinte (octet nul, coordonnée courte) refusée | T02 | via SC-04 | covered |
| INV-05 | invariant | Forme publique avec `use: sig`, membres dans l'ordre | T03 | via SC-05 | covered |
| INV-06 | invariant | Création RS256 (2 048 bits, `AQAB`) et ES256 (P-256), autre alg refusé | T05 | via SC-06 | covered |
| INV-07 | invariant | JWK privée générée : membres exacts, `kid` = empreinte | T05 | via SC-06 | covered |
| INV-08 | invariant | `x`, `y`, `d` EC sur 32 octets | T05 | via SC-07 | covered |
| INV-09 | invariant | JWK privée générée se charge, signe et vérifie | T05 | via SC-06, SC-07 | covered |
| INV-10 | invariant | En-tête JWT avec `kid` (json_encode sans option) | T04 | via SC-08 | covered |
| INV-11 | invariant | Signer seulement avec la clé active, sinon `no_active_key` | T10 | via SC-16, SC-23 | covered |
| INV-12 | invariant | JWK Set écrit sans aucun membre privé | T11 | via SC-09 | covered |
| INV-13 | invariant | JWK Set publié = toutes les clés du serveur, dans l'ordre | T11 | via SC-09, SC-16 | covered |
| INV-14 | invariant | Lecture d'un JWK Set mal formé refusée (`malformed_key_set`) | T06 | via SC-10 | covered |
| INV-15 | invariant | Membres inconnus ignorés, doublon : dernière valeur | T06 | via SC-11 | covered |
| INV-16 | invariant | Élément `keys` ignoré s'il n'est pas chargeable ou est `oct` | T06 | via SC-11 | covered |
| INV-17 | invariant | Jeton sans `kid` refusé (`missing_key_id`) | T06 | via SC-13 | covered |
| INV-18 | invariant | `kid` inconnu refusé (`unknown_key_id`), comparé seulement | T06 | via SC-13 | covered |
| INV-19 | invariant | `kid` ambigu refusé (`ambiguous_key_id`) | T06 | via SC-13 | covered |
| INV-20 | invariant | Seule la clé désignée est essayée, `alg` doit correspondre | T06 | via SC-12, SC-14 | covered |
| INV-21 | invariant | Motif du refus = premier contrôle en échec | T06 | via SC-15 | covered |
| INV-22 | invariant | Clé créée annoncée, instant de création courant | T08 | via SC-16 | covered |
| INV-23 | invariant | Activation après le délai d'annonce, sauf forcée | T09 | via SC-17, SC-18 | covered |
| INV-24 | invariant | Activation : nouvelle active, ancienne retirée, atomique | T09 | via SC-16, SC-20, SC-28 | covered |
| INV-25 | invariant | Au plus une clé active par algorithme | T01, T09 | via SC-20, SC-28 | covered |
| INV-26 | invariant | Activation refusée `key_not_found` / `key_not_announced` | T09 | via SC-19 | covered |
| INV-27 | invariant | Purge : seulement les retirées échues | T13 | via SC-16, SC-21 | covered |
| INV-28 | invariant | Suppression par `kid` quel que soit l'état | T13 | via SC-22 | covered |
| INV-29 | invariant | Clé supprimée ou purgée absente du JWK Set, jeton refusé | T13 | via SC-16, SC-22 | covered |
| INV-30 | invariant | Clé privée stockée scellée, rien en clair | T08 | via SC-24 | covered |
| INV-31 | invariant | Ouverture refusée `unreadable_key` | T08, T10 | via SC-24 | covered |
| INV-32 | invariant | Secret invalide : `invalid_configuration` à la création et à la signature | T08, T10, T16 | via SC-25 | covered |
| INV-33 | invariant | Délai négatif refusé `invalid_configuration` | T09, T11, T12, T13, T16 | via SC-25, SC-26 | covered |
| INV-34 | invariant | Aucun secret ni membre privé dans sorties, logs, HTTP | T16 | via SC-32 | covered |
| INV-50 | invariant | Route 200 avec `application/jwk-set+json` | T16 | via SC-26 | covered |
| INV-51 | invariant | `Cache-Control` public, `max-age` = min(3 600, délai d'annonce) | T11, T16 | via SC-26 | covered |
| INV-52 | invariant | Succès : lignes du contrat sur la sortie standard, code 0 | T14 | via SC-29, SC-31 | covered |
| INV-53 | invariant | Refus : code 1, motif sur la sortie d'erreur, `invalid_usage` | T14 | via SC-30 | covered |
| INV-54 | invariant | Options `--key`/`--server-key`/`--jwks`/`--alg` exclusives | T07, T15 | via SC-33 | covered |
| INV-55 | invariant | Un log par événement CON-13, canal `app` | T06, T08, T09, T10, T13, T14, T16 | via SC-27 | covered |
| INV-56 | invariant | Double en mémoire et adaptateur passent la même suite | T08 | via SC-28 | covered |
| INV-57 | invariant | Table et colonnes commentées par la migration | T01 | via SC-34 | covered |
| SC-01 | scenario | L'empreinte de l'exemple de la RFC 7638 | T02 | `it_should_compute_the_thumbprint_published_by_rfc_7638` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-02 | scenario | L'empreinte d'une clé EC | T02 | `it_should_compute_the_thumbprint_of_an_ec_key` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-03 | scenario | L'empreinte ne dépend que des membres obligatoires | T02 | `it_should_compute_the_same_thumbprint_whatever_the_other_members_of_the_jwk` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-04 | scenario | Les clés sans empreinte | T02 | `it_should_refuse_the_thumbprint_of_a_symmetric_key`, `it_should_refuse_to_load_a_key_that_is_not_in_its_minimal_writing` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-05 | scenario | La forme publique d'une clé | T03 | `it_should_write_only_the_public_members_of_an_asymmetric_key`, `it_should_refuse_the_public_form_of_a_symmetric_key` in `tests/Core/Domain/Jwt/KeyTest.php` | covered |
| SC-06 | scenario | Créer une clé | T05, T08 | `it_should_generate_a_private_jwk_that_loads_signs_and_verifies`, `it_should_refuse_to_generate_a_key_for_an_algorithm_without_a_server_key` in `tests/Core/Domain/Jwt/KeyGeneratorTest.php`; `it_should_refuse_an_algorithm_that_has_no_server_key` in `tests/Core/Application/Keys/GenerateKeyHandlerTest.php` | covered |
| SC-07 | scenario | Une coordonnée EC courte est complétée | T05 | `it_should_pad_a_short_ec_value_to_32_bytes` in `tests/Core/Domain/Jwt/KeyGeneratorTest.php` | covered |
| SC-08 | scenario | L'en-tête porte le `kid` de la clé | T04 | `it_should_write_the_kid_of_the_key_in_the_header` in `tests/Core/Application/Jwt/SignJwtHandlerTest.php` | covered |
| SC-09 | scenario | Le JWK Set publié ne contient que du public | T11 | `it_should_publish_an_empty_jwk_set_without_keys`, `it_should_publish_the_public_form_of_every_key_in_creation_order`, `it_should_order_the_keys_of_one_instant_by_kid` in `tests/Core/Application/Keys/GetJwkSetHandlerTest.php`; `it_should_return_all_keys_by_creation_instant_then_kid` in `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php` | covered |
| SC-10 | scenario | Un JWK Set mal formé | T06 | `it_should_refuse_a_malformed_jwk_set` in `tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php` | covered |
| SC-11 | scenario | Ce qu'un JWK Set lu ignore | T06 | `it_should_ignore_what_a_jwk_set_carries_besides_its_usable_keys`, `it_should_not_verify_with_a_key_that_the_jwk_set_does_not_keep` in `tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php` | covered |
| SC-12 | scenario | Le `kid` choisit la clé | T06 | `it_should_verify_with_the_key_that_the_kid_designates` in `tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php` | covered |
| SC-13 | scenario | `kid` absent, inconnu ou ambigu | T06 | `it_should_refuse_a_token_whose_key_cannot_be_determined` in `tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php` | covered |
| SC-14 | scenario | Les attaques de `jwt` restent refusées avec un JWK Set | T06 | `it_should_refuse_a_token_whose_alg_is_not_the_algorithm_of_the_designated_key` in `tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php` | covered |
| SC-15 | scenario | L'ordre des contrôles avec un JWK Set | T06 | `it_should_refuse_with_the_reason_of_the_first_failed_check` in `tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php` | covered |
| SC-16 | scenario | Une rotation complète | T13 | `it_should_verify_a_jwt_signed_before_a_rotation_until_its_key_is_pruned` in `tests/Core/Application/Keys/KeyRotationTest.php` | covered |
| SC-17 | scenario | Le délai d'annonce | T09 | `it_should_refuse_to_activate_a_key_before_the_end_of_the_announcement_delay`, `it_should_activate_a_key_from_the_end_of_the_announcement_delay` in `tests/Core/Application/Keys/ActivateKeyHandlerTest.php` | covered |
| SC-18 | scenario | Forcer une activation | T09 | `it_should_activate_a_key_before_the_delay_when_forced` in `tests/Core/Application/Keys/ActivateKeyHandlerTest.php` | covered |
| SC-19 | scenario | Activations refusées | T09 | `it_should_refuse_to_activate_a_key_that_is_absent_or_not_announced`, `it_should_check_the_state_before_the_delay` in `tests/Core/Application/Keys/ActivateKeyHandlerTest.php` | covered |
| SC-20 | scenario | Une clé active par algorithme | T09 | `it_should_retire_only_the_active_key_of_the_same_algorithm`, `it_should_return_no_retired_key_for_a_first_activation`, `it_should_leave_the_other_announced_keys_announced` in `tests/Core/Application/Keys/ActivateKeyHandlerTest.php`; `it_should_activate_an_announced_key_and_retire_the_active_key_of_its_algorithm` in `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php` | covered |
| SC-21 | scenario | Purger | T13 | `it_should_prune_a_retired_key_only_from_the_end_of_the_retention_delay`, `it_should_prune_every_due_key_in_creation_order_and_no_other` in `tests/Core/Application/Keys/PruneKeysHandlerTest.php` | covered |
| SC-22 | scenario | Supprimer une clé compromise | T13 | `it_should_remove_the_active_key_without_promoting_another`, `it_should_remove_a_key_whatever_its_state`, `it_should_refuse_to_remove_an_unknown_kid` in `tests/Core/Application/Keys/RemoveKeyHandlerTest.php` | covered |
| SC-23 | scenario | Signer sans clé active | T10 | `it_should_refuse_to_sign_without_an_active_key_for_the_algorithm` in `tests/Core/Application/Jwt/SignJwtWithServerKeyHandlerTest.php` | covered |
| SC-24 | scenario | La clé privée est scellée | T08, T10 | `it_should_store_the_private_jwk_sealed_and_nowhere_in_clear`, `it_should_seal_two_keys_with_different_nonces` in `tests/Core/Application/Keys/GenerateKeyHandlerTest.php`; `it_should_refuse_to_sign_with_a_sealed_key_that_does_not_open` in `tests/Core/Application/Jwt/SignJwtWithServerKeyHandlerTest.php` | covered |
| SC-25 | scenario | Réglages invalides | T08, T09, T10, T11, T12, T13, T16 | `it_should_refuse_to_create_a_key_with_an_invalid_encryption_secret` in `tests/Core/Application/Keys/GenerateKeyHandlerTest.php`; `it_should_refuse_a_negative_announcement_delay` in `tests/Core/Application/Keys/ActivateKeyHandlerTest.php` and in `tests/Core/Application/Keys/GetJwkSetHandlerTest.php`; `it_should_refuse_to_sign_with_an_invalid_encryption_secret` in `tests/Core/Application/Jwt/SignJwtWithServerKeyHandlerTest.php`; `it_should_refuse_a_negative_delay` in `tests/Core/Application/Keys/ListKeysHandlerTest.php`; `it_should_refuse_a_negative_retention_delay` in `tests/Core/Application/Keys/PruneKeysHandlerTest.php`; `it_should_run_what_needs_no_encryption_secret_with_an_invalid_one` in `tests/UserInterface/KeySecretsTest.php` | covered |
| SC-26 | scenario | La route du JWK Set | T11, T16 | `it_should_cap_the_cache_duration_at_one_hour_and_at_the_announcement_delay` in `tests/Core/Application/Keys/GetJwkSetHandlerTest.php`; `it_should_serve_the_published_jwk_set_as_a_jwk_set_document`, `it_should_serve_an_empty_jwk_set_without_keys`, `it_should_let_caches_keep_the_jwk_set_for_at_most_one_hour`, `it_should_answer_500_with_a_negative_announcement_delay` in `tests/UserInterface/Http/GetJwkSetControllerTest.php` | covered |
| SC-27 | scenario | Les logs | T06, T08, T09, T10, T13, T14, T16 | `it_should_log_the_creation_of_a_key` in `tests/Core/Application/Keys/GenerateKeyHandlerTest.php`; `it_should_log_an_activation_as_info_or_as_warning_when_forced_early`, `it_should_log_the_activated_key_and_the_retired_key`, `it_should_not_log_a_refused_activation` in `tests/Core/Application/Keys/ActivateKeyHandlerTest.php`; `it_should_log_the_reason_of_a_refusal`, `it_should_not_log_an_accepted_jwt` in `tests/Core/Application/Jwt/VerifyJwtWithKeySetHandlerTest.php`; `it_should_log_an_unreadable_key_as_an_error`, `it_should_log_neither_a_signature_nor_a_missing_active_key` in `tests/Core/Application/Jwt/SignJwtWithServerKeyHandlerTest.php`; `it_should_log_each_pruned_key_and_nothing_else` in `tests/Core/Application/Keys/PruneKeysHandlerTest.php`; `it_should_log_a_removal_as_a_warning_with_the_state_of_the_key` in `tests/Core/Application/Keys/RemoveKeyHandlerTest.php`; `it_should_log_nothing_when_listing_the_keys` in `tests/UserInterface/Cli/KeyConsoleCommandsTest.php`; `it_should_log_nothing_when_serving_the_jwk_set` in `tests/UserInterface/Http/GetJwkSetControllerTest.php` | covered |
| SC-28 | scenario | Le contrat du stockage des clés | T01, T08, T09, T10, T11, T13 | `it_should_refuse_a_second_active_key_of_the_same_algorithm` in `tests/Infrastructure/Persistence/SigningKeyTableTest.php`; `it_should_return_a_key_that_was_added`, `it_should_return_nothing_for_an_unknown_kid`, `it_should_activate_an_announced_key_and_retire_the_active_key_of_its_algorithm`, `it_should_retire_nothing_when_the_algorithm_has_no_active_key`, `it_should_change_nothing_when_the_key_is_absent_or_not_announced`, `it_should_return_the_active_key_of_an_algorithm_or_nothing`, `it_should_return_all_keys_by_creation_instant_then_kid`, `it_should_remove_a_key_and_tell_whether_it_existed` in `tests/Core/Domain/Keys/AbstractKeyStoreTestCase.php`; `it_should_keep_every_byte_of_a_sealed_key` in `tests/Infrastructure/Persistence/DbalKeyStoreTest.php` | covered |
| SC-29 | scenario | Les sorties des commandes des clés | T14 | `it_should_write_one_line_per_changed_key_during_a_rotation`, `it_should_activate_a_key_before_the_delay_with_the_force_option` in `tests/UserInterface/Cli/KeyConsoleCommandsTest.php` | covered |
| SC-30 | scenario | Les refus des commandes des clés | T14 | `it_should_write_the_reason_of_a_refusal_on_the_error_output` in `tests/UserInterface/Cli/KeyConsoleCommandsTest.php` | covered |
| SC-31 | scenario | Lister les clés | T14 | `it_should_list_each_key_with_its_state_and_its_next_instant_in_utc`, `it_should_list_nothing_without_keys` in `tests/UserInterface/Cli/KeyConsoleCommandsTest.php` | covered |
| SC-32 | scenario | Aucun secret ne sort | T16 | `it_should_write_no_private_member_and_no_secret_during_a_rotation`, `it_should_show_nothing_of_a_sealed_key_that_does_not_open` in `tests/UserInterface/KeySecretsTest.php` | covered |
| SC-33 | scenario | `--server-key` et `--jwks` | T07, T15, T16 | `it_should_write_the_header_and_the_claims_of_a_jwt_verified_with_a_jwk_set`, `it_should_refuse_an_invalid_usage`, `it_should_write_the_reason_of_a_refused_jwk_set_on_the_error_output` in `tests/UserInterface/Cli/VerifyJwtConsoleCommandTest.php`; `it_should_sign_with_the_active_key_of_the_server`, `it_should_refuse_an_invalid_usage`, `it_should_write_the_reason_when_no_key_is_active` in `tests/UserInterface/Cli/SignJwtConsoleCommandTest.php`; `it_should_verify_with_the_served_jwk_set_a_jwt_signed_with_the_server_key` in `tests/UserInterface/Http/GetJwkSetControllerTest.php` | covered |
| SC-34 | scenario | Les commentaires de la table | T01 | `it_should_leave_no_table_and_no_column_without_a_comment` in `tests/Infrastructure/Persistence/SigningKeyTableTest.php` | covered |

## Gaps

None.
