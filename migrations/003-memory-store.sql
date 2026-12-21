-- The memory store: memories and their notes, references, aliases and links, each table
-- partitioned by mind (the owner's, Claude's). Every change to them belongs to an action of the
-- change log (002-change-log.sql); the triggers at the end refuse one that doesn't.

-- The kinds of memory and what their properties may hold (App\Domain\Memory\Kind says the same; a
-- test checks they agree). An activity needs its sport, and its other properties are the listed
-- numbers, 0 or more. A person's birthday, when given, is a day of the year as MM-DD (29 February
-- too), the year of birth a whole number from 1900. A contract's number, when given, is text, not
-- empty. The other kinds, and a person's and a contract's other properties, take anything.
-- A CHECK calling this function is not checked again when the function changes: a migration that
-- changes it also checks the rows already kept.
CREATE FUNCTION brain_properties_valid(kind text, properties jsonb) RETURNS boolean
    LANGUAGE sql IMMUTABLE AS $$
    -- coalesce: a property missing makes its comparison null, and a CHECK lets null through
    SELECT coalesce(jsonb_typeof(properties) = 'object'
        AND kind IN ('note', 'topic', 'context', 'place', 'activity', 'mail', 'person', 'organization',
            'contract')
        AND (
            kind <> 'activity'
            OR (
                jsonb_typeof(properties -> 'sport') = 'string'
                AND btrim(properties ->> 'sport') <> ''
                AND NOT EXISTS (
                    SELECT 1 FROM jsonb_each(properties) AS p(name, value)
                    WHERE p.name <> 'sport' AND (
                        p.name NOT IN ('distance_m', 'elapsed_s', 'moving_s', 'elevation_gain_m',
                            'elevation_loss_m', 'avg_speed_mps', 'max_speed_mps', 'avg_hr', 'max_hr', 'calories')
                        OR jsonb_typeof(p.value) <> 'number'
                        OR (p.value)::numeric < 0
                    )
                )
            )
        )
        AND (
            kind <> 'person'
            OR (
                (
                    NOT properties ? 'birthday'
                    OR (
                        jsonb_typeof(properties -> 'birthday') = 'string'
                        -- CASE, not AND: SQL may evaluate AND's sides in any order, and the cast
                        -- must only see two digits
                        AND CASE WHEN (properties ->> 'birthday') ~ '^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$'
                            THEN substr(properties ->> 'birthday', 4, 2)::int <= CASE substr(properties ->> 'birthday', 1, 2)
                                WHEN '02' THEN 29 WHEN '04' THEN 30 WHEN '06' THEN 30 WHEN '09' THEN 30 WHEN '11' THEN 30
                                ELSE 31 END
                            ELSE false END
                    )
                )
                AND (
                    NOT properties ? 'birth_year'
                    OR (
                        jsonb_typeof(properties -> 'birth_year') = 'number'
                        AND CASE WHEN (properties ->> 'birth_year') ~ '^\d+$'
                            THEN (properties ->> 'birth_year')::numeric >= 1900
                            ELSE false END
                    )
                )
            )
        )
        AND (
            kind <> 'contract'
            OR NOT properties ? 'number'
            OR (
                jsonb_typeof(properties -> 'number') = 'string'
                AND btrim(properties ->> 'number') <> ''
            )
        ), false)
$$;

-- A memory: its kind and title; why it matters and when it applies; where it came from (`origin`
-- in words, and the memory it came from); the owner's words it came from (`evidence`); when it
-- happened (a range; both ends or neither) and where (a memory, a shape); when and where it was
-- recorded; its properties; who made it. A deleted memory keeps its row (`deleted_at`) and can be
-- restored.
CREATE TABLE memories (
    mind text NOT NULL,
    id uuid NOT NULL,
    kind text NOT NULL,
    title text NOT NULL CHECK (btrim(title) <> ''),
    why text,
    applies_when text,
    origin text NOT NULL,
    origin_mind text,
    origin_id uuid,
    evidence text,
    happened_from timestamptz,
    happened_to timestamptz,
    happened_at tstzrange GENERATED ALWAYS AS (tstzrange(happened_from, happened_to, '[]')) STORED,
    happened_in_mind text,
    happened_in_id uuid,
    happened_shape geography,
    recorded_at timestamptz NOT NULL,
    recorded_in_mind text,
    recorded_in_id uuid,
    recorded_shape geography,
    properties jsonb NOT NULL,
    made_by text NOT NULL CHECK (made_by IN ('owner', 'claude', 'automations', 'system')),
    deleted_at timestamptz,
    PRIMARY KEY (mind, id),
    FOREIGN KEY (origin_mind, origin_id) REFERENCES memories MATCH FULL,
    FOREIGN KEY (happened_in_mind, happened_in_id) REFERENCES memories MATCH FULL,
    FOREIGN KEY (recorded_in_mind, recorded_in_id) REFERENCES memories MATCH FULL,
    CHECK ((happened_from IS NULL) = (happened_to IS NULL) AND happened_from <= happened_to),
    CHECK (brain_properties_valid(kind, properties))
) PARTITION BY LIST (mind);
CREATE TABLE memories_owner PARTITION OF memories FOR VALUES IN ('owner');
CREATE TABLE memories_claude PARTITION OF memories FOR VALUES IN ('claude');
CREATE INDEX memories_kind ON memories (mind, kind);
CREATE INDEX memories_kind_start ON memories (mind, kind, happened_from) WHERE deleted_at IS NULL;
CREATE INDEX memories_happened_at ON memories USING gist (happened_at);
CREATE INDEX memories_happened_in ON memories (happened_in_mind, happened_in_id);
CREATE INDEX memories_recorded_in ON memories (recorded_in_mind, recorded_in_id);
CREATE INDEX memories_origin ON memories (origin_mind, origin_id);
CREATE INDEX memories_happened_shape ON memories USING gist (happened_shape);

