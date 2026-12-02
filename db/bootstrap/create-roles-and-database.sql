-- ==================================================================
-- PostgreSQL bootstrap for comedor-escolar.
--
-- Run ONCE per server by a superuser, BEFORE the first dbmate migration:
--   psql -h <host> -U postgres -v db=comedor_escolar_dev -f db/bootstrap/create-roles-and-database.sql
--
-- Creates:
--   comedor_owner  schema owner; dbmate runs as this role. BYPASSRLS because the SECURITY DEFINER
--                  functions (audit trail, webhook resolution, currency lock) must see every school.
--   comedor_app    Laravel's role. Owns nothing and has NO BYPASSRLS: Row Level Security applies.
--                  Its privileges (GRANT) are given by the migration.
--
-- Passwords are NOT set here (and never in the repository). Afterwards:
--   psql -h <host> -U postgres -c '\password comedor_owner'
--   psql -h <host> -U postgres -c '\password comedor_app'
--
-- IDEMPOTENT: safe to run twice.
-- REVERSE (destroys the database): DROP DATABASE <db>; DROP ROLE comedor_app; DROP ROLE comedor_owner;
-- ==================================================================

\set ON_ERROR_STOP on

SELECT 'CREATE ROLE comedor_owner LOGIN BYPASSRLS'
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'comedor_owner') \gexec

SELECT 'CREATE ROLE comedor_app LOGIN NOBYPASSRLS'
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'comedor_app') \gexec

SELECT format('CREATE DATABASE %I OWNER comedor_owner ENCODING ''UTF8'' TEMPLATE template0', :'db')
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = :'db') \gexec

SELECT format('REVOKE ALL ON DATABASE %I FROM PUBLIC', :'db') \gexec
SELECT format('GRANT CONNECT, TEMPORARY ON DATABASE %I TO comedor_app', :'db') \gexec

-- The public schema belongs to the owner; PUBLIC cannot create objects in it.
\connect :db
ALTER SCHEMA public OWNER TO comedor_owner;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO comedor_app;

-- ── Verification ──
SELECT rolname, rolsuper, rolbypassrls, rolcanlogin
FROM pg_roles WHERE rolname IN ('comedor_owner', 'comedor_app') ORDER BY rolname;
