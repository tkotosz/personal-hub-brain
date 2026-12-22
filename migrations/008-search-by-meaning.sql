-- Search by meaning: a vector per memory, made by the embedder from its title, aliases, notes and a
-- few words of its properties. Derived data like memory_search: not part of the change log, made
-- again from the memories at any time.
--
-- A change to a memory's search row (which every change to the memory, its notes or its aliases
-- makes, in the same transaction) marks its vector stale with a new change number; the
-- brain-worker's embedding takes the stale ones, and keeps a vector only while the change number is
-- still the one it read. The text's hash and the model version beside the vector tell whether it
-- must be made again; a memory gone or deleted loses its vector.
--
-- No index on the vectors: the search compares the question with every vector,
-- which a few thousand memories make a matter of milliseconds; an approximate index would be a
-- later choice, with a measurement.
CREATE SEQUENCE memory_vector_changes;

CREATE TABLE memory_vectors (
    mind text NOT NULL,
    memory_id uuid NOT NULL,
    -- the change that made it stale; null when the vector is up to date
    stale bigint,
    -- the model version (model, tokenizer, prefixes, pooling) and the hash of the text it was made from
    model_version text,
    text_hash text,
    vector vector(768),
    PRIMARY KEY (mind, memory_id),
    CHECK ((vector IS NULL) = (model_version IS NULL))
);

-- the stale ones, the latest changed first
CREATE INDEX memory_vectors_stale ON memory_vectors (stale DESC) WHERE stale IS NOT NULL;

CREATE FUNCTION brain_vector_follows() RETURNS trigger
    LANGUAGE plpgsql AS $$
DECLARE
    changed memory_search := CASE TG_OP WHEN 'DELETE' THEN OLD ELSE NEW END;
BEGIN
    INSERT INTO memory_vectors (mind, memory_id, stale)
    VALUES (changed.mind, changed.memory_id, nextval('memory_vector_changes'))
    ON CONFLICT (mind, memory_id) DO UPDATE SET stale = EXCLUDED.stale;
    RETURN NULL;
END
$$;

CREATE TRIGGER memory_search_meaning AFTER INSERT OR DELETE ON memory_search
    FOR EACH ROW EXECUTE FUNCTION brain_vector_follows();

-- The memories already kept: all of them stale, for the first run to fill
INSERT INTO memory_vectors (mind, memory_id, stale)
SELECT mind, memory_id, nextval('memory_vector_changes') FROM memory_search ORDER BY happened_from NULLS FIRST;
