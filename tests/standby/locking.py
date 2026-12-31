"""Run only inside run.sh against its private temporary clusters."""
import os
import subprocess
import sys
import time

import psycopg

root = os.environ["TEST_TMP"]
cmd = [sys.executable, "ops/refresh_standby.py"]

with psycopg.connect(host=root + "/backup", user="exam", dbname="postgres") as reader:
    reader.execute("select pg_advisory_xact_lock(482030)")
    result = subprocess.run(cmd, capture_output=True, text=True, timeout=15)
    if result.returncode == 0 or "already running" not in result.stderr:
        raise RuntimeError("Concurrent refresh should fail without publishing")
    reader.commit()
    reader.execute("select pg_advisory_xact_lock_shared(482031)")
    with subprocess.Popen(cmd) as refresh:
        try:
            for _ in range(100):
                if reader.execute("select exists(select from pg_locks where locktype='advisory' and objid=482031 and not granted)").fetchone()[0]:
                    break
                time.sleep(0.05)
            else:
                raise RuntimeError("Refresh did not wait for the in-flight request")
            if reader.execute("select num_espace from enset_snapshot.espace").fetchall() != [("A1",)]:
                raise RuntimeError("Mixed snapshot during an active request")
        finally:
            reader.rollback()
        if refresh.wait(timeout=15):
            raise RuntimeError("Publication failed after the reader finished")
    if reader.execute("select num_espace from enset_snapshot.espace").fetchall() != [("B2",)]:
        raise RuntimeError("New snapshot was not published")
print("Concurrent worker refused. Reader saw A1 until publication, B2 afterwards.")
