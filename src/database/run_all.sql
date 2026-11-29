-- Запуск через psql: psql -U postgres -d restaurant_lab8 -f run_all.sql
\encoding UTF8
\set ON_ERROR_STOP on
\pset pager off
\ir sql/01_schema.sql
\ir sql/02_seed.sql
\ir sql/03_integrity.sql
\ir sql/04_crud.sql
\ir sql/05_test_data.sql
\ir sql/06_optimization.sql
