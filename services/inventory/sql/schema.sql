-- Stock, and the holds placed against it.

CREATE TABLE IF NOT EXISTS {{schema}}.stock (
    sku         text PRIMARY KEY,
    description text NOT NULL,
    unit_cents  int  NOT NULL CHECK (unit_cents > 0),
    on_hand     int  NOT NULL CHECK (on_hand >= 0),
    held        int  NOT NULL DEFAULT 0 CHECK (held >= 0)
);

-- One row per order, so a hold cannot be placed twice. The state is this
-- service's own word and means nothing anywhere else.
CREATE TABLE IF NOT EXISTS {{schema}}.holds (
    order_id   text PRIMARY KEY,
    state      text        NOT NULL,
    lines      jsonb       NOT NULL DEFAULT '[]'::jsonb,
    detail     jsonb       NOT NULL DEFAULT '{}'::jsonb,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT holds_state CHECK (state IN ('HELD', 'RELEASED', 'INSUFFICIENT'))
);

INSERT INTO {{schema}}.stock (sku, description, unit_cents, on_hand) VALUES
    ('TBL-MARBLE-140', 'Marble dining table, 140 cm',      68900, 11),
    ('ARM-VELVET',     'Velvet armchair, bottle green',    52400,  6),
    ('RUG-WOOL-200',   'Hand-knotted wool rug, 200 cm',    23900, 23),
    ('MIR-ARCH-90',    'Arched brass mirror, 90 cm',       17400, 14),
    ('VAS-GLASS-S',    'Blown glass vase, small',           4200, 88),
    ('CUSH-LINEN',     'Washed linen cushion cover',        2950, 140)
ON CONFLICT (sku) DO NOTHING;
