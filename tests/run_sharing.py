"""Run with XAMPP, Chrome, Playwright in NODE_PATH and a disposable local MariaDB.
Set KUMO_TEST_PORT to the port of a separate root/empty-password MariaDB instance.
Creates its own named schema; existing database contents are never selected.
"""
import os
import argparse
from pathlib import Path
import secrets
import socket
import subprocess
import time
import tempfile
from urllib.request import urlopen

ROOT = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument("--suite", choices=("sharing", "core", "auth", "volume"), default="sharing")
suite = parser.parse_args().suite
PHP = Path(os.getenv("KUMO_TEST_PHP", "C:/xampp/php/php.exe"))
MYSQL = Path(os.getenv("KUMO_TEST_MYSQL", "C:/xampp/mysql/bin/mysql.exe"))
port = int(os.environ["KUMO_TEST_PORT"])
if port == 3306:
    raise SystemExit("Use an isolated MariaDB instance on a separate port.")
db = "kumo_test_" + secrets.token_hex(8)
client = [MYSQL, "--no-defaults", "--default-character-set=utf8mb4", "--host=127.0.0.1", f"--port={port}", "--user=root"]
def sql(statement, *args):
    subprocess.run([*client, *args], input=statement.encode(), check=True)

sql(f"CREATE DATABASE {db} CHARACTER SET utf8mb4")
server = None
mailbox = None
mail_directory = None
try:
    for filename in ("schema.sql", "note_sharing_upgrade.sql", "note_sharing_upgrade.sql"):
        sql((ROOT / "assets/database" / filename).read_text(encoding="utf-8"), db)
    password = secrets.token_hex(24)
    hashed = subprocess.check_output([PHP, "-r", "echo password_hash(trim(stream_get_contents(STDIN)), PASSWORD_DEFAULT);"], input=password.encode()).decode()
    for user in ("owner_fixture", "reader_fixture"):
        sql(f"INSERT INTO userdata(username,email,password,email_verified_at) VALUES ('{user}','{user}@example.test','{hashed}',NOW())", db)
    sql("INSERT INTO clouds(user_id,name) VALUES (1,'Private Cloud'); INSERT INTO notes(user_id,cloud_id,title,content) VALUES (1,1,'Field notes','<p>Original paragraph</p>'),(1,1,'Sibling','Private');", db)
    if suite == "core":
        sql("INSERT INTO academic_terms(user_id,cloud_id,final_start_date,final_end_date) VALUES (1,1,'2026-12-29','2027-01-04')", db)
    if suite == "volume":
        sql("""
            INSERT INTO clouds(user_id,parent_id,name) SELECT 1,1,CONCAT('Study ',seq) FROM seq_1_to_100;
            INSERT INTO tasks(user_id,cloud_id,title,due_date)
              SELECT 1,2+MOD(seq,100),CONCAT('Assignment ',seq),DATE_ADD('2026-01-01',INTERVAL MOD(seq,365) DAY)
              FROM seq_1_to_2000;
            INSERT INTO notes(user_id,cloud_id,title,content)
              SELECT 1,2+MOD(seq,100),CONCAT('Field record ',seq),REPEAT('Study entry. ',40) FROM seq_1_to_1000;
        """, db)
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        webport = sock.getsockname()[1]
    origin = f"http://127.0.0.1:{webport}"
    env = dict(os.environ, KUMO_DB_HOST="127.0.0.1", KUMO_DB_USER="root",
               KUMO_DB_PASSWORD="", KUMO_DB_NAME=db, KUMO_APP_KEY=secrets.token_hex(32))
    php_options = ["-d", f"mysqli.default_port={port}"]
    document_root = ROOT
    if suite == "auth":
        from local_mailbox import start_mailbox
        mail_directory = tempfile.TemporaryDirectory()
        mailbox, certificate, mail_env = start_mailbox(mail_directory.name)
        php_options += ["-d", f"openssl.cafile={certificate}"]
        document_root = Path(mail_directory.name) / "web"
        document_root.mkdir()
        mount = document_root / "Kumo"
        if os.name == "nt":
            import _winapi
            _winapi.CreateJunction(str(ROOT), str(mount))
        else:
            mount.symlink_to(ROOT, target_is_directory=True)
        origin += "/Kumo"
        env.update(mail_env, KUMO_BASE_URL=origin)
    server = subprocess.Popen([PHP, *php_options, "-S", f"127.0.0.1:{webport}", "-t", document_root], env=env, stderr=subprocess.DEVNULL)
    for attempt in range(50):
        try:
            with urlopen(origin + "/assets/backend/csrf_token.php", timeout=1):
                break
        except OSError:
            time.sleep(.1)
    browser_env = dict(os.environ, KUMO_TEST_PASSWORD=password, KUMO_TEST_ORIGIN=origin)
    if mail_directory:
        browser_env["KUMO_TEST_MAIL_FILE"] = env["KUMO_TEST_MAIL_FILE"]
    subprocess.run(["node", ROOT / "tests" / f"{suite}.cjs"], check=True, env=browser_env)
finally:
    if server:
        server.terminate()
        server.wait()
    if mailbox:
        mailbox.shutdown()
        mailbox.server_close()
    if mail_directory:
        mail_directory.cleanup()
    sql(f"DROP DATABASE {db}")
