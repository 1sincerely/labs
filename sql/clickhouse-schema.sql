CREATE TABLE IF NOT EXISTS events
(
    id UInt64,
    occurred_at DateTime64(3, 'UTC'),
    type LowCardinality(String),
    category LowCardinality(String),
    user_id UInt32,
    user_name LowCardinality(String),
    user_role LowCardinality(String),
    entity_type LowCardinality(String),
    entity_id UInt32,
    description String,
    details String,
    ip String,
    request_id String
)
ENGINE = MergeTree
PARTITION BY toYYYYMM(occurred_at)
ORDER BY (toDate(occurred_at), type, id);
