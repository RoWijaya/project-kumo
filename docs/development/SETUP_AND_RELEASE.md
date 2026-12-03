# Local setup and release handoff

1. Use Apache with PHP 8.2+, mysqli with mysqlnd, mbstring, DOM and OpenSSL. Google sign-in also needs cURL. The browser suite ran with PHP 8.2.12, MariaDB 10.4.32 and Chrome. Serve the project under /Kumo for path-sensitive authentication checks.
2. Select a new empty MariaDB database and import assets/database/schema.sql. The schema contains the current task, note, sharing, widget and academic structures. For an existing database take a backup, identify its schema and choose only the required migrations. The notes migration is documented in [NOTE_ACCESS](../architecture/NOTE_ACCESS.md).
3. Set the variables below in the web server environment or configure the ignored private config.local.php using assets/backend/config.local.example.php. Set the canonical base URL to the deployed project path. Enable PHP sessions. The web process needs session storage and write permissions on its private storage and avatar upload directories.
4. Open /Kumo/ and register using a mailbox you control. Confirm the delivered link, log in, finish or skip onboarding and open a Cloud. Check application and PHP logs after the first request. The tests below use an isolated local mailbox.

| Configuration | Use |
|---|---|
| KUMO_DB_HOST, KUMO_DB_NAME, KUMO_DB_USER, KUMO_DB_PASSWORD | MariaDB connection. Supply a dedicated least-privilege application account in staging/production. Migrations run separately. Some legacy schedule/tour handlers still attempt DDL on incompletely migrated databases. |
| KUMO_APP_KEY | Stable private value of at least 32 characters. Local development may create a key in storage. Preserve it across releases. |
| KUMO_BASE_URL | Canonical absolute URL including any subdirectory. Use HTTPS on a public host. |
| KUMO_MAIL_FROM, KUMO_SMTP_HOST, KUMO_SMTP_PORT, KUMO_SMTP_ENCRYPTION, KUMO_SMTP_USERNAME, KUMO_SMTP_PASSWORD | Verification and recovery mail. Current client accepts authenticated STARTTLS on 587 or implicit TLS on 465. |
| KUMO_GOOGLE_CLIENT_ID, KUMO_GOOGLE_CLIENT_SECRET, KUMO_GOOGLE_REDIRECT_URI | Optional Google sign-in. The callback must exactly match the provider registration. |

## Repeatable local QA

Use a separate loopback MariaDB instance with its own data directory and a nonstandard port. The harness creates a uniquely named schema and removes it in a finally block. Install Python, Node, Playwright and Chrome. Set NODE_PATH if Playwright is outside the project. Set KUMO_TEST_PORT to the disposable server's port.

```powershell
C:\xampp\php\php.exe tests/unit.php
python tests/run_sharing.py --suite auth
python tests/run_sharing.py --suite core
python tests/run_sharing.py --suite sharing
python tests/legacy_notes.py
python tests/static_assets.py
python tests/run_sharing.py --suite volume
```

The auth suite requires an available local port 465, XAMPP OpenSSL and its config, generates a one-day test certificate, and trusts it only in the temporary PHP process. Its captured messages are outside the web root. The core suite takes screenshots when KUMO_TEST_SCREENSHOTS points to an existing output directory. API fixtures and mail never use production data.

## Before deployment

Reconcile tracked paths differing by case, then test a clean checkout on the target filesystem. Review the release diff for private config, generated keys, local media and test fixtures. Back up the database and rehearse upgrades on a representative copy. Validate actual mail delivery, optional OAuth, HTTPS session cookies, editor asset availability, PHP error reporting, and the registration flow under the real base path. Limit public serving to application assets and routes. Confirm responsive screens and accessible interaction with the approved designs.

Deploy the reviewed schema changes before PHP. Record the release revision and migration results. If staging verification fails, keep the previous app release available and preserve new rows for diagnosis. Do not automatically reverse additive migrations or restore an old snapshot over newer user data.
