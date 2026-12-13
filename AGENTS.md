# AGENTS.md

Symfony 7.4 backend, created from the Symfony boilerplate. Domain and scoping: [`README.md`](README.md).
How to work here (test-first workflow, test shape, quality gates, commits): [`CONTRIBUTING.md`](CONTRIBUTING.md),
read it before writing code.

Check `composer.json` before assuming a bundle is installed (Doctrine, Messenger, Security, Serializer): optional
bricks and how to add them are in [`doc/modules/`](doc/modules/README.md).

## Principles

- **Consistency**: a new file is indistinguishable from its neighbours (naming, structure, style).
- **Simplicity**: the simplest solution that solves the problem. No premature abstraction, no layer "just in case".
- **Readability**: explicit names, predictable structure, comments on the why, never the what.

## Non-negotiable

- **Hexagonal, enforced by Deptrac.** Layers `Core/Domain`, `Core/Application`, `Infrastructure`, `UserInterface`
  (never `UI`); every class of `src/` belongs to one. Variant to follow: [`doc/architecture/`](doc/architecture/README.md).
  - `Core` depends on neither `Infrastructure` nor `UserInterface`: it exposes ports that they implement or call.
  - `UserInterface` only reaches `Core/Application`, never the `Domain`.
  - A bounded context reaches another one only through that context's `Core/Application/Published` (its Published
    Language: queries, commands, views, events), from its own `Infrastructure`. `Published` holds only DTOs and
    messages, never a `Domain` type: changing one breaks a contract, add a V2 instead.
- **Test first, behaviour only.** No code in `src/` before a failing test; never mock a class of `src/`, never
  assert a call. A port's in-memory double and its real adapter pass the same abstract contract test (a double that
  only records its calls is exempt). Shape and doubles: [CONTRIBUTING › Tests](CONTRIBUTING.md#tests).
- **Gates are never lowered.** 100% statement coverage, CRAP < 9, 100% MSI, PHPStan `max`: fix the code or the
  test, never add `@phpstan-ignore`, a baseline, an exclusion or a lower threshold.
- **`make ci` green** before a task is done. PHP and Composer only run in containers: go through `make` (`make help`).

## Generated files: never edit by hand

| File | Source | Regenerate |
|---|---|---|
| `openapi.yaml` | `OA\` attributes + `config/packages/nelmio_api_doc.php` | `make openapi`, same commit |
| `config/reference.php` | Symfony | noise after a local `make`: never commit it alone |

## Conventions

- Config in PHP only (`App::config()`, `Routes::config()`): a Flex recipe's YAML is converted in the same commit.
- Naming: suffix `Interface`, `Trait`, `Exception`; prefix `Abstract`; never a `Class` or `Enum` suffix.
  `<Action>Controller`, `<Action>Command` / `<Action>Query` + `<Action>Handler`.
- Composer: explicit carets (`^x.y`), Symfony packages `7.4.*`.
- `GET /ready` (`src/Shared/UserInterface/Http/ReadinessController.php`) is the readiness probe: public, no dependency.
- The OpenAPI doc is never served (no Nelmio route, no Swagger UI).

## Logs

Monolog standard, levels and examples: [`doc/logs.md`](doc/logs.md).

- Level = "would you like to be woken up for this?". A normal event (expired token, rejected payload) is never an
  `error`: it flushes the framework buffer in production.
- Values go in the context, not the message: `$logger->info('Order {orderId} paid', ['orderId' => $id])`.
- Never log to count: a log describes one event.

## Pitfalls

- **Parallel stacks**: never add a `container_name`, a root `name:` or a fixed host port to the compose files.
- **FrankenPHP**: pinned exact tag, no worker mode (Monolog needs a reset between units of work). Never bump it
  without the checks in the `Dockerfile` header, and align `config.platform.php` in `composer.json`.
- **Migrations**: hand-written, never edited once released, `COMMENT ON TABLE/COLUMN` in English in the same
  migration ([`doc/modules/postgresql.md`](doc/modules/postgresql.md)).
- **Events to other services** go through the transactional outbox, published by the command handler itself
  ([`doc/modules/outbox.md`](doc/modules/outbox.md)). RabbitMQ naming: [`doc/modules/messenger.md`](doc/modules/messenger.md).
