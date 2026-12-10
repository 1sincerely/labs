BEGIN;
SET search_path TO restaurant_lab8, public;
INSERT INTO clients (id, name, email)
SELECT 1000+g, 'Клиент '||g, 'generated-'||g||'@example.test' FROM generate_series(0,4999) g;
INSERT INTO users (id, login, name, role)
SELECT 1000+g, 'waiter_'||g, 'Официант '||g, 'waiter' FROM generate_series(0,22) g;
INSERT INTO orders (id, client_id, waiter_id, status, created_at, updated_at)
SELECT 100000+g, 1000+(g%5000), 1000+(g%23),
       (ARRAY['new','cooking','ready','paid','cancelled'])[1+(g%5)],
       TIMESTAMPTZ '2026-01-01 00:00:00+03'+g*INTERVAL '1 minute',
       TIMESTAMPTZ '2026-01-01 00:00:00+03'+g*INTERVAL '1 minute'
FROM generate_series(1,100000) g;
-- Три различных блюда в заказе; пицца встречается редко, примерно в 0,1% заказов.
INSERT INTO order_items (order_id, dish_id, quantity, unit_price)
SELECT 100000+g, d.id, 1+(g%3), d.price
FROM generate_series(1,100000) g
CROSS JOIN generate_series(0,2) j
JOIN dishes d ON d.id=CASE WHEN j=0 AND g%997=0 THEN 6 ELSE 1+((g+j)%5) END;
SELECT setval(pg_get_serial_sequence('clients','id'), (SELECT MAX(id) FROM clients), TRUE);
SELECT setval(pg_get_serial_sequence('users','id'), (SELECT MAX(id) FROM users), TRUE);
SELECT setval(pg_get_serial_sequence('orders','id'), (SELECT MAX(id) FROM orders), TRUE);
COMMIT;
ANALYZE restaurant_lab8.orders;
ANALYZE restaurant_lab8.order_items;
ANALYZE restaurant_lab8.clients;
ANALYZE restaurant_lab8.users;
SELECT 'orders' AS entity, COUNT(*) FROM restaurant_lab8.orders
UNION ALL SELECT 'order_items', COUNT(*) FROM restaurant_lab8.order_items;
