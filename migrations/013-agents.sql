-- A mind for each agent: ChatGPT's and Gemini's beside Claude's (App\Domain\Memory\Mind, Maker).
-- Another agent later is a migration like this one, and a name in those two.
CREATE TABLE memories_chatgpt PARTITION OF memories FOR VALUES IN ('chatgpt');
CREATE TABLE memories_gemini PARTITION OF memories FOR VALUES IN ('gemini');
CREATE TABLE memory_notes_chatgpt PARTITION OF memory_notes FOR VALUES IN ('chatgpt');
CREATE TABLE memory_notes_gemini PARTITION OF memory_notes FOR VALUES IN ('gemini');
CREATE TABLE memory_references_chatgpt PARTITION OF memory_references FOR VALUES IN ('chatgpt');
CREATE TABLE memory_references_gemini PARTITION OF memory_references FOR VALUES IN ('gemini');
CREATE TABLE memory_aliases_chatgpt PARTITION OF memory_aliases FOR VALUES IN ('chatgpt');
CREATE TABLE memory_aliases_gemini PARTITION OF memory_aliases FOR VALUES IN ('gemini');
CREATE TABLE memory_links_chatgpt PARTITION OF memory_links FOR VALUES IN ('chatgpt');
CREATE TABLE memory_links_gemini PARTITION OF memory_links FOR VALUES IN ('gemini');

-- Who acts, one list for every column that says it.
CREATE FUNCTION brain_is_maker(maker text) RETURNS boolean
    LANGUAGE sql IMMUTABLE AS $$
    SELECT maker IN ('owner', 'claude', 'chatgpt', 'gemini', 'automations', 'system')
$$;
ALTER TABLE actions DROP CONSTRAINT actions_actor_check;
ALTER TABLE actions ADD CONSTRAINT actions_actor_check CHECK (brain_is_maker(actor));
ALTER TABLE memories DROP CONSTRAINT memories_made_by_check;
ALTER TABLE memories ADD CONSTRAINT memories_made_by_check CHECK (brain_is_maker(made_by));
ALTER TABLE memory_notes DROP CONSTRAINT memory_notes_made_by_check;
ALTER TABLE memory_notes ADD CONSTRAINT memory_notes_made_by_check CHECK (brain_is_maker(made_by));
ALTER TABLE memory_references DROP CONSTRAINT memory_references_made_by_check;
ALTER TABLE memory_references ADD CONSTRAINT memory_references_made_by_check CHECK (brain_is_maker(made_by));
ALTER TABLE memory_aliases DROP CONSTRAINT memory_aliases_made_by_check;
ALTER TABLE memory_aliases ADD CONSTRAINT memory_aliases_made_by_check CHECK (brain_is_maker(made_by));
ALTER TABLE memory_links DROP CONSTRAINT memory_links_made_by_check;
ALTER TABLE memory_links ADD CONSTRAINT memory_links_made_by_check CHECK (brain_is_maker(made_by));
ALTER TABLE filter_rules DROP CONSTRAINT filter_rules_made_by_check;
ALTER TABLE filter_rules ADD CONSTRAINT filter_rules_made_by_check CHECK (brain_is_maker(made_by));
ALTER TABLE guidance DROP CONSTRAINT guidance_asked_by_check;
ALTER TABLE guidance ADD CONSTRAINT guidance_asked_by_check CHECK (brain_is_maker(asked_by));
-- the owner and the agents vote
ALTER TABLE votes DROP CONSTRAINT votes_cast_by_check;
ALTER TABLE votes ADD CONSTRAINT votes_cast_by_check
    CHECK (brain_is_maker(cast_by) AND cast_by NOT IN ('automations', 'system'));

-- The rules and skills say how the owner wants things, and every agent follows them: those kept in
-- Claude's mind move to the owner's, with the same ids. One action of the brain's own in the change
-- log: each row removed from the one mind and added to the other, and each that points there, changed.
CREATE TEMPORARY TABLE moved ON COMMIT DROP AS SELECT memory_id AS id FROM guidance WHERE mind = 'claude';

