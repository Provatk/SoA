-- The points ledger. One row per order, so points cannot be awarded twice.

CREATE TABLE IF NOT EXISTS {{schema}}.ledger (
    order_id    text PRIMARY KEY,
    customer_id text        NOT NULL,
    points      int         NOT NULL,
    state       text        NOT NULL,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT ledger_state CHECK (state IN ('AWARDED', 'REVOKED'))
);

CREATE INDEX IF NOT EXISTS ledger_customer ON {{schema}}.ledger (customer_id);
