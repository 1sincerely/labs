BEGIN;
SET search_path TO restaurant_lab8, public;
CREATE FUNCTION pg_temp.expect_error(label TEXT, statement TEXT, expected_state TEXT, expected_constraint TEXT)
RETURNS VOID LANGUAGE plpgsql AS $$
DECLARE actual_constraint TEXT;
BEGIN
    BEGIN
        EXECUTE statement;
    EXCEPTION WHEN OTHERS THEN
        GET STACKED DIAGNOSTICS actual_constraint = CONSTRAINT_NAME;
        IF SQLSTATE = expected_state AND (expected_constraint IS NULL OR actual_constraint = expected_constraint) THEN
            RAISE NOTICE 'PASS: % [%, %]', label, SQLSTATE, actual_constraint;
            RETURN;
        END IF;
        RAISE;
    END;
    RAISE EXCEPTION 'FAIL: % -- запрос неожиданно выполнился', label;
END;
$$;

SELECT pg_temp.expect_error('FK: отсутствующее блюдо',
    $$INSERT INTO order_items VALUES (2, 999999, 1, 100, '')$$, '23503', 'fk_items_dish');
SELECT pg_temp.expect_error('CHECK: недопустимый статус',
    $$INSERT INTO orders (status) VALUES ('invalid')$$, '23514', 'ck_orders_status');
SELECT pg_temp.expect_error('NOT NULL: имя клиента',
    $$INSERT INTO clients (name) VALUES (NULL)$$, '23502', NULL);
SELECT pg_temp.expect_error('UNIQUE: email клиента',
    $$INSERT INTO clients (name,email) VALUES ('Повторный клиент','ivanov@example.test')$$, '23505', 'uq_clients_email');
SELECT pg_temp.expect_error('1:1: повторный профиль',
    $$INSERT INTO user_profiles (user_id,position) VALUES (2,'Официант')$$, '23505', 'user_profiles_pkey');
SELECT pg_temp.expect_error('N:M: повторная позиция',
    $$INSERT INTO order_items VALUES (2,3,1,890,'')$$, '23505', 'pk_order_items');
SELECT pg_temp.expect_error('CHECK: количество больше нуля',
    $$UPDATE order_items SET quantity=0 WHERE order_id=2 AND dish_id=3$$, '23514', 'ck_items_quantity');
SELECT pg_temp.expect_error('CHECK: положительная цена',
    $$UPDATE dishes SET price=-1 WHERE id=1$$, '23514', 'ck_dishes_price');
SELECT pg_temp.expect_error('CHECK: время обновления',
    $$UPDATE orders SET updated_at=created_at-INTERVAL '1 minute' WHERE id=2$$, '23514', 'ck_orders_dates');
SELECT pg_temp.expect_error('RESTRICT: блюдо с заказами',
    $$DELETE FROM dishes WHERE id=3$$, '23001', 'fk_items_dish');

SELECT pg_temp.expect_error('RESTRICT: категория с блюдами',
    $$DELETE FROM categories WHERE id=1$$, '23001', 'fk_dishes_category');

SELECT pg_temp.expect_error('RESTRICT: клиент с заказами',
    $$DELETE FROM clients WHERE id=2$$, '23001', 'fk_orders_client');

DO $$
DECLARE n BIGINT;
BEGIN
    SELECT COUNT(*) INTO n FROM order_items WHERE order_id=6;
    IF n<>2 THEN RAISE EXCEPTION 'FAIL: исходные позиции заказа 6'; END IF;
    DELETE FROM orders WHERE id=6;
    IF EXISTS (SELECT FROM order_items WHERE order_id=6) THEN
        RAISE EXCEPTION 'FAIL: CASCADE order_items';
    END IF;
    RAISE NOTICE 'PASS: CASCADE -- позиции удалены вместе с заказом';
END $$;

DO $$
BEGIN
    IF NOT EXISTS (SELECT FROM user_profiles WHERE user_id=2) OR
       NOT EXISTS (SELECT FROM orders WHERE waiter_id=2) THEN
        RAISE EXCEPTION 'FAIL: нет данных для CASCADE/SET NULL';
    END IF;
    DELETE FROM users WHERE id=2;
    IF EXISTS (SELECT FROM user_profiles WHERE user_id=2) THEN
        RAISE EXCEPTION 'FAIL: CASCADE user_profiles';
    END IF;
    IF (SELECT COUNT(*) FROM orders WHERE id IN (2,4) AND waiter_id IS NULL)<>2 THEN
        RAISE EXCEPTION 'FAIL: SET NULL';
    END IF;
    RAISE NOTICE 'PASS: CASCADE -- профиль удалён вместе с сотрудником';
    RAISE NOTICE 'PASS: SET NULL -- заказы сотрудника сохранены';
END $$;

DO $$
BEGIN
    UPDATE dishes SET price=999 WHERE id=1;
    IF (SELECT total FROM order_totals WHERE order_id=5)<>350 THEN
        RAISE EXCEPTION 'FAIL: историческая цена изменилась';
    END IF;
    RAISE NOTICE 'PASS: историческая цена позиции не зависит от цены меню';
END $$;
ROLLBACK;
SELECT COUNT(*) AS orders_after_rollback FROM restaurant_lab8.orders;
