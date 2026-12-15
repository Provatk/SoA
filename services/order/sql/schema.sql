-- The order service owns what the business wants. Nothing else does.
--
-- `intent` is the spec and `state` is the summary of the status; the two are
-- never written in the same statement by the same actor. A customer's request
-- sets intent; the controller sets state once the facts justify it.

CREATE TABLE IF NOT EXISTS {{schema}}.orders (
    id              text PRIMARY KEY,
    customer_id     text        NOT NULL,
    lines           jsonb       NOT NULL,
    total_cents     int         NOT NULL CHECK (total_cents > 0),
    intent          text        NOT NULL DEFAULT 'FULFIL',
    version         int         NOT NULL DEFAULT 1,
    state           text        NOT NULL DEFAULT 'PENDING',
    reason          text,
    idempotency_key text        NOT NULL,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT orders_intent CHECK (intent IN ('FULFIL', 'CANCEL')),
    CONSTRAINT orders_state  CHECK (state  IN ('PENDING', 'CONFIRMED', 'CANCELLED'))
);

-- One basket posted twice is one order. The constraint is the mechanism; the
-- order service does not look first and insert second, because between the
-- look and the insert is where the second copy gets in.
CREATE UNIQUE INDEX IF NOT EXISTS orders_idempotency
    ON {{schema}}.orders (idempotency_key);

-- What the other five controllers last reported about an order.
--
-- This is a cache of their /orders/{id} endpoints, refreshed on every pass. It
-- exists so that an inspection of an order still answers when a service is
-- down, and so that "what happened to order 7f3a?" is one row set and not six
-- log searches. Nothing is ever decided from a stale fact: the controller
-- re-reads before it acts.
CREATE TABLE IF NOT EXISTS {{schema}}.order_facts (
    order_id text        NOT NULL,
    service  text        NOT NULL,
    state    text        NOT NULL,
    detail   jsonb       NOT NULL DEFAULT '{}'::jsonb,
    seen_at  timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (order_id, service)
);
