-- The event outbox (tkotosz/cloudevents-outbox, Pdo\): events waiting to be sent, recorded in the
-- same transaction as the change they describe; and the events the consumer handled (for
-- deduplication). Operational tables, apart from the change log: they are never undone.
CREATE TABLE outbox (
    id VARCHAR(36) PRIMARY KEY,
    type VARCHAR(255) NOT NULL,
    event TEXT NOT NULL,
    recorded_at VARCHAR(32) NOT NULL
);

CREATE TABLE processed_events (
    consumer VARCHAR(255) NOT NULL,
    event_id VARCHAR(255) NOT NULL,
    processed_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (consumer, event_id)
);
