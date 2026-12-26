BEGIN;
SET search_path TO restaurant_lab8, public;
CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE INDEX IF NOT EXISTS idx_dishes_name_trgm ON dishes USING gin(name gin_trgm_ops);
CREATE INDEX IF NOT EXISTS idx_dishes_category_id ON dishes(category_id,id);
CREATE INDEX IF NOT EXISTS idx_orders_status_id ON orders(status,id DESC);
CREATE INDEX IF NOT EXISTS idx_items_dish ON order_items(dish_id,order_id);
CREATE INDEX IF NOT EXISTS idx_auth_tokens_user_expiry ON auth_tokens(user_id,expires_at);
COMMIT;
