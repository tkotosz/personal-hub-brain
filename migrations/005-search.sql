-- Search by words: one row per memory with its title, aliases, notes and evidence (weighed in
-- that order) made searchable three ways (Hungarian full text, English full text, accent-free
-- trigrams). The database keeps it as the memory, its notes or its aliases change, in the same
-- transaction: derived data, not part of the change log, so every write (an undo too) keeps it
-- right.

-- Lower case without accents ("Vízóra" → "vizora"); unaccent is only stable, so this names its
-- dictionary to be usable in an index.
CREATE FUNCTION brain_flat(text) RETURNS text
    LANGUAGE sql IMMUTABLE PARALLEL SAFE AS $$
    SELECT lower(public.unaccent('public.unaccent'::regdictionary, $1))
$$;

CREATE TABLE memory_search (
    mind text NOT NULL,
    memory_id uuid NOT NULL,
    kind text NOT NULL,
    deleted boolean NOT NULL,
    happened_from timestamptz,
    happened_to timestamptz,
    title text NOT NULL,
    aliases text[] NOT NULL,
    notes text NOT NULL,
    -- what the memory came from: the owner's words, a mail's text
    evidence text NOT NULL,
    hungarian tsvector NOT NULL,
    english tsvector NOT NULL,
    flat text NOT NULL,
    PRIMARY KEY (mind, memory_id)
);

CREATE INDEX memory_search_hungarian ON memory_search USING gin (hungarian);
CREATE INDEX memory_search_english ON memory_search USING gin (english);
CREATE INDEX memory_search_flat ON memory_search USING gin (flat gin_trgm_ops);
CREATE INDEX memory_search_kind ON memory_search (mind, kind);

-- A memory's search row made again from what it has now; none when the memory is gone. The
-- evidence weighs least: after the title (A), the aliases (B) and the notes (C).
CREATE FUNCTION brain_refresh_search(p_mind text, p_id uuid) RETURNS void
    LANGUAGE sql AS $$
    DELETE FROM memory_search WHERE mind = p_mind AND memory_id = p_id;
    INSERT INTO memory_search (mind, memory_id, kind, deleted, happened_from, happened_to, title,
        aliases, notes, evidence, hungarian, english, flat)
    SELECT m.mind, m.id, m.kind, m.deleted_at IS NOT NULL, m.happened_from, m.happened_to, m.title,
        coalesce(a.aliases, '{}'), coalesce(n.notes, ''), coalesce(m.evidence, ''),
        setweight(to_tsvector('hungarian', m.title), 'A')
            || setweight(to_tsvector('hungarian', array_to_string(coalesce(a.aliases, '{}'), ' ')), 'B')
            || setweight(to_tsvector('hungarian', coalesce(n.notes, '')), 'C')
            || setweight(to_tsvector('hungarian', coalesce(m.evidence, '')), 'D'),
        setweight(to_tsvector('english', m.title), 'A')
            || setweight(to_tsvector('english', array_to_string(coalesce(a.aliases, '{}'), ' ')), 'B')
            || setweight(to_tsvector('english', coalesce(n.notes, '')), 'C')
            || setweight(to_tsvector('english', coalesce(m.evidence, '')), 'D'),
        brain_flat(m.title || ' ' || array_to_string(coalesce(a.aliases, '{}'), ' ') || ' '
            || coalesce(n.notes, '') || ' ' || coalesce(m.evidence, ''))
    FROM memories m
    LEFT JOIN LATERAL (
        SELECT array_agg(alias ORDER BY lower(alias)) AS aliases FROM memory_aliases
        WHERE mind = m.mind AND memory_id = m.id
    ) a ON true
    LEFT JOIN LATERAL (
        SELECT string_agg(text, E'\n' ORDER BY id) AS notes FROM memory_notes
        WHERE mind = m.mind AND memory_id = m.id
    ) n ON true
    WHERE m.mind = p_mind AND m.id = p_id;
$$;

-- The trigger's argument names the column holding the memory's id: `id` on memories,
-- `memory_id` on its notes and aliases.
CREATE FUNCTION brain_search_follows() RETURNS trigger
    LANGUAGE plpgsql AS $$
DECLARE
    changed jsonb := to_jsonb(CASE TG_OP WHEN 'DELETE' THEN OLD ELSE NEW END);
BEGIN
    PERFORM brain_refresh_search(changed->>'mind', (changed->>TG_ARGV[0])::uuid);
    RETURN NULL;
END
$$;

CREATE TRIGGER memories_searchable AFTER INSERT OR UPDATE OR DELETE ON memories
    FOR EACH ROW EXECUTE FUNCTION brain_search_follows('id');
CREATE TRIGGER memory_notes_searchable AFTER INSERT OR UPDATE OR DELETE ON memory_notes
    FOR EACH ROW EXECUTE FUNCTION brain_search_follows('memory_id');
CREATE TRIGGER memory_aliases_searchable AFTER INSERT OR UPDATE OR DELETE ON memory_aliases
    FOR EACH ROW EXECUTE FUNCTION brain_search_follows('memory_id');

-- The memories already kept
SELECT brain_refresh_search(mind, id) FROM memories;
