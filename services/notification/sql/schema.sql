-- What the customer has been told.
--
-- Keyed by order and kind, not by order alone. The first version of this
-- schema had one row per order, which was right until support cancelled an
-- order that had already been confirmed: the controller correctly saw that a
-- message had been sent, correctly had nothing left to do, and the customer
-- was never told the order had gone. A convergent design only converges on
-- the states somebody remembered to want.
CREATE TABLE IF NOT EXISTS {{schema}}.messages (
    order_id text        NOT NULL,
    kind     text        NOT NULL,
    channel  text        NOT NULL DEFAULT 'email',
    subject  text        NOT NULL,
    body     text        NOT NULL,
    state    text        NOT NULL DEFAULT 'SENT',
    sent_at  timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (order_id, kind),
    CONSTRAINT messages_kind  CHECK (kind  IN ('CONFIRMATION', 'CANCELLATION')),
    CONSTRAINT messages_state CHECK (state IN ('SENT'))
);
