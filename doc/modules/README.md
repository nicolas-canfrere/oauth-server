# Modules optionnels

Le socle ne présuppose ni base de données, ni messaging, ni authentification. Chaque fiche dit quoi ajouter, et où,
quand l'app en a besoin. Après chaque `composer require`, convertir **dans le même commit** le YAML créé par la
recette Flex en PHP (`App::config([...])`) : `config/` ne contient aucun YAML.

| Module | Fiche |
|---|---|
| Base PostgreSQL (DBAL + migrations) | [postgresql.md](postgresql.md) |
| Messenger + RabbitMQ | [messenger.md](messenger.md) |
| Outbox transactionnel (base + Messenger) | [outbox.md](outbox.md) |
| API HTTP avec payloads | [http-api.md](http-api.md) |
| Authentification | [security.md](security.md) |
