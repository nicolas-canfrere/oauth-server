# Base PostgreSQL

Aligner la version PostgreSQL locale sur celle de la prod.

## Code

- `composer require doctrine/dbal doctrine/doctrine-migrations-bundle` (ajouter `doctrine/orm` seulement si l'app le
  justifie). L'extension `pdo_pgsql` est déjà dans l'image.
- `config/packages/doctrine.php` : `doctrine.dbal.url` = `%env(resolve:DATABASE_URL)%`, `server_version` ;
  `when@test` → `dbname_suffix` (une base par thread d'Infection, voir plus bas).
  `config/packages/doctrine_migrations.php` : `migrations_paths`.
- `Dockerfile` : `COPY migrations migrations` dans les stages `test` et `prod`.

## Migrations : métadonnées obligatoires

Chaque table et chaque colonne créée porte une description, **en
anglais**, posée par la migration qui la crée ou la modifie (`CREATE TABLE`, `ALTER TABLE … ADD COLUMN`).

```sql
COMMENT ON TABLE booking IS 'Contains one booking per customer request and seller. A new row is added when a customer confirms a quote. New data expected every day. Used to follow the sales funnel and to bill sellers.';
COMMENT ON COLUMN booking.seller_id IS 'Seller of the booked offer, never NULL. Foreign key to seller.id.';
```

- Table : « Contains » + type de données + granularité + périmètre ; « A new row is added when … » ; « New data
  expected every … » ; « Used for/to » + un ou deux usages.
- Colonne : courte description + contraintes (`never NULL`, unicité, unité…) + clé étrangère le cas échéant.
- Les reviews refusent une table ou une colonne sans description, une description non anglaise, vide ou trop
  générique (« Daily bookings table. »).

Pour le vérifier automatiquement, un test d'intégration peut lister ce qui n'a pas de commentaire après les
migrations et échouer si la liste n'est pas vide (une ligne sans `column_name` = table sans description) :

```sql
SELECT c.relname AS table_name, NULL AS column_name
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE c.relkind = 'r' AND n.nspname = current_schema()
  AND c.relname <> 'doctrine_migration_versions'
  AND obj_description(c.oid, 'pg_class') IS NULL
UNION ALL
SELECT c.relname, a.attname
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped
WHERE c.relkind = 'r' AND n.nspname = current_schema()
  AND c.relname <> 'doctrine_migration_versions'
  AND col_description(c.oid, a.attnum) IS NULL
ORDER BY 1, 2;
```

## Local et tests

- `compose.yaml` et `compose.test.yaml` : un service `postgres` (image alpine de la version de prod) avec
  `healthcheck: pg_isready`, et `depends_on: {postgres: {condition: service_healthy}}` sur `php`.
- `compose.ci.yaml` : le même service, sans volume.
- Makefile : targets `migrate` et `generate-migration` ; `test`, `crap` et `mutation` lancent les migrations
  (`--env=test`) avant PHPUnit. Pour `crap` et `mutation`, les mettre en tête de `CRAP_CHECK` : `make ci` et la CI
  passent par là, jamais par `test`.

## Isolation des tests : `dama/doctrine-test-bundle`

Chaque test tourne dans une transaction annulée à la fin : pas de purge ni de fixtures à rejouer entre deux tests.
Fonctionne en DBAL seul et sur **toutes** les connexions DBAL (app à plusieurs bases comprise).

- `composer require --dev dama/doctrine-test-bundle`.
- `config/bundles.php` : `DAMA\DoctrineTestBundle\DAMADoctrineTestBundle::class => ['test' => true]`.
- `config/packages/dama_doctrine_test_bundle.php` :

  ```php
  return App::config([
      'when@test' => [
          'dama_doctrine_test' => [
              'enable_static_connection' => true,
              'enable_static_meta_data_cache' => true,
              'enable_static_query_cache' => true,
          ],
      ],
  ]);
  ```

- `phpunit.dist.xml` : `<extensions><bootstrap class="DAMA\DoctrineTestBundle\PHPUnit\PHPUnitExtension"/></extensions>`.

**Limites.** Rien n'est jamais commité pendant un test. Ne peuvent donc pas tourner sous rollback les tests qui ont
besoin d'un commit réel vu par une autre connexion ou un autre processus : concurrence et verrous
(`SELECT … FOR UPDATE` entre deux connexions), transport Messenger `doctrine://` consommé par un autre processus,
code qui ouvre sa propre connexion. La version 8.4 n'offre pas de désactivation par test : regrouper ces tests
(`#[Group('database-commit')]`), les exclure de la configuration principale (`<groups><exclude>`) et les lancer avec
une configuration PHPUnit dédiée **sans** l'extension, en nettoyant leurs données eux-mêmes (données uniques par
test, dérivées d'un identifiant neuf).

**Mutation testing.** Infection lance plusieurs processus PHPUnit en parallèle (`MUTATION_THREADS`) et donne à chaque
thread un numéro, `TEST_TOKEN`. Chaque thread a sa base : `dbname_suffix` vaut `_test%env(default::TEST_TOKEN)%`, et
`make mutation` crée et migre `app_test1` à `app_testN` avant de lancer Infection. Sur une base partagée, deux tests
qui insèrent la même valeur dans un index unique s'attendent l'un l'autre, même sous rollback, et leurs mutants
finissent en timeout. Sans `TEST_TOKEN` (`make test`, `make crap`), la base reste `app_test`.
