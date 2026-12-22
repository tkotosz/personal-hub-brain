-- The memories that guide Claude: a core memory (read at the start of every conversation) or a skill
-- (read when its work comes up). The memory itself, with its notes, is the text as it is now; `approved` is
-- a copy of the text the owner approved, and only that copy is in force: a later change of the memory
-- waits until the owner approves it. Not part of the change log (002-change-log.sql) on purpose:
-- undoing an action must never bring back what the owner took out of force. A memory whose making is
-- undone takes its row with it.
CREATE TABLE guidance (
    mind text NOT NULL,
    memory_id uuid NOT NULL,
    role text NOT NULL CHECK (role IN ('core', 'skill')),
    asked_by text NOT NULL CHECK (asked_by IN ('owner', 'claude', 'automations', 'system')),
    asked_at timestamptz NOT NULL,
    approved jsonb CHECK (jsonb_typeof(approved) = 'object' AND btrim(approved ->> 'name') <> ''),
    approved_at timestamptz,
    CHECK ((approved IS NULL) = (approved_at IS NULL)),
    PRIMARY KEY (mind, memory_id),
    FOREIGN KEY (mind, memory_id) REFERENCES memories ON DELETE CASCADE
);
