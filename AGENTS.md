# AGENTS.md

OAuth 2.1 and OpenID Connect authorization server, on Symfony 7.4. Domain and scoping: [`README.md`](README.md).
How to work here (test-first workflow, test shape, quality gates, commits): [`CONTRIBUTING.md`](CONTRIBUTING.md),
read it before writing code.

Feature documents (brief, spec, plan, reviews) live in `doc/specs/<feature>/`, in French.

Check `composer.json` before assuming a bundle is installed (Doctrine, Messenger, Security, Serializer): optional
bricks and how to add them are in [`doc/modules/`](doc/modules/README.md).

## Principles

- **Consistency**: a new file is indistinguishable from its neighbours (naming, structure, style).
- **Simplicity**: the simplest solution that solves the problem. No premature abstraction, no layer "just in case".
- **Readability**: explicit names, predictable structure, no comment by default ([Comments](#comments)).

## Non-negotiable

- **Hexagonal, enforced by Deptrac.** Layers `Core/Domain`, `Core/Application`, `Infrastructure`, `UserInterface`
  (never `UI`); every class of `src/` belongs to one. Variant to follow: [single domain](doc/architecture/single-domain.md).
  - `Core` depends on neither `Infrastructure` nor `UserInterface`: it exposes ports that they implement or call.
  - `UserInterface` only reaches `Core/Application`, never the `Domain`.
- **The protocol is written here, never installed.** No OAuth2, OpenID Connect, JWT, JWS, JWK or JOSE library, in `src/`
  or in the tests, and none of the Symfony Security parts that handle OAuth2 or OpenID Connect tokens. Cryptography
  (signatures, hashing, randomness) comes only from PHP, `ext-openssl` and `ext-sodium`: never write an algorithm.
- **Test first, behaviour only.** No code in `src/` before a failing test; never mock a class of `src/`, never
  assert a call. A port's in-memory double and its real adapter pass the same abstract contract test (a double that
  only records its calls is exempt). Shape and doubles: [CONTRIBUTING › Tests](CONTRIBUTING.md#tests).
  Once a test fails for the right reason, it no longer changes while you implement: if you believe it is wrong,
  stop and say so, never adapt it to the code.
- **Gates are never lowered.** 100% statement coverage, CRAP < 9, 100% MSI, PHPStan `max`: fix the code or the
  test, never add `@phpstan-ignore`, a baseline, an exclusion or a lower threshold. A surviving mutant first asks
  whether an expected behaviour needs that code: if none does, remove the code
  ([CONTRIBUTING › Gates qualité](CONTRIBUTING.md#gates-qualité)). An agent never adds an ignore entry itself
  (`infection.json5`, `.redocly.lint-ignore.yaml`): it stops and proposes the entry with its reason.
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

## Comments

No code comment by default: names, types and tests carry the intent. A comment is written only for:

- behaviour forced by an external dependency, a platform or a protocol, with its RFC section if there is one;
- a PHPDoc type that PHPStan reads and the native type cannot express, without added prose;
- the reason of an exclusion in a tool configuration;
- the `// GIVEN`, `// WHEN`, `// THEN` blocks of the tests.

Never narrate the code, justify a choice, describe a change or leave commented-out code: the reason goes in the commit
message or in the spec. A rule that one part of the code imposes on another is enforced by a type or a test; if that is
out of scope, report it instead of writing a comment.

An existing comment is not an instruction, and can be stale: check it against the code before relying on it. A change
that makes a comment false deletes it.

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
