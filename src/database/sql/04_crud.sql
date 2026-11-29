BEGIN;
SET search_path TO restaurant_lab8, public;
CREATE TEMP TABLE demo_order (id INTEGER PRIMARY KEY) ON COMMIT DROP;

-- CREATE: будущий POST /api/orders; клиент и позиции записываются одной транзакцией.
WITH created AS (
    INSERT INTO orders (client_id, waiter_id, comment)
    VALUES (1, 2, 'Учебный заказ для CRUD') RETURNING id
)
INSERT INTO demo_order SELECT id FROM created;
INSERT INTO order_items (order_id, dish_id, quantity, unit_price)
SELECT x.id, d.id, 2, d.price FROM demo_order x CROSS JOIN dishes d WHERE d.id=1;
INSERT INTO order_items (order_id, dish_id, quantity, unit_price, notes)
SELECT x.id, d.id, 1, d.price, 'Без льда' FROM demo_order x CROSS JOIN dishes d WHERE d.id=5;
SELECT 'CREATE' AS operation, t.* FROM order_totals t JOIN demo_order x ON x.id=t.order_id;

-- READ: GET /api/orders?status=cooking, фильтр и сортировка.
SELECT id, status, created_at FROM orders WHERE status='cooking' ORDER BY created_at DESC, id DESC;
-- READ: GET /api/orders/{id}; LEFT JOIN сохраняет заказ гостя и заказ без сотрудника.
SELECT t.order_id, c.name AS client_name, u.name AS waiter_name, t.status, t.total
FROM order_totals t
LEFT JOIN clients c ON c.id=t.client_id
LEFT JOIN users u ON u.id=t.waiter_id
WHERE t.order_id=6;
-- READ: состав заказа; INNER JOIN используется для обязательной связи позиции с блюдом.
SELECT i.order_id, d.name, i.quantity, i.unit_price, i.quantity*i.unit_price AS line_total
FROM order_items i JOIN dishes d ON d.id=i.dish_id
WHERE i.order_id=6 ORDER BY i.dish_id;
-- N:M: GET /api/dishes/3 -- заказы, в которых есть стейк.
SELECT o.id, o.status, i.quantity, i.unit_price
FROM orders o JOIN order_items i ON i.order_id=o.id WHERE i.dish_id=3 ORDER BY o.id;
-- GROUP BY: GET /api/stats, количество и суммы заказов по статусам.
SELECT status, COUNT(*) AS order_count, SUM(total) AS total_amount
FROM order_totals GROUP BY status ORDER BY status;

-- UPDATE: PATCH /api/orders/{id}.
UPDATE orders SET status='ready', updated_at=GREATEST(CURRENT_TIMESTAMP, created_at)
WHERE id=(SELECT id FROM demo_order) RETURNING id, status, updated_at;
-- UPDATE: PATCH /api/dishes/2. Исторические цены позиций остаются прежними.
UPDATE dishes SET price=450.00 WHERE id=2 RETURNING id, name, price;
-- DELETE: DELETE /api/orders/{id}; позиции удаляются каскадно.
DELETE FROM orders WHERE id=(SELECT id FROM demo_order) RETURNING id;
SELECT COUNT(*) AS remaining_demo_items FROM order_items WHERE order_id=(SELECT id FROM demo_order);
ROLLBACK;
