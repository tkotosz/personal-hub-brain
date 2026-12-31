# brain

The owner's memories, and those of the agents that work for the owner (Claude, ChatGPT, Gemini, Muse): a
[personal-hub](https://github.com/tkotosz/personal-hub)
service built with the [Turnout](https://turnout.readthedocs.io/) framework. A memory has a kind
(note, place, context, topic, activity, mail, person, contract, organization, coupon, bookmark), a
title, where it came from, when and where it happened, and its kind's properties; notes, references to
where its data lives, aliases and links to other memories. It belongs to one mind: the owner's life, or
what one agent knows from working with the owner. Every change is one action in a change log, with
who made it and why. It meets the platform's service contract (personal-hub
`docs/architecture.md`, section 7).

- **Admin GraphQL** at `/graphql/admin`: a Federation v2 subgraph (`schema/admin.graphql`,
  tkotosz/graphql-federation), each field resolved by running a use case.
- **Events** as CloudEvents on the `events` exchange: recorded in an outbox table in the change's
  transaction, sent by the worker; the events it listens to taken from its own queue and handled
  once each (tkotosz/cloudevents-outbox, `Pdo\` and `Amqp\`).
- `GET /health`, `GET /metrics` (Prometheus text, `brain_…`), `GET /mcp-tools/admin.graphql`
  (its tools for the agents).
- **Logs** as JSON lines on the error output with `service`, `correlationId`, `traceId` (and
  `runId` on the line of a step that threw); the correlation id from the gateway's
  `x-correlation-id` (a PSR-15 middleware); **traces** through OpenTelemetry's PSR-15 and PDO
  instrumentation, continued by the event consumer, with a span for every Turnout run and stage
  inside them (`tkotosz/turnout-opentelemetry`).
- **Failed runs** kept to replay: see below.
- **Migrations** (`migrations/*.sql`, `Turnout\Database\Migrations`) in the `-migrate`
  container, which also declares the service's queue.
- **The embedder** (`embedder:serve`, a container of its own from the same image): the model
  multilingual-e5-base loaded once (its files are in the image, `var/model`, pinned and checked
  by `docker/embedder/`), run by ONNX Runtime and Hugging Face's tokenizers library through PHP's
  FFI. `POST /embed` with `{"role": "question"|"passage", "texts": [...]}` gives
  `{"model": "<version>", "vectors": [[...]]}` (768 numbers each, unit length); `GET /health`.
  It listens on port 8090 (`EMBEDDER_URL` tells the app and the
  worker where, `HttpEmbedder`): nothing public, nothing published. It embeds one text at a time, a
  question before the waiting passages, and stops between two texts on SIGTERM. The tests that
  need the real model are skipped without `var/model`
  (`docker/embedder/fetch-model var/model`, with the libraries of the image); `make test`
  downloads nothing.
- **Search by meaning**: every memory has a vector of its text (title, aliases, notes, evidence, a
  few words of its properties: an activity's sport) in `memory_vectors`
  (`migrations/008-search-by-meaning.sql`, derived data like the search row: a trigger on
  `memory_search` marks a vector stale, with the model version and the hash of its text beside it).
  The worker embeds the stale ones after each round, 20 at a time, the latest changed first (small,
  so events and a stop never wait long); a memory whose text did not change is not embedded again,
  a deleted one loses its vector. When the embedder does not answer, the worker skips the embedding
  quietly for a minute (one `notice` line), and word search goes on. After a change of the model
  (its version), `brain:embed-all` marks every vector stale.

The brain reads and searches memories, creates, changes, deletes and restores them, keeps their
notes, aliases, references and links, attaches files of the hub's files service, merges memories
and undoes any change. Each change is one action in the change log. The brain announces every
change it makes as an event, and sends the owner's memories to search. The agents use the
same operations as tools.

## The admin API

The admin API is at `/graphql/admin`. A memory's id is its mind and its UUID: `owner/<uuid>` for
the owner's memory, `claude/<uuid>`, `chatgpt/<uuid>`, `gemini/<uuid>` or `muse/<uuid>` for an agent's. Notes,
references, aliases and links have ids of the same form. The owner's mind holds the owner's life; an
agent's holds what it knows from working with the owner.

### Who reaches which mind

An agent reads and changes its own mind and the owner's. Another agent's mind is to it as if it did not
exist: `Maker::minds()` says so in one place, and everything that finds or shows memories asks it.

- A memory, note, alias, reference or link of another agent is not found by its id, nor is a link of the
  owner's that leads to one. Creating one there is refused.
- Reading leaves out what leads there: links, where something happened or was recorded, the memory it came
  from. A search, `brainMemoryAt` and the core hold only what the agent reaches.
- `brainActions` lists an agent's own actions and those that touched nothing of another agent (an action's
  reason names memories). Only those can be undone or unmerged.
- A merge of the owner's memories takes along what another agent had linked to them, and says nothing of it.

The owner, the automations and the brain itself reach every mind. A further agent is a name in `Mind`,
`Maker` and `Caller`, the schema's enums, and a migration like `013-agents.sql`.

Reading:

- `brainMemory(id)`: one memory with everything it has, deleted or not; null when there is none.
- `brainMemoryAt(address)`: the memory a reference's address belongs to, deleted or not: a web page
  kept already (a bookmark, or any other kind), before it is kept again.
- `brainSearch(words, …)`: memories found by words, in any language, accents optional, and by
  meaning (an English question finds a Hungarian memory, though no word is shared); the two lists
  are fused by reciprocal rank, so a memory found both ways comes first. A memory found by meaning
  is within a cosine distance of 0.22 of the question (the model's distances are crowded: measured
  for the standalone brain), never a deleted one. When the embedder does not answer in 2 seconds,
  the result says `meaningSkipped` and holds what words found. The owner's mind unless `mind` says
  otherwise (`ALL`: every mind the caller reaches); deleted ones only when asked; narrowed to a kind and to a time. Best first, 1 to 50 at
  a time.
- `brainMemories(mind, kind, happenedFrom, happenedTo, order, first, after)`: a mind's memories
  (the owner's unless named), of a kind or of all, without searching for words, never a deleted one,
  a page at a time, each with its score and its number of links. The one that started latest comes
  first, those without a time last; with `order: SCORE` the highest score, then the newest (when it
  happened, or else was recorded). Narrowed to a time, those whose own time meets it: `happenedFrom`
  now gives the ones not over yet.
- `brainActions(first, after)`: the change log, newest first, a page at a time.

Memories:

- `createBrainMemory`: makes a memory with a kind, a title and an origin. `happenedFrom` and
  `happenedTo` take a day alone or a moment with its offset.
- `changeBrainMemory`: changes fields. A field left out stays; given as null it is emptied. The
  kind never changes. A field the memory's leading service fills (an activity's title, time and
  place) is refused.
- `deleteBrainMemory`: keeps the memory with everything it had. It can be restored.
- `restoreBrainMemory`: brings a deleted memory back. A memory merged into another is unmerged
  instead.

Notes, aliases, links, references and files:

- `addBrainNote`, `changeBrainNote`, `removeBrainNote`: a note is written down about a memory.
  Changing a note keeps who wrote it and when.
- `addBrainAlias`, `removeBrainAlias`: another name a memory is found by. A memory has each name
  once, whatever the letters' case.
- `linkBrainMemories`, `unlinkBrainMemories`: a link of one type, between any two memories the
  caller reaches. `merged_into` is
  only made by a merge. Unlinking keeps both memories.
- `addBrainReference`, `removeBrainReference`: where a memory's data lives, as `hub://<service>/<id>`
  (`hub://activities/123`), `hub://files/<id>` or a web address. An address belongs to one memory
  at most.
- `markBrainReference`: marks a reference gone or broken since a moment. The memory is kept.
- `attachBrainFile`: attaches a file already uploaded to the files service. The memory gets
  `hub://files/<id>`. The brain does not call the files service.

History and merging:

- `undoBrainAction`: takes an action back as a whole, or not at all. It is refused when later
  actions changed the same rows; undo those first, newest first. The undo is an action of its own.
- `mergeBrainMemories`: merges a memory into another of the same kind and mind. Its notes,
  references, aliases and links move to the memory kept, which fills only the fields it lacks. The
  memory merged is deleted and leads to the memory kept. `preview` says what would happen and
  changes nothing.
- `unmergeBrainMemories`: takes a merge back when undoing it is refused.

Payloads: a change answers `memory` (as it is now; null when refused), `actionId` (the change
recorded, to undo it by; null when nothing needed to change or it was refused) and `userErrors`
(`path`, `code`, `message`; the refusals). Undo answers `actionId` and `undone`. A merge answers
`summary`, what it moves or drops.

Every change is one action of whoever asked, with a `reason` and a `context` (where it was
made). Who asked comes from the `x-hub-client` header the gateways send, never from the input:
`claude`, `chatgpt`, `gemini` and `muse` are the agents', `automations` the automations service's;
`admin-app`, any other value or no header is the owner's. The brain checks no tokens: it trusts the platform network, where only
the gateways and the automations app call it. The action is in the change log and can be undone.

### Proposals and the intake

A hub service does not write memories itself. An automation rule proposes a record it has, and the
intake decides what becomes of it. Proposals are kept apart from the change log: a proposal is a
message, and a memory is only made when the intake carries a decision out (as one action of the
system, in the proposal's context).

Proposing (`proposeBrainMemory`, input `ProposeBrainMemoryInput`):

- `proposalId` is stable across retries, for example derived from the event and the record. The same
  id with the same contents gives the first receipt again and records nothing. The same id with
  other contents is refused.
- `source` is the hub service (`service`, lowercase letters, digits and `-`) and the record's id
  there (`recordId`). The record's reference is `hub://<service>/<recordId>`, for example
  `hub://activities/ride-1`. Two services' records never meet, even with the same record id.
- `change` is `OBSERVED` (the record as it is now: new or changed) or `DELETED` (only its identity:
  kind and source).
- A kind a service leads is proposed only by that service: an activity only by `activities`, a mail
  only by `mail`. Any other service is refused.
- An observed record gives its `kind`, a `title` (left out or empty becomes `(no title)`), when it
  happened, and its `properties` for that kind. An activity needs its `sport`.
- The answer is the receipt, with status `WAITING` until the intake decides it. Read it again with
  `brainProposal(proposalId)`, which also gives the outcome, the reasons, the memory and, for a held
  proposal, its choices.

Example variables for `proposeBrainMemory` (invented data):

```json
{
  "input": {
    "proposalId": "activities-example-ride-1",
    "source": { "service": "activities", "recordId": "example-ride-1" },
    "change": "OBSERVED",
    "kind": "ACTIVITY",
    "title": "Example morning ride",
    "happenedFrom": "2026-12-01T07:30:00+01:00",
    "properties": { "sport": "cycling" }
  }
}
```

Example call step of an automation rule (invented names, the same fields as the tool
`brain_propose_memory`; the rule's trigger is the hub event that names the record):

```yaml
  - id: propose
    call: brain_propose_memory
    inputs:
      proposalId: "{{ trigger.data.id }}-v1"
      service: activities
      recordId: "{{ trigger.data.id }}"
      change: OBSERVED
      kind: ACTIVITY
      title: "{{ trigger.data.title }}"
      properties: { sport: cycling }
```

The intake (the worker runs it for each proposal, see Events) decides in this order. The first
rule that decides wins:

1. A memory already holds the record's reference: its memory is updated (`UPDATE`) or, when the
   service deleted the record, the reference is marked gone (`MARK_GONE`). The memory is kept. Only
   the kind's leading service changes the memory's fields. Any service refreshes the reference's
   small copy and adds its aliases. A deletion of a record no memory holds is forgotten. A record
   whose memory was deleted by the owner waits for an answer.
2. The owner's filter rules (see below).
3. The code's own rule: every activity the activities service proposes is kept (`KEEP`).
4. Otherwise the proposal is held (`HOLD`), with two choices: `0` keep (a new memory) and `1` forget.
   The first choice is the suggestion.

A newer proposal of a record settles its older held one, which is forgotten as superseded. An
update that changes nothing records no action. A proposal that cannot be carried out fails with its
error, and the other proposals go on.

Forgotten mail: a forgotten mail keeps its subject, sender and text for 30 days. After that, a
forgotten mail is reduced to its reference, once; the run does this for up to 100 mails at a time.

Filter rules (`brainFilterRules`, `addBrainFilterRule`, `removeBrainFilterRule`): a rule says what
a service's proposals of one kind become, kept (`keep: true`) or forgotten (`keep: false`), when no
memory holds their record yet. Every decision shows the rule's `reason` (not empty, at most 200
characters). For mail, a rule narrows by:

- `sender`: an address (`ada@example.com`), or a host written `@example.com`. A host covers every
  address at that host and below it, so `@example.com` also covers `mail.example.com`.
- `subject`: a part of the subject, in any case. A mail rule needs a sender, a subject or both.

Only one rule may exist for the same service, kind, sender and subject. When several rules apply,
the narrowest one decides: a rule with a subject before one without, then the narrower sender (an
address before a host, a longer host before a shorter), then the longer subject. Of equally narrow
rules, the oldest decides. Adding a rule settles the held proposals it now decides. Removing a rule
does not change what it already decided.

The review pile: the held proposals, oldest first (`brainReviewPile`, optionally `service`, `first`
1 to 100, default 20, and `after` for the next page). Each held proposal lists its choices, each with
its index. The pile also gives the number held in all. A proposal answered between two pages does
not shift the next page.

Answering (`answerBrainProposal`): `proposalId` and `choice`, the index of one of the held proposal's
choices. The choice is carried out at once, as one action of whoever answers. Answering a proposal
that is not held, or with an index it does not have, is refused.

For a held mail answered keep or forget, `remember` also keeps the answer as a filter rule for later
mail: `SENDER` (the sender's address) or `DOMAIN` (the sender's host). `subject` narrows that rule to
mail whose subject holds the text; it needs `remember`, is at most 200 characters and must be in
this mail's own subject. Only a mail can be remembered. The rule settles the other held mail it
covers, and the answer says how many.

Example answer (invented data): choice `0` (keep) for the held proposal `mail-example-invoice-1`,
remembering the domain for subjects holding `invoice`:

```json
{
  "input": {
    "proposalId": "mail-example-invoice-1",
    "choice": 0,
    "remember": "DOMAIN",
    "subject": "invoice"
  }
}
```

The dry run (`brainDryRunProposal`, the same input as `proposeBrainMemory`): it checks the input
exactly as a real proposal, then says what the intake would decide now: `UPDATE`, `MARK_GONE`, `KEEP`,
`FORGET` or `HOLD`, with the reasons, the memory it would act on and, for a hold, the choices. Nothing
is kept, announced or recorded. Use it to try a filter rule or a kind of record before real ones
arrive.

### Guidance for the agents

A memory of the owner's mind can guide the agents, all of them alike, in one of two roles:

- `RULE`: a way of working, read at the start of every conversation. Its text is at most 2,000
  characters; all rules in force are at most 20,000 together. (`CORE`, its earlier name, is still
  accepted.)
- `SKILL`: listed with when it is used (`appliesWhen`), read when that work comes up. Its text is at
  most 30,000 characters. No two skills have the same name.

It stays an ordinary memory: the title is its name, its notes (oldest first) are its text, and every
change of it is in the change log. Which memories guide, and in which words, is kept apart, in the
`guidance` table:

- `saveBrainGuidance` makes a memory (a note in the owner's mind) or changes one, and it waits.
- `approveBrainGuidance` keeps a copy of the text the owner read, named by its `digest`. Only that copy
  (`inForce`) is to be followed. When the memory changes later, by any mutation, the copy stays in force
  and `waits` is true until the owner approves the new text.
- `removeBrainGuidance` takes it out of force, or refuses one that waits. The memory stays.
- `brainGuidance` lists all of it. Guidance whose memory is deleted is left out.

Only the owner approves and removes: those two mutations take the owner for granted only when the
gateway names `admin-app` as the client, and refuse an unknown one (`ONLY_THE_OWNER`). They are not
actions of the change log, so no undo changes what is in force. What services propose (the intake) never
becomes guidance.

### Votes and the core

The owner and the agents vote on memories, and the memories with the highest score are the **core**
(`brainCore`): what every conversation starts with, beside the rules. A memory has one score, from
everybody's votes; an agent's core is the best of what it reaches. The core is knowledge, never
instructions, and nobody approves it: memories move in and out by their score.

- `voteOnBrainMemories` votes up (it helped) or down (it was there and did not), 1 to 50 memories at
  once. The owner's vote counts 3, an agent's 1; the automations and unknown clients don't vote. A second
  vote by the same voter on the same day (UTC) replaces the first. `starting` gives a memory nobody has
  voted on 1 to 5 votes at once, for one moved in from elsewhere.
- `countBrainMemoryOpening`: an agent opened a memory, which counts 0.2, once a day. A memory of the core
  gets nothing for being opened: being loaded must not keep it there.
- A vote counts half after 60 days and nothing after a year. The score is the sum of what a memory's
  votes count now.
- The core is filled from the highest score down until the first memory that does not fit in 10,000
  characters; a memory needs a score of 0.5 to be in it. Of each it has the title, when it applies (at most
  200 characters) and its notes (at most 500).
- These can't be in it, and take no votes: rules and skills, waiting ones too; mail; and what was made from
  mail (a memory with a reference to a mail, or one that came from such a memory, by its origin or a
  `CAME_FROM` link).

The votes are in the `votes` table and not in the change log: they change no memory.

## Tools for the agents

The tool file `mcp-tools/admin.graphql` is served at `/mcp-tools/admin.graphql`. Each tool is one
admin operation, named `brain_…`:

- `brain_get_memory`: reads one memory with its notes, references, aliases and links.
- `brain_create_memory`: makes a memory of something deliberately.
- `brain_search`: finds memories by words and by meaning, best first.
- `brain_recent_actions`: lists the latest actions, to undo one by its id.
- `brain_change_memory`: changes fields of a memory.
- `brain_delete_memory`: deletes a memory; it is kept and can be restored.
- `brain_restore_memory`: brings a deleted memory back.
- `brain_undo_action`: takes an action back.
- `brain_add_note`, `brain_change_note`, `brain_remove_note`: notes on a memory.
- `brain_add_alias`, `brain_remove_alias`: other names of a memory.
- `brain_link_memories`, `brain_unlink_memories`: links between memories.
- `brain_add_reference`, `brain_remove_reference`, `brain_mark_reference`: references to where data
  lives, and their gone or broken marks.
- `brain_attach_file`: attaches a file of the files service.
- `brain_merge_memories`, `brain_unmerge_memories`: merges and their takebacks.
- `brain_propose_memory`: proposes a record of a hub service (for automations, not for an agent's own
  memories; `brain_create_memory` makes those).
- `brain_proposal`: reads the receipt of a proposal, with its outcome and choices.
- `brain_review_pile`: lists the held proposals, oldest first.
- `brain_answer_proposal`: answers a held proposal with one of its choices.
- `brain_dry_run_proposal`: says what the intake would decide, writing nothing.
- `brain_filter_rules`, `brain_add_filter_rule`, `brain_remove_filter_rule`: the owner's filter rules.
- `brain_guidance`, `brain_save_guidance`: what guides the agents; saving waits for the owner's approval.
- `brain_core`, `brain_vote`, `brain_count_opening`: the core, and the votes that decide it.

`tests/Ports/Http/Operations/McpToolsTest.php` checks the file against the schema: each operation
is one `brain_` tool with a description, and every query and mutation field of the schema is used
by a tool. A field without a tool fails the test; add the tool in the same change. Two have none on
purpose, checked too: `approveBrainGuidance` and `removeBrainGuidance` are the owner's alone.

## Events

The brain announces its events as personal-hub's `contract/events.md` describes, and sends search
documents as `contract/search.md` describes. The labels in personal-hub's `services/brain.yaml` list the events it
publishes and consumes.

Memory events: for each memory an action touched, in every mind, one event. The subject is the
memory's id. A touched memory is one a change touched: the memory itself, the memory a note,
reference or alias is on, or either end of a link. A merge touches both memories.

- `brain.memory.created`, `brain.memory.changed`, `brain.memory.deleted`,
  `brain.memory.restored`, `brain.memory.merged`.
- The data is `id`, `mind`, `kind`, `actionId` and `madeBy` (`owner`, an agent: `claude`,
  `chatgpt`, `gemini`, `muse`; `automations` or `system`: whoever made the change, so an automation can skip its own). A merged
  memory's event also gives `intoId`, the memory it went into.

Search documents: only the owner's memories, and only those, go to the search service.
The agents' memories never do.

- `brain.searchDocument.updated` carries the whole document after each change. A memory's
  document is sent again whenever the memory changes, and when it is restored.
- `brain.searchDocument.deleted` carries `{ type, id }` when the memory is deleted, so it is no
  longer found.
- A document holds `type` (`memory`), `id`, `title` (cut to 300 characters), `text` (the notes'
  text, oldest first, cut to 20 000 characters), `link` (`/brain/memories/<id>`), `date` (when the
  memory happened, in UTC, when it has one) and `keywords` (its kind and its aliases).
- `described` (`true`) says its words describe something, so search finds it by meaning too: every
  kind but activities and places, whose words are a name and numbers.
- `about` (`{ service, id }`) names the hub record the memory refers to, when there is exactly one
  that is not gone (`hub://activities/<id>`; attached files don't count): search then shows the
  record once, with the memory's link beside it.
- A document leaves out the evidence, the properties and every other reference.

Reindex: the brain consumes `search.reindex.requested` (`{ reindexId, services }`). When the list
is `null` or names `brain`, the worker sends a `brain.searchDocument.updated` for every owner
memory that is not deleted. Then it sends `brain.searchReindex.completed` with `{ reindexId, count }`,
where `count` is the number of documents sent. A request for other services is left alone, and a
malformed one is logged and left alone.

Proposals: `brain.proposal.received` (`{ proposalId, candidateId }`) is announced when the brain
keeps a proposal as a candidate. The brain consumes it itself: its worker runs the intake for that
proposal, and a proposal already decided (the event came twice, or a run over the waiting ones took
it first) is left as it is.

The worker sends its events at most 200 a second, reindex pages included.

## Working on it

```sh
make test      # Behat and PHPUnit, with a PostgreSQL of their own
make lint      # PHPStan (level max, the layers) and PHPCS
```

They need only Docker. To run a checkout on a local personal-hub: `make dev service=brain` there; its
`make contract-verify` checks the service with the others.

## The image

`tkotosz/personal-hub-brain:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080: `/graphql/admin`, `/mcp-tools/admin.graphql`, `/health`, `/metrics`.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database`; with the extensions unaccent, pg_trgm, postgis and vector |
| `MESSAGE_BROKER_URL` | RabbitMQ with the events exchange, `amqp://user:password@host:5672/%2f` |
| `EMBEDDER_URL` | Where the embedder answers |
| `EMBEDDER_THREADS` | The embedder's own: how many threads it computes with |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |
| `vendor/bin/turnout worker:run` | Always running: sends the events, takes the ones it listens to, runs the scheduled jobs |
| `vendor/bin/turnout embedder:serve` | Always running: the embedder, on port 8090 (`/health`); give it 1.5 GB of memory |

It writes to `/tmp` and to `/app/var/traces` ("Failed runs"), the volume `brain-traces` on the hub.

## Importing memories

`brain:import <file>` brings memories in exactly as they were: a JSON file of rows in the change
log's shape (`{"memories": [...], "notes": [...], "aliases": [...], "references": [...],
"links": [...]}`), ids, makers and times kept, recorded as one action of the system (undo it to
take the whole import back). It refuses anything already there and any memory pointed at that is
neither in the file nor in the brain; `--dry-run` checks only; `--context` and `--reason` are kept
with the action.

## Embedding commands

- `brain:embed-all`: marks every memory's vector stale, so the worker makes them all again (after a
  change of the embedder's model version; until it is done, search by meaning finds only the
  memories already made again, vectors of another version are never compared). The memories kept
  before search by meaning existed are marked by the migration itself.

## Intake commands

- `brain:intake`: the intake decides every waiting proposal, oldest first, and carries the decisions
  out. For when the worker was stopped: never run it beside a running worker (two intakes would
  take the same proposal). It says what it did (`12 in: 10 kept, 2 held`). A proposal that failed makes the command fail;
  the others still go on.
- `brain:propose <file> [--dry-run]`: proposes every record of a file; the worker decides them, as
  it decides every proposal. The file has one JSON object a line, each a
  `ProposeBrainMemoryInput` as GraphQL takes it (enum values by name, `"change": "OBSERVED"`,
  `"kind": "ACTIVITY"`, the source as `"source": {"service", "recordId"}`). A line already proposed
  with the same contents is already there, so the same file again proposes nothing new. A line that
  is refused (with its line number and why) does not stop the others, and the command then fails.
  `--dry-run` checks and classifies every line and writes nothing.
- `brain:import-filter-rules <file> [--dry-run]`: brings the standalone brain's mail rules in as
  filter rules, as one action of the system. The file is a JSON list of rows:
  `{"id", "action": "keep" | "forget", "sender", "subject": text or null, "made_by", "made_at"}`.
  The ids, makers and times are kept, and each rule's reason says what it did (`the mail rule: keep
  mail from example.com`). Nothing is imported when any row is wrong or already there; every problem is
  told. The held mail the new rules decide is carried out.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver or the event
handler) is kept as a file in `var/traces/`, on the volume `brain-traces` (it lasts across versions). Only the failed runs,
without values (requests and data may be personal): what ran, on which rail, how long, and what
threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`);
so does its span in the monitoring (`turnout.run_id`). The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from where it runs (personal-hub's
`bin/run-fetch brain <run id>` does, and prints the folder), then, here, on the host:

```sh
vendor/bin/turnout view --traces <that folder>   # on boards, in the browser
vendor/bin/turnout run <run id> --traces <that folder>   # as text
```

In a running container: `vendor/bin/turnout runs --failed`.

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
