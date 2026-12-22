BEGIN;
SET search_path TO restaurant_lab8, public;
INSERT INTO orders (client_id, waiter_id, status, comment)
SELECT 1 + n % 5, 2,
       (ARRAY['new','cooking','ready','paid','cancelled'])[1 + n % 5],
       'Нагрузочный заказ ' || n
FROM generate_series(1000, 100999) AS n
WHERE NOT EXISTS (SELECT 1 FROM orders WHERE comment = 'Нагрузочный заказ 1000');
INSERT INTO order_items (order_id, dish_id, quantity, unit_price)
SELECT o.id, d.id, 1, d.price
FROM orders o CROSS JOIN dishes d
WHERE o.comment LIKE 'Нагрузочный заказ %' AND d.id IN (1, 2, 3)
ON CONFLICT DO NOTHING;
COMMIT;
ANALYZE restaurant_lab8.orders;
ANALYZE restaurant_lab8.order_items;
