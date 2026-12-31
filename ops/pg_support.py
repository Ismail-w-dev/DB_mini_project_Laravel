"""Shared PostgreSQL snapshot and integrity checks for the two backup jobs."""
import json
import os
import re
from pathlib import Path

from psycopg import sql

PROJECT = Path(__file__).resolve().parent.parent
DIGEST = sql.SQL((PROJECT / "config/standby-fingerprint.sql").read_text())
CONTRACT = json.loads((PROJECT / "config/standby-schema.json").read_text())


class BackupError(Exception):
    """Safe diagnostic for the operator. Never include credentials or row values."""


def required(name):
    value = os.getenv(name)
    if not value:
        raise BackupError(f"Missing setting {name}")
    return value


def deployment():
    value = required("DB_STANDBY_ID")
    if not re.fullmatch(r"[a-zA-Z0-9_-]{3,64}", value):
        raise BackupError("Use a 3–64 character deployment ID with letters, numbers, _ or -")
    return value


def normalize(cur):
    # Identical text encoding on both hosts, even with different server locales.
    cur.execute("SET LOCAL search_path = pg_catalog")
    cur.execute("SET LOCAL DateStyle = 'ISO, YMD'")
    cur.execute("SET LOCAL TimeZone = 'UTC'")
    cur.execute("SET LOCAL IntervalStyle = 'postgres'")
    cur.execute("SET LOCAL bytea_output = 'hex'")
    cur.execute("SET LOCAL extra_float_digits = 3")
    cur.execute("SET LOCAL lock_timeout = '10s'")
    cur.execute("SET LOCAL statement_timeout = '120s'")
    cur.execute("SET LOCAL row_security = off")


def begin_source(cur):
    cur.execute("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY")
    normalize(cur)
    if cur.execute("SELECT pg_is_in_recovery() OR to_regclass('enset_control.target') IS NOT NULL").fetchone()[0]:
        raise BackupError("Source must be the original primary database")
    return cur.execute("SELECT transaction_timestamp()").fetchone()[0]


def fingerprint(cur, schema, name, expressions=None):
    # A sorted digest per row preserves duplicates and ignores physical row order.
    # The server returns only a count and a checksum, even for large attachments.
    if expressions is None:
        expressions = [sql.Identifier(r[0]) for r in cur.execute("""
            SELECT attname FROM pg_attribute
            WHERE attrelid = to_regclass(format('%%I.%%I', %s::text, %s::text))
              AND attnum > 0 AND NOT attisdropped ORDER BY attnum
        """, (schema, name)).fetchall()]
    fields = sql.SQL(", ").join(sql.SQL("({})::text").format(e) for e in expressions)
    query = DIGEST.format(fields=fields, table=sql.Identifier(schema, name))
    count, digest = cur.execute(query).fetchone()
    return {"rows": count, "sha256": digest}
