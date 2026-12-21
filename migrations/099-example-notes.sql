-- The starter's example (notes), until the brain's own use cases replace it: removed then, before
-- the first deploy.
CREATE TABLE notes (
    id uuid PRIMARY KEY,
    text TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL,
    acknowledged_at TIMESTAMPTZ
);
