-- The intake's inbox: what hub services propose, one row per proposal (candidate). A candidate
-- waits until the intake decides it, then is kept with the decision (outcome, target, reasons, and
-- for a hold its choices) and the action that carried it out. Held candidates are the review pile.
-- Not part of the change log: a candidate is a message, not a memory (no action guard).
CREATE TABLE candidates (
    id uuid PRIMARY KEY,
    mind text NOT NULL CHECK (mind IN ('owner', 'claude')),
    -- the proposal's own id, stable across retries: a second proposal with it is the same one
    proposal_id text NOT NULL UNIQUE,
    service text NOT NULL,
    record_id text NOT NULL,
    -- the proposal as kept (what it says about the record)
    message jsonb NOT NULL CHECK (jsonb_typeof(message) = 'object'),
    -- a hash of the proposal's canonical JSON: tells a retry from the same id with other contents
    payload_hash text NOT NULL,
    arrived_at timestamptz NOT NULL,
    state text NOT NULL CHECK (state IN ('waiting', 'decided', 'held', 'failed')),
    decision jsonb,
    decided_at timestamptz,
    action_id uuid,
    memory_id uuid,
    error text
);

CREATE INDEX candidates_waiting ON candidates (arrived_at, id) WHERE state = 'waiting';
CREATE INDEX candidates_by_state ON candidates (state, arrived_at, id);
CREATE INDEX candidates_of_record ON candidates (service, record_id);