CREATE TABLE memory_notes (
    mind text NOT NULL,
    id uuid NOT NULL,
    memory_id uuid NOT NULL,
    text text NOT NULL CHECK (btrim(text) <> ''),
    made_by text NOT NULL CHECK (made_by IN ('owner', 'claude', 'automations', 'system')),
    written_at timestamptz NOT NULL,
    PRIMARY KEY (mind, id),
    FOREIGN KEY (mind, memory_id) REFERENCES memories
) PARTITION BY LIST (mind);
CREATE TABLE memory_notes_owner PARTITION OF memory_notes FOR VALUES IN ('owner');
CREATE TABLE memory_notes_claude PARTITION OF memory_notes FOR VALUES IN ('claude');
CREATE INDEX memory_notes_memory ON memory_notes (mind, memory_id);

-- Where a memory's data lives: an address that stays the same while the record's title, path or
-- URL changes (`hub://activities/123`, a hub record by its service and id, with the record's type
-- where the service has several; `hub://files/<id>`, a file of the hub's files service; or a web
-- address), and a small copy of what recall needs. Marked gone when the record is no longer there,
-- broken when it no longer opens. An address belongs to one memory at most: the application checks
-- it across both minds, the database within each (a unique index on a partitioned table includes
-- the mind).
CREATE TABLE memory_references (
    mind text NOT NULL,
    id uuid NOT NULL,
    memory_id uuid NOT NULL,
    address text NOT NULL,
    small_copy jsonb NOT NULL CHECK (jsonb_typeof(small_copy) = 'object'),
    gone_at timestamptz,
    broken_at timestamptz,
    made_by text NOT NULL CHECK (made_by IN ('owner', 'claude', 'automations', 'system')),
    added_at timestamptz NOT NULL,
    PRIMARY KEY (mind, id),
    UNIQUE (mind, address),
    FOREIGN KEY (mind, memory_id) REFERENCES memories
) PARTITION BY LIST (mind);
CREATE TABLE memory_references_owner PARTITION OF memory_references FOR VALUES IN ('owner');
CREATE TABLE memory_references_claude PARTITION OF memory_references FOR VALUES IN ('claude');
CREATE INDEX memory_references_memory ON memory_references (mind, memory_id);
CREATE INDEX memory_references_address ON memory_references (address);

CREATE TABLE memory_aliases (
    mind text NOT NULL,
    id uuid NOT NULL,
    memory_id uuid NOT NULL,
    alias text NOT NULL CHECK (btrim(alias) <> ''),
    made_by text NOT NULL CHECK (made_by IN ('owner', 'claude', 'automations', 'system')),
    PRIMARY KEY (mind, id),
    FOREIGN KEY (mind, memory_id) REFERENCES memories
) PARTITION BY LIST (mind);
CREATE TABLE memory_aliases_owner PARTITION OF memory_aliases FOR VALUES IN ('owner');
CREATE TABLE memory_aliases_claude PARTITION OF memory_aliases FOR VALUES IN ('claude');
CREATE UNIQUE INDEX memory_aliases_name ON memory_aliases (mind, memory_id, lower(alias));

-- A link is kept in the mind of the memory it starts from; it may point into the other mind.
-- `merged_into` leads from a memory merged away to the memory it was merged into, so its id still
-- leads there; only a merge makes one. `with` leads from a contract to the organization on its
-- other side.
CREATE TABLE memory_links (
    mind text NOT NULL,
    id uuid NOT NULL,
    from_id uuid NOT NULL,
    to_mind text NOT NULL,
    to_id uuid NOT NULL,
    type text NOT NULL CHECK (type IN ('related', 'part_of', 'replaced_by', 'came_from', 'about', 'merged_into',
        'with')),
    status text NOT NULL CHECK (status IN ('confirmed', 'proposed')),
    made_by text NOT NULL CHECK (made_by IN ('owner', 'claude', 'automations', 'system')),
    made_at timestamptz NOT NULL,
    PRIMARY KEY (mind, id),
    UNIQUE (mind, from_id, to_mind, to_id, type),
    FOREIGN KEY (mind, from_id) REFERENCES memories,
    FOREIGN KEY (to_mind, to_id) REFERENCES memories,
    CHECK (NOT (mind = to_mind AND from_id = to_id))
) PARTITION BY LIST (mind);
CREATE TABLE memory_links_owner PARTITION OF memory_links FOR VALUES IN ('owner');
CREATE TABLE memory_links_claude PARTITION OF memory_links FOR VALUES IN ('claude');
CREATE INDEX memory_links_to ON memory_links (to_mind, to_id);

CREATE TRIGGER memories_in_an_action BEFORE INSERT OR UPDATE OR DELETE ON memories
    FOR EACH ROW EXECUTE FUNCTION brain_require_action();
CREATE TRIGGER memory_notes_in_an_action BEFORE INSERT OR UPDATE OR DELETE ON memory_notes
    FOR EACH ROW EXECUTE FUNCTION brain_require_action();
CREATE TRIGGER memory_references_in_an_action BEFORE INSERT OR UPDATE OR DELETE ON memory_references
    FOR EACH ROW EXECUTE FUNCTION brain_require_action();
CREATE TRIGGER memory_aliases_in_an_action BEFORE INSERT OR UPDATE OR DELETE ON memory_aliases
    FOR EACH ROW EXECUTE FUNCTION brain_require_action();
CREATE TRIGGER memory_links_in_an_action BEFORE INSERT OR UPDATE OR DELETE ON memory_links
    FOR EACH ROW EXECUTE FUNCTION brain_require_action();
