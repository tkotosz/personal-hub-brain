-- The change log: one action per use case that changed the memory store, and each row it changed,
-- with the row before and after (none before for a row added, none after for a row removed). `seq`
-- orders the actions as they were recorded. Who acted: the owner, Claude, an automation (a rule
-- calling the brain), or the brain itself. `context` says where the actor was working
-- ("claude.ai"). An undo is an action of its own, naming the action it undoes.
CREATE TABLE actions (
    seq bigint GENERATED ALWAYS AS IDENTITY UNIQUE,
    id uuid PRIMARY KEY,
    actor text NOT NULL CHECK (actor IN ('owner', 'claude', 'automations', 'system')),
    reason text NOT NULL,
    context text,
    at timestamptz NOT NULL,
    undoes uuid UNIQUE REFERENCES actions
);

CREATE TABLE changes (
    action_id uuid NOT NULL REFERENCES actions,
    position integer NOT NULL,
    row_table text NOT NULL,
    mind text NOT NULL,
    row_id uuid NOT NULL,
    before jsonb,
    after jsonb,
    PRIMARY KEY (action_id, position),
    CHECK (before IS NOT NULL OR after IS NOT NULL)
);
CREATE INDEX changes_row ON changes (row_table, mind, row_id);

-- The guard: every change to a table the change log follows belongs to an action. The application
-- sets the action's id for its transaction (`SET LOCAL brain.action_id`) and records the change in
-- the change log; a write without one is refused. Each such table gets a trigger calling this.
CREATE FUNCTION brain_require_action() RETURNS trigger
    LANGUAGE plpgsql AS $$
BEGIN
    IF coalesce(current_setting('brain.action_id', true), '') = '' THEN
        RAISE EXCEPTION 'A change to % outside an action: every change belongs to an action of the change log',
            TG_TABLE_NAME;
    END IF;
    RETURN CASE TG_OP WHEN 'DELETE' THEN OLD ELSE NEW END;
END
$$;
