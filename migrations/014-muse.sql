-- A mind for Muse, Meta's agent, beside the other agents' (App\Domain\Memory\Mind, Maker).
CREATE TABLE memories_muse PARTITION OF memories FOR VALUES IN ('muse');
CREATE TABLE memory_notes_muse PARTITION OF memory_notes FOR VALUES IN ('muse');
CREATE TABLE memory_references_muse PARTITION OF memory_references FOR VALUES IN ('muse');
CREATE TABLE memory_aliases_muse PARTITION OF memory_aliases FOR VALUES IN ('muse');
CREATE TABLE memory_links_muse PARTITION OF memory_links FOR VALUES IN ('muse');

-- Who acts: the checks of every column that says it call this function. It only accepts one name more,
-- so what is there stays valid.
CREATE OR REPLACE FUNCTION brain_is_maker(maker text) RETURNS boolean
    LANGUAGE sql IMMUTABLE AS $$
    SELECT maker IN ('owner', 'claude', 'chatgpt', 'gemini', 'muse', 'automations', 'system')
$$;
