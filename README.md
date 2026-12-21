# brain

A [personal-hub](https://github.com/tkotosz/personal-hub) service built with the
[Turnout](https://turnout.readthedocs.io/) framework. It meets the platform's service contract
(personal-hub `docs/architecture.md`, section 7) and is the template new Turnout services are
made from: copy it, run `bin/rename <name>`, replace the example.

- **Admin GraphQL** at `/graphql/admin`: a Federation v2 subgraph (`schema/admin.graphql`,
  tkotosz/graphql-federation), each field resolved by running a use case.
- **Events** as CloudEvents on the `events` exchange: recorded in an outbox table in the change's
  transaction, sent by the worker; the events it listens to taken from its own queue and handled
  once each (tkotosz/cloudevents-outbox, `Pdo\` and `Amqp\`).
- `GET /health`, `GET /metrics` (Prometheus text, `brain_…`), `GET /mcp-tools/admin.graphql`
  (its tools for Claude).
- **Logs** as JSON lines on the error output with `service`, `correlationId`, `traceId` (and
  `runId` on the line of a step that threw); the correlation id from the gateway's
  `x-correlation-id` (a PSR-15 middleware); **traces** through OpenTelemetry's PSR-15 and PDO
  instrumentation, continued by the event consumer, with a span for every Turnout run and stage
  inside them (`tkotosz/turnout-opentelemetry`).
- **Failed runs** kept to replay: see below.
- **Migrations** (`migrations/*.sql`, `Turnout\Database\Migrations`) in the `-migrate`
  container, which also declares the service's queue.

The example: a note written through GraphQL (`createBrainNote`) is kept and announced
(`brain.note.created`); the service's own consumer takes that event from its queue and marks
the note acknowledged (`acknowledgedAt`), once.

## Running it

personal-hub runs beside it (`../personal-hub`, `make up` there):

```sh
make up        # .env.docker with its database and broker user (bin/add-service), build, start, compose the schemas
make test      # Behat and PHPUnit in a container (the contract tests on the service's own database)
make lint      # PHPStan (level max, the layers) and PHPCS
make down
```

In personal-hub, `make contract-verify` checks it with the other services.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver or the event
handler) is kept as a file in `var/traces/`, on the volume `brain-traces` (`compose.yaml`;
it lasts across deploys, in `/opt/services/<service>` on the server too). Only the failed runs,
without values (requests and data may be personal): what ran, on which rail, how long, and what
threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`);
so does its span in the monitoring (`turnout.run_id`). The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from the server (personal-hub's
`bin/run-fetch <service> <run id>` copies them into its `var/runs/<service>/`), then, here, on
the host:

```sh
vendor/bin/turnout view --traces ../personal-hub/var/runs/<service>   # on boards, in the browser
vendor/bin/turnout run <run id> --traces ../personal-hub/var/runs/<service>   # as text
```

Locally (`make up`) the runs stay in the local volume: `docker compose --env-file .env.docker exec
brain vendor/bin/turnout runs --failed`.

## A new service from it

```sh
cp -r personal-hub-turnout-brain personal-hub-<name> && cd personal-hub-<name>
rm -rf .git .env.docker vendor var && git init -b main
bin/rename <name>                 # every brain / Brain in the files
composer update --lock            # the package's new name in composer.lock
make up && make test && make lint
```

Then replace the example with the service's own: `src/Domain`, `src/Application`,
`migrations/001-notes.sql`, `schema/admin.graphql`, `mcp-tools/admin.graphql`,
`src/Presentation/Events/Subscriptions.php` and `HandleEvent`, the labels
`personal-hub.events.*` in `compose.yaml`, `features/` and `tests/`.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/`, `src/Application/<UseCase>/`,
`src/Infrastructure/` (PostgreSQL, in memory), and the ways in: `src/Presentation/Http/`,
`src/Presentation/Cli/` (`db:migrate`, `worker:run`) and `src/Presentation/Events/`. The five
kinds of tests, one example of each: `features/` (Behat), `tests/Unit/`, `tests/Ports/`,
`tests/Contract/` (in memory and PostgreSQL), `tests/EndToEnd/`; the layers and the conventions
in `tests/Architecture/`.

## Dependency updates on GitHub

After the first push to `main`, let CI run. Check the job names in `.github/ci-ruleset.json`
against the results. From the new repository, run `bash .github/setup-dependabot.sh` with
`jq` and the GitHub CLI signed in as a repository administrator. This creates the default
branch ruleset if needed and verifies required checks, Dependabot alerts, automatic security
updates and auto-merge. If existing rules are missing checks, update them and run it again.

Dependabot checks Composer daily and GitHub Actions monthly. Security fixes are grouped
separately. The daily Composer audit can flag advisories before GitHub offers a fix.
Dependabot pull requests merge when required checks pass. A failed CI run mentions the
repository owner on the pull request.
