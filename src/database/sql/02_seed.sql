BEGIN;
SET search_path TO restaurant_lab8, public;
INSERT INTO clients (id, name, phone, email) VALUES
(1, 'Иванов И.И.', '+7 900 111-11-11', 'ivanov@example.test'),
(2, 'Петров П.П.', '+7 900 222-22-22', 'petrov@example.test'),
(3, 'Сидоров С.С.', NULL, 'sidorov@example.test'),
(4, 'Кузнецов К.К.', '+7 900 444-44-44', NULL),
(5, 'Морозов М.М.', NULL, NULL);

INSERT INTO users (id, login, name, role, active) VALUES
(1, 'admin', 'Администратор', 'admin', TRUE),
(2, 'ivan', 'Иван Петров', 'waiter', TRUE),
(3, 'maria', 'Мария Сидорова', 'cook', TRUE),
(4, 'olga', 'Ольга Кузнецова', 'waiter', TRUE),
(5, 'alex', 'Алексей Смирнов', 'barman', FALSE);

INSERT INTO user_profiles (user_id, position, phone) VALUES
(1, 'Менеджер', NULL), (2, 'Официант', '+7 900 666-66-66'), (3, 'Повар', NULL);

INSERT INTO categories (id, name) VALUES
(1, 'Супы'), (2, 'Горячее'), (3, 'Салаты'), (4, 'Напитки');

-- Идентификаторы и текущие цены блюд сохранены из backend лабораторной №7.
INSERT INTO dishes (id, category_id, name, description, price, available) VALUES
(1, 1, 'Борщ', 'Свекла, капуста, говядина, сметана', 400.00, TRUE),
(2, 1, 'Солянка', 'Мясной бульон, солёные огурцы, оливки', 400.00, FALSE),
(3, 2, 'Стейк', 'Говядина, средняя прожарка, соус', 890.00, TRUE),
(4, 3, 'Цезарь', 'Курица, романо, пармезан, сухарики', 420.00, TRUE),
(5, 4, 'Лимонад', 'Домашний, мята, лайм, лёд', 180.00, TRUE),
(6, 2, 'Пицца', 'Маргарита', 550.00, TRUE);

-- Четыре заказа из backend и один дополнительный заказ гостя.
-- В JSON количество не хранилось: позиции ниже являются учебным заполнением.
INSERT INTO orders (id, client_id, waiter_id, status, comment, created_at, updated_at) VALUES
(2, 2, 2, 'cooking', '', '2026-09-08 12:25+03', '2026-09-08 12:25+03'),
(3, 3, 4, 'ready', '', '2026-09-08 12:20+03', '2026-09-08 12:20+03'),
(4, 4, 2, 'paid', '', '2026-09-08 12:10+03', '2026-09-08 12:10+03'),
(5, 5, NULL, 'cooking', '', '2026-09-08 11:55+03', '2026-09-08 11:55+03'),
(6, NULL, 4, 'new', 'Гость без карточки клиента', '2026-09-08 12:40+03', '2026-09-08 12:40+03');

INSERT INTO order_items (order_id, dish_id, quantity, unit_price, notes) VALUES
(2, 3, 1, 890.00, ''), (3, 4, 1, 420.00, ''),
(4, 3, 2, 890.00, ''), (5, 1, 1, 350.00, 'Цена на момент заказа'),
(6, 6, 1, 550.00, ''), (6, 5, 1, 180.00, 'Без льда');

-- После явных id синхронизируем последовательности автоматически.
SELECT setval(pg_get_serial_sequence('clients','id'), (SELECT MAX(id) FROM clients), TRUE);
SELECT setval(pg_get_serial_sequence('users','id'), (SELECT MAX(id) FROM users), TRUE);
SELECT setval(pg_get_serial_sequence('categories','id'), (SELECT MAX(id) FROM categories), TRUE);
SELECT setval(pg_get_serial_sequence('dishes','id'), (SELECT MAX(id) FROM dishes), TRUE);
SELECT setval(pg_get_serial_sequence('orders','id'), (SELECT MAX(id) FROM orders), TRUE);
COMMIT;
SELECT * FROM restaurant_lab8.order_totals ORDER BY order_id;
