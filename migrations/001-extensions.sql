-- The extensions the memory store builds on: places and route shapes (postgis), search by meaning
-- (vector), accent-free and in-word matching for Hungarian (unaccent, pg_trgm). Kept in `public`,
-- whatever the search path. In production the platform's provisioning creates them first (they
-- need a superuser), so these find them there and do nothing; the tests' database creates them.
CREATE EXTENSION IF NOT EXISTS postgis WITH SCHEMA public;
CREATE EXTENSION IF NOT EXISTS vector WITH SCHEMA public;
CREATE EXTENSION IF NOT EXISTS unaccent WITH SCHEMA public;
CREATE EXTENSION IF NOT EXISTS pg_trgm WITH SCHEMA public;
