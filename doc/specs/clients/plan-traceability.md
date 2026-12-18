# Traceability — clients

Spec: /home/nicolas/Documents/PHP/oauth-server/doc/specs/clients/spec.md
Plan: /home/nicolas/Documents/PHP/oauth-server/doc/specs/clients/plan.md

| Spec id | Kind | Short text | Tasks | Tests | Status |
|---|---|---|---|---|---|
| INV-01 | invariant | Enregistrement : client actif, méthode, nom, instant de création | T03 | via SC-01, SC-02 | covered |
| INV-02 | invariant | `client_id` de 22 caractères base64url | T03 | via SC-01, SC-03 | covered |
| INV-03 | invariant | Méthode d'authentification inconnue refusée | T03 | via SC-04 | covered |
| INV-04 | invariant | Nom : UTF-8, 1 à 255 caractères, sans contrôle ni séparateur de ligne | T03 | via SC-01, SC-04 | covered |
| INV-05 | invariant | Nom non unique | T03 | via SC-03 | covered |
| INV-06 | invariant | Méthode, `client_id`, nom et instant de création immuables | T04, T06 | via SC-06, SC-08 | covered |
| INV-07 | invariant | Secret de 43 caractères, 32 octets d'aléa | T03, T06 | via SC-01, SC-03, SC-06 | covered |
| INV-08 | invariant | Client public sans secret ni empreinte | T03 | via SC-02 | covered |
| INV-09 | invariant | Empreinte SHA-256 en 64 hexadécimaux minuscules, jamais le secret en base | T03, T08 | via SC-01, SC-15 | covered |
| INV-10 | invariant | Changer le secret remplace l'empreinte, sans changer l'état | T06 | via SC-06, SC-07 | covered |
| INV-11 | invariant | Changer le secret refusé si client inconnu ou public | T06 | via SC-07 | covered |
| INV-12 | invariant | Désactiver : instant courant, empreinte intacte | T04 | via SC-08 | covered |
| INV-13 | invariant | Réactiver : efface l'instant, empreinte intacte | T04 | via SC-08 | covered |
| INV-14 | invariant | Désactiver et réactiver refusés selon l'état, ou client inconnu | T04 | via SC-09 | covered |
| INV-15 | invariant | Vérifier un secret : `valid` seulement si confidentiel, actif et empreinte égale | T05 | via SC-05, SC-06, SC-08 | covered |
| INV-16 | invariant | Réponse non `valid` : motif du premier contrôle en échec | T05 | via SC-05 | covered |
| INV-17 | invariant | Liste de tous les clients, ordre de création puis `client_id`, champs bornés | T07 | via SC-10 | covered |
| INV-18 | invariant | Secret écrit une seule fois, sur la sortie de la commande qui le crée | T08 | via SC-15 | covered |
| INV-30 | invariant | Succès d'une commande : lignes du contrat et rien d'autre, code 0 | T08 | via SC-13 | covered |
| INV-31 | invariant | Refus d'une commande : code 1, motif sur la sortie d'erreur | T08 | via SC-14 | covered |
| INV-32 | invariant | Chaque événement produit exactement un log sur le canal `app` | T03, T04, T06, T08 | via SC-11 | covered |
| INV-33 | invariant | Double en mémoire et adaptateur PostgreSQL passent la même suite | T02 | via SC-12 | covered |
| INV-34 | invariant | Pas deux clients de même `client_id` (clé primaire) | T01 | via SC-12 | covered |
| INV-35 | invariant | Contraintes `CHECK` de la table `client` | T01 | via SC-12 | covered |
| INV-36 | invariant | Table et colonnes portent un commentaire | T01 | via SC-16 | covered |
| INV-37 | invariant | Chaîne mal formée ne désigne aucun client, sans erreur | T02, T04, T06, T08 | via SC-12, SC-14 | covered |
| SC-01 | scenario | Enregistrer un client confidentiel | T03 | `it_should_register_a_confidential_client_and_keep_only_the_hash_of_its_secret` in `tests/Core/Application/Clients/RegisterClientHandlerTest.php` | covered |
| SC-02 | scenario | Enregistrer un client public | T03 | `it_should_register_a_public_client_without_a_secret` in `tests/Core/Application/Clients/RegisterClientHandlerTest.php` | covered |
| SC-03 | scenario | Deux enregistrements au même nom | T03 | `it_should_register_two_clients_with_the_same_name` in `tests/Core/Application/Clients/RegisterClientHandlerTest.php` | covered |
| SC-04 | scenario | Enregistrements refusés (méthode, nom) et limites du nom | T03 | `it_should_refuse_an_authentication_method_that_does_not_exist`, `it_should_refuse_an_invalid_name`, `it_should_keep_a_name_at_the_limit_byte_for_byte`, `it_should_check_the_authentication_method_before_the_name` in `tests/Core/Application/Clients/RegisterClientHandlerTest.php` | covered |
| SC-05 | scenario | Vérifier un secret : valeur de la réponse | T05 | `it_should_answer_by_the_first_failing_check` in `tests/Core/Domain/Clients/ClientSecretTest.php` | covered |
| SC-06 | scenario | Changer le secret | T06 | `it_should_replace_the_secret_and_stop_accepting_the_old_one` in `tests/Core/Application/Clients/ChangeClientSecretHandlerTest.php` | covered |
| SC-07 | scenario | Changer le secret : client désactivé et refus | T06 | `it_should_change_the_secret_of_a_disabled_client_and_leave_it_disabled`, `it_should_refuse_to_change_the_secret_of_a_client_that_is_unknown_or_public` in `tests/Core/Application/Clients/ChangeClientSecretHandlerTest.php` | covered |
| SC-08 | scenario | Désactiver puis réactiver | T04, T05 | `it_should_disable_then_enable_a_public_client` in `tests/Core/Application/Clients/EnableClientHandlerTest.php`; `it_should_refuse_the_secret_of_a_disabled_client_and_accept_it_again_once_enabled` in `tests/Core/Application/Clients/DisableClientHandlerTest.php` | covered |
| SC-09 | scenario | Désactivations et réactivations refusées | T04 | `it_should_refuse_to_disable_a_client_that_is_unknown_or_already_disabled` in `tests/Core/Application/Clients/DisableClientHandlerTest.php`; `it_should_refuse_to_enable_a_client_that_is_unknown_or_already_active` in `tests/Core/Application/Clients/EnableClientHandlerTest.php` | covered |
| SC-10 | scenario | Lister les clients | T07 | `it_should_list_each_client_in_the_order_of_creation`, `it_should_list_clients_registered_at_the_same_instant_by_client_id`, `it_should_list_nothing_without_clients` in `tests/Core/Application/Clients/ListClientsHandlerTest.php` | covered |
| SC-11 | scenario | Les logs | T03, T04, T06, T08 | `it_should_log_the_registration_of_a_client`, `it_should_log_nothing_when_it_refuses_a_registration` in `tests/Core/Application/Clients/RegisterClientHandlerTest.php`; `it_should_log_a_deactivation_as_a_warning`, `it_should_log_nothing_when_it_refuses_a_deactivation` in `tests/Core/Application/Clients/DisableClientHandlerTest.php`; `it_should_log_a_reactivation_as_an_info`, `it_should_log_nothing_when_it_refuses_a_reactivation` in `tests/Core/Application/Clients/EnableClientHandlerTest.php`; `it_should_log_a_change_of_secret_as_a_warning`, `it_should_log_nothing_when_it_refuses_a_change_of_secret` in `tests/Core/Application/Clients/ChangeClientSecretHandlerTest.php`; `it_should_log_nothing_when_listing_the_clients` in `tests/UserInterface/Cli/ClientConsoleCommandsTest.php` | covered |
| SC-12 | scenario | Contrat du stockage des clients | T01, T02, T04, T06, T07 | `it_should_refuse_a_second_client_with_the_same_client_id`, `it_should_refuse_an_incoherent_row` in `tests/Infrastructure/Persistence/ClientTableTest.php`; `it_should_return_a_client_that_was_added`, `it_should_return_nothing_for_an_unknown_client_id`, `it_should_return_nothing_for_a_string_that_is_not_a_client_id`, `it_should_disable_an_active_client_and_change_nothing_else`, `it_should_not_disable_a_client_that_is_unknown_or_already_disabled`, `it_should_enable_a_disabled_client_and_change_nothing_else`, `it_should_not_enable_a_client_that_is_unknown_or_already_active`, `it_should_find_no_client_to_change_for_a_string_that_is_not_a_client_id`, `it_should_replace_the_secret_hash_of_a_confidential_client_and_change_nothing_else`, `it_should_not_replace_the_secret_hash_of_a_client_that_is_unknown_or_public`, `it_should_return_all_clients_by_creation_instant_then_client_id` in `tests/Core/Domain/Clients/AbstractClientStoreTestCase.php` (run by `tests/TestDoubles/Core/Domain/Clients/InMemoryClientStoreTest.php` and `tests/Infrastructure/Persistence/DbalClientStoreTest.php`) | covered |
| SC-13 | scenario | Sorties des commandes des clients | T08 | `it_should_write_the_lines_of_each_command_during_the_life_of_a_client`, `it_should_list_nothing_without_clients` in `tests/UserInterface/Cli/ClientConsoleCommandsTest.php` | covered |
| SC-14 | scenario | Refus des commandes des clients | T08 | `it_should_write_the_reason_of_a_refusal_on_the_error_output` in `tests/UserInterface/Cli/ClientConsoleCommandsTest.php` | covered |
| SC-15 | scenario | Aucun secret ne sort | T08 | `it_should_show_a_secret_once_and_keep_only_its_hash` in `tests/UserInterface/ClientSecretsTest.php` | covered |
| SC-16 | scenario | Commentaires de la table | T01 | `it_should_leave_no_table_and_no_column_without_a_comment` in `tests/Infrastructure/Persistence/SigningKeyTableTest.php` (existing, unchanged) | covered |

## Gaps

None.
