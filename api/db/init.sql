-- ── Cities ──────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cities (
    id         INTEGER PRIMARY KEY,
    name       VARCHAR(255),
    fetched_at TIMESTAMPTZ DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_cities_name ON cities(name);

-- ── Stores ──────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS stores (
    id          INTEGER PRIMARY KEY,
    city_id     INTEGER NOT NULL REFERENCES cities(id),
    name        VARCHAR(255) NOT NULL,
    address     TEXT,
    phone       VARCHAR(50),
    latitude    NUMERIC(10, 7),
    longitude   NUMERIC(10, 7),
    images_path TEXT,
    image       TEXT,
    created_at  TIMESTAMPTZ DEFAULT NOW(),
    updated_at  TIMESTAMPTZ DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_stores_city_id ON stores(city_id);

-- ── Brands ──────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS brands (
    id   INTEGER PRIMARY KEY,
    name VARCHAR(255) NOT NULL
);

-- ── Categories ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS categories (
    id                 INTEGER PRIMARY KEY,
    name               VARCHAR(255) NOT NULL,
    main_category_id   INTEGER,
    main_category_name VARCHAR(255)
);

-- ── Offers ──────────────────────────────────────────────────────
-- Composite PK: the same offer ID can appear in multiple stores.
CREATE TABLE IF NOT EXISTS offers (
    id              INTEGER      NOT NULL,
    store_id        INTEGER      NOT NULL REFERENCES stores(id) ON DELETE CASCADE,
    title           TEXT         NOT NULL,
    price           NUMERIC(8,2),
    expiration_date DATE,
    state           VARCHAR(50),
    description     TEXT,
    images_path     TEXT,
    image           TEXT,
    brand_id        INTEGER      REFERENCES brands(id),
    category_id     INTEGER      REFERENCES categories(id),
    created_at      TIMESTAMPTZ  DEFAULT NOW(),
    updated_at      TIMESTAMPTZ  DEFAULT NOW(),
    PRIMARY KEY (id, store_id)
);

CREATE INDEX IF NOT EXISTS idx_offers_store_id        ON offers(store_id);
CREATE INDEX IF NOT EXISTS idx_offers_expiration_date ON offers(expiration_date);
CREATE INDEX IF NOT EXISTS idx_offers_state           ON offers(state);

-- Full-text search index on offer title for future use
CREATE INDEX IF NOT EXISTS idx_offers_title_fts
    ON offers USING gin(to_tsvector('italian', title));

-- ── Sync log ────────────────────────────────────────────────────
-- Tracks when each entity was last fetched from the API.
CREATE TABLE IF NOT EXISTS sync_log (
    entity     VARCHAR(50) NOT NULL,
    entity_id  INTEGER     NOT NULL,
    synced_at  TIMESTAMPTZ DEFAULT NOW(),
    item_count INTEGER,
    PRIMARY KEY (entity, entity_id)
);
