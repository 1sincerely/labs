SET search_path TO restaurant_lab8, public;
DROP INDEX IF EXISTS idx_orders_client_created;
DROP INDEX IF EXISTS idx_orders_waiter_status_created;
DROP INDEX IF EXISTS idx_items_dish;
ANALYZE orders;
ANALYZE order_items;

SELECT 'Q1_BEFORE' AS plan_marker;
EXPLAIN (ANALYZE, BUFFERS)
SELECT id, status, created_at FROM orders
WHERE client_id=1042 ORDER BY created_at DESC, id DESC LIMIT 20;
CREATE INDEX idx_orders_client_created ON orders (client_id, created_at DESC, id DESC);
SELECT 'Q1_AFTER' AS plan_marker;
EXPLAIN (ANALYZE, BUFFERS)
SELECT id, status, created_at FROM orders
WHERE client_id=1042 ORDER BY created_at DESC, id DESC LIMIT 20;

SELECT 'Q2_BEFORE' AS plan_marker;
EXPLAIN (ANALYZE, BUFFERS)
SELECT id, created_at FROM orders
WHERE waiter_id=1007 AND status='cooking' ORDER BY created_at DESC, id DESC LIMIT 50;
CREATE INDEX idx_orders_waiter_status_created ON orders (waiter_id, status, created_at DESC, id DESC);
SELECT 'Q2_AFTER' AS plan_marker;
EXPLAIN (ANALYZE, BUFFERS)
SELECT id, created_at FROM orders
WHERE waiter_id=1007 AND status='cooking' ORDER BY created_at DESC, id DESC LIMIT 50;

SELECT 'Q3_BEFORE' AS plan_marker;
EXPLAIN (ANALYZE, BUFFERS)
SELECT o.id, o.status, i.quantity, i.unit_price
FROM order_items i JOIN orders o ON o.id=i.order_id
WHERE i.dish_id=6 ORDER BY o.id LIMIT 100;
CREATE INDEX idx_items_dish ON order_items (dish_id);
SELECT 'Q3_AFTER' AS plan_marker;
EXPLAIN (ANALYZE, BUFFERS)
SELECT o.id, o.status, i.quantity, i.unit_price
FROM order_items i JOIN orders o ON o.id=i.order_id
WHERE i.dish_id=6 ORDER BY o.id LIMIT 100;

-- Два случая без обещания ускорения: индексы не отменяют чтение большого объёма.
SELECT 'Q4_FULL_SCAN' AS plan_marker;
EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM orders;
SELECT 'Q5_AGGREGATION' AS plan_marker;
EXPLAIN (ANALYZE, BUFFERS)
SELECT status, COUNT(*) FROM orders GROUP BY status;
-- PK(order_id,dish_id) уже индексирует позиции по order_id; дублирующий индекс не нужен.
