-- What was called a core memory is a rule: a way of working the owner approved.
ALTER TABLE guidance DROP CONSTRAINT guidance_role_check;
UPDATE guidance SET role = 'rule' WHERE role = 'core';
ALTER TABLE guidance ADD CONSTRAINT guidance_role_check CHECK (role IN ('rule', 'skill'));

-- The votes on memories: which of them helped, and which were there and did not. The memories with
-- the highest score are the core, what every conversation starts with (App\Domain\Voting). `points`
-- is what the vote counted when it was cast, below 0 for a vote down; it fades as `cast_at` gets
-- older. One vote of a kind per memory, voter and day (UTC): a later one that day replaces it. Not
-- part of the change log on purpose: a vote changes no memory, and voting again corrects it. A memory
-- whose making is undone takes its votes with it.
CREATE TABLE votes (
    mind text NOT NULL,
    memory_id uuid NOT NULL,
    cast_by text NOT NULL CHECK (cast_by IN ('owner', 'claude')),
    kind text NOT NULL CHECK (kind IN ('vote', 'starting', 'opened')),
    day date NOT NULL,
    points double precision NOT NULL CHECK (points <> 0),
    reason text,
    cast_at timestamptz NOT NULL,
    PRIMARY KEY (mind, memory_id, cast_by, kind, day),
    FOREIGN KEY (mind, memory_id) REFERENCES memories ON DELETE CASCADE,
    CHECK (day = (cast_at AT TIME ZONE 'UTC')::date)
);
CREATE INDEX votes_cast_at ON votes (cast_at);
