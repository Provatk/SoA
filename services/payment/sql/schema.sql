-- Authorisations. Card data never reaches this table or this platform: the
-- acquirer holds the card and this service holds a reference to its decision.

CREATE TABLE IF NOT EXISTS {{schema}}.authorisations (
    order_id     text PRIMARY KEY,
    state        text        NOT NULL,
    amount_cents int         NOT NULL,
    reference    text,
    reason       text,
    created_at   timestamptz NOT NULL DEFAULT now(),
    updated_at   timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT authorisations_state CHECK (state IN ('AUTHORISED', 'DECLINED', 'VOIDED'))
);
