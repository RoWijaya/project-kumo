"""Rehearse note sharing on a synthetic legacy schema in a disposable MariaDB."""
import os
from pathlib import Path
import secrets
import subprocess

port = int(os.environ["KUMO_TEST_PORT"])
if port == 3306:
    raise SystemExit("Use the separate local MariaDB instance.")
client = [os.getenv("KUMO_TEST_MYSQL", "C:/xampp/mysql/bin/mysql.exe"), "--no-defaults",
          "--default-character-set=utf8mb4", "--host=127.0.0.1", f"--port={port}", "--user=root", "-NB"]
schema = "kumo_test_" + secrets.token_hex(8)
def run(statement, *args):
    return subprocess.check_output([*client, *args], input=statement.encode()).decode().strip()

run(f"CREATE DATABASE {schema} CHARACTER SET utf8mb4")
try:
    run("""
        CREATE TABLE userdata(id INT PRIMARY KEY) ENGINE=InnoDB;
        CREATE TABLE clouds(id INT PRIMARY KEY, user_id INT NOT NULL,
          FOREIGN KEY(user_id) REFERENCES userdata(id)) ENGINE=InnoDB;
        CREATE TABLE notes(id INT PRIMARY KEY AUTO_INCREMENT, user_id INT NOT NULL, cloud_id INT NOT NULL,
          content MEDIUMTEXT NOT NULL, last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_notes_user_cloud(user_id,cloud_id), KEY idx_notes_cloud(cloud_id),
          FOREIGN KEY(user_id) REFERENCES userdata(id), FOREIGN KEY(cloud_id) REFERENCES clouds(id)) ENGINE=InnoDB;
        INSERT INTO userdata VALUES(7);
        INSERT INTO clouds VALUES(17,7);
        INSERT INTO notes(id,user_id,cloud_id,content,last_updated) VALUES(23,7,17,'<p>Archived notes</p>','2020-05-02 10:00:00');
    """, schema)
    identity = "SELECT id,user_id,cloud_id,HEX(content),last_updated FROM notes WHERE id=23"
    before = run(identity, schema)
    migration = (Path(__file__).resolve().parents[1] / "assets/database/note_sharing_upgrade.sql").read_text(encoding="utf-8")
    for _ in range(2):
        run(migration, schema)
        assert run(identity, schema) == before
        assert run("SELECT COUNT(*) FROM note_shares", schema) == "0"
    assert run("SELECT title,revision FROM notes WHERE id=23", schema) == "Untitled note\t1"
    run("INSERT INTO notes(user_id,cloud_id,title,content) VALUES(7,17,'Second note','')", schema)
    assert run("SELECT COUNT(*) FROM notes WHERE cloud_id=17", schema) == "2"
    print("PASS legacy note ID, author, Cloud, HTML, timestamp and privacy preserved across two migrations; second note can be saved.")
finally:
    run(f"DROP DATABASE {schema}")

schema = "kumo_test_" + secrets.token_hex(8)
run(f"CREATE DATABASE {schema} CHARACTER SET utf8mb4")
try:
    migrations = Path(__file__).resolve().parents[1] / "assets/database"
    run((migrations / "schema.sql").read_text(encoding="utf-8"), schema)
    run("INSERT INTO userdata(username,email,password) VALUES('pending','pending@example.test','unused')", schema)
    for filename in ("upgrade_v2.sql", "upgrade_existing.sql"):
        run((migrations / filename).read_text(encoding="utf-8"), schema)
        assert run("SELECT email_verified_at IS NULL FROM userdata WHERE username='pending'", schema) == "1"
    print("PASS both account upgrade scripts preserve pending email verification.")
finally:
    run(f"DROP DATABASE {schema}")
