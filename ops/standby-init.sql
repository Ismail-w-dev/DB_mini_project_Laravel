-- Run once with psql, as the owner of an empty, independent PostgreSQL database.
-- Supply -v deployment_id=enset-prod (use a unique ID for each environment).
\set ON_ERROR_STOP on
BEGIN;
DO $$
BEGIN
    IF to_regclass('public.users') IS NOT NULL THEN
        RAISE EXCEPTION 'Destination already contains public.users';
    END IF;
END $$;
CREATE ROLE enset_reader LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
ALTER ROLE enset_reader SET default_transaction_read_only = on;
CREATE SCHEMA enset_control;
REVOKE ALL ON SCHEMA enset_control FROM PUBLIC;
CREATE TABLE enset_control.target (
    version int PRIMARY KEY CHECK (version = 2),
    deployment text NOT NULL CHECK (deployment ~ '^[a-zA-Z0-9_-]{3,64}$')
);
INSERT INTO enset_control.target VALUES (2, :'deployment_id');
CREATE SCHEMA enset_snapshot;
REVOKE ALL ON SCHEMA enset_snapshot FROM PUBLIC;
GRANT USAGE ON SCHEMA enset_snapshot TO enset_reader;
CREATE TABLE enset_snapshot.snapshot_info (
    version int PRIMARY KEY CHECK (version = 2),
    deployment text NOT NULL,
    captured_at timestamptz NOT NULL,
    inventory jsonb NOT NULL
);
GRANT SELECT ON enset_snapshot.snapshot_info TO enset_reader;
COMMIT;
