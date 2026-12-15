-- The read model the recommendation team reads, and nothing on the write path
-- reads it back. The sequence is the cursor: a reader keeps its own position
-- and asks for what came after it.

CREATE TABLE IF NOT EXISTS {{schema}}.order_facts (
    order_id    text PRIMARY KEY,
    seq         bigserial   NOT NULL,
    customer_id text        NOT NULL,
    state       text        NOT NULL,
    version     int         NOT NULL,
    total_cents int         NOT NULL,
    points      int         NOT NULL DEFAULT 0,
    lines       jsonb       NOT NULL DEFAULT '[]'::jsonb,
    reason      text,
    settled_at  timestamptz,
    updated_at  timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS order_facts_seq      ON {{schema}}.order_facts (seq);
CREATE INDEX IF NOT EXISTS order_facts_customer ON {{schema}}.order_facts (customer_id, settled_at DESC);
