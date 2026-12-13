# Messenger + RabbitMQ

## Code

- `composer require symfony/messenger symfony/amqp-messenger` ; extension `amqp` dans
  l'`install-php-extensions` du stage `base-platform` du `Dockerfile`.
- `config/packages/messenger.php` : transports sur `%env(MESSENGER_TRANSPORT_DSN)%`, `auto_setup: false` (la
  topologie RabbitMQ est provisionnée hors de l'app), stratégie de retry et transport d'échec explicites.

## Conventions RabbitMQ

Ce qu'elles imposent au code :

- **Commandes et events.** Une commande porte une intention et reste dans le bounded context émetteur ; un event est
  un fait accompli, destiné aux autres services.
- **Nommage.**

  | | Exchange (émetteur) | Queue (consommateur) | Routing key |
  |---|---|---|---|
  | Commandes | `{bc}.commands`, `direct` | `{bc}.commands`, ou `{bc}.{command}` pour isoler une commande | `{action}_{resource}.v{n}` |
  | Events | `{bc}.events`, `topic` | `{bc}.events`, **une seule** par consommateur | `{resource}.{action-past}.v{n}` |

  Le producteur possède son exchange, le consommateur sa queue et ses bindings. Avec `auto_setup: false`, ils sont
  provisionnés hors de l'app.
- **Format des events : CloudEvents v1.0.** `specversion` `1.0`, `type` = la routing key, `source` = le service,
  `id` (UUID), `time` (RFC3339), `datacontenttype` `application/json`, `data`, et `traceparent` recommandé pour
  relier la trace distribuée. Le serializer Messenger par défaut sérialise un objet PHP : un transport d'events a son
  propre serializer, qui écrit l'enveloppe et pose la routing key (`AmqpStamp`). À la lecture, un message illisible lève
  `MessageDecodingFailedException` : rejeté sans retry, jamais perdu en silence.
- **Bindings larges.** Un binding exact sur `.v1` rend un `.v2` **silencieusement inroutable**. Binder
  `{resource}.{action-past}.*` (ou `{resource}.#`) et choisir la version dans le code, sur le `type`.
- **DLQ obligatoire** pour toute queue consommée, commandes comme events : `{queue}.dlq`, branchée comme
  `failure_transport` du transport consommé.
- **Idempotence et ordre** : à la charge du consommateur. Il déduplique sur le couple `(source, id)` ; l'ordre n'est
  pas garanti dès qu'il y a plusieurs consumers.

La DLQ et l'`alternate-exchange` qui doit capter les inroutables se provisionnent avec le reste de la topologie : la
queue `{queue}.dlq`, et l'`alternate-exchange` dans les `arguments` de l'exchange.

## Reconnexion à la base dans les workers

Dès que l'app a **une base de données et des workers**, un worker doit reconnecter sa connexion avant chaque
message. Sans cela, après un redémarrage ou une maintenance de la base, la socket meurt
(`SQLSTATE[HY000]: General error: 7 no connection to the server`), DBAL 4 ne se reconnecte pas seul et le worker
reste figé jusqu'à son redémarrage manuel.

- Avec l'ORM : middleware `doctrine_ping_connection` (argument `['default']`) sur `messenger.bus.default`.
- En DBAL seul (pas d'entity manager, `doctrine_ping_connection` inutilisable) : un middleware équivalent qui ping la
  connexion DBAL avant chaque message.

## Tests : `zenstruck/messenger-test`

Remplace les transports par un transport en mémoire en environnement de test : on vérifie ce qui a été dispatché et
on traite les messages à la demande, sans RabbitMQ.

- `composer require --dev zenstruck/messenger-test` ; bundle en `['test' => true]`.
- `config/packages/messenger.php`, en `when@test` : chaque transport async passe sur `test://`
  (`test://?intercept=false` pour qu'un message soit traité dès son envoi).
- Dans un test : trait `Zenstruck\Messenger\Test\InteractsWithMessenger`, puis
  `$this->transport('async')->queue()->assertContains(MyMessage::class)` et `->process()`.
- Garder `test_serialization` actif (défaut) : il vérifie que chaque message survit à la sérialisation du transport.

**Limites.** Ne valide ni la topologie AMQP réelle (exchanges, bindings, files provisionnées hors de l'app avec
`auto_setup: false`), ni le comportement du consumer en conditions réelles (retry, transport d'échec, reconnexion à
la base). Ces points se vérifient sur un environnement déployé. L'outbox garde, lui, son vrai transport
en test : voir [outbox.md](outbox.md).

## Logs

Le standard Monolog suppose que le logger est réinitialisé entre deux messages : c'est le cas de
`messenger:consume` (sauf `--no-reset`). Ne jamais lancer un consumer avec `--no-reset`.

## Local

- Compose : un service par worker (`command: ["php", "bin/console", "messenger:consume", "<transport>", "-vv"]`).
- `MESSENGER_TRANSPORT_DSN` vient de l'environnement, jamais d'un fichier commité.
