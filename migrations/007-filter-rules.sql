-- The owner's filter rules: what a service's proposals of a kind become when no memory holds their
-- record yet, kept or forgotten, with the reason shown with every decision. For mail, a sender
-- (an address, or `@host` for every address at a host and below it) and a part of the subject narrow
-- a rule. Part of the change log (002-change-log.sql): every change belongs to an action, so it can
-- be undone. Only the owner's mind has rules.
CREATE TABLE filter_rules (
    mind text NOT NULL CHECK (mind = 'owner'),
    id uuid NOT NULL,
    service text NOT NULL CHECK (service ~ '^[a-z0-9-]+$'),
    kind text NOT NULL CHECK (kind IN ('note', 'topic', 'context', 'place', 'activity', 'mail', 'person',
        'organization', 'contract')),
    sender text CHECK (btrim(sender) <> '' AND sender = lower(sender)),
    subject text CHECK (btrim(subject) <> '' AND char_length(subject) <= 200),
    keep boolean NOT NULL,
    reason text NOT NULL CHECK (btrim(reason) <> '' AND char_length(reason) <= 200),
    made_by text NOT NULL CHECK (made_by IN ('owner', 'claude', 'automations', 'system')),
    made_at timestamptz NOT NULL,
    -- a mail rule narrows by sender, subject or both
    CHECK (kind <> 'mail' OR sender IS NOT NULL OR subject IS NOT NULL),
    PRIMARY KEY (mind, id)
);
-- one rule for the same service, kind, sender and subject (any case)
CREATE UNIQUE INDEX filter_rules_same ON filter_rules (service, kind, coalesce(sender, ''), lower(coalesce(subject, '')));
CREATE INDEX filter_rules_oldest ON filter_rules (made_at, id);

CREATE TRIGGER filter_rules_in_an_action BEFORE INSERT OR UPDATE OR DELETE ON filter_rules
    FOR EACH ROW EXECUTE FUNCTION brain_require_action();