-- A row as the change log keeps it: moments in UTC with microseconds, nothing derived. (A shape is not
-- written digit for digit as the application writes it; what guides has none.)
CREATE FUNCTION pg_temp.logged(kept jsonb) RETURNS jsonb
    LANGUAGE sql STABLE AS $$
    SELECT jsonb_object_agg(name, CASE
        WHEN jsonb_typeof(value) = 'string' AND name IN ('happened_from', 'happened_to', 'recorded_at', 'deleted_at',
            'written_at', 'gone_at', 'broken_at', 'added_at', 'made_at')
        THEN to_jsonb(to_char((value #>> '{}')::timestamptz AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"+00:00"'))
        ELSE value END)
    FROM jsonb_each(kept) AS p(name, value) WHERE name <> 'happened_at'
$$;

-- What the move touches, in either mind (an id is one memory's only): the memories themselves with all
-- they have, and what is linked to them or points at them.
CREATE TEMPORARY VIEW touched AS
    SELECT 'memories' AS row_table, mind, id, pg_temp.logged(to_jsonb(m) || jsonb_build_object(
        'happened_shape', ST_AsGeoJSON(happened_shape, 7), 'recorded_shape', ST_AsGeoJSON(recorded_shape, 7)
    )) AS kept
    FROM memories m WHERE id IN (SELECT id FROM moved) OR origin_id IN (SELECT id FROM moved)
        OR happened_in_id IN (SELECT id FROM moved) OR recorded_in_id IN (SELECT id FROM moved)
    UNION ALL SELECT 'memory_notes', mind, id, pg_temp.logged(to_jsonb(n))
    FROM memory_notes n WHERE memory_id IN (SELECT id FROM moved)
    UNION ALL SELECT 'memory_references', mind, id, pg_temp.logged(to_jsonb(r))
    FROM memory_references r WHERE memory_id IN (SELECT id FROM moved)
    UNION ALL SELECT 'memory_aliases', mind, id, pg_temp.logged(to_jsonb(a))
    FROM memory_aliases a WHERE memory_id IN (SELECT id FROM moved)
    UNION ALL SELECT 'memory_links', mind, id, pg_temp.logged(to_jsonb(l))
    FROM memory_links l WHERE from_id IN (SELECT id FROM moved) OR to_id IN (SELECT id FROM moved);

CREATE TEMPORARY TABLE as_it_was ON COMMIT DROP AS SELECT * FROM touched;
CREATE TEMPORARY TABLE the_action ON COMMIT DROP AS SELECT gen_random_uuid() AS id WHERE EXISTS (SELECT 1 FROM moved);
SELECT set_config('brain.action_id', (SELECT id::text FROM the_action), true);

-- added to the owner's mind first, as what they have can only be on a memory that is there
INSERT INTO memories (mind, id, kind, title, why, applies_when, origin, origin_mind, origin_id, evidence,
    happened_from, happened_to, happened_in_mind, happened_in_id, happened_shape, recorded_at, recorded_in_mind,
    recorded_in_id, recorded_shape, properties, made_by, deleted_at)
SELECT 'owner', id, kind, title, why, applies_when, origin, origin_mind, origin_id, evidence,
    happened_from, happened_to, happened_in_mind, happened_in_id, happened_shape, recorded_at, recorded_in_mind,
    recorded_in_id, recorded_shape, properties, made_by, deleted_at
FROM memories WHERE mind = 'claude' AND id IN (SELECT id FROM moved);
UPDATE memory_notes SET mind = 'owner' WHERE mind = 'claude' AND memory_id IN (SELECT id FROM moved);
UPDATE memory_references SET mind = 'owner' WHERE mind = 'claude' AND memory_id IN (SELECT id FROM moved);
UPDATE memory_aliases SET mind = 'owner' WHERE mind = 'claude' AND memory_id IN (SELECT id FROM moved);
UPDATE memory_links SET to_mind = 'owner' WHERE to_mind = 'claude' AND to_id IN (SELECT id FROM moved);
UPDATE memory_links SET mind = 'owner' WHERE mind = 'claude' AND from_id IN (SELECT id FROM moved);
UPDATE memories SET origin_mind = 'owner' WHERE origin_mind = 'claude' AND origin_id IN (SELECT id FROM moved);
UPDATE memories SET happened_in_mind = 'owner'
    WHERE happened_in_mind = 'claude' AND happened_in_id IN (SELECT id FROM moved);
UPDATE memories SET recorded_in_mind = 'owner'
    WHERE recorded_in_mind = 'claude' AND recorded_in_id IN (SELECT id FROM moved);
UPDATE guidance SET mind = 'owner' WHERE mind = 'claude';
UPDATE votes SET mind = 'owner' WHERE mind = 'claude' AND memory_id IN (SELECT id FROM moved);
DELETE FROM memories WHERE mind = 'claude' AND id IN (SELECT id FROM moved);

INSERT INTO actions (id, actor, reason, at)
    SELECT id, 'system', 'move the rules and skills to the owner''s mind', now() FROM the_action;
INSERT INTO changes (action_id, position, row_table, mind, row_id, before, after)
SELECT (SELECT id FROM the_action), row_number() OVER (ORDER BY CASE
        WHEN row_table = 'memories' AND before.kept IS NULL THEN 0
        WHEN row_table = 'memories' AND after.kept IS NULL THEN 2 ELSE 1 END, id, mind) - 1,
    row_table, mind, id, before.kept, after.kept
FROM as_it_was AS before FULL JOIN touched AS after USING (row_table, mind, id)
WHERE before.kept IS DISTINCT FROM after.kept;

SELECT set_config('brain.action_id', '', true);
DROP VIEW touched;
-- from here on they are only ever there
ALTER TABLE guidance ADD CONSTRAINT guidance_mind_check CHECK (mind = 'owner');
